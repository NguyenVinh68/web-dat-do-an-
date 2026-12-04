<?php
declare(strict_types=1);

/**
 * Tab "Đơn hàng": xem thống kê hôm nay, lọc/tìm đơn, đổi trạng thái, in phiếu.
 */

const ADMIN_PAGE_SIZE = 10;

/** Các tham số lọc hiện tại, đã được làm sạch (dùng cho cả hiển thị lẫn POST). */
function admin_orders_filters(array $src): array
{
    $status = str_param($src['status'] ?? 'all');
    if ($status !== 'all' && !isset(ORDER_STATUSES[$status])) {
        $status = 'all';
    }
    return [
        'status' => $status,
        'q'      => clean_text($src['q'] ?? ''),
        'page'   => max(1, (int) ($src['page'] ?? 1)),
    ];
}

/** Liên kết trong tab đơn hàng, giữ nguyên bộ lọc đang dùng. */
function admin_orders_href(array $f, array $override = []): string
{
    $args = array_merge($f, $override);
    if ($args['status'] === 'all') {
        $args['status'] = null;
    }
    if ((int) $args['page'] <= 1) {
        $args['page'] = null;
    }
    return admin_href('orders', $args);
}

function admin_orders_post(string $do): ?array
{
    if ($do !== 'status') {
        return null;
    }

    $orderId = (int) ($_POST['order_id'] ?? 0);
    $row     = db_one('SELECT order_code, status FROM orders WHERE id = ?', [$orderId]);

    if (!$row) {
        flash('Không tìm thấy đơn này.', 'error');
    } elseif (isset($_POST['advance'])) {
        // Nút "Chuyển sang bước kế tiếp". Chỉ chuyển khi đơn VẪN đang ở đúng trạng thái màn hình đã hiển thị:
        // nếu 2 nhân viên cùng bấm, người thứ hai sẽ không làm đơn "nhảy cóc" thêm một bước.
        $from = str_param($_POST['from'] ?? '');
        $next = order_next_status($from);
        if ($next === null) {
            flash('Đơn này không còn bước kế tiếp.', 'error');
        } elseif (db_exec('UPDATE orders SET status = ? WHERE id = ? AND status = ?', [$next, $orderId, $from]) === 1) {
            flash('Đơn ' . $row['order_code'] . ' đã chuyển sang “' . status_label($next) . '”.');
        } else {
            flash('Đơn ' . $row['order_code'] . ' vừa được cập nhật ở nơi khác (hiện là “' . status_label($row['status']) . '”). Hãy xem lại rồi thử tiếp.', 'error');
        }
    } else {
        $status = str_param($_POST['status'] ?? '');
        if (isset(ORDER_STATUSES[$status])) {   // chỉ nhận trạng thái nằm trong danh sách cho phép
            db_exec('UPDATE orders SET status = ? WHERE id = ?', [$status, $orderId]);
            flash('Đơn ' . $row['order_code'] . ' đã chuyển sang “' . status_label($status) . '”.');
        } else {
            flash('Trạng thái không hợp lệ.', 'error');
        }
    }

    // Dựng lại địa chỉ từ các tham số ĐÃ LỌC, không dùng URL do người dùng gửi (tránh open redirect).
    redirect(admin_orders_href(admin_orders_filters([
        'status' => $_POST['f_status'] ?? '', 'q' => $_POST['f_q'] ?? '', 'page' => $_POST['f_page'] ?? 1,
    ])));
}

function admin_orders_view(?array $state): void
{
    $f = admin_orders_filters($_GET);

    $where  = [];
    $params = [];
    if ($f['status'] !== 'all') {
        $where[]  = 'status = ?';
        $params[] = $f['status'];
    }
    if ($f['q'] !== '') {
        $like     = '%' . addcslashes($f['q'], '%_\\') . '%';   // thoát ký tự đặc biệt của LIKE
        $where[]  = '(order_code LIKE ? OR customer_name LIKE ? OR customer_phone LIKE ?)';
        array_push($params, $like, $like, $like);
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $totalRows = (int) db_value("SELECT COUNT(*) FROM orders {$whereSql}", $params, 0);
    $pages     = max(1, (int) ceil($totalRows / ADMIN_PAGE_SIZE));
    $page      = min($f['page'], $pages);
    $f['page'] = $page;

    $orders = db_all(
        "SELECT id, order_code, customer_name, customer_phone, customer_address, note, payment_method, payment_info,
                voucher_code, subtotal, discount, shipping_fee, total, status, created_at
           FROM orders {$whereSql}
          ORDER BY created_at DESC, id DESC
          LIMIT ? OFFSET ?",
        [...$params, ADMIN_PAGE_SIZE, ($page - 1) * ADMIN_PAGE_SIZE]
    );

    $itemsByOrder = [];
    if ($orders) {
        $ids  = array_column($orders, 'id');
        $rows = db_all(
            'SELECT order_id, food_name, quantity, price FROM order_items WHERE order_id IN (' . db_placeholders(count($ids)) . ') ORDER BY id',
            $ids
        );
        foreach ($rows as $r) {
            $itemsByOrder[$r['order_id']][] = $r;
        }
    }

    $today = db_one(
        "SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total END), 0) AS revenue
           FROM orders WHERE created_at >= CURDATE()"
    );
    $counts = array_column(db_all('SELECT status, COUNT(*) AS n FROM orders GROUP BY status'), 'n', 'status');

    admin_page_start('orders', 'Đơn hàng');
    ?>
  <h1 class="page__title">Đơn hàng</h1>

  <dl class="stats">
    <div class="stats__item"><dt>Đơn hôm nay</dt><dd><?= (int) $today['n'] ?></dd></div>
    <div class="stats__item"><dt>Doanh thu hôm nay</dt><dd><?= e(money((int) $today['revenue'])) ?></dd></div>
    <div class="stats__item"><dt>Đang chờ xác nhận</dt><dd><?= (int) ($counts['pending'] ?? 0) ?></dd></div>
  </dl>

  <div class="admin__tools">
    <nav class="chips" aria-label="Lọc theo trạng thái">
      <a class="chip" href="<?= e(admin_orders_href($f, ['status' => 'all', 'page' => 1])) ?>" <?= $f['status'] === 'all' ? 'aria-current="page"' : '' ?>>Tất cả <span class="chip__n"><?= array_sum($counts) ?></span></a>
      <?php foreach (ORDER_STATUSES as $key => $s): ?>
        <a class="chip" href="<?= e(admin_orders_href($f, ['status' => $key, 'page' => 1])) ?>" <?= $f['status'] === $key ? 'aria-current="page"' : '' ?>><?= e($s['label']) ?> <span class="chip__n"><?= (int) ($counts[$key] ?? 0) ?></span></a>
      <?php endforeach; ?>
    </nav>
    <form class="admin__search" method="get" action="admin.php" role="search">
      <?php if ($f['status'] !== 'all'): ?><input type="hidden" name="status" value="<?= e($f['status']) ?>"><?php endif; ?>
      <label class="sr-only" for="admin-q">Tìm đơn</label>
      <input id="admin-q" name="q" type="search" value="<?= e($f['q']) ?>" placeholder="Tìm mã đơn, tên, SĐT">
      <button class="btn btn--small" type="submit">Tìm</button>
    </form>
  </div>

  <?php if (!$orders): ?>
    <div class="empty">
      <p class="empty__title">Không có đơn nào</p>
      <p class="empty__text">Thử đổi bộ lọc hoặc từ khóa tìm kiếm.</p>
      <a class="btn btn--ghost" href="<?= e(admin_href()) ?>">Xem tất cả đơn</a>
    </div>
  <?php else: ?>
  <ul class="orders">
    <?php foreach ($orders as $o):
        $next = order_next_status($o['status']); ?>
    <li>
      <details class="ord">
        <summary class="ord__sum">
          <span class="ord__code"><?= e($o['order_code']) ?></span>
          <span class="ord__who"><b><?= e($o['customer_name']) ?></b><small><?= e($o['customer_phone']) ?></small></span>
          <span class="ord__time"><?= e(date('H:i d/m', strtotime($o['created_at']))) ?></span>
          <span class="ord__total"><?= e(money((int) $o['total'])) ?></span>
          <span class="pill pill--<?= e($o['status']) ?>"><?= e(status_label($o['status'])) ?></span>
          <svg class="i ord__chev" aria-hidden="true"><use href="#i-back"/></svg>
        </summary>

        <div class="ord__body">
          <ul class="ord__items">
            <?php foreach ($itemsByOrder[$o['id']] ?? [] as $it): ?>
              <li><span><?= (int) $it['quantity'] ?>× <?= e($it['food_name']) ?></span><span class="leader" aria-hidden="true"></span><span><?= e(money((int) $it['quantity'] * (int) $it['price'])) ?></span></li>
            <?php endforeach; ?>
            <li class="ord__sub"><span>Tạm tính <?= e(money((int) $o['subtotal'])) ?><?= (int) $o['discount'] > 0 ? ', giảm ' . e(money((int) $o['discount'])) . ' (' . e($o['voucher_code']) . ')' : '' ?>, giao hàng <?= (int) $o['shipping_fee'] > 0 ? e(money((int) $o['shipping_fee'])) : 'miễn phí' ?></span></li>
          </ul>

          <dl class="meta">
            <dt>Địa chỉ</dt><dd><?= e($o['customer_address']) ?></dd>
            <?php if ($o['note'] !== ''): ?><dt>Ghi chú</dt><dd><?= e($o['note']) ?></dd><?php endif; ?>
            <dt>Thanh toán</dt>
            <dd><?= e(PAYMENT_METHODS[$o['payment_method']] ?? $o['payment_method']) ?><?= $o['payment_info'] !== '' ? ' – ' . e($o['payment_info']) : '' ?></dd>
          </dl>

          <form class="ord__form" method="post" action="<?= e(admin_orders_href($f)) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="status">
            <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
            <input type="hidden" name="from" value="<?= e($o['status']) ?>">
            <input type="hidden" name="f_status" value="<?= e($f['status']) ?>">
            <input type="hidden" name="f_q" value="<?= e($f['q']) ?>">
            <input type="hidden" name="f_page" value="<?= $page ?>">
            <?php if ($next): ?>
              <button class="btn btn--small" type="submit" name="advance" value="1">
                <svg class="i" aria-hidden="true"><use href="#i-arrow"/></svg> Chuyển sang “<?= e(status_label($next)) ?>”
              </button>
            <?php endif; ?>
            <label class="sr-only" for="st-<?= (int) $o['id'] ?>">Trạng thái đơn <?= e($o['order_code']) ?></label>
            <select id="st-<?= (int) $o['id'] ?>" name="status">
              <?php foreach (ORDER_STATUSES as $key => $s): ?>
                <option value="<?= e($key) ?>" <?= $key === $o['status'] ? 'selected' : '' ?>><?= e($s['label']) ?></option>
              <?php endforeach; ?>
            </select>
            <button class="btn btn--small btn--ghost" type="submit">Cập nhật</button>
            <a class="btn btn--small btn--ghost" href="print_order.php?id=<?= (int) $o['id'] ?>" target="_blank" rel="noopener">
              <svg class="i" aria-hidden="true"><use href="#i-printer"/></svg> In phiếu
            </a>
          </form>
        </div>
      </details>
    </li>
    <?php endforeach; ?>
  </ul>

  <?php admin_pager($page, $pages, static fn (int $p): string => admin_orders_href($f, ['page' => $p])); ?>
  <?php endif; ?>
<?php
    admin_page_end();
}
