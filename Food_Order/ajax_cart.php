<?php
declare(strict_types=1);

/**
 * API giỏ hàng + thanh toán (trả về JSON).
 *
 * Bản cũ: file này in ra HTML và nhận hành động bằng GET (?action=plus&id=3).
 * Bản mới: chỉ nhận POST + CSRF token, vì GET không nên dùng để thay đổi dữ liệu
 * (một thẻ <img src="ajax_cart.php?action=cancel"> trên trang lạ cũng đủ xóa giỏ của khách).
 *
 * Mỗi phản hồi gồm:  ok, message?, count, qty{id:số lượng}, total, html (phần giỏ hàng đã dựng sẵn).
 */

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/cart.php';
require __DIR__ . '/includes/orders.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    json_out(['ok' => false, 'message' => 'Chỉ chấp nhận phương thức POST.'], 405);
}

if (!csrf_valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? null))) {
    json_out(['ok' => false, 'message' => 'Phiên làm việc đã hết hạn. Hãy tải lại trang rồi thử lại.'], 403);
}

/** Trạng thái giỏ hàng hiện tại + HTML phần giỏ (dùng chung cho mọi hành động). */
function cart_payload(array $extra = []): array
{
    $summary = cart_summary();
    return $extra + [
        'ok'    => true,
        'count' => $summary['count'],
        'qty'   => (object) $summary['qty'],   // ép về object để JSON luôn là {"1":2} chứ không thành []
        'total' => $summary['total'],
        'html'  => render('cart', ['summary' => $summary]),
    ];
}

$action = str_param($_POST['action'] ?? '');
$id     = (int) ($_POST['id'] ?? 0);
$maxQty = (int) config('shop.max_qty_per_item', 20);

switch ($action) {
    case 'add':
    case 'plus':
        $food = food_find($id);
        if (!$food) {
            json_out(['ok' => false, 'message' => 'Món này hiện không còn bán.'] + cart_payload(), 404);
        }
        if (($_SESSION['cart'][$id] ?? 0) >= $maxQty) {
            json_out(cart_payload(['ok' => false, 'message' => "Mỗi món chỉ đặt tối đa {$maxQty} phần."]), 422);
        }
        cart_change($id, 1);
        json_out(cart_payload(['message' => 'Đã thêm ' . $food['name'] . ' vào giỏ.']));

    case 'minus':
        cart_change($id, -1);
        json_out(cart_payload());

    case 'remove':
        cart_remove($id);
        json_out(cart_payload());

    case 'clear':
        cart_clear();
        json_out(cart_payload(['message' => 'Đã xóa giỏ hàng.']));

    case 'reorder':
        // "Đặt lại đơn cũ": đọc lại các món của đơn đã có rồi bỏ vào giỏ.
        // Vẫn phải nhập đúng cả mã đơn lẫn số điện thoại (như trang tra cứu) – không ai xem/đặt lại đơn của người khác được.
        $old = order_find(preg_replace('/\D/', '', str_param($_POST['code'] ?? '')) ?? '', str_param($_POST['phone'] ?? ''));
        if (!$old) {
            json_out(['ok' => false, 'message' => 'Không tìm thấy đơn hàng để đặt lại.'], 404);
        }

        $added = 0;
        $skipped = [];
        $priceChanged = false;
        foreach ($old['items'] as $it) {
            $fid  = (int) ($it['food_id'] ?? 0);         // NULL (=0) nếu món đã bị xóa khỏi thực đơn
            $food = $fid > 0 ? food_find($fid) : null;   // food_find chỉ trả về món ĐANG BÁN
            if (!$food) {
                $skipped[] = $it['food_name'];
                continue;
            }
            cart_change($fid, (int) $it['quantity']);    // cộng dồn vào giỏ hiện có, tự chặn ở mức tối đa mỗi món
            $priceChanged = $priceChanged || (int) $food['price'] !== (int) $it['price'];
            $added++;
        }

        if ($added === 0) {
            json_out(['ok' => false, 'message' => 'Rất tiếc, các món trong đơn này hiện không còn bán.'], 409);
        }
        $note = [];
        if ($skipped) {
            $note[] = 'Không thêm được: ' . implode(', ', $skipped) . ' (hiện không còn bán).';
        }
        if ($priceChanged) {
            $note[] = 'Giá được tính theo thực đơn hiện tại, có thể khác đơn cũ.';
        }
        json_out(cart_payload(['message' => 'Đã thêm ' . $added . ' món từ đơn ' . $old['order_code'] . ' vào giỏ.', 'note' => implode(' ', $note)]));

    case 'voucher_apply':
        $code = strtoupper(clean_text($_POST['code'] ?? ''));
        if ($code === '') {
            json_out(['ok' => false, 'message' => 'Nhập mã giảm giá trước khi áp dụng.'], 422);
        }
        $voucher = voucher_find($code);
        if (!$voucher) {
            json_out(['ok' => false, 'message' => 'Mã không đúng hoặc đã hết hạn.'], 422);
        }
        $_SESSION['voucher'] = $voucher['code'];
        $summary = cart_summary();
        $applied = $summary['voucher']['applied'];
        json_out(cart_payload([
            'message' => $applied
                ? 'Đã áp dụng mã ' . $voucher['code'] . '.'
                : 'Đã lưu mã ' . $voucher['code'] . '. ' . ($summary['voucher']['message'] ?? 'Mã sẽ tự áp dụng khi đủ điều kiện.'),
        ]));

    case 'voucher_remove':
        unset($_SESSION['voucher']);
        json_out(cart_payload());

    case 'checkout':
        $summary = cart_summary();
        if (!$summary['lines']) {
            json_out(['ok' => false, 'message' => 'Giỏ hàng đang trống.'] + cart_payload(), 409);
        }

        [$customer, $errors] = order_validate($_POST);
        if ($errors) {
            json_out(['ok' => false, 'message' => 'Vui lòng kiểm tra lại các ô được đánh dấu.', 'errors' => $errors], 422);
        }

        $code = order_create($customer, $summary);
        cart_clear();

        json_out(cart_payload([
            'order_code' => $code,
            'order_total' => $summary['total'],
            'track_url'  => 'order.php?' . http_build_query(['code' => $code, 'phone' => $customer['phone']]),
        ]));

    default:
        json_out(['ok' => false, 'message' => 'Hành động không hợp lệ.'], 400);
}
