-- =====================================================================
--  05. VIEW phục vụ màn hình ứng dụng và trang Admin
--  (View không có ORDER BY - hãy tự ORDER BY khi truy vấn, vd cột sort_path)
-- =====================================================================

-- Cây danh mục (tối đa 3 cấp) kèm đường dẫn đầy đủ
CREATE VIEW v_category_tree AS
SELECT t.category_id, t.parent_id, t.name, t.slug, t.depth, t.full_path, t.sort_path, t.is_active,
       (SELECT COUNT(*) FROM products p WHERE p.category_id = t.category_id AND p.status = 'SELLING' AND p.deleted_at IS NULL) AS selling_count
  FROM (
        SELECT c1.category_id, c1.parent_id, c1.name, c1.slug, 1 AS depth, c1.name AS full_path, c1.is_active,
               CONCAT(LPAD(c1.sort_order, 6, '0'), '.', LPAD(c1.category_id, 10, '0')) AS sort_path
          FROM categories c1 WHERE c1.parent_id IS NULL
        UNION ALL
        SELECT c2.category_id, c2.parent_id, c2.name, c2.slug, 2, CONCAT(c1.name, ' › ', c2.name), c2.is_active,
               CONCAT(LPAD(c1.sort_order, 6, '0'), '.', LPAD(c1.category_id, 10, '0'), '/',
                      LPAD(c2.sort_order, 6, '0'), '.', LPAD(c2.category_id, 10, '0'))
          FROM categories c2 JOIN categories c1 ON c1.category_id = c2.parent_id
         WHERE c1.parent_id IS NULL
        UNION ALL
        SELECT c3.category_id, c3.parent_id, c3.name, c3.slug, 3, CONCAT(c1.name, ' › ', c2.name, ' › ', c3.name), c3.is_active,
               CONCAT(LPAD(c1.sort_order, 6, '0'), '.', LPAD(c1.category_id, 10, '0'), '/',
                      LPAD(c2.sort_order, 6, '0'), '.', LPAD(c2.category_id, 10, '0'), '/',
                      LPAD(c3.sort_order, 6, '0'), '.', LPAD(c3.category_id, 10, '0'))
          FROM categories c3
          JOIN categories c2 ON c2.category_id = c3.parent_id
          JOIN categories c1 ON c1.category_id = c2.parent_id
         WHERE c1.parent_id IS NULL
       ) t;

-- Danh sách sản phẩm đang bán (trang chủ / trang danh mục)
CREATE VIEW v_product_listing AS
SELECT p.product_id, p.title, p.price, p.is_negotiable, p.item_condition, p.status, p.thumbnail_url,
       p.location_text, p.latitude, p.longitude, p.view_count, p.favorite_count, p.created_at, p.expires_at,
       p.category_id, ct.full_path AS category_path,
       p.seller_id, u.full_name AS seller_name, u.avatar_url AS seller_avatar, u.rating_avg AS seller_rating, u.rating_count AS seller_rating_count
  FROM products p
  JOIN users u            ON u.user_id = p.seller_id
  JOIN v_category_tree ct ON ct.category_id = p.category_id
 WHERE p.status = 'SELLING' AND p.deleted_at IS NULL AND p.hidden_by_admin = 0 AND p.expires_at > NOW();

-- Chi tiết sản phẩm (ảnh lấy riêng từ bảng product_images)
CREATE VIEW v_product_detail AS
SELECT p.product_id, p.seller_id, p.category_id, p.title, p.description, p.price, p.is_negotiable, p.item_condition,
       p.status, p.hidden_by_admin, p.location_text, p.latitude, p.longitude, p.attributes, p.thumbnail_url,
       p.view_count, p.favorite_count, p.expires_at, p.sold_at, p.created_at, p.updated_at,
       ct.full_path AS category_path, u.full_name AS seller_name, u.avatar_url AS seller_avatar,
       u.rating_avg AS seller_rating, u.rating_count AS seller_rating_count,
       (SELECT COUNT(*) FROM product_images i WHERE i.product_id = p.product_id) AS image_count
  FROM products p
  JOIN users u            ON u.user_id = p.seller_id
  JOIN v_category_tree ct ON ct.category_id = p.category_id
 WHERE p.deleted_at IS NULL;

-- Hồ sơ công khai (KHÔNG chứa email, SĐT, mật khẩu)
CREATE VIEW v_user_public_profile AS
SELECT u.user_id, u.full_name, u.avatar_url, u.bio, u.faculty, d.university_name,
       u.rating_avg, u.rating_count, u.created_at AS member_since,
       (SELECT COUNT(*) FROM products p WHERE p.seller_id = u.user_id AND p.status = 'SELLING' AND p.deleted_at IS NULL) AS selling_count,
       (SELECT COUNT(*) FROM transactions t WHERE t.seller_id = u.user_id AND t.status = 'COMPLETED') AS sold_count,
       (SELECT COUNT(*) FROM transactions t WHERE t.buyer_id  = u.user_id AND t.status = 'COMPLETED') AS bought_count,
       (SELECT COUNT(*) FROM seller_follows f WHERE f.seller_id = u.user_id) AS follower_count
  FROM users u JOIN university_domains d ON d.domain_id = u.domain_id
 WHERE u.status = 'ACTIVE';

-- Hộp thư: mỗi cuộc trò chuyện + tin cuối + số tin chưa đọc của từng bên
CREATE VIEW v_conversation_summary AS
SELECT c.conversation_id, c.product_id, p.title AS product_title, p.thumbnail_url, p.price, p.status AS product_status,
       c.buyer_id, ub.full_name AS buyer_name, c.seller_id, us.full_name AS seller_name,
       c.last_message_at, lm.message_type AS last_message_type,
       CASE lm.message_type
            WHEN 'PRICE_OFFER' THEN CONCAT('Đề xuất giá ', REPLACE(FORMAT(lm.offered_price, 0), ',', '.'), 'đ')
            WHEN 'LOCATION'    THEN 'Đã chia sẻ một điểm hẹn'
            ELSE LEFT(lm.content, 80) END AS last_message_preview,
       (SELECT COUNT(*) FROM messages m WHERE m.conversation_id = c.conversation_id AND m.sender_id = c.seller_id AND m.status <> 'READ') AS buyer_unread,
       (SELECT COUNT(*) FROM messages m WHERE m.conversation_id = c.conversation_id AND m.sender_id = c.buyer_id  AND m.status <> 'READ') AS seller_unread
  FROM conversations c
  JOIN products p ON p.product_id = c.product_id
  JOIN users ub ON ub.user_id = c.buyer_id
  JOIN users us ON us.user_id = c.seller_id
  LEFT JOIN messages lm ON lm.message_id = (SELECT m2.message_id FROM messages m2
                                             WHERE m2.conversation_id = c.conversation_id
                                             ORDER BY m2.sent_at DESC, m2.message_id DESC LIMIT 1);

-- Chi tiết giao dịch (màn hình "Giao dịch của tôi")
CREATE VIEW v_transaction_detail AS
SELECT t.transaction_id, t.transaction_code, t.status, t.requested_at, t.confirmed_at, t.started_at, t.completed_at, t.cancelled_at,
       t.cancel_reason, t.listed_price, t.agreed_price, t.payment_method, t.meet_time,
       t.product_id, p.title AS product_title, p.thumbnail_url,
       t.buyer_id,  ub.full_name AS buyer_name,
       t.seller_id, us.full_name AS seller_name,
       t.meeting_point_id, mp.name AS meeting_point_name, mp.latitude AS meeting_latitude, mp.longitude AS meeting_longitude,
       (SELECT pay.status FROM payments pay WHERE pay.transaction_id = t.transaction_id ORDER BY pay.payment_id DESC LIMIT 1) AS payment_status,
       (t.buyer_completed_at IS NOT NULL)  AS buyer_confirmed_handover,
       (t.seller_completed_at IS NOT NULL) AS seller_confirmed_handover,
       EXISTS (SELECT 1 FROM reviews r WHERE r.transaction_id = t.transaction_id AND r.reviewer_id = t.buyer_id)  AS buyer_reviewed,
       EXISTS (SELECT 1 FROM reviews r WHERE r.transaction_id = t.transaction_id AND r.reviewer_id = t.seller_id) AS seller_reviewed
  FROM transactions t
  JOIN products p ON p.product_id = t.product_id
  JOIN users ub ON ub.user_id = t.buyer_id
  JOIN users us ON us.user_id = t.seller_id
  LEFT JOIN meeting_points mp ON mp.point_id = t.meeting_point_id;

-- Hàng đợi báo cáo cho Admin (ORDER BY other_reports_same_target DESC, created_at khi truy vấn)
CREATE VIEW v_admin_report_queue AS
SELECT r.report_id, r.status, r.reason, r.target_type, r.created_at,
       TIMESTAMPDIFF(HOUR, r.created_at, NOW()) AS waiting_hours,
       r.reporter_id, ur.full_name AS reporter_name,
       r.product_id, p.title AS product_title, p.status AS product_status,
       r.reported_user_id, uu.full_name AS reported_user_name,
       LEFT(r.description, 120) AS description_preview,
       (SELECT COUNT(*) FROM reports r2
         WHERE r2.report_id <> r.report_id AND r2.target_type = r.target_type
           AND r2.product_id <=> r.product_id
           AND r2.reported_user_id <=> r.reported_user_id) AS other_reports_same_target,
       r.handled_by
  FROM reports r
  JOIN users ur ON ur.user_id = r.reporter_id
  LEFT JOIN products p ON p.product_id = r.product_id
  LEFT JOIN users uu ON uu.user_id = r.reported_user_id
 WHERE r.status IN ('PENDING', 'REVIEWING');

-- Khoản thanh toán sandbox đã thu nhưng giao dịch bị hủy -> cần hoàn tiền
CREATE VIEW v_pending_refunds AS
SELECT pay.payment_id, pay.transaction_id, t.transaction_code, pay.amount, pay.paid_at, t.cancelled_at, t.cancel_reason,
       t.buyer_id, t.seller_id
  FROM payments pay JOIN transactions t ON t.transaction_id = pay.transaction_id
 WHERE pay.status = 'PAID' AND t.status = 'CANCELLED';

-- Số liệu tổng quan cho dashboard Admin (1 dòng)
CREATE VIEW v_admin_dashboard AS
SELECT
    (SELECT COUNT(*) FROM users)                                        AS users_total,
    (SELECT COUNT(*) FROM users WHERE status = 'ACTIVE')                AS users_active,
    (SELECT COUNT(*) FROM users WHERE status = 'UNVERIFIED')            AS users_unverified,
    (SELECT COUNT(*) FROM users WHERE status = 'LOCKED')                AS users_locked,
    (SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) AS users_new_7d,
    (SELECT COUNT(*) FROM products WHERE deleted_at IS NULL AND status = 'SELLING')  AS products_selling,
    (SELECT COUNT(*) FROM products WHERE deleted_at IS NULL AND status = 'RESERVED') AS products_reserved,
    (SELECT COUNT(*) FROM products WHERE deleted_at IS NULL AND status = 'SOLD')     AS products_sold,
    (SELECT COUNT(*) FROM products WHERE deleted_at IS NULL AND status = 'HIDDEN')   AS products_hidden,
    (SELECT COUNT(*) FROM transactions WHERE status = 'PENDING')        AS tx_pending,
    (SELECT COUNT(*) FROM transactions WHERE status IN ('CONFIRMED', 'IN_PROGRESS')) AS tx_in_progress,
    (SELECT COUNT(*) FROM transactions WHERE status = 'COMPLETED')      AS tx_completed,
    (SELECT COUNT(*) FROM transactions WHERE status = 'CANCELLED')      AS tx_cancelled,
    (SELECT IFNULL(SUM(agreed_price), 0) FROM transactions WHERE status = 'COMPLETED') AS gmv_completed,
    (SELECT COUNT(*) FROM reports WHERE status = 'PENDING')             AS reports_pending,
    (SELECT COUNT(*) FROM reports WHERE status = 'REVIEWING')           AS reports_reviewing,
    (SELECT COUNT(*) FROM v_pending_refunds)                            AS refunds_pending;

-- Thống kê giao dịch hoàn thành theo ngày (biểu đồ; ORDER BY stat_date DESC khi truy vấn)
CREATE VIEW v_admin_daily_stats AS
SELECT DATE(completed_at) AS stat_date, COUNT(*) AS completed_count, SUM(agreed_price) AS gmv
  FROM transactions WHERE status = 'COMPLETED' GROUP BY DATE(completed_at);
