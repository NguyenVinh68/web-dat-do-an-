<?php
/**
 * Các lớp phủ của trang menu: ngăn kéo giỏ hàng (+ form thanh toán), hộp thoại "đã nhận đơn", thông báo nhanh.
 * Nằm NGOÀI #page để khi mở, JS có thể khóa #page (inert) mà không khóa luôn chính chúng.
 * Biến: $summary
 */
$bank = (array) config('shop.payment.bank');
$momo = (array) config('shop.payment.momo');
$payIcons = ['COD' => 'i-cash', 'Bank' => 'i-bank', 'Momo' => 'i-phone'];
$payHints = ['COD' => 'Trả tiền mặt cho shipper', 'Bank' => 'Chuyển khoản trước khi giao', 'Momo' => 'Gửi tiền qua ví Momo'];
?>
<div class="scrim" data-scrim></div>

<aside class="drawer" id="drawer" role="dialog" aria-modal="true" aria-labelledby="drawer-title" data-view="cart" tabindex="-1">
  <header class="drawer__head">
    <button type="button" class="icon-btn drawer__back" data-act="back" aria-label="Quay lại giỏ hàng"><svg class="i" aria-hidden="true"><use href="#i-back"/></svg></button>
    <h2 class="drawer__title" id="drawer-title">
      <span data-title="cart">Giỏ hàng của bạn</span>
      <span data-title="checkout">Thông tin giao hàng</span>
    </h2>
    <button type="button" class="icon-btn" data-act="close" aria-label="Đóng"><svg class="i" aria-hidden="true"><use href="#i-x"/></svg></button>
  </header>

  <p class="drawer__alert" data-drawer-alert role="alert" hidden></p>

  <!-- Chế độ 1: giỏ hàng. Nội dung do includes/views/cart.php dựng, JS thay mới sau mỗi thao tác -->
  <div class="drawer__panel slip" data-panel="cart" id="cart-body"><?= render('cart', ['summary' => $summary]) ?></div>

  <!-- Chế độ 2: thanh toán. Form này KHÔNG bị dựng lại khi sửa giỏ, nên khách gõ dở cũng không mất chữ -->
  <form class="drawer__panel checkout" data-panel="checkout" id="checkout-form" novalidate
        data-bank-name="<?= e($bank['bank_name'] ?? '') ?>" data-bank-account="<?= e($bank['account'] ?? '') ?>" data-bank-holder="<?= e($bank['holder'] ?? '') ?>"
        data-momo-phone="<?= e($momo['phone'] ?? '') ?>" data-momo-holder="<?= e($momo['holder'] ?? '') ?>">
    <div class="checkout__scroll">
      <div class="field">
        <label for="f-name">Họ và tên</label>
        <input id="f-name" name="name" autocomplete="name" maxlength="80" required>
        <p class="field-error" data-error-for="name" role="alert"></p>
      </div>
      <div class="field">
        <label for="f-phone">Số điện thoại</label>
        <input id="f-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="0912 345 678" maxlength="16" required>
        <p class="field-error" data-error-for="phone" role="alert"></p>
      </div>
      <div class="field">
        <label for="f-address">Địa chỉ giao hàng</label>
        <textarea id="f-address" name="address" rows="2" autocomplete="street-address" placeholder="Số nhà, đường, phường/xã, quận/huyện" maxlength="255" required></textarea>
        <p class="field-error" data-error-for="address" role="alert"></p>
      </div>
      <div class="field">
        <label for="f-note">Ghi chú cho quán <span class="optional">(không bắt buộc)</span></label>
        <textarea id="f-note" name="note" rows="2" placeholder="Ví dụ: ít hành, giao sau 7 giờ tối" maxlength="255"></textarea>
        <p class="field-error" data-error-for="note" role="alert"></p>
      </div>

      <fieldset class="pay">
        <legend>Cách thanh toán</legend>
        <?php foreach (PAYMENT_METHODS as $key => $label): ?>
        <label class="pay__opt">
          <input type="radio" name="method" value="<?= e($key) ?>" <?= $key === 'COD' ? 'checked' : '' ?>>
          <span class="pay__box">
            <svg class="i" aria-hidden="true"><use href="#<?= e($payIcons[$key]) ?>"/></svg>
            <span><b><?= e($label) ?></b><small><?= e($payHints[$key]) ?></small></span>
          </span>
        </label>
        <?php endforeach; ?>
        <p class="field-error" data-error-for="method" role="alert"></p>
      </fieldset>

      <!-- Chỉ hiện khi chọn Chuyển khoản / Momo. Dùng MỘT ô payment_info duy nhất (bản cũ có 2 ô trùng tên nên ô ngân hàng bị mất) -->
      <div class="pay-extra" data-pay-extra hidden>
        <p class="pay-extra__info" data-pay-info></p>
        <div class="field">
          <label for="f-pay" data-pay-label>Mã giao dịch</label>
          <input id="f-pay" name="payment_info" maxlength="40" autocomplete="off">
          <p class="field-error" data-error-for="payment_info" role="alert"></p>
        </div>
      </div>

      <label class="check">
        <input type="checkbox" name="remember" value="1">
        <span>Nhớ thông tin này cho lần đặt sau (lưu trên trình duyệt của bạn)</span>
      </label>
      <p class="form-error" data-form-error role="alert"></p>
    </div>

    <div class="checkout__foot">
      <button type="submit" class="btn btn--primary btn--block btn--split" data-submit>
        <span>Đặt hàng</span><span data-checkout-total><?= e(money($summary['total'])) ?></span>
      </button>
    </div>
  </form>
</aside>

<div class="modal" id="success" role="dialog" aria-modal="true" aria-labelledby="success-title" tabindex="-1">
  <div class="modal__card">
    <div class="stamp" aria-hidden="true"><span>Đã nhận đơn</span></div>
    <h2 class="modal__title" id="success-title">Cảm ơn bạn! Quán đã ghi đơn</h2>
    <p class="modal__label">Mã đơn hàng</p>
    <p class="modal__code">
      <output data-order-code>0000000000</output>
      <button type="button" class="icon-btn icon-btn--small" data-act="copy-code" aria-label="Sao chép mã đơn"><svg class="i" aria-hidden="true"><use href="#i-copy"/></svg></button>
    </p>
    <p class="modal__hint">Lưu mã này cùng số điện thoại để xem tiến độ đơn bất cứ lúc nào.</p>
    <div class="modal__actions">
      <a class="btn btn--primary" href="order.php" data-track-link>Theo dõi đơn hàng</a>
      <button type="button" class="btn btn--ghost" data-act="close">Đặt thêm món</button>
    </div>
  </div>
</div>

<button type="button" class="fab" data-act="open-cart" <?= $summary['count'] === 0 ? 'hidden' : '' ?>>
  <span class="fab__main"><svg class="i" aria-hidden="true"><use href="#i-cart"/></svg> <span data-fab-count><?= $summary['count'] ?> món</span></span>
  <span class="fab__total" data-fab-total><?= e(money($summary['total'])) ?></span>
</button>

<div class="toasts" id="toasts" role="status" aria-live="polite"></div>
