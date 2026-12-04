<?php
/** Trang lỗi độc lập (không đụng tới DB để không bị lỗi lồng lỗi). $message, $detail? */
?>
<!doctype html>
<html lang="vi" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Có lỗi xảy ra</title>
<script src="<?= e(asset('assets/js/theme.js')) ?>"></script>
<link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
</head>
<body class="is-error">
<main class="error-page">
  <svg class="error-page__art" viewBox="0 0 120 96" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M14 48h92c0 24-18 38-46 38S14 72 14 48Z"/><path d="M40 86h40"/>
    <path d="M42 34c-4-6 4-8 0-14M60 32c-4-6 4-8 0-16M78 34c-4-6 4-8 0-14"/>
  </svg>
  <h1 class="error-page__title">Bếp đang gặp sự cố</h1>
  <p class="error-page__msg"><?= e($message) ?></p>
  <?php if (!empty($detail)): ?>
  <pre class="error-page__detail"><?= e($detail) ?></pre>
  <?php endif; ?>
  <p><a class="btn btn--primary" href="menu.php">Tải lại trang</a></p>
</main>
</body>
</html>
