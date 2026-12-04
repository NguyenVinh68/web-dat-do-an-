<?php
declare(strict_types=1);

require_once __DIR__ . '/voucher.php';

/**
 * Giỏ hàng.
 *
 * Thay đổi quan trọng so với bản cũ:
 *  - Session chỉ lưu  [id_món => số_lượng]. Tên, giá, ảnh luôn đọc lại từ DB mỗi lần tính,
 *    nên giá luôn đúng (bản cũ lưu nguyên dòng DB vào session → đổi giá vẫn dính giá cũ).
 *  - Mọi số tiền (tạm tính, giảm giá, phí giao, tổng) đều do SERVER tính. Trình duyệt chỉ hiển thị.
 */

/** Tìm 1 món đang bán. */
function food_find(int $id): ?array
{
    return db_one('SELECT id, name, price, image FROM foods WHERE id = ? AND is_available = 1', [$id]);
}

/** Cộng/trừ số lượng. Về 0 thì xóa khỏi giỏ; chặn trên theo config. */
function cart_change(int $foodId, int $delta): void
{
    $cart = $_SESSION['cart'] ?? [];
    $qty = ($cart[$foodId] ?? 0) + $delta;

    if ($qty <= 0) {
        unset($cart[$foodId]);
    } else {
        $cart[$foodId] = min($qty, (int) config('shop.max_qty_per_item', 20));
    }
    $_SESSION['cart'] = $cart;
}

function cart_remove(int $foodId): void
{
    unset($_SESSION['cart'][$foodId]);
}

function cart_clear(): void
{
    $_SESSION['cart'] = [];
    unset($_SESSION['voucher']);
}

/** Các dòng trong giỏ, kèm thông tin món lấy từ DB. Tự loại món đã bị ẩn/xóa. */
function cart_lines(): array
{
    $cart = $_SESSION['cart'] ?? [];
    if (!$cart) {
        return [];
    }

    $ids = array_map('intval', array_keys($cart));
    $rows = db_all(
        'SELECT id, name, price, image FROM foods WHERE is_available = 1 AND id IN (' . db_placeholders(count($ids)) . ')',
        $ids
    );
    $byId = array_column($rows, null, 'id');

    $lines = [];
    foreach ($cart as $id => $qty) {
        if (!isset($byId[$id])) {
            unset($_SESSION['cart'][$id]);   // món không còn bán -> dọn khỏi giỏ
            continue;
        }
        $f = $byId[$id];
        $lines[] = [
            'id'         => (int) $f['id'],
            'name'       => $f['name'],
            'image'      => $f['image'],
            'price'      => (int) $f['price'],
            'qty'        => (int) $qty,
            'line_total' => (int) $f['price'] * (int) $qty,
        ];
    }
    return $lines;
}

/**
 * Toàn bộ số liệu giỏ hàng: dùng cho cả hiển thị lẫn tạo đơn.
 * @return array{lines:array, qty:array, count:int, subtotal:int, voucher:array, discount:int, shipping:int, total:int, free_ship_gap:int}
 */
function cart_summary(): array
{
    $lines    = cart_lines();
    $subtotal = array_sum(array_column($lines, 'line_total'));
    $count    = array_sum(array_column($lines, 'qty'));
    $voucher  = voucher_evaluate($_SESSION['voucher'] ?? null, $subtotal);

    $freeFrom = (int) config('shop.free_ship_from');
    $needsShipping = $subtotal > 0 && !$voucher['free_ship'] && $subtotal < $freeFrom;
    $shipping = $needsShipping ? (int) config('shop.shipping_fee') : 0;

    return [
        'lines'         => $lines,
        'qty'           => array_column($lines, 'qty', 'id'),
        'count'         => $count,
        'subtotal'      => $subtotal,
        'voucher'       => $voucher,
        'discount'      => $voucher['discount'],
        'shipping'      => $shipping,
        'total'         => max(0, $subtotal - $voucher['discount'] + $shipping),
        'free_ship_gap' => $needsShipping ? $freeFrom - $subtotal : 0,
    ];
}
