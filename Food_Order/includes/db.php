<?php
declare(strict_types=1);

/**
 * Lớp truy cập CSDL (mysqli + prepared statements).
 *
 * Vì sao dùng prepared statement? Câu SQL và dữ liệu được gửi tách rời, nên dữ liệu
 * khách nhập (kể cả "'; DROP TABLE orders; --") không bao giờ được hiểu là lệnh SQL.
 * Đây là cách chống SQL Injection đúng chuẩn – tốt hơn real_escape_string() ở bản cũ.
 */

/** Kết nối dùng chung cho cả request (tạo lười: chỉ kết nối khi thật sự cần). */
function db(): mysqli
{
    static $conn = null;
    if ($conn instanceof mysqli) {
        return $conn;
    }

    $c = config('db');
    $conn = new mysqli($c['host'], $c['user'], $c['pass'], $c['name'], (int) $c['port']);
    $conn->set_charset('utf8mb4');

    // Đồng bộ múi giờ MySQL với PHP để NOW()/created_at khớp với date() của PHP.
    // $offset do PHP tự sinh (vd "+07:00"), không phải dữ liệu người dùng nên nối chuỗi là an toàn.
    $offset = (new DateTimeImmutable('now'))->format('P');
    $conn->query("SET time_zone = '{$offset}'");

    return $conn;
}

/** Chạy 1 câu SQL có tham số "?" và trả về statement đã execute. */
function db_run(string $sql, array $params = []): mysqli_stmt
{
    $stmt = db()->prepare($sql);
    if ($params) {
        $types = '';
        foreach ($params as $p) {
            $types .= is_int($p) ? 'i' : (is_float($p) ? 'd' : 's');
        }
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt;
}

/** SELECT nhiều dòng -> mảng các dòng. */
function db_all(string $sql, array $params = []): array
{
    $stmt = db_run($sql, $params);
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/** SELECT 1 dòng -> mảng hoặc null. */
function db_one(string $sql, array $params = []): ?array
{
    return db_all($sql, $params)[0] ?? null;
}

/** SELECT 1 giá trị (ô đầu tiên của dòng đầu tiên), ví dụ COUNT(*). */
function db_value(string $sql, array $params = [], mixed $default = null): mixed
{
    $row = db_one($sql, $params);
    return $row ? reset($row) : $default;
}

/** INSERT/UPDATE/DELETE -> số dòng bị ảnh hưởng. */
function db_exec(string $sql, array $params = []): int
{
    $stmt = db_run($sql, $params);
    $affected = $stmt->affected_rows;
    $stmt->close();
    return $affected;
}

/** Tạo chuỗi "?,?,?" cho mệnh đề IN (...) với $n phần tử. */
function db_placeholders(int $n): string
{
    return implode(',', array_fill(0, max(1, $n), '?'));
}
