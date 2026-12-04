<?php
declare(strict_types=1);

/**
 * Đơn hàng: kiểm tra dữ liệu khách nhập, tạo đơn, tra cứu đơn, nhãn trạng thái.
 */

/** Trạng thái đơn, theo thứ tự "đường đi" của một đơn bình thường. */
const ORDER_FLOW = ['pending', 'preparing', 'delivering', 'completed'];

const ORDER_STATUSES = [
    'pending'    => ['label' => 'Chờ xác nhận',  'hint' => 'Quán đã nhận đơn và sẽ xác nhận trong ít phút.'],
    'preparing'  => ['label' => 'Đang chuẩn bị', 'hint' => 'Bếp đang làm món cho bạn.'],
    'delivering' => ['label' => 'Đang giao',     'hint' => 'Shipper đang trên đường tới chỗ bạn.'],
    'completed'  => ['label' => 'Hoàn tất',      'hint' => 'Đơn đã giao xong. Chúc bạn ngon miệng!'],
    'cancelled'  => ['label' => 'Đã hủy',        'hint' => 'Đơn này đã bị hủy. Liên hệ quán nếu bạn cần hỗ trợ.'],
];

const PAYMENT_METHODS = [
    'COD'  => 'Tiền mặt khi nhận hàng',
    'Bank' => 'Chuyển khoản ngân hàng',
    'Momo' => 'Ví Momo',
];

/**
 * Kiểm tra dữ liệu form thanh toán. Luôn kiểm tra ở server dù JavaScript đã kiểm tra:
 * người dùng có thể tắt JS hoặc gọi thẳng API bằng công cụ khác.
 *
 * @return array{0:array, 1:array<string,string>}  [dữ liệu đã làm sạch, lỗi theo từng ô]
 */
function order_validate(array $in): array
{
    $errors = [];

    $name    = clean_text($in['name'] ?? '');
    $address = clean_text($in['address'] ?? '');
    $note    = clean_text($in['note'] ?? '');
    $method  = str_param($in['method'] ?? '');
    $phone   = normalize_phone(str_param($in['phone'] ?? ''));
    $info    = clean_text($in['payment_info'] ?? '');

    $len = static fn (string $s): int => mb_strlen($s, 'UTF-8');

    if ($len($name) < 2 || $len($name) > 80) {
        $errors['name'] = 'Nhập họ tên từ 2 đến 80 ký tự.';
    }
    if ($phone === null) {
        $errors['phone'] = 'Số điện thoại chưa đúng. Ví dụ: 0912 345 678.';
    }
    if ($len($address) < 8 || $len($address) > 255) {
        $errors['address'] = 'Nhập địa chỉ đầy đủ: số nhà, đường, quận/huyện.';
    }
    if ($len($note) > 255) {
        $errors['note'] = 'Ghi chú tối đa 255 ký tự.';
    }
    if (!isset(PAYMENT_METHODS[$method])) {
        $errors['method'] = 'Chọn một cách thanh toán.';
    }

    if ($method === 'Bank') {
        $info = str_replace(' ', '', $info);
        if (preg_match('/^[A-Za-z0-9]{6,30}$/', $info) !== 1) {
            $errors['payment_info'] = 'Nhập mã giao dịch gồm 6–30 chữ hoặc số.';
        }
    } elseif ($method === 'Momo') {
        $momo = normalize_phone($info);
        if ($momo === null) {
            $errors['payment_info'] = 'Nhập số điện thoại Momo hợp lệ.';
        } else {
            $info = $momo;
        }
    } else {
        $info = '';   // COD không cần thông tin thanh toán
    }

    return [[
        'name' => $name, 'phone' => (string) $phone, 'address' => $address,
        'note' => $note, 'method' => $method, 'payment_info' => $info,
    ], $errors];
}

/** Mã đơn kế tiếp trong ngày: YYYYMMDD + số thứ tự 4 chữ số (0001, 0002...). */
function order_next_code(): string
{
    $prefix = date('Ymd');
    $max = (int) db_value(
        'SELECT COALESCE(MAX(CAST(SUBSTRING(order_code, 9) AS UNSIGNED)), 0) FROM orders WHERE order_code LIKE ?',
        [$prefix . '%'],
        0
    );
    return $prefix . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
}

/**
 * Tạo đơn + các dòng món trong MỘT transaction: hoặc lưu đủ tất cả, hoặc không lưu gì
 * (bản cũ chạy các INSERT rời nhau nên lỗi giữa chừng sẽ để lại đơn thiếu món).
 *
 * Hai khách đặt cùng giây có thể sinh trùng mã; cột order_code có UNIQUE nên DB sẽ từ chối
 * (lỗi 1062) và ta thử lại với mã mới – không bao giờ có 2 đơn trùng mã.
 *
 * @return string mã đơn vừa tạo
 */
function order_create(array $customer, array $summary): string
{
    $db = db();

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $db->begin_transaction();   // mỗi lần thử là một transaction mới -> thấy dữ liệu mới nhất
        try {
            $code = order_next_code();

            db_exec(
                'INSERT INTO orders (order_code, customer_name, customer_phone, customer_address, note,
                                     payment_method, payment_info, voucher_code, subtotal, discount, shipping_fee, total)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $code, $customer['name'], $customer['phone'], $customer['address'], $customer['note'],
                    $customer['method'], $customer['payment_info'], $summary['voucher']['applied'] ? $summary['voucher']['code'] : null,
                    $summary['subtotal'], $summary['discount'], $summary['shipping'], $summary['total'],
                ]
            );
            $orderId = (int) $db->insert_id;

            foreach ($summary['lines'] as $line) {
                db_exec(
                    'INSERT INTO order_items (order_id, food_id, food_name, quantity, price) VALUES (?,?,?,?,?)',
                    [$orderId, $line['id'], $line['name'], $line['qty'], $line['price']]
                );
            }

            $db->commit();
            return $code;
        } catch (mysqli_sql_exception $e) {
            $db->rollback();
            if ($e->getCode() === 1062 && $attempt < 5) {
                continue;               // trùng mã đơn -> thử lại
            }
            throw $e;
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }
    }
    throw new RuntimeException('Không tạo được mã đơn hàng.');
}

/** Tra cứu đơn của khách: phải khớp CẢ mã đơn và số điện thoại (mã đơn đoán được nên cần thêm SĐT). */
function order_find(string $code, string $phone): ?array
{
    $normalized = normalize_phone($phone);
    if ($normalized === null || preg_match('/^\d{12}$/', $code) !== 1) {
        return null;
    }
    $order = db_one('SELECT * FROM orders WHERE order_code = ? AND customer_phone = ?', [$code, $normalized]);
    if (!$order) {
        return null;
    }
    $order['items'] = order_items((int) $order['id']);
    return $order;
}

function order_items(int $orderId): array
{
    return db_all(
        'SELECT food_id, food_name, quantity, price FROM order_items WHERE order_id = ? ORDER BY id',
        [$orderId]
    );
}

function status_label(string $status): string
{
    return ORDER_STATUSES[$status]['label'] ?? $status;
}

/** Bước kế tiếp trên đường đi của đơn (chờ xác nhận -> đang chuẩn bị -> ...). null nếu đơn đã xong/hủy. */
function order_next_status(string $status): ?string
{
    $i = array_search($status, ORDER_FLOW, true);
    return $i === false ? null : (ORDER_FLOW[$i + 1] ?? null);
}
