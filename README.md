# 🍜 EatCrew – Website đặt món giao tận nơi

<p align="center">
  <strong>Chọn món nhanh · Theo dõi đơn rõ ràng · Quản lý cửa hàng gọn nhẹ</strong><br>
  Website đặt món bằng PHP và MySQL, thiết kế theo phong cách quán ăn trẻ trung.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white" alt="PHP 8.1+">
  <img src="https://img.shields.io/badge/MySQL%20%2F%20MariaDB-Compatible-4479A1?logo=mysql&logoColor=white" alt="MySQL or MariaDB">
  <img src="https://img.shields.io/badge/JavaScript-Vanilla-F7DF1E?logo=javascript&logoColor=222" alt="JavaScript">
  <img src="https://img.shields.io/badge/Responsive-yes-16866D" alt="Responsive">
</p>

## 📖 Giới thiệu

EatCrew là đồ án website đặt món trực tuyến. Khách có thể xem thực đơn, lọc và sắp xếp món, thêm món vào giỏ, nhập mã ưu đãi, gửi đơn và tra cứu trạng thái bằng mã đơn cùng số điện thoại. Nhân viên cửa hàng quản lý đơn, món ăn, danh mục, mã giảm giá và thống kê trong khu vực quản trị.

Dự án phù hợp để tìm hiểu cách tổ chức một website PHP có database, xử lý giỏ hàng theo phiên và luồng đặt món từ khách đến cửa hàng.

> Đây là bản demo học tập. Thông tin chuyển khoản/Momo trong cấu hình là dữ liệu mẫu; hãy thay bằng thông tin của bạn trước khi sử dụng.

## 🧭 Mục lục

- [Tính năng](#-tính-năng)
- [Luồng đặt hàng](#-luồng-đặt-hàng)
- [Công nghệ](#-công-nghệ)
- [Cấu trúc thư mục](#-cấu-trúc-thư-mục)
- [Cài đặt và chạy](#-cài-đặt-và-chạy)
- [Khu quản trị](#-khu-quản-trị)
- [Cấu hình và an toàn](#-cấu-hình-và-an-toàn)
- [Giới hạn hiện tại](#-giới-hạn-hiện-tại)
- [Tác giả](#-tác-giả)

## ✨ Tính năng

| Khu vực | Chức năng |
| --- | --- |
| Thực đơn | Danh sách món đang bán, nhóm theo danh mục, tìm kiếm, lọc và sắp xếp theo giá/tên |
| Giỏ hàng | Thêm, bớt, xóa món; xem số lượng, phí giao hàng và tổng tiền |
| Ưu đãi | Mã giảm theo phần trăm, số tiền cố định hoặc miễn phí giao hàng; có điều kiện đơn tối thiểu và hạn dùng |
| Đặt hàng | Kiểm tra thông tin người nhận, địa chỉ, số điện thoại, ghi chú và phương thức thanh toán |
| Theo dõi đơn | Tra cứu bằng mã đơn và đúng số điện thoại đặt hàng; trạng thái được làm mới định kỳ |
| Đặt lại đơn | Đưa món còn bán từ đơn cũ trở lại giỏ; giá tính theo thực đơn hiện tại |
| Quản trị đơn | Tìm/lọc đơn, cập nhật tiến độ, xem chi tiết và in phiếu |
| Quản trị thực đơn | Thêm, sửa, ẩn/hiện, xóa món, tải ảnh, sắp xếp món và quản lý danh mục |
| Quản trị mã giảm giá | Tạo, sửa, bật/tắt, xóa mã; xem số lần sử dụng |
| Thống kê | Doanh thu, số đơn, món bán chạy và phương thức thanh toán theo 7, 30 hoặc 90 ngày |

### Luồng đặt hàng

1. Khách chọn món và thêm vào giỏ.
2. Máy chủ kiểm tra món, giá, mã giảm giá và điều kiện giao hàng.
3. Khách gửi thông tin nhận hàng; đơn và bản chụp tên/giá món tại thời điểm mua được lưu trong MySQL.
4. Cửa hàng cập nhật trạng thái từ khu quản trị.
5. Khách tra cứu tiến độ bằng mã đơn và số điện thoại, hoặc đặt lại đơn cũ.

Các thao tác ghi giỏ và gửi đơn dùng POST có CSRF token. Trang tra cứu yêu cầu số điện thoại khớp trước khi hiện thông tin đơn.

## 🧰 Công nghệ

- **PHP 8.1+** – trang máy chủ và nghiệp vụ
- **MySQL / MariaDB** – lưu danh mục, món, mã ưu đãi, đơn và chi tiết đơn
- **MySQLi prepared statements** – truy vấn có tham số
- **HTML, CSS, JavaScript thuần** – giao diện, lọc thực đơn và tương tác giỏ
- **PHP Session** – lưu giỏ hàng của khách trong phiên làm việc

## 🗂️ Cấu trúc thư mục

~~~text
web-dat-do-an-/
└── Food_Order/
    ├── menu.php                 # Trang cửa hàng và thực đơn
    ├── ajax_cart.php            # API POST cho giỏ hàng và đặt đơn
    ├── order.php                # Tra cứu tiến độ đơn
    ├── admin.php                # Đăng nhập và điều hướng quản trị
    ├── print_order.php          # Phiếu in đơn
    ├── config.php               # Cấu hình cửa hàng và database
    ├── database/database.sql    # Tạo bảng và dữ liệu mẫu
    ├── includes/
    │   ├── admin/               # Đơn hàng, món, danh mục, mã, thống kê
    │   ├── views/               # Các phần giao diện dùng chung
    │   ├── cart.php             # Nghiệp vụ giỏ hàng
    │   ├── orders.php           # Nghiệp vụ đơn hàng
    │   └── voucher.php          # Nghiệp vụ mã giảm giá
    ├── assets/                  # CSS và JavaScript
    ├── image/                   # Ảnh món và ảnh thu nhỏ
    └── docs/screenshots/        # Ảnh minh họa giao diện
~~~

## 🚀 Cài đặt và chạy

### Yêu cầu

- PHP 8.1 trở lên
- MySQL hoặc MariaDB
- PHP extensions: **mysqli**, **mbstring**, **fileinfo**, **GD**
- Trình duyệt hiện đại

Có thể dùng XAMPP, Laragon hoặc môi trường PHP/MySQL tương đương. Nếu tải ảnh món trong quản trị, thư mục ảnh cần quyền ghi.

### 1. Tải mã nguồn

~~~bash
git clone https://github.com/NguyenVinh68/web-dat-do-an-.git
cd web-dat-do-an-
~~~

### 2. Tạo database

Mở phpMyAdmin, chọn **Import**, rồi nhập file:

~~~text
Food_Order/database/database.sql
~~~

File tạo database `eatcrew_db`, các bảng và dữ liệu demo. **Chạy lại file sẽ xóa rồi tạo mới 5 bảng của dự án**, vì vậy không nhập lại trên database đang có đơn thật.

### 3. Kiểm tra cấu hình

Mở `Food_Order/config.php` và điều chỉnh kết nối trong nhóm `db`. Có thể ghi đè bằng các biến môi trường `EATCREW_DB_HOST`, `EATCREW_DB_PORT`, `EATCREW_DB_USER`, `EATCREW_DB_PASS` và `EATCREW_DB_NAME`.

Thông tin ngân hàng và Momo hiển thị cho khách nằm trong `shop.payment`.

### 4. Chạy website

Từ thư mục gốc repository:

~~~bash
php -S 127.0.0.1:8000 -t Food_Order
~~~

Mở [http://127.0.0.1:8000](http://127.0.0.1:8000). Bảo đảm MySQL/MariaDB vẫn đang chạy.

## 🔐 Khu quản trị

- Địa chỉ: `/admin.php`
- Mật khẩu demo ban đầu: `admin123`
- Đổi mật khẩu trước khi đưa website lên Internet. Tạo hash mới bằng PHP:

~~~bash
php -r "echo password_hash('MatKhauMoi', PASSWORD_DEFAULT), PHP_EOL;"
~~~

Thay giá trị `admin.password_hash` trong `Food_Order/config.php` bằng hash vừa tạo. Không dùng mật khẩu demo trên hosting công khai.

## ⚙️ Cấu hình và an toàn

- Đổi thông tin ngân hàng/Momo mẫu trong `config.php`. Website chỉ hiển thị hướng dẫn thanh toán, chưa tích hợp cổng thanh toán trực tuyến.
- Giữ `debug` ở trạng thái tắt khi triển khai.
- Không commit mật khẩu MySQL thật; dùng biến môi trường khi phù hợp.
- Mã đơn cần đi cùng số điện thoại đặt hàng khi tra cứu.
- Ảnh tải lên được kiểm tra loại file và kích thước, sau đó xử lý lại trước khi lưu; cần bật GD và Fileinfo.
- Cấu hình PHP và quyền ghi thư mục ảnh phù hợp với hosting.

## 🧩 Giới hạn hiện tại

- Chưa có tài khoản khách hàng, tích hợp email/SMS hay cổng thanh toán trực tuyến.
- Phiếu in được tối ưu cho giấy nhiệt 80 mm; kết quả tùy máy in và trình duyệt.
- Dữ liệu trong SQL/config là dữ liệu demo; cần thay trước khi vận hành thật.
- Nên thiết lập sao lưu database định kỳ trước khi nhận đơn thật.

## 👤 Tác giả

**Nguyễn Quang Vinh** · [GitHub](https://github.com/NguyenVinh68)

---

<p align="center"><sub>EatCrew · Đồ án website đặt món trực tuyến</sub></p>
