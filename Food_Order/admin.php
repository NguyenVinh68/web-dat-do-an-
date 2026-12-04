<?php
declare(strict_types=1);

/**
 * Khu quản trị – chỉ làm vai trò "bộ định tuyến" (router):
 *
 *   1. Xác thực: chưa đăng nhập thì chỉ thấy form đăng nhập.
 *   2. Chọn tab theo ?tab=... (chỉ nhận tên nằm trong danh sách ADMIN_TABS).
 *   3. Nếu là POST: kiểm tra CSRF rồi giao cho hàm admin_<tab>_post() của tab đó xử lý.
 *   4. In giao diện bằng hàm admin_<tab>_view() của tab đó.
 *
 * Mỗi tab là một file trong includes/admin/ (orders, foods, categories, vouchers, stats).
 * Muốn thêm tab mới: thêm 1 dòng vào ADMIN_TABS (layout.php) + viết 2 hàm trong file cùng tên.
 */

require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/orders.php';
require_once __DIR__ . '/includes/voucher.php';
require_once __DIR__ . '/includes/images.php';
require_once __DIR__ . '/includes/admin/layout.php';
require_once __DIR__ . '/includes/admin/auth.php';

$authed = !empty($_SESSION['admin']);
$tab    = is_string($_GET['tab'] ?? null) ? $_GET['tab'] : 'orders';   // ?tab[]=x gửi lên mảng thì bỏ qua
if (!isset(ADMIN_TABS[$tab])) {         // danh sách trắng: không bao giờ include file theo chuỗi người dùng gửi tùy ý
    $tab = 'orders';
}
if ($authed) {
    require_once __DIR__ . "/includes/admin/{$tab}.php";
}

$loginError = null;
$state      = null;     // dữ liệu tab muốn giữ lại khi hiển thị lại form (lỗi nhập liệu)

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // Khi file tải lên vượt post_max_size, PHP bỏ trống cả $_POST lẫn $_FILES – kể cả CSRF token.
    if (!$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('Dữ liệu gửi lên quá lớn (giới hạn post_max_size = ' . ini_get('post_max_size') . '). Hãy chọn ảnh nhỏ hơn.', 'error');
        redirect(admin_href($authed ? $tab : 'orders'));
    }
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        http_response_code(403);
        exit('Phiên làm việc không hợp lệ. Hãy quay lại và tải lại trang.');
    }

    $do = str_param($_POST['do'] ?? '');
    if (!$authed) {
        if ($do === 'login') {
            $loginError = admin_login($_POST);
        }
    } elseif ($do === 'logout') {
        admin_logout();
    } else {
        $state = ("admin_{$tab}_post")($do);    // $tab đã được kiểm tra ở trên
    }
}

if (!$authed) {
    admin_login_view($loginError);
    exit;
}

("admin_{$tab}_view")($state);
