-- =====================================================================
--  04. STORED PROCEDURE - mỗi thủ tục = 1 use case (API ở tầng CSDL)
--  Quy ước: tham số bắt đầu p_, tham số trả về bắt đầu o_ (OUT).
--  Thủ tục tự mở và đóng transaction (START TRANSACTION ... COMMIT), lỗi thì ROLLBACK
--  và ném lại lỗi (SQLSTATE 45000 + thông báo tiếng Việt).
--  => Đừng gọi trong transaction của riêng bạn (PDO::beginTransaction).
-- =====================================================================
DELIMITER $$

-- ---------------------------------------------------------------------
-- Thủ tục nội bộ (không tự mở transaction)
-- ---------------------------------------------------------------------
CREATE PROCEDURE sp_i_require_admin(IN p_admin BIGINT)
BEGIN
    IF fn_is_admin(p_admin) = 0 THEN
        RAISE 'Chỉ quản trị viên đang hoạt động mới thực hiện được thao tác này';
    END IF;
    CALL sp_as_user(p_admin);
END$$

-- Khóa dòng giao dịch, kiểm tra quyền của người thao tác (p_who: ANY | BUYER | SELLER)
CREATE PROCEDURE sp_i_tx_party(IN p_tx BIGINT, IN p_user BIGINT, IN p_who VARCHAR(10),
                               OUT o_product BIGINT, OUT o_buyer BIGINT, OUT o_seller BIGINT, OUT o_status VARCHAR(20),
                               OUT o_conv BIGINT, OUT o_code VARCHAR(30), OUT o_method VARCHAR(20), OUT o_price DECIMAL(12,0))
BEGIN
    SET o_product = NULL; SET o_buyer = NULL; SET o_seller = NULL; SET o_status = NULL;
    SET o_conv = NULL; SET o_code = NULL; SET o_method = NULL; SET o_price = NULL;
    SELECT product_id, buyer_id, seller_id, status, conversation_id, transaction_code, payment_method, agreed_price
      INTO o_product, o_buyer, o_seller, o_status, o_conv, o_code, o_method, o_price
      FROM transactions WHERE transaction_id = p_tx FOR UPDATE;
    IF o_buyer IS NULL THEN
        RAISE 'Giao dịch không tồn tại';
    END IF;
    IF p_who = 'SELLER' AND o_seller <> p_user THEN
        RAISE 'Chỉ người bán mới được thực hiện thao tác này';
    END IF;
    IF p_who = 'BUYER' AND o_buyer <> p_user THEN
        RAISE 'Chỉ người mua mới được thực hiện thao tác này';
    END IF;
    IF p_user <> o_buyer AND p_user <> o_seller THEN
        RAISE 'Bạn không tham gia giao dịch này';
    END IF;
    CALL sp_as_user(p_user);
END$$

CREATE PROCEDURE sp_i_get_or_create_conversation(IN p_product BIGINT, IN p_buyer BIGINT, OUT o_id BIGINT)
BEGIN
    DECLARE v_seller BIGINT DEFAULT NULL;
    SET o_id = NULL;
    CALL sp_as_user(p_buyer);
    SELECT conversation_id INTO o_id FROM conversations WHERE product_id = p_product AND buyer_id = p_buyer;
    IF o_id IS NULL THEN
        SELECT seller_id INTO v_seller FROM products WHERE product_id = p_product;
        IF v_seller IS NULL THEN
            RAISE 'Sản phẩm không tồn tại';
        END IF;
        INSERT INTO conversations (product_id, buyer_id, seller_id) VALUES (p_product, p_buyer, v_seller);
        SET o_id = LAST_INSERT_ID();
    END IF;
END$$

CREATE PROCEDURE sp_i_hide_product(IN p_admin BIGINT, IN p_product BIGINT, IN p_reason VARCHAR(255), IN p_report BIGINT)
BEGIN
    DECLARE v_seller BIGINT DEFAULT NULL;
    CALL sp_i_require_admin(p_admin);
    IF TRIM(IFNULL(p_reason, '')) = '' THEN
        RAISE 'Cần nhập lý do ẩn bài đăng';
    END IF;
    UPDATE products SET status = 'HIDDEN', hidden_by_admin = 1, admin_hidden_reason = p_reason
     WHERE product_id = p_product AND deleted_at IS NULL AND status IN ('SELLING', 'HIDDEN', 'EXPIRED');
    IF ROW_COUNT() = 0 THEN
        RAISE 'Không thể ẩn bài đăng này (không tồn tại, đã bán hoặc đang giữ chỗ)';
    END IF;
    CALL sp_i_cancel_pending(p_product, 'Sản phẩm không còn khả dụng');
    SELECT seller_id INTO v_seller FROM products WHERE product_id = p_product;
    CALL sp_notify(v_seller, 'PRODUCT_UPDATE', 'Bài đăng của bạn đã bị ẩn', p_reason, 'PRODUCT', p_product);
    CALL sp_admin_log(p_admin, 'HIDE_PRODUCT', 'PRODUCT', p_product, JSON_OBJECT('reason', p_reason), p_report, NULL);
END$$

CREATE PROCEDURE sp_i_lock_user(IN p_admin BIGINT, IN p_user BIGINT, IN p_reason VARCHAR(255), IN p_report BIGINT)
BEGIN
    DECLARE v_role VARCHAR(10) DEFAULT NULL;
    CALL sp_i_require_admin(p_admin);
    IF p_user = p_admin THEN
        RAISE 'Không thể tự khóa tài khoản của mình';
    END IF;
    IF TRIM(IFNULL(p_reason, '')) = '' THEN
        RAISE 'Cần nhập lý do khóa tài khoản';
    END IF;
    SELECT role INTO v_role FROM users WHERE user_id = p_user;
    IF v_role = 'ADMIN' THEN
        RAISE 'Không thể khóa tài khoản quản trị viên khác';
    END IF;
    UPDATE users SET status = 'LOCKED', locked_reason = p_reason, locked_by = p_admin, locked_at = NOW()
     WHERE user_id = p_user AND status <> 'LOCKED';
    IF ROW_COUNT() = 0 THEN
        RAISE 'Tài khoản không tồn tại hoặc đã bị khóa';
    END IF;
    CALL sp_admin_log(p_admin, 'LOCK_USER', 'USER', p_user, JSON_OBJECT('reason', p_reason), p_report, NULL);
END$$

-- ---------------------------------------------------------------------
-- A. TÀI KHOẢN
-- ---------------------------------------------------------------------
CREATE PROCEDURE sp_create_verification_token(IN p_user BIGINT, IN p_type VARCHAR(20), IN p_token_hash VARCHAR(255),
                                              IN p_ttl_hours INT, OUT o_token_id BIGINT)
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    -- vô hiệu các mã cũ chưa dùng cùng loại
    UPDATE verification_tokens SET used_at = NOW()
     WHERE user_id = p_user AND token_type = p_type AND used_at IS NULL;
    INSERT INTO verification_tokens (user_id, token_type, token_hash, expires_at)
    VALUES (p_user, p_type, p_token_hash,
            DATE_ADD(NOW(), INTERVAL IFNULL(p_ttl_hours, fn_setting_int('verification_ttl_hours', 24)) HOUR));
    SET o_token_id = LAST_INSERT_ID();
    COMMIT;
END$$

CREATE PROCEDURE sp_verify_email(IN p_token_hash VARCHAR(255), OUT o_user_id BIGINT)
BEGIN
    DECLARE v_tid BIGINT DEFAULT NULL;
    DECLARE v_used DATETIME DEFAULT NULL;
    DECLARE v_exp DATETIME DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    SET o_user_id = NULL;
    SELECT token_id, user_id, used_at, expires_at INTO v_tid, o_user_id, v_used, v_exp
      FROM verification_tokens WHERE token_hash = p_token_hash AND token_type = 'VERIFY_EMAIL' FOR UPDATE;
    IF v_tid IS NULL OR v_used IS NOT NULL OR v_exp < NOW() THEN
        RAISE 'Mã xác thực không hợp lệ hoặc đã hết hạn';
    END IF;
    UPDATE verification_tokens SET used_at = NOW() WHERE token_id = v_tid;
    UPDATE users SET email_verified_at = IFNULL(email_verified_at, NOW()),
                     status = IF(status = 'UNVERIFIED', 'ACTIVE', status)
     WHERE user_id = o_user_id;
    COMMIT;
END$$

CREATE PROCEDURE sp_reset_password(IN p_token_hash VARCHAR(255), IN p_new_password_hash VARCHAR(255), OUT o_user_id BIGINT)
BEGIN
    DECLARE v_tid BIGINT DEFAULT NULL;
    DECLARE v_used DATETIME DEFAULT NULL;
    DECLARE v_exp DATETIME DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    SET o_user_id = NULL;
    SELECT token_id, user_id, used_at, expires_at INTO v_tid, o_user_id, v_used, v_exp
      FROM verification_tokens WHERE token_hash = p_token_hash AND token_type = 'RESET_PASSWORD' FOR UPDATE;
    IF v_tid IS NULL OR v_used IS NOT NULL OR v_exp < NOW() THEN
        RAISE 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn';
    END IF;
    UPDATE verification_tokens SET used_at = NOW() WHERE token_id = v_tid;
    UPDATE users SET password_hash = p_new_password_hash, failed_login_attempts = 0, login_locked_until = NULL
     WHERE user_id = o_user_id;
    UPDATE refresh_tokens SET revoked_at = NOW() WHERE user_id = o_user_id AND revoked_at IS NULL;
    COMMIT;
END$$

-- Gọi sau khi API đã kiểm tra mật khẩu SAI; o_locked_until NULL nếu chưa bị khóa tạm
CREATE PROCEDURE sp_login_failed(IN p_user BIGINT, OUT o_locked_until DATETIME)
BEGIN
    DECLARE v_attempts INT DEFAULT 0;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    SET o_locked_until = NULL;
    UPDATE users SET failed_login_attempts = failed_login_attempts + 1 WHERE user_id = p_user;
    SELECT failed_login_attempts INTO v_attempts FROM users WHERE user_id = p_user;
    IF v_attempts >= fn_setting_int('login_max_attempts', 5) THEN
        SET o_locked_until = DATE_ADD(NOW(), INTERVAL fn_setting_int('login_lock_minutes', 15) MINUTE);
        UPDATE users SET login_locked_until = o_locked_until WHERE user_id = p_user;
    END IF;
    COMMIT;
END$$

CREATE PROCEDURE sp_login_success(IN p_user BIGINT)
BEGIN
    UPDATE users SET failed_login_attempts = 0, login_locked_until = NULL, last_login_at = NOW() WHERE user_id = p_user;
END$$

-- ---------------------------------------------------------------------
-- B. SẢN PHẨM
-- ---------------------------------------------------------------------
-- p_images: mảng JSON [{"url":"...","size":123456,"mime":"image/jpeg","width":800,"height":600,"primary":true}, ...]
CREATE PROCEDURE sp_post_product(IN p_seller BIGINT, IN p_category BIGINT, IN p_title VARCHAR(200), IN p_description VARCHAR(5000),
                                 IN p_price DECIMAL(12,0), IN p_condition VARCHAR(10), IN p_negotiable TINYINT,
                                 IN p_location VARCHAR(255), IN p_lat DECIMAL(9,6), IN p_lng DECIMAL(9,6),
                                 IN p_attributes LONGTEXT, IN p_images LONGTEXT, OUT o_product_id BIGINT)
BEGIN
    DECLARE v_i INT DEFAULT 0;
    DECLARE v_n INT DEFAULT 0;
    DECLARE v_path VARCHAR(40);
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    CALL sp_as_user(p_seller);
    START TRANSACTION;
    INSERT INTO products (seller_id, category_id, title, description, price, item_condition, is_negotiable,
                          location_text, latitude, longitude, attributes, expires_at)
    VALUES (p_seller, p_category, p_title, IFNULL(p_description, ''), p_price, p_condition, IFNULL(p_negotiable, 1),
            p_location, p_lat, p_lng, IFNULL(p_attributes, '{}'),
            DATE_ADD(NOW(), INTERVAL fn_setting_int('product_ttl_days', 30) DAY));
    SET o_product_id = LAST_INSERT_ID();
    SET v_n = IFNULL(JSON_LENGTH(p_images), 0);
    WHILE v_i < v_n DO
        SET v_path = CONCAT('$[', v_i, ']');
        INSERT INTO product_images (product_id, image_url, is_primary, sort_order, mime_type, file_size_bytes, width, height)
        VALUES (o_product_id,
                JSON_UNQUOTE(JSON_EXTRACT(p_images, CONCAT(v_path, '.url'))),
                IF(JSON_UNQUOTE(JSON_EXTRACT(p_images, CONCAT(v_path, '.primary'))) = 'true', 1, 0),
                v_i,
                IFNULL(JSON_UNQUOTE(JSON_EXTRACT(p_images, CONCAT(v_path, '.mime'))), 'image/jpeg'),
                CAST(JSON_UNQUOTE(JSON_EXTRACT(p_images, CONCAT(v_path, '.size'))) AS SIGNED),
                CAST(JSON_UNQUOTE(JSON_EXTRACT(p_images, CONCAT(v_path, '.width'))) AS SIGNED),
                CAST(JSON_UNQUOTE(JSON_EXTRACT(p_images, CONCAT(v_path, '.height'))) AS SIGNED));
        SET v_i = v_i + 1;
    END WHILE;
    COMMIT;
END$$

-- Ẩn/hiện, đã bán... (chủ bài đăng). p_status: SELLING | RESERVED | SOLD | HIDDEN | EXPIRED
CREATE PROCEDURE sp_set_product_status(IN p_user BIGINT, IN p_product BIGINT, IN p_status VARCHAR(10))
BEGIN
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    CALL sp_as_user(p_user);
    START TRANSACTION;
    SELECT seller_id INTO v_seller FROM products WHERE product_id = p_product AND deleted_at IS NULL FOR UPDATE;
    IF v_seller IS NULL THEN
        RAISE 'Bài đăng không tồn tại';
    END IF;
    IF v_seller <> p_user THEN
        RAISE 'Bạn không phải chủ sở hữu bài đăng này';
    END IF;
    IF p_status = 'SOLD' THEN
        CALL sp_i_cancel_pending(p_product, 'Sản phẩm không còn khả dụng');
    END IF;
    UPDATE products SET status = p_status WHERE product_id = p_product;
    COMMIT;
END$$

CREATE PROCEDURE sp_renew_product(IN p_user BIGINT, IN p_product BIGINT, OUT o_expires_at DATETIME)
BEGIN
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE v_status VARCHAR(20) DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    CALL sp_as_user(p_user);
    START TRANSACTION;
    SELECT seller_id, status INTO v_seller, v_status FROM products WHERE product_id = p_product AND deleted_at IS NULL FOR UPDATE;
    IF v_seller IS NULL OR v_seller <> p_user THEN
        RAISE 'Bạn không phải chủ sở hữu bài đăng này';
    END IF;
    SET o_expires_at = DATE_ADD(NOW(), INTERVAL fn_setting_int('product_ttl_days', 30) DAY);
    IF v_status IN ('EXPIRED', 'HIDDEN') THEN
        UPDATE products SET status = 'SELLING', expires_at = o_expires_at WHERE product_id = p_product;
    ELSEIF v_status = 'SELLING' THEN
        UPDATE products SET expires_at = o_expires_at WHERE product_id = p_product;
    ELSE
        RAISE CONCAT('Không thể gia hạn bài đăng ở trạng thái ', v_status);
    END IF;
    COMMIT;
END$$

CREATE PROCEDURE sp_delete_product(IN p_user BIGINT, IN p_product BIGINT)
BEGIN
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    CALL sp_as_user(p_user);
    START TRANSACTION;
    SELECT seller_id INTO v_seller FROM products WHERE product_id = p_product AND deleted_at IS NULL FOR UPDATE;
    IF v_seller IS NULL THEN
        RAISE 'Bài đăng không tồn tại';
    END IF;
    IF v_seller <> p_user AND fn_is_admin(p_user) = 0 THEN
        RAISE 'Bạn không phải chủ sở hữu bài đăng này';
    END IF;
    CALL sp_i_cancel_pending(p_product, 'Sản phẩm không còn khả dụng');
    UPDATE products SET deleted_at = NOW() WHERE product_id = p_product;
    IF v_seller <> p_user THEN
        CALL sp_admin_log(p_user, 'DELETE_PRODUCT', 'PRODUCT', p_product, NULL, NULL, NULL);
    END IF;
    COMMIT;
END$$

CREATE PROCEDURE sp_set_primary_image(IN p_user BIGINT, IN p_image BIGINT)
BEGIN
    DECLARE v_product BIGINT DEFAULT NULL;
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    CALL sp_as_user(p_user);
    START TRANSACTION;
    SELECT i.product_id, p.seller_id INTO v_product, v_seller
      FROM product_images i JOIN products p ON p.product_id = i.product_id WHERE i.image_id = p_image;
    IF v_product IS NULL THEN
        RAISE 'Ảnh không tồn tại';
    END IF;
    IF v_seller <> p_user THEN
        RAISE 'Bạn không phải chủ sở hữu bài đăng này';
    END IF;
    UPDATE product_images SET is_primary = 0 WHERE product_id = v_product AND is_primary = 1;
    UPDATE product_images SET is_primary = 1 WHERE image_id = p_image;
    COMMIT;
END$$

CREATE PROCEDURE sp_delete_product_image(IN p_user BIGINT, IN p_image BIGINT)
BEGIN
    DECLARE v_product BIGINT DEFAULT NULL;
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE v_was_primary TINYINT DEFAULT 0;
    DECLARE v_next BIGINT DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    CALL sp_as_user(p_user);
    START TRANSACTION;
    SELECT i.product_id, p.seller_id, i.is_primary INTO v_product, v_seller, v_was_primary
      FROM product_images i JOIN products p ON p.product_id = i.product_id WHERE i.image_id = p_image;
    IF v_product IS NULL THEN
        RAISE 'Ảnh không tồn tại';
    END IF;
    IF v_seller <> p_user THEN
        RAISE 'Bạn không phải chủ sở hữu bài đăng này';
    END IF;
    DELETE FROM product_images WHERE image_id = p_image;
    IF v_was_primary = 1 THEN
        SELECT image_id INTO v_next FROM product_images WHERE product_id = v_product ORDER BY sort_order, image_id LIMIT 1;
        IF v_next IS NOT NULL THEN
            UPDATE product_images SET is_primary = 1 WHERE image_id = v_next;
        END IF;
    END IF;
    COMMIT;
END$$

-- Thêm/bỏ yêu thích; o_is_favorite = 1 nếu vừa thêm, 0 nếu vừa bỏ
CREATE PROCEDURE sp_toggle_favorite(IN p_user BIGINT, IN p_product BIGINT, OUT o_is_favorite TINYINT)
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    CALL sp_as_user(p_user);
    START TRANSACTION;
    DELETE FROM favorites WHERE user_id = p_user AND product_id = p_product;
    IF ROW_COUNT() > 0 THEN
        SET o_is_favorite = 0;
    ELSE
        INSERT INTO favorites (user_id, product_id) VALUES (p_user, p_product);
        SET o_is_favorite = 1;
    END IF;
    COMMIT;
END$$

-- Ghi nhận lượt xem (p_user có thể NULL nếu khách chưa đăng nhập)
CREATE PROCEDURE sp_record_view(IN p_user BIGINT, IN p_product BIGINT)
BEGIN
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    SELECT seller_id INTO v_seller FROM products WHERE product_id = p_product AND deleted_at IS NULL;
    IF v_seller IS NOT NULL AND (p_user IS NULL OR v_seller <> p_user) THEN
        START TRANSACTION;
        UPDATE products SET view_count = view_count + 1 WHERE product_id = p_product;
        IF p_user IS NOT NULL THEN
            INSERT INTO view_history (user_id, product_id) VALUES (p_user, p_product)
            ON DUPLICATE KEY UPDATE view_count = view_count + 1, last_viewed_at = NOW();
        END IF;
        COMMIT;
    END IF;
END$$

CREATE PROCEDURE sp_log_search(IN p_user BIGINT, IN p_keyword VARCHAR(200), IN p_filters LONGTEXT, IN p_result_count INT)
BEGIN
    DECLARE v_kw VARCHAR(200) DEFAULT NULL;
    DECLARE v_filters LONGTEXT DEFAULT NULL;
    SET v_kw = NULLIF(TRIM(IFNULL(p_keyword, '')), '');
    SET v_filters = IFNULL(p_filters, '{}');
    IF v_kw IS NOT NULL OR JSON_LENGTH(v_filters) > 0 THEN
        INSERT INTO search_history (user_id, keyword, filters, result_count) VALUES (p_user, v_kw, v_filters, p_result_count);
    END IF;
END$$

-- ---------------------------------------------------------------------
-- C. TÌM KIẾM / LỌC / SẮP XẾP / PHÂN TRANG  (trả về một bảng kết quả)
--   p_conditions: chuỗi cách nhau bởi dấu phẩy, vd 'NEW,LIKE_NEW'  (NULL = tất cả)
--   p_statuses  : vd 'SELLING' (mặc định) hoặc 'SELLING,RESERVED'
--   p_sort      : newest | price_asc | price_desc | distance | popular | relevance
--   Từ khóa: tối đa 5 từ, không phân biệt dấu/hoa thường, mọi từ đều phải xuất hiện
-- ---------------------------------------------------------------------
CREATE PROCEDURE sp_search_products(IN p_keyword VARCHAR(200), IN p_category BIGINT,
                                    IN p_min_price DECIMAL(12,0), IN p_max_price DECIMAL(12,0),
                                    IN p_conditions VARCHAR(100), IN p_statuses VARCHAR(100),
                                    IN p_lat DECIMAL(9,6), IN p_lng DECIMAL(9,6), IN p_max_distance_km DOUBLE,
                                    IN p_seller BIGINT, IN p_sort VARCHAR(20), IN p_limit INT, IN p_offset INT)
    READS SQL DATA
BEGIN
    DECLARE v_kw VARCHAR(400) DEFAULT '';
    DECLARE v_n INT DEFAULT 0;
    DECLARE t1 VARCHAR(100) DEFAULT NULL;
    DECLARE t2 VARCHAR(100) DEFAULT NULL;
    DECLARE t3 VARCHAR(100) DEFAULT NULL;
    DECLARE t4 VARCHAR(100) DEFAULT NULL;
    DECLARE t5 VARCHAR(100) DEFAULT NULL;
    DECLARE v_limit INT DEFAULT 20;
    DECLARE v_offset INT DEFAULT 0;
    DECLARE v_statuses VARCHAR(100) DEFAULT 'SELLING';
    DECLARE v_bs CHAR(1) DEFAULT CHAR(92);

    SET v_kw = TRIM(IFNULL(fn_vn_normalize(p_keyword), ''));
    WHILE INSTR(v_kw, '  ') > 0 DO
        SET v_kw = REPLACE(v_kw, '  ', ' ');
    END WHILE;
    -- thoát ký tự đặc biệt của LIKE
    SET v_kw = REPLACE(v_kw, v_bs, CONCAT(v_bs, v_bs));
    SET v_kw = REPLACE(v_kw, '%', CONCAT(v_bs, '%'));
    SET v_kw = REPLACE(v_kw, '_', CONCAT(v_bs, '_'));
    IF v_kw <> '' THEN
        SET v_n = 1 + CHAR_LENGTH(v_kw) - CHAR_LENGTH(REPLACE(v_kw, ' ', ''));
        SET t1 = SUBSTRING_INDEX(SUBSTRING_INDEX(v_kw, ' ', 1), ' ', -1);
        IF v_n >= 2 THEN SET t2 = SUBSTRING_INDEX(SUBSTRING_INDEX(v_kw, ' ', 2), ' ', -1); END IF;
        IF v_n >= 3 THEN SET t3 = SUBSTRING_INDEX(SUBSTRING_INDEX(v_kw, ' ', 3), ' ', -1); END IF;
        IF v_n >= 4 THEN SET t4 = SUBSTRING_INDEX(SUBSTRING_INDEX(v_kw, ' ', 4), ' ', -1); END IF;
        IF v_n >= 5 THEN SET t5 = SUBSTRING_INDEX(SUBSTRING_INDEX(v_kw, ' ', 5), ' ', -1); END IF;
    END IF;

    IF p_limit IS NULL OR p_limit < 1 THEN SET v_limit = 20; ELSEIF p_limit > 100 THEN SET v_limit = 100; ELSE SET v_limit = p_limit; END IF;
    SET v_offset = GREATEST(IFNULL(p_offset, 0), 0);
    SET v_statuses = IFNULL(p_statuses, 'SELLING');

    SELECT b.product_id, b.title, b.price, b.item_condition, b.status, b.thumbnail_url, b.category_id, b.category_name,
           b.seller_id, b.seller_name, b.seller_rating, b.location_text, b.dist AS distance_km,
           b.favorite_count, b.created_at, COUNT(*) OVER () AS total_count
      FROM (
            SELECT p.product_id, p.title, p.price, p.item_condition, p.status, p.thumbnail_url, p.category_id,
                   c.name AS category_name, p.seller_id, u.full_name AS seller_name, u.rating_avg AS seller_rating,
                   p.location_text, p.favorite_count, p.created_at,
                   IF(p_lat IS NOT NULL AND p_lng IS NOT NULL AND p.latitude IS NOT NULL,
                      fn_haversine_km(p_lat, p_lng, p.latitude, p.longitude), NULL) AS dist,
                   IF(v_kw <> '' AND fn_vn_normalize(p.title) LIKE CONCAT('%', v_kw, '%'), 1, 0) AS rel
              FROM products p
              JOIN users u ON u.user_id = p.seller_id
              JOIN categories c ON c.category_id = p.category_id
             WHERE p.deleted_at IS NULL
               AND p.hidden_by_admin = 0
               AND FIND_IN_SET(p.status, v_statuses) > 0
               AND (p.status <> 'SELLING' OR p.expires_at > NOW())
               AND (p_category IS NULL OR p.category_id = p_category
                    OR p.category_id IN (SELECT c2.category_id FROM categories c2 WHERE c2.parent_id = p_category)
                    OR p.category_id IN (SELECT c3.category_id FROM categories c3
                                           JOIN categories c2b ON c2b.category_id = c3.parent_id
                                          WHERE c2b.parent_id = p_category))
               AND (p_min_price IS NULL OR p.price >= p_min_price)
               AND (p_max_price IS NULL OR p.price <= p_max_price)
               AND (p_conditions IS NULL OR FIND_IN_SET(p.item_condition, p_conditions) > 0)
               AND (p_seller IS NULL OR p.seller_id = p_seller)
               AND (t1 IS NULL OR p.search_text LIKE CONCAT('%', t1, '%'))
               AND (t2 IS NULL OR p.search_text LIKE CONCAT('%', t2, '%'))
               AND (t3 IS NULL OR p.search_text LIKE CONCAT('%', t3, '%'))
               AND (t4 IS NULL OR p.search_text LIKE CONCAT('%', t4, '%'))
               AND (t5 IS NULL OR p.search_text LIKE CONCAT('%', t5, '%'))
           ) b
     WHERE p_max_distance_km IS NULL OR (b.dist IS NOT NULL AND b.dist <= p_max_distance_km)
     ORDER BY CASE WHEN p_sort = 'price_asc'  THEN b.price END ASC,
              CASE WHEN p_sort = 'price_desc' THEN b.price END DESC,
              CASE WHEN p_sort = 'distance'   THEN (b.dist IS NULL) END ASC,
              CASE WHEN p_sort = 'distance'   THEN b.dist END ASC,
              CASE WHEN p_sort = 'popular'    THEN b.favorite_count END DESC,
              CASE WHEN p_sort = 'relevance'  THEN b.rel END DESC,
              b.created_at DESC, b.product_id DESC
     LIMIT v_limit OFFSET v_offset;
END$$

-- ---------------------------------------------------------------------
-- D. CHAT
-- ---------------------------------------------------------------------
CREATE PROCEDURE sp_get_or_create_conversation(IN p_product BIGINT, IN p_buyer BIGINT, OUT o_conversation_id BIGINT)
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    CALL sp_i_get_or_create_conversation(p_product, p_buyer, o_conversation_id);
    COMMIT;
END$$

-- p_type: TEXT | PRICE_OFFER | LOCATION
CREATE PROCEDURE sp_send_message(IN p_conversation BIGINT, IN p_sender BIGINT, IN p_type VARCHAR(20), IN p_content VARCHAR(2000),
                                 IN p_offered_price DECIMAL(12,0), IN p_meeting_point BIGINT, OUT o_message_id BIGINT)
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    CALL sp_as_user(p_sender);
    START TRANSACTION;
    INSERT INTO messages (conversation_id, sender_id, message_type, content, offered_price, meeting_point_id)
    VALUES (p_conversation, p_sender, IFNULL(p_type, 'TEXT'), p_content, p_offered_price, p_meeting_point);
    SET o_message_id = LAST_INSERT_ID();
    COMMIT;
END$$

-- Đánh dấu đã đọc mọi tin nhắn của đối phương; o_count = số tin vừa đánh dấu
CREATE PROCEDURE sp_mark_conversation_read(IN p_conversation BIGINT, IN p_user BIGINT, OUT o_count INT)
BEGIN
    DECLARE v_member INT DEFAULT 0;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    SELECT COUNT(*) INTO v_member FROM conversations
     WHERE conversation_id = p_conversation AND (buyer_id = p_user OR seller_id = p_user);
    IF v_member = 0 THEN
        RAISE 'Chỉ thành viên cuộc trò chuyện mới được đọc nội dung chat';
    END IF;
    UPDATE messages SET status = 'READ', read_at = NOW()
     WHERE conversation_id = p_conversation AND sender_id <> p_user AND status <> 'READ';
    SET o_count = ROW_COUNT();
    UPDATE notifications SET is_read = 1
     WHERE user_id = p_user AND `type` = 'NEW_MESSAGE' AND ref_type = 'CONVERSATION'
       AND ref_id = p_conversation AND is_read = 0;
    COMMIT;
END$$

-- ---------------------------------------------------------------------
-- E. GIAO DỊCH
-- ---------------------------------------------------------------------
-- p_method: CASH | BANK_TRANSFER | SANDBOX ; p_offer NULL = mua đúng giá niêm yết
CREATE PROCEDURE sp_request_purchase(IN p_product BIGINT, IN p_buyer BIGINT, IN p_offer DECIMAL(12,0),
                                     IN p_method VARCHAR(20), IN p_note VARCHAR(500), OUT o_transaction_id BIGINT)
BEGIN
    DECLARE v_conv BIGINT DEFAULT NULL;
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE v_price DECIMAL(12,0) DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    SELECT seller_id, price INTO v_seller, v_price FROM products WHERE product_id = p_product AND deleted_at IS NULL;
    IF v_seller IS NULL THEN
        RAISE 'Sản phẩm không tồn tại hoặc đã bị xóa';
    END IF;
    -- Chặn người bán mua bài của mình TRƯỚC khi tạo hội thoại, nếu không trigger hội thoại
    -- sẽ trả lời "Không thể nhắn tin cho chính mình" và che mất thông báo nghiệp vụ đúng.
    IF v_seller = p_buyer THEN
        RAISE 'Không thể mua sản phẩm của chính mình';
    END IF;
    CALL sp_i_get_or_create_conversation(p_product, p_buyer, v_conv);
    INSERT INTO transactions (product_id, buyer_id, seller_id, conversation_id, listed_price, agreed_price, payment_method, buyer_note)
    VALUES (p_product, p_buyer, v_seller, v_conv, v_price, IFNULL(p_offer, v_price), IFNULL(p_method, 'CASH'), p_note);
    SET o_transaction_id = LAST_INSERT_ID();
    COMMIT;
END$$

-- Người bán xác nhận: sản phẩm chuyển sang RESERVED, các yêu cầu chờ khác bị từ chối tự động
CREATE PROCEDURE sp_confirm_transaction(IN p_tx BIGINT, IN p_seller BIGINT, IN p_meeting_point BIGINT, IN p_meet_time DATETIME)
BEGIN
    DECLARE v_product BIGINT; DECLARE v_buyer BIGINT; DECLARE v_seller BIGINT; DECLARE v_status VARCHAR(20);
    DECLARE v_conv BIGINT; DECLARE v_code VARCHAR(30); DECLARE v_method VARCHAR(20); DECLARE v_price DECIMAL(12,0);
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    CALL sp_i_tx_party(p_tx, p_seller, 'SELLER', v_product, v_buyer, v_seller, v_status, v_conv, v_code, v_method, v_price);
    UPDATE transactions SET status = 'CONFIRMED',
           meeting_point_id = IFNULL(p_meeting_point, meeting_point_id),
           meet_time = IFNULL(p_meet_time, meet_time)
     WHERE transaction_id = p_tx;
    UPDATE transactions
       SET status = 'CANCELLED', cancelled_by = seller_id,
           cancel_reason = 'Sản phẩm đã được giữ chỗ cho người mua khác', relist_on_cancel = 0
     WHERE product_id = v_product AND status = 'PENDING' AND transaction_id <> p_tx;
    COMMIT;
END$$

CREATE PROCEDURE sp_reject_transaction(IN p_tx BIGINT, IN p_seller BIGINT, IN p_reason VARCHAR(255))
BEGIN
    DECLARE v_product BIGINT; DECLARE v_buyer BIGINT; DECLARE v_seller BIGINT; DECLARE v_status VARCHAR(20);
    DECLARE v_conv BIGINT; DECLARE v_code VARCHAR(30); DECLARE v_method VARCHAR(20); DECLARE v_price DECIMAL(12,0);
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    CALL sp_i_tx_party(p_tx, p_seller, 'SELLER', v_product, v_buyer, v_seller, v_status, v_conv, v_code, v_method, v_price);
    IF v_status <> 'PENDING' THEN
        RAISE 'Chỉ từ chối được yêu cầu đang chờ xác nhận';
    END IF;
    UPDATE transactions SET status = 'CANCELLED', cancelled_by = p_seller,
           cancel_reason = IFNULL(p_reason, 'Người bán từ chối yêu cầu mua'), relist_on_cancel = 0
     WHERE transaction_id = p_tx;
    COMMIT;
END$$

-- Hai bên thống nhất giá / điểm hẹn / giờ hẹn / phương thức thanh toán (trước khi bắt đầu giao dịch)
CREATE PROCEDURE sp_agree_terms(IN p_tx BIGINT, IN p_user BIGINT, IN p_price DECIMAL(12,0), IN p_meeting_point BIGINT,
                                IN p_meet_time DATETIME, IN p_method VARCHAR(20))
BEGIN
    DECLARE v_product BIGINT; DECLARE v_buyer BIGINT; DECLARE v_seller BIGINT; DECLARE v_status VARCHAR(20);
    DECLARE v_conv BIGINT; DECLARE v_code VARCHAR(30); DECLARE v_method VARCHAR(20); DECLARE v_price DECIMAL(12,0);
    DECLARE v_name VARCHAR(100) DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        SET @app_system_job = NULL;
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    CALL sp_i_tx_party(p_tx, p_user, 'ANY', v_product, v_buyer, v_seller, v_status, v_conv, v_code, v_method, v_price);
    UPDATE transactions SET agreed_price     = IFNULL(p_price, agreed_price),
                            meeting_point_id = IFNULL(p_meeting_point, meeting_point_id),
                            meet_time        = IFNULL(p_meet_time, meet_time),
                            payment_method   = IFNULL(p_method, payment_method)
     WHERE transaction_id = p_tx;
    IF v_conv IS NOT NULL THEN
        SELECT full_name INTO v_name FROM users WHERE user_id = p_user;
        SET @app_system_job = 1;
        INSERT INTO messages (conversation_id, sender_id, message_type, content)
        VALUES (v_conv, p_user, 'SYSTEM', CONCAT(IFNULL(v_name, ''), ' đã cập nhật điều khoản giao dịch ', v_code));
        SET @app_system_job = NULL;
    END IF;
    COMMIT;
END$$

CREATE PROCEDURE sp_start_transaction(IN p_tx BIGINT, IN p_user BIGINT)
BEGIN
    DECLARE v_product BIGINT; DECLARE v_buyer BIGINT; DECLARE v_seller BIGINT; DECLARE v_status VARCHAR(20);
    DECLARE v_conv BIGINT; DECLARE v_code VARCHAR(30); DECLARE v_method VARCHAR(20); DECLARE v_price DECIMAL(12,0);
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    CALL sp_i_tx_party(p_tx, p_user, 'ANY', v_product, v_buyer, v_seller, v_status, v_conv, v_code, v_method, v_price);
    UPDATE transactions SET status = 'IN_PROGRESS' WHERE transaction_id = p_tx;
    COMMIT;
END$$

-- Mỗi bên bấm "Đã giao/Đã nhận hàng"; khi đủ hai bên giao dịch tự chuyển COMPLETED. o_status = trạng thái sau cùng
CREATE PROCEDURE sp_confirm_handover(IN p_tx BIGINT, IN p_user BIGINT, OUT o_status VARCHAR(20))
BEGIN
    DECLARE v_product BIGINT; DECLARE v_buyer BIGINT; DECLARE v_seller BIGINT; DECLARE v_status VARCHAR(20);
    DECLARE v_conv BIGINT; DECLARE v_code VARCHAR(30); DECLARE v_method VARCHAR(20); DECLARE v_price DECIMAL(12,0);
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    CALL sp_i_tx_party(p_tx, p_user, 'ANY', v_product, v_buyer, v_seller, v_status, v_conv, v_code, v_method, v_price);
    IF p_user = v_buyer THEN
        UPDATE transactions SET buyer_completed_at = IFNULL(buyer_completed_at, NOW()) WHERE transaction_id = p_tx;
    ELSE
        UPDATE transactions SET seller_completed_at = IFNULL(seller_completed_at, NOW()) WHERE transaction_id = p_tx;
    END IF;
    SELECT status INTO o_status FROM transactions WHERE transaction_id = p_tx;
    COMMIT;
END$$

CREATE PROCEDURE sp_cancel_transaction(IN p_tx BIGINT, IN p_user BIGINT, IN p_reason VARCHAR(255), IN p_relist TINYINT)
BEGIN
    DECLARE v_product BIGINT; DECLARE v_buyer BIGINT; DECLARE v_seller BIGINT; DECLARE v_status VARCHAR(20);
    DECLARE v_conv BIGINT; DECLARE v_code VARCHAR(30); DECLARE v_method VARCHAR(20); DECLARE v_price DECIMAL(12,0);
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    CALL sp_i_tx_party(p_tx, p_user, 'ANY', v_product, v_buyer, v_seller, v_status, v_conv, v_code, v_method, v_price);
    IF TRIM(IFNULL(p_reason, '')) = '' THEN
        RAISE 'Cần nhập lý do hủy giao dịch';
    END IF;
    UPDATE transactions SET status = 'CANCELLED', cancelled_by = p_user, cancel_reason = p_reason,
           relist_on_cancel = IFNULL(p_relist, 1)
     WHERE transaction_id = p_tx;
    COMMIT;
END$$

-- ---------------------------------------------------------------------
-- F. THANH TOÁN SANDBOX
-- ---------------------------------------------------------------------
CREATE PROCEDURE sp_pay_sandbox(IN p_tx BIGINT, IN p_buyer BIGINT, IN p_gateway VARCHAR(50), IN p_gateway_ref VARCHAR(100),
                                IN p_success TINYINT, IN p_failure_reason VARCHAR(255), OUT o_payment_id BIGINT)
BEGIN
    DECLARE v_product BIGINT; DECLARE v_buyer BIGINT; DECLARE v_seller BIGINT; DECLARE v_status VARCHAR(20);
    DECLARE v_conv BIGINT; DECLARE v_code VARCHAR(30); DECLARE v_method VARCHAR(20); DECLARE v_price DECIMAL(12,0);
    DECLARE v_gateway VARCHAR(50) DEFAULT NULL;
    DECLARE v_paid INT DEFAULT 0;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    CALL sp_i_tx_party(p_tx, p_buyer, 'BUYER', v_product, v_buyer, v_seller, v_status, v_conv, v_code, v_method, v_price);
    IF v_method <> 'SANDBOX' THEN
        RAISE 'Giao dịch này không dùng thanh toán sandbox';
    END IF;
    SET v_gateway = IFNULL(p_gateway, 'SANDBOX-GATEWAY');
    SET o_payment_id = NULL;
    SELECT payment_id INTO o_payment_id FROM payments WHERE transaction_id = p_tx AND status = 'UNPAID' LIMIT 1;
    IF o_payment_id IS NULL THEN
        SELECT COUNT(*) INTO v_paid FROM payments WHERE transaction_id = p_tx AND status = 'PAID';
        IF v_paid > 0 THEN
            RAISE 'Giao dịch đã được thanh toán';
        END IF;
        INSERT INTO payments (transaction_id, amount, method, gateway_name) VALUES (p_tx, v_price, v_method, v_gateway);
        SET o_payment_id = LAST_INSERT_ID();
    END IF;
    IF IFNULL(p_success, 1) = 1 THEN
        UPDATE payments SET status = 'PAID', gateway_name = v_gateway, gateway_txn_ref = p_gateway_ref
         WHERE payment_id = o_payment_id;
    ELSE
        UPDATE payments SET status = 'FAILED', gateway_name = v_gateway,
               failure_reason = IFNULL(p_failure_reason, 'Thanh toán thất bại')
         WHERE payment_id = o_payment_id;
    END IF;
    COMMIT;
END$$

CREATE PROCEDURE sp_refund_payment(IN p_payment BIGINT, IN p_actor BIGINT)
BEGIN
    DECLARE v_tx BIGINT DEFAULT NULL;
    DECLARE v_is_seller INT DEFAULT 0;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    SELECT transaction_id INTO v_tx FROM payments WHERE payment_id = p_payment;
    IF v_tx IS NULL THEN
        RAISE 'Khoản thanh toán không tồn tại';
    END IF;
    SELECT COUNT(*) INTO v_is_seller FROM transactions WHERE transaction_id = v_tx AND seller_id = p_actor;
    IF fn_is_admin(p_actor) = 0 AND v_is_seller = 0 THEN
        RAISE 'Chỉ người bán hoặc quản trị viên mới được hoàn tiền';
    END IF;
    CALL sp_as_user(p_actor);
    UPDATE payments SET status = 'REFUNDED' WHERE payment_id = p_payment;
    COMMIT;
END$$

-- ---------------------------------------------------------------------
-- G. ĐÁNH GIÁ / BÁO CÁO
-- ---------------------------------------------------------------------
CREATE PROCEDURE sp_submit_review(IN p_tx BIGINT, IN p_reviewer BIGINT, IN p_rating SMALLINT, IN p_comment VARCHAR(1000),
                                  OUT o_review_id BIGINT)
BEGIN
    DECLARE v_buyer BIGINT DEFAULT NULL;
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE v_reviewee BIGINT DEFAULT NULL;
    DECLARE v_role VARCHAR(10) DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    CALL sp_as_user(p_reviewer);
    START TRANSACTION;
    SELECT buyer_id, seller_id INTO v_buyer, v_seller FROM transactions WHERE transaction_id = p_tx;
    IF v_buyer IS NULL THEN
        RAISE 'Giao dịch không tồn tại';
    END IF;
    IF p_reviewer = v_buyer THEN
        SET v_reviewee = v_seller; SET v_role = 'SELLER';
    ELSE
        SET v_reviewee = v_buyer; SET v_role = 'BUYER';
    END IF;
    INSERT INTO reviews (transaction_id, reviewer_id, reviewee_id, reviewee_role, rating, `comment`)
    VALUES (p_tx, p_reviewer, v_reviewee, v_role, p_rating, p_comment);
    SET o_review_id = LAST_INSERT_ID();
    COMMIT;
END$$

-- p_target: PRODUCT | USER ; p_evidence: mảng JSON các URL, vd '["https://..."]' hoặc NULL
CREATE PROCEDURE sp_submit_report(IN p_reporter BIGINT, IN p_target VARCHAR(10), IN p_product BIGINT, IN p_reported_user BIGINT,
                                  IN p_reason VARCHAR(20), IN p_description VARCHAR(2000), IN p_evidence LONGTEXT,
                                  OUT o_report_id BIGINT)
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    CALL sp_as_user(p_reporter);
    START TRANSACTION;
    INSERT INTO reports (reporter_id, target_type, product_id, reported_user_id, reason, description, evidence_urls)
    VALUES (p_reporter, p_target, p_product, p_reported_user, p_reason, p_description, IFNULL(p_evidence, '[]'));
    SET o_report_id = LAST_INSERT_ID();
    COMMIT;
END$$

-- ---------------------------------------------------------------------
-- H. QUẢN TRỊ (mọi hành động đều được ghi admin_logs)
-- ---------------------------------------------------------------------
CREATE PROCEDURE sp_admin_lock_user(IN p_admin BIGINT, IN p_user BIGINT, IN p_reason VARCHAR(255), IN p_report BIGINT)
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    CALL sp_i_lock_user(p_admin, p_user, p_reason, p_report);
    COMMIT;
END$$

CREATE PROCEDURE sp_admin_unlock_user(IN p_admin BIGINT, IN p_user BIGINT)
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    CALL sp_i_require_admin(p_admin);
    UPDATE users SET status = 'ACTIVE' WHERE user_id = p_user AND status = 'LOCKED';
    IF ROW_COUNT() = 0 THEN
        RAISE 'Tài khoản không tồn tại hoặc không bị khóa';
    END IF;
    -- mở lại các bài bị ẩn chỉ vì tài khoản bị khóa
    UPDATE products SET hidden_by_admin = 0, admin_hidden_reason = NULL, status = 'SELLING'
     WHERE seller_id = p_user AND hidden_by_admin = 1 AND admin_hidden_reason = 'Tài khoản người bán bị khóa' AND deleted_at IS NULL;
    CALL sp_admin_log(p_admin, 'UNLOCK_USER', 'USER', p_user, NULL, NULL, NULL);
    COMMIT;
END$$

CREATE PROCEDURE sp_admin_hide_product(IN p_admin BIGINT, IN p_product BIGINT, IN p_reason VARCHAR(255), IN p_report BIGINT)
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    CALL sp_i_hide_product(p_admin, p_product, p_reason, p_report);
    COMMIT;
END$$

CREATE PROCEDURE sp_admin_unhide_product(IN p_admin BIGINT, IN p_product BIGINT)
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    CALL sp_i_require_admin(p_admin);
    UPDATE products SET hidden_by_admin = 0, admin_hidden_reason = NULL, status = 'SELLING'
     WHERE product_id = p_product AND hidden_by_admin = 1 AND deleted_at IS NULL;
    IF ROW_COUNT() = 0 THEN
        RAISE 'Bài đăng không bị ẩn bởi quản trị viên';
    END IF;
    CALL sp_admin_log(p_admin, 'UNHIDE_PRODUCT', 'PRODUCT', p_product, NULL, NULL, NULL);
    COMMIT;
END$$

CREATE PROCEDURE sp_admin_start_review_report(IN p_admin BIGINT, IN p_report BIGINT)
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    CALL sp_i_require_admin(p_admin);
    UPDATE reports SET status = 'REVIEWING', handled_by = p_admin WHERE report_id = p_report AND status = 'PENDING';
    IF ROW_COUNT() = 0 THEN
        RAISE 'Báo cáo không tồn tại hoặc không ở trạng thái chờ xử lý';
    END IF;
    CALL sp_admin_log(p_admin, 'REPORT_REVIEW', 'REPORT', p_report, NULL, NULL, NULL);
    COMMIT;
END$$

-- Xử lý báo cáo: p_status = RESOLVED | REJECTED ; p_action = NONE | WARNING | PRODUCT_HIDDEN | USER_LOCKED
CREATE PROCEDURE sp_admin_resolve_report(IN p_admin BIGINT, IN p_report BIGINT, IN p_status VARCHAR(10),
                                         IN p_action VARCHAR(20), IN p_note VARCHAR(1000))
BEGIN
    DECLARE v_target VARCHAR(10) DEFAULT NULL;
    DECLARE v_product BIGINT DEFAULT NULL;
    DECLARE v_user BIGINT DEFAULT NULL;
    DECLARE v_reason VARCHAR(30) DEFAULT NULL;
    DECLARE v_warn_to BIGINT DEFAULT NULL;
    DECLARE v_action VARCHAR(20) DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    CALL sp_i_require_admin(p_admin);
    IF p_status NOT IN ('RESOLVED', 'REJECTED') THEN
        RAISE 'Trạng thái kết thúc phải là RESOLVED hoặc REJECTED';
    END IF;
    SELECT target_type, product_id, reported_user_id, reason INTO v_target, v_product, v_user, v_reason
      FROM reports WHERE report_id = p_report FOR UPDATE;
    IF v_target IS NULL THEN
        RAISE 'Báo cáo không tồn tại';
    END IF;
    SET v_action = IF(p_status = 'REJECTED', 'NONE', IFNULL(p_action, 'NONE'));

    IF v_action = 'PRODUCT_HIDDEN' THEN
        CALL sp_i_hide_product(p_admin, v_product, CONCAT('Vi phạm: ', v_reason), p_report);
    ELSEIF v_action = 'USER_LOCKED' THEN
        CALL sp_i_lock_user(p_admin, v_user, CONCAT('Vi phạm: ', v_reason), p_report);
    ELSEIF v_action = 'WARNING' THEN
        SET v_warn_to = v_user;
        IF v_warn_to IS NULL THEN
            SELECT seller_id INTO v_warn_to FROM products WHERE product_id = v_product;
        END IF;
        CALL sp_notify(v_warn_to, 'ACCOUNT', 'Cảnh báo vi phạm', CONCAT('Bạn nhận được cảnh báo: ', IFNULL(p_note, '')), 'REPORT', p_report);
    END IF;

    UPDATE reports SET status = p_status, action_taken = v_action, resolution_note = p_note, handled_by = p_admin
     WHERE report_id = p_report;
    CALL sp_admin_log(p_admin, IF(p_status = 'RESOLVED', 'REPORT_RESOLVE', 'REPORT_REJECT'), 'REPORT', p_report,
                      JSON_OBJECT('action', v_action, 'note', p_note), p_report, NULL);
    COMMIT;
END$$

-- ---------------------------------------------------------------------
-- I. TÁC VỤ ĐỊNH KỲ (gọi bằng cron của backend hoặc MySQL EVENT - xem 08_events.sql)
-- ---------------------------------------------------------------------
-- Hết hạn bài đăng quá hạn hiển thị, báo cho người bán
CREATE PROCEDURE sp_expire_products(OUT o_count INT)
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    CALL sp_as_user(NULL);
    START TRANSACTION;
    INSERT INTO notifications (user_id, `type`, title, content, ref_type, ref_id)
    SELECT seller_id, 'PRODUCT_UPDATE', 'Bài đăng đã hết hạn',
           CONCAT('Bài "', LEFT(title, 100), '" đã hết hạn, hãy gia hạn để tiếp tục bán.'), 'PRODUCT', product_id
      FROM products WHERE status = 'SELLING' AND expires_at < NOW() AND deleted_at IS NULL;
    UPDATE products SET status = 'EXPIRED' WHERE status = 'SELLING' AND expires_at < NOW() AND deleted_at IS NULL;
    SET o_count = ROW_COUNT();
    COMMIT;
END$$

-- Tự hủy yêu cầu mua quá lâu không được người bán phản hồi
CREATE PROCEDURE sp_cancel_stale_transactions(OUT o_count INT)
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    CALL sp_as_user(NULL);
    START TRANSACTION;
    UPDATE transactions
       SET status = 'CANCELLED', cancelled_by = seller_id, cancel_reason = 'Quá hạn phản hồi yêu cầu mua', relist_on_cancel = 0
     WHERE status = 'PENDING'
       AND requested_at < DATE_SUB(NOW(), INTERVAL fn_setting_int('pending_tx_ttl_hours', 72) HOUR);
    SET o_count = ROW_COUNT();
    COMMIT;
END$$

CREATE PROCEDURE sp_purge_expired_tokens(OUT o_count INT)
BEGIN
    DECLARE v_a INT DEFAULT 0;
    DECLARE v_b INT DEFAULT 0;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    DELETE FROM verification_tokens WHERE expires_at < DATE_SUB(NOW(), INTERVAL 7 DAY);
    SET v_a = ROW_COUNT();
    DELETE FROM refresh_tokens WHERE expires_at < NOW() OR revoked_at < DATE_SUB(NOW(), INTERVAL 30 DAY);
    SET v_b = ROW_COUNT();
    SET o_count = v_a + v_b;
    COMMIT;
END$$

DELIMITER ;
