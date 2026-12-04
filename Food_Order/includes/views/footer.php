<?php
/**
 * Chân trang, đóng <div id="page">, chèn lớp phủ (nếu có) và các file JS.
 * Biến nhận vào: $overlay? (tên view trong includes/views/), $overlayVars?, $scripts? (mảng đường dẫn JS)
 */
$scripts = $scripts ?? [];
?>
<footer class="site-footer">
  <div class="wrap site-footer__inner">
    <div>
      <p class="site-footer__brand"><?= e(config('app.name')) ?></p>
      <p class="site-footer__tag"><?= e(config('app.tagline')) ?></p>
    </div>
    <ul class="site-footer__links">
      <li><a href="menu.php">Thực đơn</a></li>
      <li><a href="order.php">Tra cứu đơn hàng</a></li>
      <li><a href="admin.php">Dành cho cửa hàng</a></li>
    </ul>
  </div>
</footer>
</div><!-- /#page -->

<?= isset($overlay) ? render($overlay, $overlayVars ?? []) : '' ?>

<?php foreach ($scripts as $js): ?>
<script src="<?= e(asset($js)) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
