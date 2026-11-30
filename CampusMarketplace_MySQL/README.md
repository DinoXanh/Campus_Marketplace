# Campus Marketplace – Database MySQL / MariaDB (import qua phpMyAdmin)

> ⚠️ **Lưu ý trung thực:** môi trường tạo file không có MySQL/MariaDB nên các file `.sql` này **chưa được chạy thử trên server thật**, chỉ kiểm tra tĩnh (cú pháp, tham chiếu bảng/cột/thủ tục, cân bằng khối). Nếu import gặp lỗi, hãy gửi lại nguyên văn thông báo lỗi để được sửa.

## Yêu cầu
- XAMPP/WAMP với **MariaDB 10.4+** hoặc **MySQL 8.0.16+** (cần CHECK constraint, cột generated, JSON).
- Engine InnoDB, bảng mã `utf8mb4_unicode_ci`.

## Các file (thư mục `sql/`)
| Thứ tự | File | Nội dung |
|---|---|---|
| 1 | `campus_marketplace.sql` | Tạo DB `campus_marketplace` + 23 bảng, 44 trigger, hàm/thủ tục, 10 view, dữ liệu tham chiếu (cài đặt, danh mục, địa điểm) |
| 2 | `campus_marketplace_demo_data.sql` | (Tuỳ chọn) dữ liệu demo: 8 user (mật khẩu `Password123!`), 14 sản phẩm, giao dịch mẫu. **Chỉ chạy 1 lần** |
| 3 | `campus_marketplace_smoke_test.sql` | (Tuỳ chọn) 21 kiểm tra OK/FAIL + 7 kiểm tra thao tác bị cấm |
| – | `campus_marketplace_events.sql` | (Tuỳ chọn) 3 EVENT dọn dẹp tự động, cần `event_scheduler=ON` |
| – | `campus_marketplace_roles.sql` | (Tuỳ chọn) user `campus_app`, `campus_readonly` – **đổi mật khẩu trước khi dùng** |
| – | `campus_marketplace_no_create_db.sql` | Như file 1 nhưng không tạo DB (dùng khi bạn đã tạo DB riêng và chọn sẵn) |
| – | `campus_marketplace_schema_only.sql` | Phương án dự phòng: chỉ bảng + view + dữ liệu tham chiếu, **không** trigger/thủ tục |

## Cách import
1. Mở phpMyAdmin → tab **Import**.
2. Chọn `campus_marketplace.sql`, bảng mã **utf-8**, bỏ tick "Enable foreign key checks" không cần thiết (để mặc định).
3. Bấm **Import**. File ~160 KB, nếu vượt giới hạn upload thì sửa `upload_max_filesize` và `post_max_size` trong `php.ini`.
4. Import tiếp `campus_marketplace_demo_data.sql` nếu muốn dữ liệu mẫu.
5. Nếu lỗi: ghi lại câu lệnh/lỗi, thử `campus_marketplace_schema_only.sql` để xác định lỗi nằm ở bảng hay ở trigger/thủ tục.

File dùng `DELIMITER $$` – phpMyAdmin hỗ trợ sẵn, không cần cấu hình.

## Kiến trúc cần biết
- **Thủ tục `sp_*` tự quản lý transaction** (START TRANSACTION/COMMIT, lỗi thì ROLLBACK). Đừng gọi chúng bên trong transaction của PHP.
- Mỗi request PHP nên gọi `CALL sp_as_user(<user_id>)` để trigger biết ai đang thao tác.
- Lỗi nghiệp vụ trả về `SQLSTATE 45000` kèm thông báo tiếng Việt trong `MESSAGE_TEXT`.
- Do giới hạn trigger của MySQL (lỗi 1442), các thao tác dây chuyền (ẩn sản phẩm, huỷ giao dịch chờ…) nằm trong thủ tục chứ không trong trigger. INSERT/UPDATE trực tiếp vẫn được trigger kiểm tra, nhưng nên dùng thủ tục.
- Xoá cha theo FK CASCADE không kích hoạt trigger.

## Ví dụ PHP (PDO)
```php
<?php
$pdo = new PDO(
    'mysql:host=127.0.0.1;dbname=campus_marketplace;charset=utf8mb4',
    'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
     PDO::ATTR_EMULATE_PREPARES => false]
);
$pdo->exec("SET time_zone = '+07:00'");

// Mỗi request: khai báo người dùng hiện tại
$pdo->prepare('CALL sp_as_user(?)')->execute([$userId]);

// Gọi thủ tục có tham số OUT (xem chữ ký đầy đủ trong `source/04_procedures.sql`; giá trị `p_method` phải khớp ENUM của cột payment_method)
$st = $pdo->prepare('CALL sp_request_purchase(?, ?, ?, ?, ?, @tx_id)');
$st->execute([$productId, $buyerId, $giaDeNghi, 'CASH', 'Ghi chú']);   // p_product, p_buyer, p_offer, p_method, p_note
$st->closeCursor();                       // bắt buộc trước câu lệnh kế tiếp
$txId = $pdo->query('SELECT @tx_id')->fetchColumn();

// Bắt lỗi nghiệp vụ
try {
    // ...CALL...
} catch (PDOException $e) {
    if ($e->errorInfo[0] === '45000') {
        $thongBao = $e->errorInfo[2];     // hiển thị cho người dùng
    } else { throw $e; }
}

// Kiểm tra mật khẩu (hash bcrypt)
if (password_verify($input, $row['password_hash'])) { /* ok */ }
```
- Cột `DECIMAL` (giá tiền) PDO trả về **chuỗi**, hãy xử lý bằng `bcmath` hoặc ép kiểu khi hiển thị.
- Sau mỗi `CALL` phải `closeCursor()` để tránh lỗi "Cannot execute queries while other unbuffered queries are active".

## Tác vụ định kỳ
Bật EVENT (`SET GLOBAL event_scheduler = ON` + file events) **hoặc** dùng cron/Task Scheduler gọi: `sp_expire_products`, `sp_cancel_stale_transactions`, `sp_purge_expired_tokens`.

## Khác biệt so với bản PostgreSQL
- Không có partial index/`pg_trgm`: dùng cột generated + UNIQUE và cột `search_text` (bỏ dấu tiếng Việt bằng `fn_vn_normalize`); tìm kiếm tối đa 5 từ khoá.
- Danh sách dạng mảng lưu chuỗi, tra bằng `FIND_IN_SET`.
- Không có pg_cron (thay bằng EVENT/cron); sequence thay bằng bảng `system_counters`.
- Cột `condition` đổi tên `item_condition`; `last_value` đổi `current_value` (tránh từ khoá).
- Dữ liệu demo không thể "lùi ngày" như bản PostgreSQL.

## Thư mục `source/`
Mã nguồn tách phần (`01`–`10`) và `build.py` (sinh ra các file trong `sql/`). Chỉ cần nếu bạn muốn chỉnh sửa rồi build lại.
