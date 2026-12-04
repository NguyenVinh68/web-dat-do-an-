<?php
/**
 * Thanh đầu trang.
 * $mode = 'store' (có ô tìm món + nút giỏ hàng) hoặc 'plain' (chỉ logo + liên kết).
 * Mở <div id="page">; footer.php sẽ đóng lại. Khi ngăn kéo/hộp thoại mở, JS đặt "inert" lên #page
 * để bàn phím và trình đọc màn hình chỉ thao tác được trong lớp phủ.
 */
$mode  = $mode ?? 'plain';
$count = (int) ($cartCount ?? 0);
?>
<a class="skip" href="#main">Bỏ qua, tới nội dung chính</a>
<div id="page">
<header class="site-header">
  <div class="wrap site-header__inner">
    <a class="brand" href="menu.php" aria-label="<?= e(config('app.name')) ?> – trang chủ">
      <svg class="brand__mark i" aria-hidden="true"><use href="#i-bowl"/></svg>
      <span class="brand__name"><?= e(config('app.name')) ?></span>
    </a>

    <?php if ($mode === 'store'): ?>
    <div class="search">
      <svg class="i" aria-hidden="true"><use href="#i-search"/></svg>
      <input id="search" type="search" placeholder="Tìm món: phở, trà sữa, pizza" autocomplete="off" aria-label="Tìm món ăn">
      <kbd class="search__key" aria-hidden="true">/</kbd>
    </div>
    <?php endif; ?>

    <nav class="site-header__actions" aria-label="Tiện ích">
      <button type="button" class="icon-btn icon-btn--on-dark" data-theme-toggle aria-label="Đổi giao diện sáng/tối">
        <svg class="i theme-icon theme-icon--sun" aria-hidden="true"><use href="#i-sun"/></svg>
        <svg class="i theme-icon theme-icon--moon" aria-hidden="true"><use href="#i-moon"/></svg>
      </button>
      <a class="hbtn" href="order.php">
        <svg class="i" aria-hidden="true"><use href="#i-receipt"/></svg>
        <span class="hbtn__text">Tra cứu đơn</span>
      </a>
      <?php if ($mode === 'store'): ?>
      <button type="button" class="hbtn hbtn--cart" data-act="open-cart" aria-haspopup="dialog">
        <svg class="i" aria-hidden="true"><use href="#i-cart"/></svg>
        <span class="hbtn__text">Giỏ hàng</span>
        <span class="badge" data-cart-count <?= $count === 0 ? 'hidden' : '' ?>><?= $count ?></span>
      </button>
      <?php else: ?>
      <a class="hbtn hbtn--cart" href="menu.php">
        <svg class="i" aria-hidden="true"><use href="#i-bowl"/></svg>
        <span class="hbtn__text">Xem thực đơn</span>
      </a>
      <?php endif; ?>
    </nav>
  </div>
</header>
