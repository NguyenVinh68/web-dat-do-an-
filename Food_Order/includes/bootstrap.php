<?php
declare(strict_types=1);

/**
 * Điểm khởi động chung – mọi trang chỉ cần:  require __DIR__ . '/includes/bootstrap.php';
 * Việc làm: nạp helpers + DB, cấu hình lỗi/múi giờ/session, gửi header bảo mật, bắt lỗi toàn cục.
 */

define('APP_ROOT', dirname(__DIR__));

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';

// Để mysqli ném exception khi có lỗi SQL (thay vì im lặng trả về false như bản cũ).
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

date_default_timezone_set((string) config('app.timezone', 'Asia/Ho_Chi_Minh'));

error_reporting(E_ALL);
ini_set('display_errors', config('app.debug') ? '1' : '0');
ini_set('log_errors', '1');

// ---- Header bảo mật ---------------------------------------------------------
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
// CSP: chỉ cho phép tài nguyên cùng domain (không script/CSS/font ngoài). Giảm hậu quả nếu lỡ có lỗ hổng XSS.
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; "
     . "script-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");

// ---- Session ----------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    session_name('eatcrew_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,      // JavaScript không đọc được cookie phiên
        'samesite' => 'Lax',     // giảm nguy cơ CSRF
    ]);
    session_start();
}

// ---- Xử lý lỗi không bắt được ---------------------------------------------------
set_exception_handler(static function (Throwable $e): void {
    error_log('[EatCrew] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());

    // Các lỗi hay gặp khi mới cài đặt: nói rõ cách xử lý thay vì màn hình trắng.
    $hint = null;
    $status = 500;
    if ($e instanceof mysqli_sql_exception) {
        $hint = match ($e->getCode()) {
            1045, 1044 => 'Sai tài khoản/mật khẩu MySQL. Kiểm tra mục "db" trong config.php.',
            1049, 1146 => 'Chưa có cơ sở dữ liệu hoặc bảng. Hãy import file database/database.sql bằng phpMyAdmin.',
            2002, 2006 => 'Không kết nối được MySQL. Hãy bật MySQL trong XAMPP rồi tải lại trang.',
            default    => null,
        };
        $status = $hint ? 503 : 500;
    }
    $message = $hint ?? 'Có lỗi xảy ra phía máy chủ. Bạn thử lại sau ít phút nhé.';

    if (wants_json()) {
        json_out(['ok' => false, 'message' => $message], $status);
    }

    http_response_code($status);
    echo render('error', [
        'message' => $message,
        'detail'  => config('app.debug') ? $e->getMessage() : null,
    ]);
    exit;
});
