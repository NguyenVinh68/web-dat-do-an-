<?php
declare(strict_types=1);

/**
 * Tab "Mã giảm giá": tạo, sửa, bật/tắt, xóa mã.
 *
 * Quan trọng về nghiệp vụ: số tiền giảm KHÔNG lưu trong đơn từ trình duyệt – khi đặt hàng, server tự tính lại
 * từ bảng vouchers (includes/voucher.php). Nên dù khách chỉnh sửa JavaScript cũng không giảm giá được.
 */

const VOUCHER_TYPES = [
    'percent'  => 'Giảm theo phần trăm',
    'fixed'    => 'Giảm số tiền cố định',
    'shipping' => 'Miễn phí giao hàng',
];
const VOUCHER_MONEY_MAX = 10_000_000;

/** @return array{0:array,1:array<string,string>} [dữ liệu sạch, lỗi theo ô] */
function admin_vouchers_validate(array $in, int $id): array
{
    $errors = [];

    $code = strtoupper(clean_text($in['code'] ?? ''));
    if (preg_match('/^[A-Z0-9_-]{3,30}$/', $code) !== 1) {
        $errors['code'] = 'Mã gồm 3–30 ký tự: chữ không dấu, số, gạch ngang hoặc gạch dưới (không có khoảng trắng).';
    } elseif (db_value('SELECT 1 FROM vouchers WHERE code = ? AND id <> ?', [$code, $id])) {
        $errors['code'] = 'Mã này đã tồn tại.';
    }

    $type = str_param($in['type'] ?? '');
    if (!isset(VOUCHER_TYPES[$type])) {
        $errors['type'] = 'Chọn loại mã.';
        $type = 'percent';
    }

    $value = 0;
    if ($type === 'percent') {
        $value = parse_amount($in['value'] ?? '');
        if ($value === null || $value < 1 || $value > 100) {
            $errors['value'] = 'Phần trăm giảm từ 1 đến 100.';
        }
    } elseif ($type === 'fixed') {
        $value = parse_amount($in['value'] ?? '');
        if ($value === null || $value < 1000 || $value > VOUCHER_MONEY_MAX) {
            $errors['value'] = 'Số tiền giảm từ ' . money(1000) . ' đến ' . money(VOUCHER_MONEY_MAX) . '.';
        }
    }

    $minOrder = trim(str_param($in['min_order'] ?? '')) === '' ? 0 : parse_amount($in['min_order']);
    if ($minOrder === null || $minOrder > VOUCHER_MONEY_MAX) {
        $errors['min_order'] = 'Đơn tối thiểu là một số tiền từ 0 đến ' . money(VOUCHER_MONEY_MAX) . '.';
    }

    $maxDiscount = null;                           // chỉ có ý nghĩa với loại phần trăm
    if ($type === 'percent' && trim(str_param($in['max_discount'] ?? '')) !== '') {
        $maxDiscount = parse_amount($in['max_discount']);
        if ($maxDiscount === null || $maxDiscount < 1000 || $maxDiscount > VOUCHER_MONEY_MAX) {
            $errors['max_discount'] = 'Mức giảm tối đa từ ' . money(1000) . ' đến ' . money(VOUCHER_MONEY_MAX) . ' (hoặc để trống).';
            $maxDiscount = null;
        }
    }

    $expires = null;
    $rawDate = trim(str_param($in['expires_at'] ?? ''));
    if ($rawDate !== '') {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $rawDate);
        if (!$d || $d->format('Y-m-d') !== $rawDate) {
            $errors['expires_at'] = 'Ngày hết hạn không hợp lệ.';
        } else {
            $expires = $d->format('Y-m-d') . ' 23:59:59';     // hết hạn vào cuối ngày đã chọn
        }
    }

    return [[
        'code' => $code, 'type' => $type, 'value' => (int) $value, 'min_order' => (int) $minOrder,
        'max_discount' => $maxDiscount, 'expires_at' => $expires, 'is_active' => isset($in['is_active']) ? 1 : 0,
    ], $errors];
}

function admin_vouchers_post(string $do): ?array
{
    $id = (int) ($_POST['id'] ?? 0);

    if ($do === 'toggle') {
        $row = db_one('SELECT code, is_active FROM vouchers WHERE id = ?', [$id]);
        if ($row) {
            $now = $row['is_active'] ? 0 : 1;
            db_exec('UPDATE vouchers SET is_active = ? WHERE id = ?', [$now, $id]);
            flash('Đã ' . ($now ? 'bật' : 'tắt') . ' mã ' . $row['code'] . '.');
        } else {
            flash('Không tìm thấy mã này.', 'error');
        }
        redirect(admin_href('vouchers'));
    }

    if ($do === 'delete') {
        $row = db_one('SELECT code FROM vouchers WHERE id = ?', [$id]);
        if ($row) {
            db_exec('DELETE FROM vouchers WHERE id = ?', [$id]);     // đơn cũ chỉ lưu chữ mã + số tiền đã giảm nên không bị ảnh hưởng
            flash('Đã xóa mã ' . $row['code'] . '.');
        } else {
            flash('Không tìm thấy mã này.', 'error');
        }
        redirect(admin_href('vouchers'));
    }

    if ($do !== 'save') {
        return null;
    }

    $current = $id > 0 ? db_one('SELECT id FROM vouchers WHERE id = ?', [$id]) : null;
    if ($id > 0 && !$current) {
        flash('Mã này không còn tồn tại.', 'error');
        redirect(admin_href('vouchers'));
    }

    [$data, $errors] = admin_vouchers_validate($_POST, $id);
    if ($errors) {
        return ['errors' => $errors, 'old' => strings_only($_POST), 'id' => $id];
    }

    if ($current) {
        db_exec(
            'UPDATE vouchers SET code = ?, type = ?, value = ?, min_order = ?, max_discount = ?, expires_at = ?, is_active = ? WHERE id = ?',
            [$data['code'], $data['type'], $data['value'], $data['min_order'], $data['max_discount'], $data['expires_at'], $data['is_active'], $id]
        );
        flash('Đã lưu mã ' . $data['code'] . '.');
    } else {
        db_exec(
            'INSERT INTO vouchers (code, type, value, min_order, max_discount, expires_at, is_active) VALUES (?,?,?,?,?,?,?)',
            [$data['code'], $data['type'], $data['value'], $data['min_order'], $data['max_discount'], $data['expires_at'], $data['is_active']]
        );
        flash('Đã tạo mã ' . $data['code'] . '.');
    }
    redirect(admin_href('vouchers'));
}

function admin_vouchers_view(?array $state): void
{
    $editId = (int) ($state['id'] ?? ($_GET['edit'] ?? 0));
    if (isset($_GET['new']) || $editId > 0 || $state !== null) {
        admin_vouchers_form_view($state, $editId);
        return;
    }

    $vouchers = db_all(
        'SELECT id, code, type, value, min_order, max_discount, expires_at, is_active,
                (expires_at IS NOT NULL AND expires_at <= NOW()) AS expired
           FROM vouchers ORDER BY is_active DESC, expired ASC, id DESC'
    );
    $used = array_column(db_all(
        "SELECT voucher_code AS code, COUNT(*) AS n, COALESCE(SUM(discount), 0) AS saved
           FROM orders WHERE voucher_code IS NOT NULL AND status <> 'cancelled' GROUP BY voucher_code"
    ), null, 'code');

    admin_page_start('vouchers', 'Mã giảm giá');
    ?>
  <div class="page-head">
    <h1 class="page__title">Mã giảm giá</h1>
    <a class="btn" href="<?= e(admin_href('vouchers', ['new' => 1])) ?>"><svg class="i" aria-hidden="true"><use href="#i-plus"/></svg> Tạo mã</a>
  </div>
  <p class="page__lead">Mã đang chạy sẽ tự hiện ở dải “Mã ưu đãi” trên trang chủ của cửa hàng.</p>

  <?php if (!$vouchers): ?>
    <div class="empty"><p class="empty__title">Chưa có mã nào</p><p class="empty__text">Tạo mã đầu tiên để kéo khách đặt hàng.</p>
      <a class="btn btn--ghost" href="<?= e(admin_href('vouchers', ['new' => 1])) ?>">Tạo mã</a></div>
  <?php else: ?>
  <ul class="rows rows--plain">
    <?php foreach ($vouchers as $v):
        $running = $v['is_active'] && !$v['expired'];
        $label = !$v['is_active'] ? 'Đang tắt' : ($v['expired'] ? 'Hết hạn' : 'Đang chạy');
        $u = $used[$v['code']] ?? null; ?>
    <li class="row row--voucher <?= $running ? '' : 'is-off' ?>">
      <div class="row__main">
        <p class="row__title"><span class="code"><?= e($v['code']) ?></span></p>
        <p class="row__meta"><?= e(voucher_describe($v)) ?></p>
        <p class="row__meta"><?= $v['expires_at'] ? 'Hết hạn ' . e(date('d/m/Y', strtotime($v['expires_at']))) : 'Không giới hạn thời gian' ?>
          · <?= $u ? 'Đã dùng ' . (int) $u['n'] . ' lần (giảm tổng ' . e(money((int) $u['saved'])) . ')' : 'Chưa ai dùng' ?></p>
      </div>
      <span class="status <?= $running ? 'status--on' : 'status--off' ?>"><?= e($label) ?></span>
      <div class="row__actions">
        <a class="btn btn--small btn--ghost" href="<?= e(admin_href('vouchers', ['edit' => $v['id']])) ?>" aria-label="Sửa mã <?= e($v['code']) ?>"><svg class="i" aria-hidden="true"><use href="#i-edit"/></svg> Sửa</a>
        <form method="post" action="<?= e(admin_href('vouchers')) ?>">
          <?= csrf_field() ?><input type="hidden" name="do" value="toggle"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
          <button class="btn btn--small btn--ghost" type="submit"><?= $v['is_active'] ? 'Tắt' : 'Bật' ?></button>
        </form>
        <form method="post" action="<?= e(admin_href('vouchers')) ?>" data-confirm="Xóa mã <?= e($v['code']) ?>? Các đơn đã dùng mã này vẫn giữ nguyên số tiền đã giảm.">
          <?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
          <button class="btn btn--small btn--ghost btn--icon-danger" type="submit" aria-label="Xóa mã <?= e($v['code']) ?>"><svg class="i" aria-hidden="true"><use href="#i-trash"/></svg></button>
        </form>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
<?php
    admin_page_end();
}

function admin_vouchers_form_view(?array $state, int $editId): void
{
    $errors = $state['errors'] ?? [];
    $row    = $editId > 0 ? db_one('SELECT * FROM vouchers WHERE id = ?', [$editId]) : null;
    if ($editId > 0 && !$row) {
        flash('Mã này không còn tồn tại.', 'error');
        redirect(admin_href('vouchers'));
    }

    $old = $state['old'] ?? null;
    $val = static fn (string $key, mixed $default = '') => $old !== null ? ($old[$key] ?? $default) : ($row[$key] ?? $default);
    $type = (string) $val('type', 'percent');
    $isOn = $old !== null ? isset($old['is_active']) : (bool) ($row['is_active'] ?? true);
    $date = $old !== null ? str_param($old['expires_at'] ?? '') : ($row && $row['expires_at'] ? date('Y-m-d', strtotime($row['expires_at'])) : '');
    $title = $row ? 'Sửa mã giảm giá' : 'Tạo mã giảm giá';

    $err = static fn (string $key): string => isset($errors[$key])
        ? '<p class="field-error" id="err-' . e($key) . '" role="alert">' . e($errors[$key]) . '</p>' : '';
    $inv = static fn (string $key): string => isset($errors[$key]) ? 'aria-invalid="true" aria-describedby="err-' . e($key) . '"' : '';

    admin_page_start('vouchers', $title);
    ?>
  <a class="back-link" href="<?= e(admin_href('vouchers')) ?>"><svg class="i" aria-hidden="true"><use href="#i-back"/></svg> Danh sách mã</a>
  <h1 class="page__title"><?= e($title) ?></h1>

  <?php if ($errors): ?><p class="notice" role="alert">Chưa lưu được. Hãy sửa các ô được đánh dấu rồi bấm Lưu lại.</p><?php endif; ?>

  <form class="card form form--single" method="post" action="<?= e($row ? admin_href('vouchers', ['edit' => $row['id']]) : admin_href('vouchers', ['new' => 1])) ?>" novalidate data-voucher-admin>
    <?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int) ($row['id'] ?? 0) ?>">

    <div class="form__fields">
      <div class="field">
        <label for="code">Mã khách sẽ nhập</label>
        <input id="code" name="code" maxlength="30" required autocapitalize="characters" spellcheck="false" value="<?= e((string) $val('code')) ?>" <?= $inv('code') ?> placeholder="FREESHIP">
        <?= $err('code') ?>
      </div>

      <fieldset class="field field--radios" <?= $inv('type') ?>>
        <legend>Loại giảm giá</legend>
        <?php foreach (VOUCHER_TYPES as $key => $label): ?>
          <label class="radio"><input type="radio" name="type" value="<?= e($key) ?>" <?= $type === $key ? 'checked' : '' ?> data-voucher-type><span><?= e($label) ?></span></label>
        <?php endforeach; ?>
        <?= $err('type') ?>
      </fieldset>

      <div class="field" data-for-type="percent fixed">
        <label for="value" data-label-percent="Giảm bao nhiêu % (1–100)" data-label-fixed="Giảm bao nhiêu tiền (₫)">Mức giảm</label>
        <input id="value" name="value" inputmode="numeric" autocomplete="off" value="<?= e((string) ($old !== null ? ($old['value'] ?? '') : ($row && $row['type'] !== 'shipping' ? $row['value'] : ''))) ?>" <?= $inv('value') ?>>
        <?= $err('value') ?>
      </div>

      <div class="form__two">
        <div class="field">
          <label for="min_order">Đơn tối thiểu (₫) <span class="optional">(để trống = không yêu cầu)</span></label>
          <input id="min_order" name="min_order" inputmode="numeric" autocomplete="off" value="<?= e((string) ($old !== null ? ($old['min_order'] ?? '') : ($row && $row['min_order'] > 0 ? $row['min_order'] : ''))) ?>" <?= $inv('min_order') ?> placeholder="100000">
          <?= $err('min_order') ?>
        </div>
        <div class="field" data-for-type="percent">
          <label for="max_discount">Giảm tối đa (₫) <span class="optional">(để trống = không giới hạn)</span></label>
          <input id="max_discount" name="max_discount" inputmode="numeric" autocomplete="off" value="<?= e((string) $val('max_discount')) ?>" <?= $inv('max_discount') ?> placeholder="50000">
          <?= $err('max_discount') ?>
        </div>
      </div>

      <div class="field field--narrow-md">
        <label for="expires_at">Hết hạn vào cuối ngày <span class="optional">(để trống = không hết hạn)</span></label>
        <input id="expires_at" name="expires_at" type="date" value="<?= e($date) ?>" <?= $inv('expires_at') ?>>
        <?= $err('expires_at') ?>
      </div>

      <label class="check">
        <input type="checkbox" name="is_active" value="1" <?= $isOn ? 'checked' : '' ?>>
        <span class="check__box" aria-hidden="true"><svg class="i"><use href="#i-check"/></svg></span>
        <span><b>Đang bật</b><small>Bỏ chọn để tạm ngưng mà không phải xóa mã.</small></span>
      </label>
    </div>

    <div class="form__actions">
      <button class="btn" type="submit">Lưu mã</button>
      <a class="btn btn--ghost" href="<?= e(admin_href('vouchers')) ?>">Hủy</a>
    </div>
  </form>
<?php
    admin_page_end();
}
