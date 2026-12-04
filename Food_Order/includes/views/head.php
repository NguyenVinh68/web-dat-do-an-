<?php
/**
 * Phần <head> + mở <body> dùng chung.
 * Biến nhận vào: $title, $description?, $bodyClass?, $styles? (mảng đường dẫn CSS thêm)
 */
$description = $description ?? (string) config('app.tagline');
$bodyClass   = $bodyClass ?? '';
$styles      = $styles ?? [];
?>
<!doctype html>
<html lang="vi" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($description) ?>">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="theme-color" content="#08413C">
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<link rel="preload" href="assets/fonts/bricolage-grotesque.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="assets/fonts/be-vietnam-pro-400.woff2" as="font" type="font/woff2" crossorigin>
<!-- theme.js chạy NGAY trong <head> để đặt sáng/tối trước khi vẽ trang (tránh nháy màu) -->
<script src="<?= e(asset('assets/js/theme.js')) ?>"></script>
<link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
<?php foreach ($styles as $css): ?>
<link rel="stylesheet" href="<?= e(asset($css)) ?>">
<?php endforeach; ?>
</head>
<body class="<?= e($bodyClass) ?>">
<?php require __DIR__ . '/icons.php'; ?>
