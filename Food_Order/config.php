<?php
declare(strict_types=1);

/**
 * Cấu hình của EatCrew – chỉ cần sửa file này khi đổi máy / đổi hosting.
 * Mọi giá trị DB có thể ghi đè bằng biến môi trường (EATCREW_DB_HOST, ...),
 * nhờ vậy không phải commit mật khẩu thật lên GitHub.
 */
return [
    'app' => [
        'name'     => 'EatCrew',
        'tagline'  => 'Ăn cùng crew, chill cùng vibe',
        'timezone' => 'Asia/Ho_Chi_Minh',
        // true: hiện chi tiết lỗi để debug khi học. LUÔN để false khi đưa lên hosting.
        'debug'    => false,
    ],

    'db' => [
        'host' => getenv('EATCREW_DB_HOST') ?: 'localhost',
        'port' => (int) (getenv('EATCREW_DB_PORT') ?: 3306),
        'user' => getenv('EATCREW_DB_USER') ?: 'root',
        'pass' => getenv('EATCREW_DB_PASS') ?: '',
        'name' => getenv('EATCREW_DB_NAME') ?: 'eatcrew_db',
    ],

    'shop' => [
        'shipping_fee'     => 15000,   // phí giao hàng (VND)
        'free_ship_from'   => 200000,  // miễn phí giao hàng từ mức này
        'max_qty_per_item' => 20,      // tối đa mỗi món trong 1 đơn

        // Thông tin hiển thị khi khách chọn Chuyển khoản / Momo (đổi thành thông tin thật của bạn)
        'payment' => [
            'bank' => ['bank_name' => 'Vietcombank', 'account' => '0123456789', 'holder' => 'EATCREW DEMO'],
            'momo' => ['phone' => '0900000000', 'holder' => 'EATCREW DEMO'],
        ],
    ],

    'admin' => [
        // Mật khẩu mặc định: admin123  (CHỈ để chạy thử – hãy đổi, xem README mục "Đổi mật khẩu admin")
        '$2y$10$SuI5uIYVMNCQ0Qdw3eRe6OVFTdQHNVdLCohCMLIevWyR.Npm8i5hm' => '$2y$10$mtvHqqE9erR7/O1gOAXNPe/76J1inOn2XTG0IaK0Rp1S2wFU6ZgXq',
    ],
];
