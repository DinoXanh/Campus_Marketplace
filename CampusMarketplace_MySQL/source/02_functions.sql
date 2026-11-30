-- =====================================================================
--  02. HÀM TIỆN ÍCH + THỦ TỤC NỘI BỘ DÙNG CHUNG
--  Ngữ cảnh người thao tác: biến phiên @app_user_id (đặt bằng sp_as_user)
--  Cờ hệ thống: @app_system_job = 1 khi trigger/thủ tục nội bộ tự cập nhật
-- =====================================================================
DELIMITER $$

-- Bỏ dấu tiếng Việt + chữ thường (để tìm kiếm "giao trinh" khớp "giáo trình")
CREATE FUNCTION fn_vn_normalize(p_text LONGTEXT) RETURNS LONGTEXT
    DETERMINISTIC NO SQL
BEGIN
    DECLARE v_s    LONGTEXT    CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;
    DECLARE v_from VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT '@@VN_FROM@@';
    DECLARE v_to   VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT '@@VN_TO@@';
    DECLARE v_i    INT DEFAULT 1;
    IF p_text IS NULL THEN
        RETURN NULL;
    END IF;
    SET v_s = LOWER(p_text);
    WHILE v_i <= @@VN_N@@ DO
        SET v_s = REPLACE(v_s, SUBSTRING(v_from, v_i, 1), SUBSTRING(v_to, v_i, 1));
        SET v_i = v_i + 1;
    END WHILE;
    RETURN v_s;
END$$

-- Khoảng cách đường chim bay (km) giữa 2 toạ độ
CREATE FUNCTION fn_haversine_km(p_lat1 DECIMAL(9,6), p_lon1 DECIMAL(9,6), p_lat2 DECIMAL(9,6), p_lon2 DECIMAL(9,6))
    RETURNS DOUBLE
    DETERMINISTIC NO SQL
BEGIN
    RETURN 2 * 6371 * ASIN(LEAST(1, SQRT(
              POW(SIN(RADIANS(p_lat2 - p_lat1) / 2), 2) +
              COS(RADIANS(p_lat1)) * COS(RADIANS(p_lat2)) *
              POW(SIN(RADIANS(p_lon2 - p_lon1) / 2), 2))));
END$$

CREATE FUNCTION fn_is_admin(p_user_id BIGINT) RETURNS TINYINT(1)
    READS SQL DATA
BEGIN
    IF p_user_id IS NULL THEN
        RETURN 0;
    END IF;
    RETURN (SELECT COUNT(*) FROM users WHERE user_id = p_user_id AND role = 'ADMIN' AND status = 'ACTIVE');
END$$

CREATE FUNCTION fn_setting_int(p_key VARCHAR(80), p_default INT) RETURNS INT
    READS SQL DATA
BEGIN
    DECLARE v_val INT DEFAULT NULL;
    SELECT CAST(JSON_UNQUOTE(setting_value) AS SIGNED) INTO v_val FROM system_settings WHERE setting_key = p_key;
    RETURN IFNULL(v_val, p_default);
END$$

-- Đặt người thao tác hiện tại cho phiên làm việc (trigger dùng để phân quyền)
CREATE PROCEDURE sp_as_user(IN p_user_id BIGINT)
BEGIN
    SET @app_user_id = p_user_id;
    SET @app_system_job = NULL;
END$$

CREATE PROCEDURE sp_notify(IN p_user BIGINT, IN p_type VARCHAR(30), IN p_title VARCHAR(255), IN p_content VARCHAR(1000),
                           IN p_ref_type VARCHAR(30), IN p_ref_id BIGINT)
BEGIN
    INSERT INTO notifications (user_id, `type`, title, content, ref_type, ref_id)
    VALUES (p_user, p_type, LEFT(p_title, 150), LEFT(IFNULL(p_content, ''), 500), p_ref_type, p_ref_id);
END$$

CREATE PROCEDURE sp_admin_log(IN p_admin BIGINT, IN p_action VARCHAR(30), IN p_target_type VARCHAR(30), IN p_target_id BIGINT,
                              IN p_detail LONGTEXT, IN p_report BIGINT, IN p_ip VARCHAR(45))
BEGIN
    INSERT INTO admin_logs (admin_id, action, target_type, target_id, report_id, detail, ip_address)
    VALUES (p_admin, p_action, p_target_type, p_target_id, p_report, IFNULL(p_detail, '{}'), p_ip);
END$$

-- Cập nhật điểm uy tín của người dùng (gọi từ trigger của reviews)
CREATE PROCEDURE sp_i_refresh_rating(IN p_user BIGINT)
BEGIN
    DECLARE v_prev INT DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        SET @app_system_job = v_prev;
        RESIGNAL;
    END;
    SET v_prev = @app_system_job;
    SET @app_system_job = 1;
    UPDATE users
       SET rating_avg   = IFNULL((SELECT ROUND(AVG(rating), 2) FROM reviews WHERE reviewee_id = p_user), 0),
           rating_count = (SELECT COUNT(*) FROM reviews WHERE reviewee_id = p_user)
     WHERE user_id = p_user;
    SET @app_system_job = v_prev;
END$$

-- Đổi trạng thái sản phẩm do giao dịch (gọi từ trigger của transactions)
CREATE PROCEDURE sp_i_product_reserve(IN p_product BIGINT)
BEGIN
    DECLARE v_prev INT DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        SET @app_system_job = v_prev;
        RESIGNAL;
    END;
    SET v_prev = @app_system_job;
    SET @app_system_job = 1;
    UPDATE products SET status = 'RESERVED' WHERE product_id = p_product AND status = 'SELLING';
    SET @app_system_job = v_prev;
END$$

CREATE PROCEDURE sp_i_product_sold(IN p_product BIGINT)
BEGIN
    DECLARE v_prev INT DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        SET @app_system_job = v_prev;
        RESIGNAL;
    END;
    SET v_prev = @app_system_job;
    SET @app_system_job = 1;
    UPDATE products SET status = 'SOLD' WHERE product_id = p_product AND status IN ('RESERVED', 'SELLING');
    SET @app_system_job = v_prev;
END$$

CREATE PROCEDURE sp_i_product_release(IN p_product BIGINT, IN p_relist TINYINT)
BEGIN
    DECLARE v_prev INT DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        SET @app_system_job = v_prev;
        RESIGNAL;
    END;
    SET v_prev = @app_system_job;
    SET @app_system_job = 1;
    IF p_relist = 1 THEN
        UPDATE products SET status = 'SELLING'
         WHERE product_id = p_product AND status = 'RESERVED' AND deleted_at IS NULL AND hidden_by_admin = 0;
    ELSE
        UPDATE products SET status = 'HIDDEN' WHERE product_id = p_product AND status = 'RESERVED';
    END IF;
    SET @app_system_job = v_prev;
END$$

-- Hủy mọi yêu cầu mua đang chờ của một sản phẩm (khi bán/ẩn/xóa sản phẩm)
CREATE PROCEDURE sp_i_cancel_pending(IN p_product BIGINT, IN p_reason VARCHAR(255))
BEGIN
    UPDATE transactions
       SET status = 'CANCELLED', cancelled_by = seller_id, cancel_reason = p_reason, relist_on_cancel = 0
     WHERE product_id = p_product AND status = 'PENDING';
END$$

DELIMITER ;
