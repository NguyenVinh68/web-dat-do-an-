<?php
declare(strict_types=1);

/**
 * Khung giao diện chung của khu quản trị: đầu trang, thanh tab, thông báo, hộp xác nhận, chân trang.
 * Mỗi tab (orders, foods, ...) chỉ in phần nội dung của mình ở giữa.
 */

/** Các tab của khu quản trị: khóa => [tên hiển thị, icon]. Khóa cũng là tên file trong includes/admin/. */
const ADMIN_TABS = [
    'orders'     => ['Đơn hàng',    'i-receipt'],
    'foods'      => ['Món ăn',      'i-bowl'],
    'categories' => ['Danh mục',    'i-tag'],
    'vouchers'   => ['Mã giảm giá', 'i-ticket'],
    'stats'      => ['Thống kê',    'i-chart'],
];

/** Tạo địa chỉ trong khu quản trị. Bỏ qua tham số rỗng để URL gọn: admin_href('foods', ['cat' => 3]) */
function admin_href(string $tab = 'orders', array $args = []): string
{
    $args = array_filter($args, static fn ($v) => !($v === null || $v === '' || $v === false));
    if ($tab !== 'orders') {
        $args = ['tab' => $tab] + $args;
    }
    return 'admin.php' . ($args ? '?' . http_build_query($args) : '');
}

/** Số đơn đang chờ xác nhận – hiện cạnh tab "Đơn hàng" để nhân viên biết có việc cần làm. */
function admin_pending_count(): int
{
    return (int) db_value("SELECT COUNT(*) FROM orders WHERE status = 'pending'", [], 0);
}

/** In đầu trang + thanh tab + thông báo. Gọi ở đầu mỗi tab. */
function admin_page_start(string $tab, string $title): void
{
    $pending = admin_pending_count();
    $flash   = flash();
    $isDefaultPassword = password_verify('admin123', (string) config('admin.password_hash'));

    echo render('head', [
        'title'     => $title . ' – Quản trị ' . config('app.name'),
        'bodyClass' => 'is-admin',
        'styles'    => ['assets/css/admin.css'],
    ]);
    ?>
<header class="site-header">
  <div class="wrap admin-bar">
    <a class="brand" href="<?= e(admin_href()) ?>">
      <svg class="brand__mark i" aria-hidden="true"><use href="#i-bowl"/></svg>
      <span class="brand__name">EatCrew</span>
      <span class="admin-bar__tag">Quản trị</span>
    </a>
    <div class="admin-bar__nav">
      <button type="button" class="icon-btn icon-btn--on-dark" data-theme-toggle aria-label="Đổi giao diện sáng/tối">
        <svg class="i theme-icon theme-icon--sun" aria-hidden="true"><use href="#i-sun"/></svg>
        <svg class="i theme-icon theme-icon--moon" aria-hidden="true"><use href="#i-moon"/></svg>
      </button>
      <a class="hbtn" href="menu.php"><svg class="i" aria-hidden="true"><use href="#i-home"/></svg><span class="hbtn__text">Xem cửa hàng</span></a>
      <form method="post" action="<?= e(admin_href()) ?>">
        <?= csrf_field() ?><input type="hidden" name="do" value="logout">
        <button class="hbtn" type="submit"><svg class="i" aria-hidden="true"><use href="#i-logout"/></svg><span class="hbtn__text">Đăng xuất</span></button>
      </form>
    </div>
  </div>
  <nav class="atabs" aria-label="Các mục quản trị">
    <div class="wrap atabs__row">
      <?php foreach (ADMIN_TABS as $key => [$label, $icon]): ?>
        <a class="atab" href="<?= e(admin_href($key)) ?>" <?= $key === $tab ? 'aria-current="page"' : '' ?>>
          <svg class="i" aria-hidden="true"><use href="#<?= e($icon) ?>"/></svg>
          <span><?= e($label) ?></span>
          <?php if ($key === 'orders' && $pending > 0): ?><span class="atab__n" title="<?= $pending ?> đơn chờ xác nhận"><?= $pending ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>
  </nav>
</header>

<main class="wrap admin" id="main">
  <?php if ($isDefaultPassword): ?>
    <p class="notice notice--warn" role="alert">Bạn đang dùng mật khẩu mặc định (<b>admin123</b>). Hãy đổi trong config.php trước khi đưa website lên mạng – xem hướng dẫn trong README.</p>
  <?php endif; ?>
  <?php if ($flash): ?>
    <p class="notice <?= $flash[1] === 'error' ? '' : 'notice--ok' ?>" role="<?= $flash[1] === 'error' ? 'alert' : 'status' ?>"><?= e($flash[0]) ?></p>
  <?php endif; ?>
<?php
}

/** Đóng <main>, in hộp thoại xác nhận dùng chung + file JavaScript của khu quản trị. */
function admin_page_end(array $scripts = []): void
{
    ?>
</main>

<!-- Hộp xác nhận dùng chung: form nào có data-confirm="..." sẽ hỏi lại trước khi gửi (xem assets/js/admin.js) -->
<dialog class="confirm" id="confirm" aria-labelledby="confirm-title">
  <form method="dialog">
    <h2 class="confirm__title" id="confirm-title">Bạn chắc chắn chứ?</h2>
    <p class="confirm__text" data-confirm-text></p>
    <div class="confirm__actions">
      <button class="btn btn--ghost btn--small" value="cancel">Hủy</button>
      <button class="btn btn--small btn--danger" value="ok" data-confirm-ok>Đồng ý</button>
    </div>
  </form>
</dialog>

<script src="<?= e(asset('assets/js/admin.js')) ?>" defer></script>
<?php foreach ($scripts as $js): ?>
<script src="<?= e(asset($js)) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
<?php
}

/** Phân trang dùng chung. $hrefFor(int $page): string tạo liên kết cho từng trang. */
function admin_pager(int $page, int $pages, callable $hrefFor): void
{
    if ($pages <= 1) {
        return;
    }
    ?>
  <nav class="pager" aria-label="Phân trang">
    <?php if ($page > 1): ?><a class="btn btn--ghost btn--small" href="<?= e($hrefFor($page - 1)) ?>">Trang trước</a><?php endif; ?>
    <span class="pager__info">Trang <?= $page ?> / <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn btn--ghost btn--small" href="<?= e($hrefFor($page + 1)) ?>">Trang sau</a><?php endif; ?>
  </nav>
<?php
}
