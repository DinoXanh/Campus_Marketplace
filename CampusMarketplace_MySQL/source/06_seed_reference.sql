-- =====================================================================
--  06. DỮ LIỆU THAM CHIẾU BẮT BUỘC (chạy được cả khi triển khai thật, chạy lại không bị trùng)
--  Lưu ý: tên miền email trường bên dưới chỉ là VÍ DỤ - hãy thay bằng tên miền thật của trường.
-- =====================================================================

INSERT INTO system_settings (setting_key, setting_value, description) VALUES
 ('max_images_per_product',        '10',  'Số ảnh tối đa cho mỗi bài đăng'),
 ('max_active_products_per_user',  '100', 'Số bài đăng đang hoạt động tối đa của mỗi người dùng'),
 ('product_ttl_days',              '30',  'Số ngày hiển thị mặc định của bài đăng trước khi hết hạn'),
 ('pending_tx_ttl_hours',          '72',  'Yêu cầu mua chờ xác nhận quá số giờ này sẽ tự hủy'),
 ('review_window_days',            '30',  'Số ngày được phép đánh giá sau khi giao dịch hoàn thành'),
 ('login_max_attempts',            '5',   'Số lần đăng nhập sai liên tiếp trước khi khóa tạm'),
 ('login_lock_minutes',            '15',  'Số phút khóa tạm khi đăng nhập sai quá nhiều'),
 ('verification_ttl_hours',        '24',  'Thời hạn mã xác thực email / đặt lại mật khẩu')
ON DUPLICATE KEY UPDATE setting_key = setting_key;

INSERT INTO university_domains (university_name, short_name, email_domain, campus_latitude, campus_longitude)
SELECT 'Trường Đại học Văn Hiến', 'DHVH', 'st.vhu.edu.vn', 10.762622, 106.660172
 WHERE NOT EXISTS (SELECT 1 FROM university_domains x WHERE x.email_domain = 'st.vhu.edu.vn');

-- Danh mục cấp 1
INSERT INTO categories (name, slug, sort_order, description)
SELECT v.name, v.slug, v.ord, v.descr FROM (
    SELECT 'Giáo trình & Sách' AS name, 'giao-trinh-sach' AS slug, 1 AS ord, 'Giáo trình, sách tham khảo, tài liệu ôn thi' AS descr
    UNION ALL SELECT 'Dụng cụ học tập',  'dung-cu-hoc-tap',   2, 'Máy tính, dụng cụ vẽ, văn phòng phẩm'
    UNION ALL SELECT 'Thiết bị điện tử', 'thiet-bi-dien-tu',  3, 'Laptop, điện thoại, phụ kiện'
    UNION ALL SELECT 'Đồ dùng cá nhân',  'do-dung-ca-nhan',   4, 'Quần áo, balo, giày dép'
    UNION ALL SELECT 'Đồ dùng sinh hoạt','do-dung-sinh-hoat', 5, 'Đồ dùng ký túc xá, nhà trọ'
    UNION ALL SELECT 'Xe cộ',            'xe-co',             6, 'Xe đạp, xe máy, phụ kiện'
    UNION ALL SELECT 'Khác',             'khac',             99, 'Các sản phẩm khác'
) v
WHERE NOT EXISTS (SELECT 1 FROM categories x WHERE x.slug = v.slug);

-- Danh mục cấp 2
INSERT INTO categories (parent_id, name, slug, sort_order)
SELECT p.category_id, v.name, v.slug, v.ord FROM (
    SELECT 'giao-trinh-sach' AS parent_slug, 'Giáo trình đại cương' AS name, 'giao-trinh-dai-cuong' AS slug, 1 AS ord
    UNION ALL SELECT 'giao-trinh-sach',  'Giáo trình chuyên ngành',     'giao-trinh-chuyen-nganh',  2
    UNION ALL SELECT 'giao-trinh-sach',  'Sách ngoại ngữ',              'sach-ngoai-ngu',           3
    UNION ALL SELECT 'dung-cu-hoc-tap',  'Máy tính cầm tay',            'may-tinh-cam-tay',         1
    UNION ALL SELECT 'dung-cu-hoc-tap',  'Dụng cụ vẽ / thí nghiệm',     'dung-cu-ve-thi-nghiem',    2
    UNION ALL SELECT 'thiet-bi-dien-tu', 'Laptop',                      'laptop',                   1
    UNION ALL SELECT 'thiet-bi-dien-tu', 'Điện thoại & máy tính bảng',  'dien-thoai-may-tinh-bang', 2
    UNION ALL SELECT 'thiet-bi-dien-tu', 'Phụ kiện',                    'phu-kien',                 3
    UNION ALL SELECT 'xe-co',            'Xe đạp',                      'xe-dap',                   1
    UNION ALL SELECT 'xe-co',            'Xe máy',                      'xe-may',                   2
) v
JOIN categories p ON p.slug = v.parent_slug
WHERE NOT EXISTS (SELECT 1 FROM categories x WHERE x.slug = v.slug);

-- Địa điểm giao dịch gợi ý (VÍ DỤ - chỉnh toạ độ theo trường thật)
INSERT INTO meeting_points (domain_id, name, description, address, latitude, longitude, point_type, is_suggested)
SELECT d.domain_id, v.name, v.descr, v.addr, v.lat, v.lng, v.t, 1
  FROM university_domains d,
       (SELECT 'Cổng chính' AS name, 'Khu vực có bảo vệ, đông người qua lại' AS descr, 'Cổng chính trường' AS addr, 10.762900 AS lat, 106.660000 AS lng, 'GATE' AS t
        UNION ALL SELECT 'Thư viện trung tâm', 'Sảnh tầng trệt, có camera', 'Thư viện trường', 10.762300, 106.660500, 'LIBRARY'
        UNION ALL SELECT 'Căn tin', 'Khu vực căn tin, giờ cao điểm đông người', 'Căn tin trường', 10.762100, 106.660300, 'CANTEEN'
        UNION ALL SELECT 'Khu sinh hoạt sinh viên', 'Sân sinh hoạt chung', 'Nhà văn hóa sinh viên', 10.762500, 106.660800, 'STUDENT_AREA'
       ) v
 WHERE d.email_domain = 'st.vhu.edu.vn'
   AND NOT EXISTS (SELECT 1 FROM meeting_points m WHERE m.domain_id = d.domain_id AND m.name = v.name);
