<?php
declare(strict_types=1);

/**
 * Mã giảm giá.  Quy tắc nằm hết ở đây để giỏ hàng, trang menu và thanh toán dùng chung một logic.
 */

function voucher_find(string $code): ?array
{
    return db_one(
        'SELECT code, type, value, min_order, max_discount, expires_at
           FROM vouchers
          WHERE code = ? AND is_active = 1 AND (expires_at IS NULL OR expires_at > NOW())',
        [strtoupper(trim($code))]
    );
}

/** Danh sách mã đang chạy – hiển thị ở dải "Mã ưu đãi" trên trang menu. */
function voucher_active_list(): array
{
    return db_all(
        'SELECT code, type, value, min_order, max_discount
           FROM vouchers
          WHERE is_active = 1 AND (expires_at IS NULL OR expires_at > NOW())
          ORDER BY min_order, code'
    );
}

/** Mô tả ngắn gọn bằng tiếng Việt, sinh từ dữ liệu (không lưu trùng trong DB). */
function voucher_describe(array $v): string
{
    $base = match ($v['type']) {
        'percent'  => 'Giảm ' . (int) $v['value'] . '%'
                      . ($v['max_discount'] ? ', tối đa ' . money((int) $v['max_discount']) : ''),
        'fixed'    => 'Giảm ' . money((int) $v['value']),
        'shipping' => 'Miễn phí giao hàng',
        default    => '',
    };
    return $v['min_order'] > 0 ? $base . ' cho đơn từ ' . money((int) $v['min_order']) : $base;
}

/**
 * Áp mã vào một giá trị đơn hàng.
 * @return array{code:?string, applied:bool, discount:int, free_ship:bool, label:string, message:?string}
 */
function voucher_evaluate(?string $code, int $subtotal): array
{
    $none = ['code' => null, 'applied' => false, 'discount' => 0, 'free_ship' => false, 'label' => '', 'message' => null];
    if ($code === null || $code === '') {
        return $none;
    }

    $v = voucher_find($code);
    if (!$v) {
        // Mã đã hết hạn / bị tắt sau khi khách lưu: gỡ khỏi phiên và báo nhẹ.
        unset($_SESSION['voucher']);
        return $none;
    }

    $result = [
        'code' => $v['code'], 'applied' => false, 'discount' => 0, 'free_ship' => false,
        'label' => voucher_describe($v), 'message' => null,
    ];

    if ($subtotal < (int) $v['min_order']) {
        // Giữ mã lại để khi khách thêm món là tự áp dụng.
        $result['message'] = 'Thêm ' . money((int) $v['min_order'] - $subtotal) . ' để dùng mã này.';
        return $result;
    }

    $result['applied'] = true;
    switch ($v['type']) {
        case 'percent':
            $discount = intdiv($subtotal * (int) $v['value'], 100);
            if ($v['max_discount']) {
                $discount = min($discount, (int) $v['max_discount']);
            }
            $result['discount'] = $discount;
            break;
        case 'fixed':
            $result['discount'] = min((int) $v['value'], $subtotal);
            break;
        case 'shipping':
            $result['free_ship'] = true;
            break;
    }
    return $result;
}
