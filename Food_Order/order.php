<?php
declare(strict_types=1);

/**
 * Tra cứu tiến độ đơn hàng (tính năng mới).
 * Khách nhập mã đơn + số điện thoại. Mã đơn có dạng YYYYMMDD0001 nên rất dễ đoán;
 * vì vậy BẮT BUỘC kèm số điện thoại khớp thì mới trả về thông tin (tránh lộ đơn của người khác).
 */

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/orders.php';

$code     = preg_replace('/\D/', '', str_param($_GET['code'] ?? '')) ?? '';
$phoneRaw = trim(str_param($_GET['phone'] ?? ''));
$searched = isset($_GET['code']) || isset($_GET['phone']);

$order = null;
$error = null;
if ($searched) {
    if ($code === '' || $phoneRaw === '') {
        $error = 'Nhập đủ mã đơn hàng và số điện thoại.';
    } else {
        $order = order_find($code, $phoneRaw);
        if (!$order) {
            $error = 'Không tìm thấy đơn hàng. Kiểm tra lại mã đơn (12 chữ số) và số điện thoại lúc đặt hàng.';
        }
    }
}

// Trang tự hỏi lại trạng thái mỗi vài giây (assets/js/order.js) bằng định dạng JSON gọn nhẹ này.
if (($_GET['format'] ?? '') === 'json') {
    $order ? json_out(['ok' => true, 'status' => $order['status']]) : json_out(['ok' => false], 404);
}

/** Vị trí các bước trên đường đi của đơn: done / current / todo. */
function track_state(string $status, int $index): string
{
    if ($status === 'completed') {
        return 'is-done';
    }
    $current = array_search($status, ORDER_FLOW, true);
    return $index < $current ? 'is-done' : ($index === $current ? 'is-current' : '');
}

$stepIcons = ['pending' => 'i-receipt', 'preparing' => 'i-chef', 'delivering' => 'i-truck', 'completed' => 'i-home'];

echo render('head', [
    'title'     => 'Tra cứu đơn hàng – ' . config('app.name'),
    'bodyClass' => 'is-order',
    'styles'    => [],
]);
echo render('header', ['mode' => 'plain']);
?>

<main id="main" class="page">
  <div class="page__narrow">
    <h1 class="page__title">Tra cứu đơn hàng</h1>
    <p class="page__lead">Nhập mã đơn và số điện thoại bạn đã dùng khi đặt món để xem đơn đang ở bước nào.</p>

    <?php if ($error): ?>
      <p class="notice" role="alert"><?= e($error) ?></p>
    <?php endif; ?>

    <form class="card lookup" method="get" action="order.php">
      <div class="lookup__row">
        <div class="field">
          <label for="q-code">Mã đơn hàng</label>
          <input id="q-code" name="code" inputmode="numeric" pattern="\d{12}" maxlength="12" placeholder="12 chữ số, ví dụ <?= e(date('Ymd')) ?>0001" value="<?= e($code) ?>" required>
        </div>
        <div class="field">
          <label for="q-phone">Số điện thoại đặt hàng</label>
          <input id="q-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="0912 345 678" value="<?= e($phoneRaw) ?>" required>
        </div>
      </div>
      <button class="btn" type="submit">Tra cứu</button>
    </form>

    <?php if ($order):
        $status = $order['status'];
        $meta   = ORDER_STATUSES[$status];
        $poll   = 'order.php?' . http_build_query(['code' => $order['order_code'], 'phone' => $order['customer_phone'], 'format' => 'json']);
    ?>
    <section class="order" aria-labelledby="order-code"
             data-status="<?= e($status) ?>" data-poll-url="<?= e($poll) ?>">
      <div>
        <div class="order__head">
          <div>
            <p class="order__time">Đơn đặt lúc <?= e(date('H:i d/m/Y', strtotime($order['created_at']))) ?></p>
            <h2 class="order__code" id="order-code"><?= e($order['order_code']) ?></h2>
          </div>
          <span class="pill pill--<?= e($status) ?>"><?= e($meta['label']) ?></span>
        </div>

        <?php if ($status !== 'cancelled'): ?>
        <ol class="track" aria-label="Tiến độ đơn hàng">
          <?php foreach (ORDER_FLOW as $i => $step):
              $state = track_state($status, $i); ?>
          <li class="track__step <?= e($state) ?>" <?= $state === 'is-current' ? 'aria-current="step"' : '' ?>>
            <span class="track__node">
              <svg class="i" aria-hidden="true"><use href="#<?= e($state === 'is-done' ? 'i-check' : $stepIcons[$step]) ?>"/></svg>
            </span>
            <span><?= e(ORDER_STATUSES[$step]['label']) ?></span>
          </li>
          <?php endforeach; ?>
        </ol>
        <?php endif; ?>
        <p class="order__status-hint"><?= e($meta['hint']) ?></p>
      </div>

      <div class="order__grid">
        <div class="card receipt">
          <h3 class="card__title">Món đã đặt</h3>
          <ul class="receipt__items">
            <?php foreach ($order['items'] as $it): ?>
            <li class="receipt__item">
              <span class="receipt__qty"><?= (int) $it['quantity'] ?>×</span>
              <span class="receipt__name"><?= e($it['food_name']) ?></span>
              <span class="leader" aria-hidden="true"></span>
              <span class="receipt__sum"><?= e(money((int) $it['quantity'] * (int) $it['price'])) ?></span>
            </li>
            <?php endforeach; ?>
          </ul>
          <dl class="sum">
            <div class="sum__row"><dt>Tạm tính</dt><dd><?= e(money((int) $order['subtotal'])) ?></dd></div>
            <?php if ((int) $order['discount'] > 0): ?>
            <div class="sum__row sum__row--save"><dt>Mã <?= e($order['voucher_code']) ?></dt><dd>−<?= e(money((int) $order['discount'])) ?></dd></div>
            <?php endif; ?>
            <div class="sum__row"><dt>Phí giao hàng</dt><dd><?= (int) $order['shipping_fee'] > 0 ? e(money((int) $order['shipping_fee'])) : 'Miễn phí' ?></dd></div>
            <div class="sum__row sum__row--total"><dt>Tổng cộng</dt><dd><?= e(money((int) $order['total'])) ?></dd></div>
          </dl>
          <div class="reorder">
            <button type="button" class="btn btn--ghost btn--block" data-reorder data-code="<?= e($order['order_code']) ?>" data-phone="<?= e($order['customer_phone']) ?>">
              <svg class="i" aria-hidden="true"><use href="#i-receipt"/></svg> Đặt lại đơn này
            </button>
            <p class="field-error" data-reorder-error role="alert"></p>
          </div>
        </div>

        <div class="card">
          <h3 class="card__title">Giao tới</h3>
          <dl class="meta">
            <dt>Người nhận</dt><dd><?= e($order['customer_name']) ?></dd>
            <dt>Điện thoại</dt><dd><?= e($order['customer_phone']) ?></dd>
            <dt>Địa chỉ</dt><dd><?= e($order['customer_address']) ?></dd>
            <?php if ($order['note'] !== ''): ?><dt>Ghi chú</dt><dd><?= e($order['note']) ?></dd><?php endif; ?>
            <dt>Thanh toán</dt><dd><?= e(PAYMENT_METHODS[$order['payment_method']] ?? $order['payment_method']) ?></dd>
          </dl>
        </div>
      </div>
    </section>
    <?php endif; ?>
  </div>
</main>

<?= render('footer', ['scripts' => $order ? ['assets/js/order.js'] : []]) ?>
