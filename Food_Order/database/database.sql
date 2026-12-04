-- ============================================================================
--  EatCrew – cấu trúc CSDL + dữ liệu mẫu
--  Cách dùng: phpMyAdmin → tab "Nhập (Import)" → chọn file này → Thực hiện.
--  File tự tạo database `eatcrew_db`, KHÔNG đụng tới database cũ `food_order_db`.
--  Chạy lại file này sẽ xóa & tạo lại 5 bảng bên dưới (dùng khi muốn reset dữ liệu).
-- ============================================================================

CREATE DATABASE IF NOT EXISTS eatcrew_db
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE eatcrew_db;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS order_items, orders, vouchers, foods, categories;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------------
-- Danh mục món
-- ---------------------------------------------------------------------------
CREATE TABLE categories (
  id         TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name       VARCHAR(60)      NOT NULL,
  sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
-- Món ăn  (giá lưu số nguyên VND – tiền Việt không có phần lẻ nên không cần DECIMAL)
-- ---------------------------------------------------------------------------
CREATE TABLE foods (
  id           INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  category_id  TINYINT UNSIGNED NOT NULL,
  name         VARCHAR(120)     NOT NULL,
  description  VARCHAR(255)     NOT NULL DEFAULT '',
  price        INT UNSIGNED     NOT NULL,
  image        VARCHAR(120)     NOT NULL,           -- tên file trong thư mục image/
  badge        VARCHAR(30)      NULL,               -- nhãn nhỏ: "Bán chạy", "Cay"...
  is_available TINYINT(1)       NOT NULL DEFAULT 1, -- 0 = tạm hết món, ẩn khỏi menu
  sort_order   SMALLINT         NOT NULL DEFAULT 0,
  created_at   DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_foods_menu (is_available, sort_order),
  CONSTRAINT fk_foods_category FOREIGN KEY (category_id) REFERENCES categories (id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
-- Mã giảm giá
--   percent  : giảm value %, tối đa max_discount (nếu có)
--   fixed    : giảm thẳng value VND
--   shipping : miễn phí giao hàng
-- ---------------------------------------------------------------------------
CREATE TABLE vouchers (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code         VARCHAR(30)  NOT NULL,
  type         ENUM('percent','fixed','shipping') NOT NULL,
  value        INT UNSIGNED NOT NULL DEFAULT 0,
  min_order    INT UNSIGNED NOT NULL DEFAULT 0,
  max_discount INT UNSIGNED NULL,
  expires_at   DATETIME     NULL,
  is_active    TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_vouchers_code (code)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
-- Đơn hàng  (giữ nguyên tên cột cũ: order_code, customer_*, payment_*, total, created_at)
-- ---------------------------------------------------------------------------
CREATE TABLE orders (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_code       CHAR(12)     NOT NULL,                       -- YYYYMMDD + 4 số thứ tự trong ngày
  customer_name    VARCHAR(80)  NOT NULL,
  customer_phone   VARCHAR(15)  NOT NULL,
  customer_address VARCHAR(255) NOT NULL,
  note             VARCHAR(255) NOT NULL DEFAULT '',            -- trước đây form có ô ghi chú nhưng không được lưu
  payment_method   ENUM('COD','Bank','Momo') NOT NULL,
  payment_info     VARCHAR(60)  NOT NULL DEFAULT '',
  voucher_code     VARCHAR(30)  NULL,
  subtotal         INT UNSIGNED NOT NULL,                       -- tiền món
  discount         INT UNSIGNED NOT NULL DEFAULT 0,
  shipping_fee     INT UNSIGNED NOT NULL DEFAULT 0,
  total            INT UNSIGNED NOT NULL,                       -- = subtotal - discount + shipping_fee
  status           ENUM('pending','preparing','delivering','completed','cancelled') NOT NULL DEFAULT 'pending',
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_orders_code (order_code),                       -- chặn trùng mã khi 2 khách đặt cùng lúc
  KEY idx_orders_status_created (status, created_at),
  KEY idx_orders_phone (customer_phone)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
-- Chi tiết đơn: lưu luôn TÊN và GIÁ tại thời điểm mua (snapshot),
-- nên sau này đổi giá / xóa món thì đơn cũ vẫn đúng.
-- ---------------------------------------------------------------------------
CREATE TABLE order_items (
  id        INT UNSIGNED      NOT NULL AUTO_INCREMENT,
  order_id  INT UNSIGNED      NOT NULL,
  food_id   INT UNSIGNED      NULL,
  food_name VARCHAR(120)      NOT NULL,
  quantity  SMALLINT UNSIGNED NOT NULL,
  price     INT UNSIGNED      NOT NULL,
  PRIMARY KEY (id),
  KEY idx_items_order (order_id),
  CONSTRAINT fk_items_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_items_food  FOREIGN KEY (food_id)  REFERENCES foods (id)  ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================================
--  DỮ LIỆU MẪU
-- ============================================================================
INSERT INTO categories (id, name, sort_order) VALUES
  (1, 'Món Việt',              1),
  (2, 'Âu – Á',                2),
  (3, 'Ăn nhanh',              3),
  (4, 'Healthy & thức uống',   4);

INSERT INTO foods (id, category_id, name, description, price, image, badge, sort_order) VALUES
  (1,  1, 'Phở bò Hà Nội',        'Nước dùng hầm xương nhiều giờ, bò tái mềm, hành lá và ớt tươi.',              60000,  'pho.jpg',     'Bán chạy', 1),
  (2,  1, 'Bún chả',              'Chả nướng than hoa thơm lừng, bún tươi, rau sống và nước chấm chua ngọt.',    55000,  'buncha.jpg',  NULL,       2),
  (3,  1, 'Cơm tấm sườn nướng',   'Sườn nướng mật ong, ba chỉ nướng, đậu hũ, dưa leo và cơm tấm dẻo.',           50000,  'comtam.jpg',  NULL,       3),
  (4,  2, 'Mì Ý sốt bò viên',     'Sợi mì al dente, sốt cà chua tươi, bò viên và húng quế.',                     85000,  'miy.jpg',     NULL,       4),
  (5,  2, 'Pizza hải sản',        'Tôm, mực, nghêu trên đế bánh giòn viền, phủ phô mai mozzarella.',             150000, 'pizza.jpg',   NULL,       5),
  (6,  2, 'Sushi cá hồi',         'Cá hồi tươi cắt dày trên cơm giấm, ăn kèm wasabi và gừng ngâm.',              150000, 'sushi.jpg',   NULL,       6),
  (7,  3, 'Burger bò phô mai',    'Bò nướng, phô mai cheddar, cà chua, hành tây và xà lách trong bánh mè.',      65000,  'burger.jpg',  'Mới',      7),
  (8,  3, 'Gà rán giòn cay',      'Lớp bột giòn rụm, thịt gà mềm ngọt bên trong, vị cay vừa phải.',              70000,  'garan.jpg',   'Cay',      8),
  (9,  4, 'Salad rau trộn',       'Xà lách, cà chua bi, dưa leo, hành tím và sốt dầu giấm nhẹ.',                 45000,  'salad.jpg',   NULL,       9),
  (10, 4, 'Trà sữa trân châu',    'Trà sữa đậm vị, trân châu đen dai mềm, ít đá.',                               30000,  'trasua.jpg',  'Bán chạy', 10);

INSERT INTO vouchers (code, type, value, min_order, max_discount, expires_at, is_active) VALUES
  ('EATCREW10', 'percent',  10, 100000, 30000, NULL, 1),
  ('GIAM20K',   'fixed',    20000, 150000, NULL, NULL, 1),
  ('FREESHIP',  'shipping', 0,  100000, NULL, NULL, 1);

-- ---------------------------------------------------------------------------
--  ĐƠN DEMO (để trang admin và trang tra cứu có sẵn dữ liệu – xóa phần này nếu không cần)
--  Thử tra cứu: mã <hôm nay>0001 + SĐT 0900000001
-- ---------------------------------------------------------------------------
INSERT INTO orders
  (id, order_code, customer_name, customer_phone, customer_address, note, payment_method, payment_info,
   voucher_code, subtotal, discount, shipping_fee, total, status, created_at)
VALUES
  (1, CONCAT(DATE_FORMAT(NOW(), '%Y%m%d'), '0001'), 'Trần Minh Anh', '0900000001',
     '12 Ngõ 34 Trần Duy Hưng, Cầu Giấy, Hà Nội', 'Ít hành, giao sau 7h tối', 'COD', '',
     NULL, 240000, 0, 0, 240000, 'delivering', NOW() - INTERVAL 40 MINUTE),
  (2, CONCAT(DATE_FORMAT(NOW(), '%Y%m%d'), '0002'), 'Lê Hoàng Nam', '0900000002',
     '85 Nguyễn Trãi, Thanh Xuân, Hà Nội', '', 'Momo', '0900000002',
     'EATCREW10', 140000, 14000, 15000, 141000, 'preparing', NOW() - INTERVAL 15 MINUTE),
  (3, CONCAT(DATE_FORMAT(NOW(), '%Y%m%d'), '0003'), 'Phạm Thu Hà', '0900000003',
     '3 Phố Huế, Hai Bà Trưng, Hà Nội', 'Cho thêm ớt', 'Bank', 'FT26337000123',
     NULL, 45000, 0, 15000, 60000, 'pending', NOW() - INTERVAL 3 MINUTE);

INSERT INTO order_items (order_id, food_id, food_name, quantity, price) VALUES
  (1, 1, 'Phở bò Hà Nội',     1, 60000),
  (1, 5, 'Pizza hải sản',     1, 150000),
  (1, 10, 'Trà sữa trân châu', 1, 30000),
  (2, 2, 'Bún chả',           2, 55000),
  (2, 10, 'Trà sữa trân châu', 1, 30000),
  (3, 9, 'Salad rau trộn',    1, 45000);
