<?php
declare(strict_types=1);

/**
 * In phiếu đơn hàng (khổ giấy nhiệt 80mm) – chỉ dành cho quản trị viên.
 * Mở bằng nút "In phiếu" trong admin.php; bấm nút In trên trang (hoặc Ctrl+P) để gửi tới máy in.
 * Trang này tự đứng một mình (không dùng chung khung với trang cửa hàng) để bản in gọn, không dính menu/nút.
 */

require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/orders.php';

if (empty($_SESSION['admin'])) {
    redirect('admin.php');
}

$order = db_one('SELECT * FROM orders WHERE id = ?', [(int) ($_GET['id'] ?? 0)]);
if (!$order) {
    http_response_code(404);
    exit('Không tìm thấy đơn hàng.');
}
$items = order_items((int) $order['id']);
$shop  = config('app.name');
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Phiếu <?= e($order['order_code']) ?> – <?= e($shop) ?></title>
<link rel="stylesheet" href="<?= e(asset('assets/css/print.css')) ?>">
</head>
<body>
<div class="tools">
  <button type="button" data-print>In phiếu</button>
  <a href="admin.php">Quay lại quản trị</a>
</div>

<article class="slip">
  <header class="slip__head">
    <h1><?= e($shop) ?></h1>
    <p><?= e((string) config('app.tagline')) ?></p>
  </header>

  <p class="slip__title">PHIẾU GỌI MÓN</p>
  <dl class="info">
    <dt>Mã đơn</dt><dd class="code"><?= e($order['order_code']) ?></dd>
    <dt>Giờ đặt</dt><dd><?= e(date('H:i d/m/Y', strtotime($order['created_at']))) ?></dd>
    <dt>Khách</dt><dd><?= e($order['customer_name']) ?></dd>
    <dt>SĐT</dt><dd><?= e($order['customer_phone']) ?></dd>
    <dt>Giao đến</dt><dd><?= e($order['customer_address']) ?></dd>
    <?php if ($order['note'] !== ''): ?><dt>Ghi chú</dt><dd class="note"><?= e($order['note']) ?></dd><?php endif; ?>
  </dl>

  <ul class="lines">
    <?php foreach ($items as $it): ?>
    <li>
      <span class="lines__name"><?= (int) $it['quantity'] ?> × <?= e($it['food_name']) ?></span>
      <span class="lines__amt"><?= e(money((int) $it['quantity'] * (int) $it['price'])) ?></span>
      <?php if ((int) $it['quantity'] > 1): ?><span class="lines__unit"><?= e(money((int) $it['price'])) ?> / phần</span><?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>

  <dl class="sum">
    <div><dt>Tạm tính</dt><dd><?= e(money((int) $order['subtotal'])) ?></dd></div>
    <?php if ((int) $order['discount'] > 0): ?>
      <div><dt>Mã <?= e((string) $order['voucher_code']) ?></dt><dd>−<?= e(money((int) $order['discount'])) ?></dd></div>
    <?php endif; ?>
    <div><dt>Phí giao hàng</dt><dd><?= (int) $order['shipping_fee'] > 0 ? e(money((int) $order['shipping_fee'])) : 'Miễn phí' ?></dd></div>
    <div class="sum__total"><dt>Tổng cộng</dt><dd><?= e(money((int) $order['total'])) ?></dd></div>
  </dl>

  <p class="pay">
    <b><?= e(PAYMENT_METHODS[$order['payment_method']] ?? $order['payment_method']) ?></b>
    <?= $order['payment_info'] !== '' ? '– ' . e($order['payment_info']) : '' ?>
  </p>
  <p class="foot">Cảm ơn bạn đã ăn cùng crew!</p>
</article>

<script src="<?= e(asset('assets/js/admin.js')) ?>" defer></script>
</body>
</html>
