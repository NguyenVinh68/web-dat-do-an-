<?php
declare(strict_types=1);

/**
 * Đăng nhập / đăng xuất quản trị.
 *
 * Đã có:  mật khẩu băm bằng password_hash (không lưu mật khẩu thô) · CSRF token cho mọi POST ·
 *         đổi session id sau khi đăng nhập · làm chậm + khóa tạm khi nhập sai nhiều lần · prepared statements.
 * Chưa có (xem README, mục "Từ chạy được đến chuẩn production"): giới hạn theo IP, 2FA, nhật ký thao tác, nhiều tài khoản.
 */

/** Xử lý form đăng nhập. Thành công thì chuyển trang (không trả về); thất bại trả về câu báo lỗi. */
function admin_login(array $post): string
{
    $now = time();
    if (($_SESSION['admin_lock'] ?? 0) > $now) {
        return 'Bạn đã nhập sai nhiều lần. Thử lại sau ' . ($_SESSION['admin_lock'] - $now) . ' giây.';
    }

    if (password_verify(str_param($post['password'] ?? ''), (string) config('admin.password_hash'))) {
        session_regenerate_id(true);            // chống "session fixation"
        unset($_SESSION['csrf'], $_SESSION['admin_fail'], $_SESSION['admin_lock']);
        $_SESSION['admin'] = true;
        redirect(admin_href());
    }

    usleep(500_000);                            // làm chậm kẻ dò mật khẩu
    $_SESSION['admin_fail'] = ($_SESSION['admin_fail'] ?? 0) + 1;
    if ($_SESSION['admin_fail'] >= 5) {
        $_SESSION['admin_lock'] = $now + 60;
        $_SESSION['admin_fail'] = 0;
    }
    return 'Mật khẩu chưa đúng.';
}

function admin_logout(): never
{
    unset($_SESSION['admin']);
    session_regenerate_id(true);
    redirect(admin_href());
}

/** Màn hình đăng nhập. */
function admin_login_view(?string $error): void
{
    echo render('head', ['title' => 'Quản trị – ' . config('app.name'), 'bodyClass' => 'is-admin', 'styles' => ['assets/css/admin.css']]);
    ?>
    <main class="login">
      <form class="card login__card" method="post" action="admin.php">
        <svg class="i login__icon" aria-hidden="true"><use href="#i-lock"/></svg>
        <h1 class="login__title">Quản trị EatCrew</h1>
        <p class="login__lead">Khu vực dành cho nhân viên cửa hàng.</p>
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="login">
        <div class="field">
          <label for="pw">Mật khẩu</label>
          <input id="pw" name="password" type="password" autocomplete="current-password" required autofocus>
          <?php if ($error): ?><p class="field-error" role="alert"><?= e($error) ?></p><?php endif; ?>
        </div>
        <button class="btn btn--block" type="submit">Đăng nhập</button>
        <a class="login__back" href="menu.php">Về trang cửa hàng</a>
      </form>
    </main>
    </body></html>
    <?php
}
