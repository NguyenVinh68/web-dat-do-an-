<?php
declare(strict_types=1);

/**
 * Xử lý ảnh món ăn do quản trị viên tải lên.
 *
 * Tải file lên là một trong những chỗ NGUY HIỂM nhất của website: nếu chỉ tin "đuôi file" hay
 * "loại file" mà trình duyệt báo, kẻ xấu có thể đẩy file .php (webshell) lên và điều khiển cả máy chủ.
 * Vì vậy mọi ảnh đều đi qua đúng quy trình dưới đây, không có đường tắt:
 *
 *   1. Kiểm tra lỗi upload của PHP, kích thước file, và file thật sự do HTTP upload tạo ra (is_uploaded_file).
 *   2. Đọc NỘI DUNG file để biết loại thật (finfo) – bỏ qua tên file/đuôi file khách gửi.
 *   3. Kiểm tra kích thước ảnh + dự trù RAM trước khi giải mã (chống "bom ảnh" làm sập máy chủ).
 *   4. Giải mã bằng GD rồi VẼ LẠI thành ảnh JPEG mới: mọi dữ liệu lạ ẩn trong file (mã độc, EXIF, GPS...) bị loại bỏ.
 *   5. Đặt tên NGẪU NHIÊN do server sinh (food-<16 ký tự hex>.jpg); không bao giờ dùng tên khách gửi.
 *
 * Kết quả: mỗi ảnh có 2 bản vuông – image/<tên> (800px, cho thực đơn) và image/thumb/<tên> (160px, cho giỏ hàng).
 */

const IMAGE_MAX_BYTES  = 5 * 1024 * 1024;     // tối đa 5 MB mỗi ảnh (còn bị giới hạn bởi upload_max_filesize của PHP)
const IMAGE_MAX_PIXELS = 24_000_000;          // 24 megapixel ≈ ảnh điện thoại 6000×4000
const IMAGE_MIN_SIDE   = 300;                 // cạnh ngắn tối thiểu, ảnh nhỏ hơn sẽ bị vỡ khi phóng to
const IMAGE_SIZE_MAIN  = 800;
const IMAGE_SIZE_THUMB = 160;
const IMAGE_PLACEHOLDER = 'placeholder.jpg';  // ảnh mặc định khi món chưa có ảnh

/** Tên file do hệ thống sinh ra (khác với ảnh mẫu pho.jpg, buncha.jpg... đi kèm bộ code). */
function image_is_uploaded_name(string $name): bool
{
    return preg_match('/^food-[0-9a-f]{16}\.jpg$/', $name) === 1;
}

/** Số byte RAM PHP còn dùng được (PHP_INT_MAX nếu memory_limit = -1). */
function image_memory_available(): int
{
    $raw = trim((string) ini_get('memory_limit'));
    if ($raw === '' || $raw === '-1') {
        return PHP_INT_MAX;
    }
    $n = (int) $raw;
    $n *= match (strtoupper(substr($raw, -1))) {
        'G' => 1024 ** 3,
        'M' => 1024 ** 2,
        'K' => 1024,
        default => 1,
    };
    return max(0, $n - memory_get_usage(true));
}

/** Câu thông báo thân thiện cho từng mã lỗi upload của PHP. */
function image_upload_error(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE =>
            'Ảnh lớn hơn mức PHP cho phép (' . ini_get('upload_max_filesize') . '). Chọn ảnh nhỏ hơn, hoặc tăng upload_max_filesize trong php.ini.',
        UPLOAD_ERR_PARTIAL  => 'Ảnh tải lên chưa đầy đủ. Hãy thử lại.',
        UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'Máy chủ không lưu được file tạm. Kiểm tra thư mục tạm của PHP.',
        default => 'Không tải được ảnh lên. Hãy thử lại.',
    };
}

/**
 * Nhận một phần tử của $_FILES, xử lý và lưu ảnh.
 *
 * @return array{name?:string, error?:string}  thành công: ['name' => 'food-xxxx.jpg'];  thất bại: ['error' => 'lý do']
 */
function image_save_upload(array $file): array
{
    $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) {
        return ['error' => image_upload_error($err)];
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    if (!is_uploaded_file($tmp)) {
        return ['error' => 'File tải lên không hợp lệ.'];
    }
    if (!extension_loaded('gd') || !extension_loaded('fileinfo')) {
        // XAMPP bật sẵn cả hai; nhưng hosting khác có thể tắt – báo rõ cách sửa thay vì để PHP báo "undefined function".
        return ['error' => 'PHP trên máy chủ chưa bật extension GD/fileinfo nên chưa xử lý được ảnh. Mở php.ini, bỏ dấu ; trước extension=gd và extension=fileinfo rồi khởi động lại Apache.'];
    }
    if ((int) ($file['size'] ?? 0) > IMAGE_MAX_BYTES || (int) filesize($tmp) > IMAGE_MAX_BYTES) {
        return ['error' => 'Ảnh quá lớn. Tối đa ' . (IMAGE_MAX_BYTES / 1024 / 1024) . ' MB.'];
    }

    // Loại file THẬT, đọc từ nội dung file.
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return ['error' => 'Chỉ nhận ảnh JPG, PNG hoặc WebP.'];
    }

    $info = @getimagesize($tmp);
    if (!$info) {
        return ['error' => 'Không đọc được file ảnh này.'];
    }
    [$w, $h] = $info;
    if (min($w, $h) < IMAGE_MIN_SIDE) {
        return ['error' => 'Ảnh quá nhỏ. Cạnh ngắn nhất cần từ ' . IMAGE_MIN_SIDE . 'px trở lên.'];
    }
    // Ảnh giải mã ra RAM chiếm khoảng rộng × cao × 4 byte; nhân 2.5 cho ảnh gốc + ảnh đang xử lý.
    if ($w * $h > IMAGE_MAX_PIXELS || $w * $h * 4 * 2.5 > image_memory_available()) {
        return ['error' => 'Ảnh có độ phân giải quá cao. Hãy thu nhỏ ảnh (dưới khoảng 6000×4000) rồi tải lại.'];
    }

    $dirMain  = APP_ROOT . '/image';
    $dirThumb = $dirMain . '/thumb';
    if (!is_dir($dirThumb) && !@mkdir($dirThumb, 0755, true) && !is_dir($dirThumb)) {
        return ['error' => 'Không tạo được thư mục image/thumb.'];
    }
    if (!is_writable($dirMain) || !is_writable($dirThumb)) {
        return ['error' => 'Thư mục image/ chưa cho phép ghi file. Kiểm tra quyền thư mục (trên XAMPP/Windows thường không gặp lỗi này).'];
    }

    $src = @imagecreatefromstring((string) file_get_contents($tmp));
    if (!$src) {
        return ['error' => 'Ảnh bị lỗi hoặc không giải mã được.'];
    }

    // Ảnh chụp bằng điện thoại thường "nằm ngang" kèm cờ xoay trong EXIF: xoay lại cho đúng chiều.
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($tmp);
        $angle = match ((int) ($exif['Orientation'] ?? 1)) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
        if ($angle !== 0 && ($rot = imagerotate($src, $angle, 0))) {
            $src = $rot;
        }
    }

    // Cắt vuông ở giữa, rồi thu về 800px (không phóng to ảnh nhỏ hơn 800px).
    $sw = imagesx($src);
    $sh = imagesy($src);
    $side = min($sw, $sh);
    $size = min(IMAGE_SIZE_MAIN, $side);

    $main = imagecreatetruecolor($size, $size);
    imagefill($main, 0, 0, imagecolorallocate($main, 255, 255, 255));   // PNG trong suốt -> nền trắng (JPEG không có alpha)
    imagecopyresampled($main, $src, 0, 0, intdiv($sw - $side, 2), intdiv($sh - $side, 2), $size, $size, $side, $side);
    unset($src);

    $thumb = imagecreatetruecolor(IMAGE_SIZE_THUMB, IMAGE_SIZE_THUMB);
    imagecopyresampled($thumb, $main, 0, 0, 0, 0, IMAGE_SIZE_THUMB, IMAGE_SIZE_THUMB, $size, $size);

    $name = 'food-' . bin2hex(random_bytes(8)) . '.jpg';
    imageinterlace($main, true);
    $okMain  = imagejpeg($main, $dirMain . '/' . $name, 84);
    $okThumb = imagejpeg($thumb, $dirThumb . '/' . $name, 82);
    unset($main, $thumb);

    if (!$okMain || !$okThumb) {
        image_delete($name);
        return ['error' => 'Không ghi được file ảnh vào thư mục image/.'];
    }
    return ['name' => $name];
}

/**
 * Xóa ảnh do hệ thống tạo ra (food-xxxx.jpg). Ảnh mẫu đi kèm bộ code và placeholder không bao giờ bị xóa,
 * và ảnh đang được món khác dùng chung cũng được giữ lại.
 */
function image_delete(string $name): void
{
    if (!image_is_uploaded_name($name)) {
        return;
    }
    if ((int) db_value('SELECT COUNT(*) FROM foods WHERE image = ?', [$name], 0) > 0) {
        return;
    }
    foreach (['/image/', '/image/thumb/'] as $dir) {
        $file = APP_ROOT . $dir . $name;
        if (is_file($file)) {
            @unlink($file);
        }
    }
}
