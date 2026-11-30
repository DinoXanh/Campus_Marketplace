-- =====================================================================
--  09. (TÙY CHỌN) Tài khoản CSDL & phân quyền tối thiểu
--  Đổi mật khẩu trước khi dùng thật. Sửa tên CSDL 'campus_marketplace' nếu bạn đặt tên khác.
--  Tài khoản campus_app dùng cho PHP backend; campus_readonly dùng cho báo cáo.
-- =====================================================================
CREATE USER IF NOT EXISTS 'campus_app'@'localhost'      IDENTIFIED BY 'CHANGE_ME_app';
CREATE USER IF NOT EXISTS 'campus_readonly'@'localhost' IDENTIFIED BY 'CHANGE_ME_readonly';

-- Backend: đọc/ghi dữ liệu nghiệp vụ
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_marketplace.system_settings TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_marketplace.university_domains TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_marketplace.users TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_marketplace.refresh_tokens TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_marketplace.verification_tokens TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_marketplace.categories TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_marketplace.meeting_points TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_marketplace.products TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_marketplace.product_images TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_marketplace.favorites TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_marketplace.conversations TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_marketplace.messages TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_marketplace.notifications TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_marketplace.reports TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_marketplace.seller_follows TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_marketplace.view_history TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON campus_marketplace.search_history TO 'campus_app'@'localhost';
-- Giao dịch / thanh toán / đánh giá: không bao giờ xóa cứng
GRANT SELECT, INSERT, UPDATE ON campus_marketplace.transactions TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON campus_marketplace.payments TO 'campus_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON campus_marketplace.reviews TO 'campus_app'@'localhost';
GRANT SELECT, UPDATE ON campus_marketplace.system_counters TO 'campus_app'@'localhost';
-- Bảng chỉ ghi thêm: không được sửa/xóa
GRANT SELECT, INSERT ON campus_marketplace.transaction_status_history TO 'campus_app'@'localhost';
GRANT SELECT, INSERT ON campus_marketplace.admin_logs TO 'campus_app'@'localhost';
GRANT EXECUTE ON campus_marketplace.* TO 'campus_app'@'localhost';

-- BI / báo cáo: chỉ đọc, KHÔNG thấy bảng chứa bí mật và cột password_hash
GRANT SELECT ON campus_marketplace.university_domains TO 'campus_readonly'@'localhost';
GRANT SELECT ON campus_marketplace.categories TO 'campus_readonly'@'localhost';
GRANT SELECT ON campus_marketplace.meeting_points TO 'campus_readonly'@'localhost';
GRANT SELECT ON campus_marketplace.products TO 'campus_readonly'@'localhost';
GRANT SELECT ON campus_marketplace.product_images TO 'campus_readonly'@'localhost';
GRANT SELECT ON campus_marketplace.favorites TO 'campus_readonly'@'localhost';
GRANT SELECT ON campus_marketplace.transactions TO 'campus_readonly'@'localhost';
GRANT SELECT ON campus_marketplace.transaction_status_history TO 'campus_readonly'@'localhost';
GRANT SELECT ON campus_marketplace.payments TO 'campus_readonly'@'localhost';
GRANT SELECT ON campus_marketplace.reviews TO 'campus_readonly'@'localhost';
GRANT SELECT ON campus_marketplace.reports TO 'campus_readonly'@'localhost';
GRANT SELECT ON campus_marketplace.admin_logs TO 'campus_readonly'@'localhost';
GRANT SELECT (user_id, domain_id, email, full_name, student_code, faculty, phone, avatar_url, bio, role, status,
              email_verified_at, locked_at, locked_by, locked_reason, failed_login_attempts, login_locked_until,
              last_login_at, rating_avg, rating_count, created_at, updated_at)
      ON campus_marketplace.users TO 'campus_readonly'@'localhost';
FLUSH PRIVILEGES;
