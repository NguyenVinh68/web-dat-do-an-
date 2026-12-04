<?php
/**
 * Nội dung giỏ hàng ("phiếu gọi món"). Được dùng 2 nơi:
 *   1) menu.php  – lần tải trang đầu tiên
 *   2) ajax_cart.php – dựng lại sau mỗi thao tác rồi gửi về trình duyệt trong trường "html"
 * => chỉ có MỘT nơi định nghĩa giao diện giỏ hàng, không phải viết trùng ở PHP lẫn JavaScript.
 *
 * Biến: $summary (kết quả của cart_summary())
 */
$lines = $summary['lines'];
$v     = $summary['voucher'];
$freeFrom = (int) config('shop.free_ship_from');
?>
<?php if (!$lines): ?>
  <div class="slip__empty">
    <svg class="slip__art" viewBox="0 0 120 96" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M14 48h92c0 24-18 38-46 38S14 72 14 48Z"/><path d="M40 86h40"/>
      <path d="M42 34c-4-6 4-8 0-14M60 32c-4-6 4-8 0-16M78 34c-4-6 4-8 0-14"/>
    </svg>
    <h3 class="slip__empty-title">Giỏ hàng đang trống</h3>
    <p class="slip__empty-text">Chọn vài món trong thực đơn, mình sẽ giữ giúp bạn ở đây.</p>
    <button type="button" class="btn btn--primary" data-act="close">Xem thực đơn</button>
  </div>
<?php else: ?>
  <div class="slip__scroll">
    <div class="ship <?= $summary['free_ship_gap'] === 0 ? 'ship--done' : '' ?>">
      <?php if ($summary['free_ship_gap'] > 0): ?>
        <p class="ship__text">Mua thêm <b><?= e(money($summary['free_ship_gap'])) ?></b> để được miễn phí giao hàng</p>
        <progress class="ship__bar" max="<?= $freeFrom ?>" value="<?= min($summary['subtotal'], $freeFrom) ?>" aria-label="Tiến độ tới mức miễn phí giao hàng"></progress>
      <?php else: ?>
        <p class="ship__text"><svg class="i" aria-hidden="true"><use href="#i-truck"/></svg> Đơn này được miễn phí giao hàng</p>
      <?php endif; ?>
    </div>

    <ul class="slip__list">
      <?php foreach ($lines as $l): ?>
      <li class="slip__item">
        <img class="slip__thumb" src="image/thumb/<?= e($l['image']) ?>" alt="" width="56" height="56">
        <div class="slip__main">
          <div class="slip__line">
            <span class="slip__name"><?= e($l['name']) ?></span>
            <span class="leader" aria-hidden="true"></span>
            <span class="slip__price"><?= e(money($l['line_total'])) ?></span>
          </div>
          <div class="slip__ctrl">
            <div class="stepper" role="group" aria-label="Số lượng <?= e($l['name']) ?>">
              <button type="button" class="stepper__btn" data-act="minus" data-id="<?= $l['id'] ?>" aria-label="Giảm một phần <?= e($l['name']) ?>"><svg class="i" aria-hidden="true"><use href="#i-minus"/></svg></button>
              <output class="stepper__qty"><?= $l['qty'] ?></output>
              <button type="button" class="stepper__btn" data-act="plus" data-id="<?= $l['id'] ?>" aria-label="Thêm một phần <?= e($l['name']) ?>"><svg class="i" aria-hidden="true"><use href="#i-plus"/></svg></button>
            </div>
            <span class="slip__unit"><?= e(money($l['price'])) ?>/phần</span>
            <button type="button" class="link-btn" data-act="remove" data-id="<?= $l['id'] ?>" aria-label="Xóa <?= e($l['name']) ?> khỏi giỏ">Xóa</button>
          </div>
        </div>
      </li>
      <?php endforeach; ?>
    </ul>

    <?php if ($v['code']): ?>
      <div class="voucher <?= $v['applied'] ? 'voucher--on' : 'voucher--wait' ?>">
        <svg class="i voucher__icon" aria-hidden="true"><use href="#i-ticket"/></svg>
        <div class="voucher__body">
          <p class="voucher__code"><?= e($v['code']) ?></p>
          <p class="voucher__label"><?= e($v['label']) ?></p>
          <?php if ($v['message']): ?><p class="voucher__warn"><?= e($v['message']) ?></p><?php endif; ?>
        </div>
        <button type="button" class="icon-btn icon-btn--small" data-act="voucher-remove" aria-label="Gỡ mã <?= e($v['code']) ?>"><svg class="i" aria-hidden="true"><use href="#i-x"/></svg></button>
      </div>
    <?php else: ?>
      <form class="voucher-form" data-voucher-form autocomplete="off" novalidate>
        <label class="sr-only" for="voucher-code">Mã giảm giá</label>
        <input id="voucher-code" name="code" placeholder="Nhập mã giảm giá" maxlength="30" autocapitalize="characters" spellcheck="false">
        <button type="submit" class="btn btn--ghost btn--small">Áp dụng</button>
        <p class="field-error" data-voucher-error role="alert"></p>
      </form>
    <?php endif; ?>
  </div>

  <div class="slip__foot">
    <dl class="sum">
      <div class="sum__row"><dt>Tạm tính</dt><dd><?= e(money($summary['subtotal'])) ?></dd></div>
      <?php if ($summary['discount'] > 0): ?>
      <div class="sum__row sum__row--save"><dt>Mã <?= e($v['code']) ?></dt><dd>−<?= e(money($summary['discount'])) ?></dd></div>
      <?php endif; ?>
      <div class="sum__row"><dt>Phí giao hàng</dt><dd><?= $summary['shipping'] > 0 ? e(money($summary['shipping'])) : 'Miễn phí' ?></dd></div>
      <div class="sum__row sum__row--total"><dt>Tổng cộng</dt><dd><?= e(money($summary['total'])) ?></dd></div>
    </dl>
    <button type="button" class="btn btn--primary btn--block" data-act="checkout">Tiếp tục đặt hàng</button>
    <button type="button" class="link-btn slip__clear" data-act="clear"><svg class="i" aria-hidden="true"><use href="#i-trash"/></svg> Xóa giỏ hàng</button>
  </div>
<?php endif; ?>
