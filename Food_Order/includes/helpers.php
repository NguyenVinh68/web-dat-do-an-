<?php
declare(strict_types=1);

/**
 * Các hàm tiện ích dùng chung cho mọi trang.
 * Quy ước: hàm thuần (không đụng DB) nằm ở đây; hàm nghiệp vụ nằm ở cart.php / orders.php / voucher.php.
 */

/** Đọc cấu hình theo "đường dẫn chấm": config('shop.shipping_fee'). */
function config(string $key = '', mixed $default = null): mixed
{
    static $cfg = null;
    $cfg ??= require APP_ROOT . '/config.php';

    $value = $cfg;
    foreach ($key === '' ? [] : explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

/** Escape dữ liệu trước khi in ra HTML – chống XSS. Dùng cho MỌI dữ liệu động. */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** 60000 -> "60.000₫" */
function money(int $amount): string
{
    return number_format($amount, 0, ',', '.') . '₫';
}

/** Thêm ?v=<thời gian sửa file> để trình duyệt tự tải lại CSS/JS khi bạn sửa file. */
function asset(string $path): string
{
    $file = APP_ROOT . '/' . $path;
    return $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/** Dựng lại thành chuỗi HTML từ một file trong includes/views/. */
function render(string $view, array $vars = []): string
{
    extract($vars, EXTR_SKIP);
    ob_start();
    require APP_ROOT . '/includes/views/' . $view . '.php';
    return (string) ob_get_clean();
}

// ----------------------------------------------------------------------------
//  CSRF: mỗi phiên có 1 token ngẫu nhiên; mọi request thay đổi dữ liệu phải gửi lại đúng token.
// ----------------------------------------------------------------------------
function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(?string $token): bool
{
    return is_string($token) && $token !== '' && hash_equals(csrf_token(), $token);
}

// ----------------------------------------------------------------------------
//  HTTP
// ----------------------------------------------------------------------------
function wants_json(): bool
{
    return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
        || basename($_SERVER['SCRIPT_NAME'] ?? '') === 'ajax_cart.php';
}

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/**
 * Thông báo dùng 1 lần (flash) qua session, hiển thị ở lần tải trang kế tiếp (mẫu "Post/Redirect/Get").
 *   flash('Đã lưu.')            -> ghi thông báo thành công
 *   flash('Lỗi...', 'error')    -> ghi thông báo lỗi
 *   flash()                     -> đọc và xóa; trả về null hoặc [nội dung, loại]
 *
 * @return array{0:string,1:string}|null
 */
function flash(?string $message = null, string $kind = 'ok'): ?array
{
    if ($message !== null) {
        $_SESSION['flash'] = [$message, $kind];
        return null;
    }
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

// ----------------------------------------------------------------------------
//  Dữ liệu
// ----------------------------------------------------------------------------

/**
 * Chuẩn hóa số điện thoại di động Việt Nam về dạng 0xxxxxxxxx.
 * Chấp nhận "0912 345 678", "0912.345.678", "+84912345678"... Trả về null nếu không hợp lệ.
 */
function normalize_phone(string $raw): ?string
{
    $digits = preg_replace('/[\s.\-()]/u', '', $raw) ?? '';
    if (str_starts_with($digits, '+84')) {
        $digits = '0' . substr($digits, 3);
    } elseif (str_starts_with($digits, '84') && strlen($digits) === 11) {
        $digits = '0' . substr($digits, 2);
    }
    return preg_match('/^0[35789]\d{8}$/', $digits) === 1 ? $digits : null;
}

/**
 * Đọc số tiền / số nguyên người dùng gõ: "45.000", "45,000", "45000đ" -> 45000.
 * Trả về null nếu rỗng, hoặc có chữ cái/dấu trừ/số thập phân (để báo lỗi thay vì đoán bừa).
 */
function parse_amount(mixed $value): ?int
{
    $s = is_string($value) ? trim($value) : '';
    $s = preg_replace('/[\s.,]|đ|₫|vnd/iu', '', $s) ?? '';
    return preg_match('/^\d{1,12}$/', $s) === 1 ? (int) $s : null;
}

/**
 * Lấy giá trị chuỗi từ dữ liệu người dùng gửi lên. Nếu bị gửi dạng mảng (?q[]=1) hoặc thiếu thì trả về chuỗi rỗng,
 * thay vì để PHP báo "Array to string conversion". Dùng thay cho (string) $_GET['x'] / $_POST['x'].
 */
function str_param(mixed $value): string
{
    return is_string($value) ? $value : '';
}

/** Giữ lại các ô dạng chuỗi của $_POST (bỏ ô dạng mảng) để in lại trong form khi có lỗi. */
function strings_only(array $src): array
{
    return array_filter($src, 'is_string');
}

/** Cắt khoảng trắng đầu/cuối và gộp khoảng trắng thừa; luôn trả về chuỗi. */
function clean_text(mixed $value): string
{
    $value = is_string($value) ? $value : '';
    return trim((string) preg_replace('/\s+/u', ' ', $value));
}
