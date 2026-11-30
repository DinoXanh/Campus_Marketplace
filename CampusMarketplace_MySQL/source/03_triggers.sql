-- =====================================================================
--  03. TRIGGER bảo vệ quy tắc nghiệp vụ ở tầng CSDL
--  Ghi chú MySQL: trigger không được sửa bảng đang bị câu lệnh gọi nó sử dụng,
--  nên các thao tác lan truyền (hủy yêu cầu mua khác khi xác nhận, ...) nằm trong
--  stored procedure (04_procedures.sql). Mỗi trigger chỉ làm một sự kiện.
-- =====================================================================
DELIMITER $$

-- ---------------------------------------------------------------------
-- Bảng chỉ ghi thêm (append-only)
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_txh_bu BEFORE UPDATE ON transaction_status_history FOR EACH ROW
BEGIN
    RAISE 'Bảng lịch sử trạng thái chỉ cho phép ghi thêm, không được sửa/xóa';
END$$
CREATE TRIGGER trg_txh_bd BEFORE DELETE ON transaction_status_history FOR EACH ROW
BEGIN
    RAISE 'Bảng lịch sử trạng thái chỉ cho phép ghi thêm, không được sửa/xóa';
END$$

CREATE TRIGGER trg_admin_logs_bu BEFORE UPDATE ON admin_logs FOR EACH ROW
BEGIN
    RAISE 'Nhật ký quản trị chỉ cho phép ghi thêm, không được sửa/xóa';
END$$
CREATE TRIGGER trg_admin_logs_bd BEFORE DELETE ON admin_logs FOR EACH ROW
BEGIN
    RAISE 'Nhật ký quản trị chỉ cho phép ghi thêm, không được sửa/xóa';
END$$
CREATE TRIGGER trg_admin_logs_bi BEFORE INSERT ON admin_logs FOR EACH ROW
BEGIN
    IF NEW.admin_id IS NOT NULL AND fn_is_admin(NEW.admin_id) = 0 THEN
        RAISE 'Chỉ quản trị viên (ADMIN, đang hoạt động) mới được ghi nhật ký quản trị';
    END IF;
END$$

-- Giao dịch không bao giờ bị xóa cứng
CREATE TRIGGER trg_transactions_bd BEFORE DELETE ON transactions FOR EACH ROW
BEGIN
    RAISE 'Giao dịch không được xóa cứng';
END$$

-- ---------------------------------------------------------------------
-- USERS
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_users_bi BEFORE INSERT ON users FOR EACH ROW
BEGIN
    DECLARE v_domain VARCHAR(190) DEFAULT NULL;
    DECLARE v_active TINYINT DEFAULT NULL;
    SELECT email_domain, is_active INTO v_domain, v_active FROM university_domains WHERE domain_id = NEW.domain_id;
    IF v_domain IS NULL OR SUBSTRING_INDEX(NEW.email, '@', -1) <> v_domain THEN
        RAISE CONCAT('Email ', NEW.email, ' không thuộc tên miền trường được phép (@', IFNULL(v_domain, '?'), ')');
    END IF;
    IF v_active = 0 THEN
        RAISE CONCAT('Tên miền @', v_domain, ' hiện không được phép đăng ký');
    END IF;
END$$

CREATE TRIGGER trg_users_bu BEFORE UPDATE ON users FOR EACH ROW
BEGIN
    DECLARE v_domain VARCHAR(190) DEFAULT NULL;
    -- Email phải thuộc đúng tên miền của trường đã chọn
    IF NOT (NEW.email <=> OLD.email) OR NEW.domain_id <> OLD.domain_id THEN
        SELECT email_domain INTO v_domain FROM university_domains WHERE domain_id = NEW.domain_id;
        IF v_domain IS NULL OR SUBSTRING_INDEX(NEW.email, '@', -1) <> v_domain THEN
            RAISE CONCAT('Email ', NEW.email, ' không thuộc tên miền trường được phép (@', IFNULL(v_domain, '?'), ')');
        END IF;
    END IF;

    IF NEW.status <> OLD.status THEN
        IF OLD.status = 'ACTIVE' AND NEW.status = 'UNVERIFIED' THEN
            RAISE 'Không thể chuyển tài khoản đã xác thực về chưa xác thực';
        END IF;
        IF OLD.status = 'LOCKED' AND NEW.status <> 'LOCKED' THEN
            -- mở khóa: quay về ACTIVE (hoặc UNVERIFIED nếu chưa từng xác thực email)
            IF NEW.email_verified_at IS NULL THEN
                SET NEW.status = 'UNVERIFIED';
            ELSE
                SET NEW.status = 'ACTIVE';
            END IF;
            SET NEW.locked_at = NULL;
            SET NEW.locked_by = NULL;
            SET NEW.locked_reason = NULL;
            SET NEW.failed_login_attempts = 0;
            SET NEW.login_locked_until = NULL;
        END IF;
        IF NEW.status = 'LOCKED' AND OLD.status <> 'LOCKED' THEN
            SET NEW.locked_at = IFNULL(NEW.locked_at, NOW());
            SET NEW.locked_by = IFNULL(NEW.locked_by, @app_user_id);
        END IF;
    END IF;

    -- Khi có ngữ cảnh người dùng: chỉ ADMIN mới được đổi vai trò / trạng thái / điểm uy tín
    IF @app_user_id IS NOT NULL AND @app_system_job IS NULL AND fn_is_admin(@app_user_id) = 0 THEN
        IF NEW.role <> OLD.role OR NEW.status <> OLD.status
           OR NEW.rating_avg <> OLD.rating_avg OR NEW.rating_count <> OLD.rating_count THEN
            IF NOT (NEW.status <> OLD.status AND OLD.status = 'UNVERIFIED' AND NEW.status = 'ACTIVE' AND NEW.role = OLD.role) THEN
                RAISE 'Bạn không có quyền thay đổi vai trò/trạng thái/điểm uy tín của tài khoản';
            END IF;
        END IF;
    END IF;
END$$

-- Khóa tài khoản: thu hồi phiên đăng nhập, ẩn các bài đang bán
CREATE TRIGGER trg_users_au AFTER UPDATE ON users FOR EACH ROW
BEGIN
    IF NEW.status = 'LOCKED' AND OLD.status <> 'LOCKED' THEN
        UPDATE refresh_tokens SET revoked_at = NOW() WHERE user_id = NEW.user_id AND revoked_at IS NULL;
        UPDATE products
           SET status = 'HIDDEN', hidden_by_admin = 1, admin_hidden_reason = 'Tài khoản người bán bị khóa'
         WHERE seller_id = NEW.user_id AND status = 'SELLING' AND deleted_at IS NULL;
        CALL sp_notify(NEW.user_id, 'ACCOUNT', 'Tài khoản bị khóa',
                       CONCAT('Tài khoản của bạn đã bị khóa: ', IFNULL(NEW.locked_reason, '')), 'USER', NEW.user_id);
    ELSEIF OLD.status = 'LOCKED' AND NEW.status <> 'LOCKED' THEN
        CALL sp_notify(NEW.user_id, 'ACCOUNT', 'Tài khoản đã được mở khóa',
                       'Bạn có thể tiếp tục sử dụng Campus Marketplace.', 'USER', NEW.user_id);
    END IF;
END$$

-- ---------------------------------------------------------------------
-- CATEGORIES: chống vòng lặp cha-con, giới hạn 3 cấp
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_categories_bi BEFORE INSERT ON categories FOR EACH ROW
BEGIN
    DECLARE v_cur BIGINT DEFAULT NULL;
    DECLARE v_next BIGINT DEFAULT NULL;
    DECLARE v_depth INT DEFAULT 0;
    IF NEW.parent_id IS NOT NULL THEN
        SET v_cur = NEW.parent_id;
        WHILE v_cur IS NOT NULL AND v_depth < 20 DO
            SET v_depth = v_depth + 1;
            SET v_next = NULL;
            SELECT parent_id INTO v_next FROM categories WHERE category_id = v_cur;
            SET v_cur = v_next;
        END WHILE;
        IF v_depth >= 3 THEN
            RAISE 'Danh mục chỉ hỗ trợ tối đa 3 cấp';
        END IF;
    END IF;
END$$

CREATE TRIGGER trg_categories_bu BEFORE UPDATE ON categories FOR EACH ROW
BEGIN
    DECLARE v_cur BIGINT DEFAULT NULL;
    DECLARE v_next BIGINT DEFAULT NULL;
    DECLARE v_depth INT DEFAULT 0;
    IF NEW.parent_id IS NOT NULL AND NOT (NEW.parent_id <=> OLD.parent_id) THEN
        SET v_cur = NEW.parent_id;
        WHILE v_cur IS NOT NULL AND v_depth < 20 DO
            SET v_depth = v_depth + 1;
            IF v_cur = NEW.category_id THEN
                RAISE 'Danh mục cha không hợp lệ: tạo vòng lặp cha-con';
            END IF;
            SET v_next = NULL;
            SELECT parent_id INTO v_next FROM categories WHERE category_id = v_cur;
            SET v_cur = v_next;
        END WHILE;
        IF v_depth >= 3 THEN
            RAISE 'Danh mục chỉ hỗ trợ tối đa 3 cấp';
        END IF;
    END IF;
END$$

-- ---------------------------------------------------------------------
-- PRODUCTS
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_products_bi BEFORE INSERT ON products FOR EACH ROW
BEGIN
    DECLARE v_seller_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_cat_active TINYINT DEFAULT NULL;
    DECLARE v_cnt INT DEFAULT 0;
    SELECT status INTO v_seller_status FROM users WHERE user_id = NEW.seller_id;
    IF v_seller_status IS NULL OR v_seller_status <> 'ACTIVE' THEN
        RAISE 'Chỉ tài khoản đã xác thực email và đang hoạt động mới được đăng bán';
    END IF;
    SELECT is_active INTO v_cat_active FROM categories WHERE category_id = NEW.category_id;
    IF IFNULL(v_cat_active, 0) = 0 THEN
        RAISE 'Danh mục này không tồn tại hoặc đang bị tắt';
    END IF;
    IF NEW.status NOT IN ('SELLING', 'HIDDEN') THEN
        RAISE 'Bài đăng mới chỉ có thể ở trạng thái SELLING hoặc HIDDEN';
    END IF;
    SELECT COUNT(*) INTO v_cnt FROM products
     WHERE seller_id = NEW.seller_id AND deleted_at IS NULL AND status IN ('SELLING', 'RESERVED', 'HIDDEN');
    IF v_cnt >= fn_setting_int('max_active_products_per_user', 100) THEN
        RAISE CONCAT('Đã đạt giới hạn số bài đăng đang hoạt động (', fn_setting_int('max_active_products_per_user', 100), ')');
    END IF;
    IF NEW.expires_at IS NULL THEN
        SET NEW.expires_at = DATE_ADD(NOW(), INTERVAL fn_setting_int('product_ttl_days', 30) DAY);
    END IF;
    SET NEW.search_text = fn_vn_normalize(CONCAT(NEW.title, ' ', NEW.description));
END$$

CREATE TRIGGER trg_products_bu BEFORE UPDATE ON products FOR EACH ROW
BEGIN
    DECLARE v_cat_active TINYINT DEFAULT NULL;
    DECLARE v_uid BIGINT DEFAULT @app_user_id;
    DECLARE v_ok TINYINT DEFAULT 0;
    DECLARE v_counter_only TINYINT DEFAULT 0;

    IF NEW.seller_id <> OLD.seller_id THEN
        RAISE 'Không được đổi chủ sở hữu bài đăng';
    END IF;

    -- Cập nhật chỉ gồm bộ đếm (lượt xem / yêu thích) hoặc thumbnail: ai xem bài cũng kích hoạt được
    SET v_counter_only = (NEW.category_id <=> OLD.category_id AND NEW.title <=> OLD.title
        AND NEW.description <=> OLD.description AND NEW.price <=> OLD.price
        AND NEW.is_negotiable <=> OLD.is_negotiable AND NEW.item_condition <=> OLD.item_condition
        AND NEW.status <=> OLD.status AND NEW.hidden_by_admin <=> OLD.hidden_by_admin
        AND NEW.admin_hidden_reason <=> OLD.admin_hidden_reason AND NEW.location_text <=> OLD.location_text
        AND NEW.latitude <=> OLD.latitude AND NEW.longitude <=> OLD.longitude
        AND NEW.expires_at <=> OLD.expires_at AND NEW.sold_at <=> OLD.sold_at
        AND NEW.deleted_at <=> OLD.deleted_at AND NEW.created_at <=> OLD.created_at);

    IF OLD.deleted_at IS NOT NULL AND (NEW.status <> OLD.status OR NOT (NEW.deleted_at <=> OLD.deleted_at)) THEN
        RAISE 'Bài đăng đã bị xóa';
    END IF;

    -- Người dùng thường không được tự gỡ cờ "Admin ẩn", và chỉ chủ bài đăng mới được sửa
    IF v_uid IS NOT NULL AND @app_system_job IS NULL AND v_counter_only = 0 AND fn_is_admin(v_uid) = 0 THEN
        IF NEW.hidden_by_admin <> OLD.hidden_by_admin THEN
            RAISE 'Chỉ quản trị viên mới được thay đổi trạng thái ẩn do vi phạm';
        END IF;
        IF v_uid <> OLD.seller_id THEN
            RAISE 'Bạn không phải chủ sở hữu bài đăng này';
        END IF;
    END IF;
    IF OLD.hidden_by_admin = 1 AND NEW.hidden_by_admin = 1 AND NEW.status <> 'HIDDEN' THEN
        RAISE 'Bài đăng đang bị quản trị viên ẩn, người bán không thể mở lại';
    END IF;

    -- Xóa mềm
    IF NEW.deleted_at IS NOT NULL AND OLD.deleted_at IS NULL THEN
        IF EXISTS (SELECT 1 FROM transactions WHERE product_id = OLD.product_id AND status IN ('CONFIRMED', 'IN_PROGRESS')) THEN
            RAISE 'Không thể xóa bài đăng đang có giao dịch được xác nhận hoặc đang thực hiện';
        END IF;
        IF OLD.status <> 'SOLD' THEN
            SET NEW.status = 'HIDDEN';
        END IF;
    END IF;

    IF NEW.status <> OLD.status THEN
        -- Máy trạng thái của sản phẩm
        SET v_ok = CASE OLD.status
            WHEN 'SELLING'  THEN NEW.status IN ('RESERVED', 'SOLD', 'HIDDEN', 'EXPIRED')
            WHEN 'RESERVED' THEN NEW.status IN ('SELLING', 'SOLD', 'HIDDEN')
            WHEN 'HIDDEN'   THEN NEW.status IN ('SELLING', 'EXPIRED')
            WHEN 'EXPIRED'  THEN NEW.status IN ('SELLING', 'HIDDEN')
            ELSE 0 END;
        IF v_ok = 0 THEN
            RAISE CONCAT('Không thể chuyển sản phẩm từ ', OLD.status, ' sang ', NEW.status);
        END IF;
        -- Đang có giao dịch được xác nhận thì sản phẩm phải giữ nguyên "Đang giữ chỗ" (trừ khi hệ thống tự đổi)
        IF @app_system_job IS NULL AND NEW.status <> 'RESERVED'
           AND EXISTS (SELECT 1 FROM transactions WHERE product_id = OLD.product_id AND status IN ('CONFIRMED', 'IN_PROGRESS')) THEN
            RAISE 'Sản phẩm đang có giao dịch được xác nhận, hãy hủy hoặc hoàn thành giao dịch trước';
        END IF;
        IF NEW.status = 'SOLD' THEN
            SET NEW.sold_at = IFNULL(NEW.sold_at, NOW());
        END IF;
        -- Mở bán lại / gia hạn: reset hạn hiển thị nếu đã quá hạn
        IF NEW.status = 'SELLING' AND OLD.status IN ('EXPIRED', 'HIDDEN') AND NEW.expires_at <= NOW() THEN
            SET NEW.expires_at = DATE_ADD(NOW(), INTERVAL fn_setting_int('product_ttl_days', 30) DAY);
        END IF;
        IF NEW.status = 'SELLING' AND NEW.hidden_by_admin = 1 THEN
            RAISE 'Bài đăng bị ẩn do vi phạm không thể mở bán';
        END IF;
    END IF;

    IF NOT (NEW.price <=> OLD.price) AND OLD.status = 'RESERVED' THEN
        RAISE 'Không được đổi giá khi sản phẩm đang được giữ chỗ';
    END IF;
    IF NOT (NEW.category_id <=> OLD.category_id) THEN
        SELECT is_active INTO v_cat_active FROM categories WHERE category_id = NEW.category_id;
        IF IFNULL(v_cat_active, 0) = 0 THEN
            RAISE 'Danh mục này không tồn tại hoặc đang bị tắt';
        END IF;
    END IF;
    IF NOT (NEW.title <=> OLD.title AND NEW.description <=> OLD.description) THEN
        SET NEW.search_text = fn_vn_normalize(CONCAT(NEW.title, ' ', NEW.description));
    END IF;
END$$

-- Thông báo cho người theo dõi người bán khi có sản phẩm mới
CREATE TRIGGER trg_products_ai AFTER INSERT ON products FOR EACH ROW
BEGIN
    IF NEW.status = 'SELLING' THEN
        INSERT INTO notifications (user_id, `type`, title, content, ref_type, ref_id)
        SELECT f.follower_id, 'PRODUCT_UPDATE', 'Người bán bạn theo dõi có sản phẩm mới',
               LEFT(NEW.title, 200), 'PRODUCT', NEW.product_id
          FROM seller_follows f WHERE f.seller_id = NEW.seller_id;
    END IF;
END$$

-- ---------------------------------------------------------------------
-- PRODUCT_IMAGES: giới hạn số ảnh, ảnh đầu tiên là ảnh chính, đồng bộ thumbnail
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_images_bi BEFORE INSERT ON product_images FOR EACH ROW
BEGIN
    DECLARE v_cnt INT DEFAULT 0;
    SELECT COUNT(*) INTO v_cnt FROM product_images WHERE product_id = NEW.product_id;
    IF v_cnt >= fn_setting_int('max_images_per_product', 10) THEN
        RAISE CONCAT('Mỗi sản phẩm chỉ được tối đa ', fn_setting_int('max_images_per_product', 10), ' ảnh');
    END IF;
    IF v_cnt = 0 THEN
        SET NEW.is_primary = 1;
    END IF;
END$$

CREATE TRIGGER trg_images_ai AFTER INSERT ON product_images FOR EACH ROW
BEGIN
    UPDATE products
       SET thumbnail_url = (SELECT i.image_url FROM product_images i WHERE i.product_id = NEW.product_id
                             ORDER BY i.is_primary DESC, i.sort_order, i.image_id LIMIT 1)
     WHERE product_id = NEW.product_id;
END$$

CREATE TRIGGER trg_images_au AFTER UPDATE ON product_images FOR EACH ROW
BEGIN
    UPDATE products
       SET thumbnail_url = (SELECT i.image_url FROM product_images i WHERE i.product_id = NEW.product_id
                             ORDER BY i.is_primary DESC, i.sort_order, i.image_id LIMIT 1)
     WHERE product_id = NEW.product_id;
END$$

CREATE TRIGGER trg_images_ad AFTER DELETE ON product_images FOR EACH ROW
BEGIN
    UPDATE products
       SET thumbnail_url = (SELECT i.image_url FROM product_images i WHERE i.product_id = OLD.product_id
                             ORDER BY i.is_primary DESC, i.sort_order, i.image_id LIMIT 1)
     WHERE product_id = OLD.product_id;
END$$

-- ---------------------------------------------------------------------
-- FAVORITES
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_favorites_bi BEFORE INSERT ON favorites FOR EACH ROW
BEGIN
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE v_deleted DATETIME DEFAULT NULL;
    SELECT seller_id, deleted_at INTO v_seller, v_deleted FROM products WHERE product_id = NEW.product_id;
    IF v_deleted IS NOT NULL THEN
        RAISE 'Bài đăng đã bị xóa';
    END IF;
    IF v_seller = NEW.user_id THEN
        RAISE 'Không thể yêu thích sản phẩm của chính mình';
    END IF;
END$$

CREATE TRIGGER trg_favorites_ai AFTER INSERT ON favorites FOR EACH ROW
BEGIN
    UPDATE products SET favorite_count = favorite_count + 1 WHERE product_id = NEW.product_id;
END$$

CREATE TRIGGER trg_favorites_ad AFTER DELETE ON favorites FOR EACH ROW
BEGIN
    UPDATE products SET favorite_count = GREATEST(favorite_count - 1, 0) WHERE product_id = OLD.product_id;
END$$

-- ---------------------------------------------------------------------
-- MEETING_POINTS
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_meeting_points_bi BEFORE INSERT ON meeting_points FOR EACH ROW
BEGIN
    IF NEW.is_suggested = 1 AND NEW.domain_id IS NULL THEN
        RAISE 'Địa điểm gợi ý phải thuộc một trường';
    END IF;
    IF NEW.is_suggested = 1 AND @app_user_id IS NOT NULL AND fn_is_admin(@app_user_id) = 0 THEN
        RAISE 'Chỉ quản trị viên mới được tạo địa điểm gợi ý';
    END IF;
    IF NEW.is_suggested = 0 AND NEW.point_type <> 'CUSTOM' THEN
        SET NEW.point_type = 'CUSTOM';
    END IF;
END$$

CREATE TRIGGER trg_meeting_points_bu BEFORE UPDATE ON meeting_points FOR EACH ROW
BEGIN
    IF NEW.is_suggested = 1 AND NEW.domain_id IS NULL THEN
        RAISE 'Địa điểm gợi ý phải thuộc một trường';
    END IF;
    IF NEW.is_suggested = 1 AND OLD.is_suggested = 0 AND @app_user_id IS NOT NULL AND fn_is_admin(@app_user_id) = 0 THEN
        RAISE 'Chỉ quản trị viên mới được tạo địa điểm gợi ý';
    END IF;
END$$

-- ---------------------------------------------------------------------
-- CONVERSATIONS & MESSAGES
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_conversations_bi BEFORE INSERT ON conversations FOR EACH ROW
BEGIN
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE v_deleted DATETIME DEFAULT NULL;
    DECLARE v_buyer_status VARCHAR(20) DEFAULT NULL;
    SELECT seller_id, deleted_at INTO v_seller, v_deleted FROM products WHERE product_id = NEW.product_id;
    IF v_seller IS NULL THEN
        RAISE 'Sản phẩm không tồn tại';
    END IF;
    IF v_deleted IS NOT NULL THEN
        RAISE 'Bài đăng đã bị xóa';
    END IF;
    SET NEW.seller_id = v_seller;
    IF NEW.buyer_id = NEW.seller_id THEN
        RAISE 'Không thể nhắn tin cho chính mình';
    END IF;
    SELECT status INTO v_buyer_status FROM users WHERE user_id = NEW.buyer_id;
    IF v_buyer_status IS NULL OR v_buyer_status <> 'ACTIVE' THEN
        RAISE 'Chỉ tài khoản đã xác thực mới được nhắn tin';
    END IF;
END$$

CREATE TRIGGER trg_conversations_bu BEFORE UPDATE ON conversations FOR EACH ROW
BEGIN
    IF NEW.product_id <> OLD.product_id OR NEW.buyer_id <> OLD.buyer_id OR NEW.seller_id <> OLD.seller_id THEN
        RAISE 'Không được đổi sản phẩm hoặc người tham gia của cuộc trò chuyện';
    END IF;
END$$

CREATE TRIGGER trg_messages_bi BEFORE INSERT ON messages FOR EACH ROW
BEGIN
    DECLARE v_buyer BIGINT DEFAULT NULL;
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE v_sender_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_active TINYINT DEFAULT NULL;
    SELECT buyer_id, seller_id INTO v_buyer, v_seller FROM conversations WHERE conversation_id = NEW.conversation_id;
    IF v_buyer IS NULL THEN
        RAISE 'Cuộc trò chuyện không tồn tại';
    END IF;
    IF NEW.sender_id <> v_buyer AND NEW.sender_id <> v_seller THEN
        RAISE 'Chỉ thành viên cuộc trò chuyện mới được gửi tin nhắn';
    END IF;
    SELECT status INTO v_sender_status FROM users WHERE user_id = NEW.sender_id;
    IF v_sender_status IS NULL OR v_sender_status <> 'ACTIVE' THEN
        RAISE 'Tài khoản không thể gửi tin nhắn';
    END IF;
    IF NEW.message_type = 'LOCATION' THEN
        IF NEW.meeting_point_id IS NULL THEN
            RAISE 'Tin nhắn LOCATION cần có điểm hẹn';
        END IF;
        SELECT is_active INTO v_active FROM meeting_points WHERE point_id = NEW.meeting_point_id;
        IF IFNULL(v_active, 0) = 0 THEN
            RAISE 'Điểm hẹn không tồn tại hoặc đã bị tắt';
        END IF;
    END IF;
    IF NEW.message_type = 'SYSTEM' AND @app_user_id IS NOT NULL AND @app_system_job IS NULL THEN
        RAISE 'Người dùng không được gửi tin nhắn hệ thống';
    END IF;
END$$

CREATE TRIGGER trg_messages_bu BEFORE UPDATE ON messages FOR EACH ROW
BEGIN
    IF NEW.conversation_id <> OLD.conversation_id OR NEW.sender_id <> OLD.sender_id
       OR NEW.message_type <> OLD.message_type OR NOT (NEW.content <=> OLD.content)
       OR NOT (NEW.offered_price <=> OLD.offered_price) OR NEW.sent_at <> OLD.sent_at THEN
        RAISE 'Không được sửa nội dung tin nhắn đã gửi (chỉ cập nhật trạng thái đọc)';
    END IF;
    IF NEW.status = 'READ' AND OLD.status <> 'READ' THEN
        SET NEW.read_at = IFNULL(NEW.read_at, NOW());
    END IF;
END$$

CREATE TRIGGER trg_messages_ai AFTER INSERT ON messages FOR EACH ROW
BEGIN
    DECLARE v_buyer BIGINT DEFAULT NULL;
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE v_to BIGINT DEFAULT NULL;
    DECLARE v_sender VARCHAR(100) DEFAULT NULL;
    DECLARE v_preview VARCHAR(500) DEFAULT NULL;
    UPDATE conversations SET last_message_at = NEW.sent_at WHERE conversation_id = NEW.conversation_id;
    IF NEW.message_type <> 'SYSTEM' THEN
        SELECT buyer_id, seller_id INTO v_buyer, v_seller FROM conversations WHERE conversation_id = NEW.conversation_id;
        IF NEW.sender_id = v_buyer THEN
            SET v_to = v_seller;
        ELSE
            SET v_to = v_buyer;
        END IF;
        SELECT full_name INTO v_sender FROM users WHERE user_id = NEW.sender_id;
        IF NEW.message_type = 'PRICE_OFFER' THEN
            SET v_preview = CONCAT('Đề xuất giá ', REPLACE(FORMAT(NEW.offered_price, 0), ',', '.'), 'đ');
        ELSEIF NEW.message_type = 'LOCATION' THEN
            SET v_preview = 'Đã chia sẻ một điểm hẹn';
        ELSE
            SET v_preview = LEFT(IFNULL(NEW.content, ''), 120);
        END IF;
        CALL sp_notify(v_to, 'NEW_MESSAGE', CONCAT('Tin nhắn mới từ ', IFNULL(v_sender, '')), v_preview, 'CONVERSATION', NEW.conversation_id);
    END IF;
END$$

-- ---------------------------------------------------------------------
-- TRANSACTIONS – trái tim nghiệp vụ
--   PENDING -> CONFIRMED -> IN_PROGRESS -> COMPLETED
--       |________|____________|-----------> CANCELLED
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_transactions_bi BEFORE INSERT ON transactions FOR EACH ROW
BEGIN
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE v_pstatus VARCHAR(20) DEFAULT NULL;
    DECLARE v_price DECIMAL(12,0) DEFAULT NULL;
    DECLARE v_neg TINYINT DEFAULT NULL;
    DECLARE v_del DATETIME DEFAULT NULL;
    DECLARE v_exp DATETIME DEFAULT NULL;
    DECLARE v_buyer_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_active TINYINT DEFAULT NULL;
    DECLARE v_conv BIGINT DEFAULT NULL;
    DECLARE v_seq BIGINT DEFAULT NULL;

    SELECT seller_id, status, price, is_negotiable, deleted_at, expires_at
      INTO v_seller, v_pstatus, v_price, v_neg, v_del, v_exp
      FROM products WHERE product_id = NEW.product_id FOR UPDATE;
    IF v_seller IS NULL THEN
        RAISE 'Sản phẩm không tồn tại';
    END IF;
    SET NEW.seller_id = v_seller;
    IF NEW.buyer_id = NEW.seller_id THEN
        RAISE 'Không thể mua sản phẩm của chính mình';
    END IF;
    SELECT status INTO v_buyer_status FROM users WHERE user_id = NEW.buyer_id;
    IF v_buyer_status IS NULL OR v_buyer_status <> 'ACTIVE' THEN
        RAISE 'Chỉ tài khoản đã xác thực mới được tạo giao dịch';
    END IF;
    IF v_del IS NOT NULL OR v_pstatus <> 'SELLING' OR v_exp <= NOW() THEN
        RAISE 'Sản phẩm không còn ở trạng thái "Đang bán"';
    END IF;
    SET NEW.status = 'PENDING';
    SET NEW.listed_price = v_price;
    SET NEW.agreed_price = IFNULL(NEW.agreed_price, v_price);
    IF v_neg = 0 AND NEW.agreed_price <> v_price THEN
        RAISE 'Sản phẩm không cho trả giá';
    END IF;
    IF NEW.transaction_code IS NULL THEN
        UPDATE system_counters SET current_value = current_value + 1 WHERE counter_name = 'transaction_code';
        SELECT current_value INTO v_seq FROM system_counters WHERE counter_name = 'transaction_code';
        SET NEW.transaction_code = CONCAT('TX', DATE_FORMAT(NOW(), '%y%m%d'), LPAD(v_seq, 6, '0'));
    END IF;
    SET NEW.confirmed_at = NULL;
    SET NEW.started_at = NULL;
    SET NEW.completed_at = NULL;
    SET NEW.cancelled_at = NULL;
    SET NEW.buyer_completed_at = NULL;
    SET NEW.seller_completed_at = NULL;
    IF NEW.conversation_id IS NULL THEN
        SELECT conversation_id INTO v_conv FROM conversations
         WHERE product_id = NEW.product_id AND buyer_id = NEW.buyer_id;
        SET NEW.conversation_id = v_conv;
    ELSE
        SELECT conversation_id INTO v_conv FROM conversations
         WHERE conversation_id = NEW.conversation_id AND product_id = NEW.product_id AND buyer_id = NEW.buyer_id;
        IF v_conv IS NULL THEN
            RAISE 'Cuộc trò chuyện không khớp với sản phẩm hoặc người mua';
        END IF;
    END IF;
    IF NEW.meeting_point_id IS NOT NULL THEN
        SELECT is_active INTO v_active FROM meeting_points WHERE point_id = NEW.meeting_point_id;
        IF IFNULL(v_active, 0) = 0 THEN
            RAISE 'Điểm hẹn không hợp lệ';
        END IF;
    END IF;
END$$

CREATE TRIGGER trg_transactions_bu BEFORE UPDATE ON transactions FOR EACH ROW
BEGIN
    DECLARE v_pstatus VARCHAR(20) DEFAULT NULL;
    DECLARE v_pdel DATETIME DEFAULT NULL;
    DECLARE v_neg TINYINT DEFAULT NULL;
    DECLARE v_active TINYINT DEFAULT NULL;
    DECLARE v_ok TINYINT DEFAULT 0;

    IF OLD.status IN ('COMPLETED', 'CANCELLED') THEN
        RAISE CONCAT('Giao dịch ', OLD.transaction_code, ' đã kết thúc (', OLD.status, '), không được chỉnh sửa');
    END IF;
    IF NEW.product_id <> OLD.product_id OR NEW.buyer_id <> OLD.buyer_id OR NEW.seller_id <> OLD.seller_id
       OR NEW.transaction_code <> OLD.transaction_code OR NEW.listed_price <> OLD.listed_price
       OR NEW.requested_at <> OLD.requested_at THEN
        RAISE 'Không được thay đổi sản phẩm, người mua, người bán, mã hoặc giá niêm yết của giao dịch';
    END IF;

    -- Chỉ được sửa điều khoản (giá, điểm hẹn, giờ hẹn, phương thức thanh toán) trước khi bắt đầu giao dịch
    IF OLD.status NOT IN ('PENDING', 'CONFIRMED') THEN
        IF NEW.agreed_price <> OLD.agreed_price OR NOT (NEW.meeting_point_id <=> OLD.meeting_point_id)
           OR NOT (NEW.meet_time <=> OLD.meet_time) OR NEW.payment_method <> OLD.payment_method THEN
            RAISE 'Không thể đổi điều khoản khi giao dịch đã bắt đầu';
        END IF;
    END IF;
    IF NEW.agreed_price <> OLD.agreed_price THEN
        IF EXISTS (SELECT 1 FROM payments WHERE transaction_id = OLD.transaction_id AND status IN ('UNPAID', 'PAID')) THEN
            RAISE 'Đã có thanh toán, không thể đổi giá thỏa thuận';
        END IF;
        SELECT is_negotiable INTO v_neg FROM products WHERE product_id = OLD.product_id;
        IF v_neg = 0 AND NEW.agreed_price <> OLD.listed_price THEN
            RAISE 'Sản phẩm không cho trả giá';
        END IF;
    END IF;
    IF NOT (NEW.meeting_point_id <=> OLD.meeting_point_id) AND NEW.meeting_point_id IS NOT NULL THEN
        SELECT is_active INTO v_active FROM meeting_points WHERE point_id = NEW.meeting_point_id;
        IF IFNULL(v_active, 0) = 0 THEN
            RAISE 'Điểm hẹn không hợp lệ';
        END IF;
    END IF;

    -- Xác nhận hoàn tất từ hai phía: khi đủ cả hai thì tự chuyển COMPLETED
    IF (NOT (NEW.buyer_completed_at <=> OLD.buyer_completed_at)
        OR NOT (NEW.seller_completed_at <=> OLD.seller_completed_at)) AND OLD.status <> 'IN_PROGRESS' THEN
        RAISE 'Chỉ được xác nhận hoàn tất khi giao dịch đang ở trạng thái IN_PROGRESS';
    END IF;
    IF OLD.status = 'IN_PROGRESS' AND NEW.status = 'IN_PROGRESS'
       AND NEW.buyer_completed_at IS NOT NULL AND NEW.seller_completed_at IS NOT NULL THEN
        SET NEW.status = 'COMPLETED';
    END IF;

    IF NEW.status <> OLD.status THEN
        SET v_ok = CASE OLD.status
            WHEN 'PENDING'     THEN NEW.status IN ('CONFIRMED', 'CANCELLED')
            WHEN 'CONFIRMED'   THEN NEW.status IN ('IN_PROGRESS', 'CANCELLED')
            WHEN 'IN_PROGRESS' THEN NEW.status IN ('COMPLETED', 'CANCELLED')
            ELSE 0 END;
        IF v_ok = 0 THEN
            RAISE CONCAT('Không thể chuyển giao dịch từ ', OLD.status, ' sang ', NEW.status);
        END IF;

        IF NEW.status = 'CONFIRMED' THEN
            SELECT status, deleted_at INTO v_pstatus, v_pdel FROM products WHERE product_id = OLD.product_id FOR UPDATE;
            IF v_pdel IS NOT NULL OR v_pstatus <> 'SELLING' THEN
                RAISE 'Sản phẩm không còn "Đang bán" nên không thể xác nhận giao dịch';
            END IF;
            SET NEW.confirmed_at = IFNULL(NEW.confirmed_at, NOW());

        ELSEIF NEW.status = 'IN_PROGRESS' THEN
            IF NEW.meeting_point_id IS NULL THEN
                RAISE 'Cần chốt điểm hẹn trước khi bắt đầu giao dịch';
            END IF;
            SET NEW.started_at = IFNULL(NEW.started_at, NOW());

        ELSEIF NEW.status = 'COMPLETED' THEN
            IF NEW.payment_method = 'SANDBOX'
               AND NOT EXISTS (SELECT 1 FROM payments WHERE transaction_id = OLD.transaction_id AND status = 'PAID') THEN
                RAISE 'Giao dịch thanh toán sandbox cần được thanh toán (PAID) trước khi hoàn thành';
            END IF;
            SET NEW.completed_at = IFNULL(NEW.completed_at, NOW());

        ELSEIF NEW.status = 'CANCELLED' THEN
            IF NEW.cancelled_by IS NULL THEN
                SET NEW.cancelled_by = @app_user_id;
            END IF;
            IF NEW.cancelled_by IS NULL OR (NEW.cancelled_by <> OLD.buyer_id AND NEW.cancelled_by <> OLD.seller_id) THEN
                RAISE 'Chỉ người mua hoặc người bán của giao dịch mới được hủy';
            END IF;
            IF NEW.cancel_reason IS NULL THEN
                IF NEW.cancelled_by = OLD.seller_id AND OLD.status = 'PENDING' THEN
                    SET NEW.cancel_reason = 'Người bán từ chối yêu cầu mua';
                ELSEIF NEW.cancelled_by = OLD.buyer_id AND OLD.status = 'PENDING' THEN
                    SET NEW.cancel_reason = 'Người mua hủy yêu cầu mua';
                ELSE
                    SET NEW.cancel_reason = 'Giao dịch bị hủy';
                END IF;
            END IF;
            SET NEW.cancelled_at = IFNULL(NEW.cancelled_at, NOW());
        END IF;
    END IF;
END$$

CREATE TRIGGER trg_transactions_ai AFTER INSERT ON transactions FOR EACH ROW
BEGIN
    DECLARE v_title VARCHAR(200) DEFAULT NULL;
    SELECT title INTO v_title FROM products WHERE product_id = NEW.product_id;
    INSERT INTO transaction_status_history (transaction_id, old_status, new_status, changed_by, note)
    VALUES (NEW.transaction_id, NULL, NEW.status, IFNULL(@app_user_id, NEW.buyer_id), 'Tạo yêu cầu mua');
    CALL sp_notify(NEW.seller_id, 'TRANSACTION_REQUEST', 'Có yêu cầu mua mới',
                   CONCAT('Yêu cầu mua "', IFNULL(v_title, ''), '" - giá đề xuất ', REPLACE(FORMAT(NEW.agreed_price, 0), ',', '.'), 'đ'),
                   'TRANSACTION', NEW.transaction_id);
END$$

CREATE TRIGGER trg_transactions_au AFTER UPDATE ON transactions FOR EACH ROW
BEGIN
    DECLARE v_title VARCHAR(200) DEFAULT NULL;
    DECLARE v_other BIGINT DEFAULT NULL;
    IF NEW.status <> OLD.status THEN
        SELECT title INTO v_title FROM products WHERE product_id = NEW.product_id;
        INSERT INTO transaction_status_history (transaction_id, old_status, new_status, changed_by, note)
        VALUES (NEW.transaction_id, OLD.status, NEW.status,
                IFNULL(@app_user_id, IF(NEW.status = 'CANCELLED', NEW.cancelled_by, NULL)),
                IF(NEW.status = 'CANCELLED', NEW.cancel_reason, NULL));

        IF NEW.status = 'CONFIRMED' THEN
            CALL sp_i_product_reserve(NEW.product_id);
            CALL sp_notify(NEW.buyer_id, 'TRANSACTION_UPDATE', 'Người bán đã xác nhận',
                           CONCAT('Giao dịch ', NEW.transaction_code, ' cho "', IFNULL(v_title, ''), '" đã được xác nhận.'),
                           'TRANSACTION', NEW.transaction_id);
        ELSEIF NEW.status = 'IN_PROGRESS' THEN
            CALL sp_notify(NEW.buyer_id, 'TRANSACTION_UPDATE', 'Giao dịch bắt đầu',
                           CONCAT('Giao dịch ', NEW.transaction_code, ' đang diễn ra.'), 'TRANSACTION', NEW.transaction_id);
            CALL sp_notify(NEW.seller_id, 'TRANSACTION_UPDATE', 'Giao dịch bắt đầu',
                           CONCAT('Giao dịch ', NEW.transaction_code, ' đang diễn ra.'), 'TRANSACTION', NEW.transaction_id);
        ELSEIF NEW.status = 'COMPLETED' THEN
            CALL sp_i_product_sold(NEW.product_id);
            CALL sp_notify(NEW.buyer_id, 'TRANSACTION_UPDATE', 'Giao dịch hoàn thành',
                           CONCAT('Hãy đánh giá người bán của giao dịch ', NEW.transaction_code, '.'), 'TRANSACTION', NEW.transaction_id);
            CALL sp_notify(NEW.seller_id, 'TRANSACTION_UPDATE', 'Giao dịch hoàn thành',
                           CONCAT('Hãy đánh giá người mua của giao dịch ', NEW.transaction_code, '.'), 'TRANSACTION', NEW.transaction_id);
        ELSEIF NEW.status = 'CANCELLED' THEN
            IF OLD.status IN ('CONFIRMED', 'IN_PROGRESS') THEN
                CALL sp_i_product_release(NEW.product_id, NEW.relist_on_cancel);
            END IF;
            IF NEW.cancelled_by = NEW.buyer_id THEN
                SET v_other = NEW.seller_id;
            ELSE
                SET v_other = NEW.buyer_id;
            END IF;
            CALL sp_notify(v_other, 'TRANSACTION_UPDATE', 'Giao dịch bị hủy',
                           CONCAT('Giao dịch ', NEW.transaction_code, ' đã bị hủy: ', IFNULL(NEW.cancel_reason, '')),
                           'TRANSACTION', NEW.transaction_id);
        END IF;
    END IF;
END$$

-- ---------------------------------------------------------------------
-- PAYMENTS
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_payments_bi BEFORE INSERT ON payments FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_price DECIMAL(12,0) DEFAULT NULL;
    DECLARE v_method VARCHAR(20) DEFAULT NULL;
    SELECT status, agreed_price, payment_method INTO v_status, v_price, v_method
      FROM transactions WHERE transaction_id = NEW.transaction_id;
    IF v_status IS NULL OR v_status NOT IN ('CONFIRMED', 'IN_PROGRESS') THEN
        RAISE 'Chỉ tạo thanh toán cho giao dịch đã được xác nhận và chưa kết thúc';
    END IF;
    SET NEW.amount = v_price;
    SET NEW.method = v_method;
    SET NEW.status = 'UNPAID';
    SET NEW.paid_at = NULL;
    SET NEW.refunded_at = NULL;
END$$

CREATE TRIGGER trg_payments_bu BEFORE UPDATE ON payments FOR EACH ROW
BEGIN
    DECLARE v_ok TINYINT DEFAULT 0;
    DECLARE v_tx_status VARCHAR(20) DEFAULT NULL;
    IF NEW.transaction_id <> OLD.transaction_id OR NEW.amount <> OLD.amount OR NEW.method <> OLD.method THEN
        RAISE 'Không được sửa giao dịch, số tiền hoặc phương thức của khoản thanh toán';
    END IF;
    IF NEW.status <> OLD.status THEN
        SET v_ok = CASE OLD.status
            WHEN 'UNPAID' THEN NEW.status IN ('PAID', 'FAILED')
            WHEN 'PAID'   THEN NEW.status = 'REFUNDED'
            ELSE 0 END;
        IF v_ok = 0 THEN
            RAISE CONCAT('Không thể chuyển thanh toán từ ', OLD.status, ' sang ', NEW.status);
        END IF;
        IF NEW.status = 'PAID' THEN
            SET NEW.paid_at = IFNULL(NEW.paid_at, NOW());
        END IF;
        IF NEW.status = 'REFUNDED' THEN
            SELECT status INTO v_tx_status FROM transactions WHERE transaction_id = OLD.transaction_id;
            IF v_tx_status <> 'CANCELLED' THEN
                RAISE 'Chỉ hoàn tiền khi giao dịch đã bị hủy';
            END IF;
            SET NEW.refunded_at = IFNULL(NEW.refunded_at, NOW());
        END IF;
    END IF;
END$$

-- ---------------------------------------------------------------------
-- REVIEWS
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_reviews_bi BEFORE INSERT ON reviews FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_buyer BIGINT DEFAULT NULL;
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE v_completed DATETIME DEFAULT NULL;
    SELECT status, buyer_id, seller_id, completed_at INTO v_status, v_buyer, v_seller, v_completed
      FROM transactions WHERE transaction_id = NEW.transaction_id;
    IF v_status IS NULL OR v_status <> 'COMPLETED' THEN
        RAISE 'Chỉ được đánh giá sau khi giao dịch hoàn thành';
    END IF;
    IF NEW.reviewer_id <> v_buyer AND NEW.reviewer_id <> v_seller THEN
        RAISE 'Chỉ người mua hoặc người bán của giao dịch mới được đánh giá';
    END IF;
    IF NOW() > DATE_ADD(v_completed, INTERVAL fn_setting_int('review_window_days', 30) DAY) THEN
        RAISE CONCAT('Đã quá thời hạn đánh giá (', fn_setting_int('review_window_days', 30), ' ngày)');
    END IF;
    IF NEW.reviewer_id = v_buyer THEN
        SET NEW.reviewee_id = v_seller;
        SET NEW.reviewee_role = 'SELLER';
    ELSE
        SET NEW.reviewee_id = v_buyer;
        SET NEW.reviewee_role = 'BUYER';
    END IF;
END$$

CREATE TRIGGER trg_reviews_bu BEFORE UPDATE ON reviews FOR EACH ROW
BEGIN
    IF NEW.transaction_id <> OLD.transaction_id OR NEW.reviewer_id <> OLD.reviewer_id
       OR NEW.reviewee_id <> OLD.reviewee_id OR NEW.rating <> OLD.rating THEN
        RAISE 'Chỉ được sửa phần nhận xét của đánh giá';
    END IF;
END$$

CREATE TRIGGER trg_reviews_ai AFTER INSERT ON reviews FOR EACH ROW
BEGIN
    CALL sp_i_refresh_rating(NEW.reviewee_id);
    CALL sp_notify(NEW.reviewee_id, 'REVIEW_RECEIVED', 'Bạn nhận được một đánh giá mới',
                   CONCAT(NEW.rating, ' sao', IFNULL(CONCAT(': ', LEFT(NEW.`comment`, 100)), '')),
                   'TRANSACTION', NEW.transaction_id);
END$$

CREATE TRIGGER trg_reviews_ad AFTER DELETE ON reviews FOR EACH ROW
BEGIN
    CALL sp_i_refresh_rating(OLD.reviewee_id);
END$$

-- ---------------------------------------------------------------------
-- REPORTS
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_reports_bi BEFORE INSERT ON reports FOR EACH ROW
BEGIN
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE v_deleted DATETIME DEFAULT NULL;
    DECLARE v_status VARCHAR(20) DEFAULT NULL;
    SELECT status INTO v_status FROM users WHERE user_id = NEW.reporter_id;
    IF v_status IS NULL OR v_status <> 'ACTIVE' THEN
        RAISE 'Chỉ tài khoản đã xác thực mới được báo cáo';
    END IF;
    IF NEW.target_type = 'PRODUCT' THEN
        IF NEW.product_id IS NULL OR NEW.reported_user_id IS NOT NULL THEN
            RAISE 'Báo cáo sản phẩm cần product_id và không được có reported_user_id';
        END IF;
        SELECT seller_id, deleted_at INTO v_seller, v_deleted FROM products WHERE product_id = NEW.product_id;
        IF v_deleted IS NOT NULL THEN
            RAISE 'Bài đăng đã bị xóa';
        END IF;
        IF v_seller = NEW.reporter_id THEN
            RAISE 'Không thể báo cáo bài đăng của chính mình';
        END IF;
    ELSE
        IF NEW.reported_user_id IS NULL OR NEW.product_id IS NOT NULL THEN
            RAISE 'Báo cáo người dùng cần reported_user_id và không được có product_id';
        END IF;
        IF NEW.reported_user_id = NEW.reporter_id THEN
            RAISE 'Không thể tự báo cáo chính mình';
        END IF;
    END IF;
    SET NEW.status = 'PENDING';
    SET NEW.action_taken = 'NONE';
    SET NEW.handled_by = NULL;
    SET NEW.resolved_at = NULL;
END$$

CREATE TRIGGER trg_reports_bu BEFORE UPDATE ON reports FOR EACH ROW
BEGIN
    DECLARE v_ok TINYINT DEFAULT 0;
    DECLARE v_uid BIGINT DEFAULT @app_user_id;
    IF NEW.reporter_id <> OLD.reporter_id OR NEW.target_type <> OLD.target_type
       OR NOT (NEW.product_id <=> OLD.product_id) OR NOT (NEW.reported_user_id <=> OLD.reported_user_id) THEN
        RAISE 'Không được đổi người báo cáo hoặc đối tượng bị báo cáo';
    END IF;
    IF OLD.status IN ('RESOLVED', 'REJECTED') THEN
        RAISE 'Báo cáo đã được xử lý xong';
    END IF;
    IF NEW.status <> OLD.status THEN
        IF v_uid IS NOT NULL AND fn_is_admin(v_uid) = 0 THEN
            RAISE 'Chỉ quản trị viên mới được xử lý báo cáo';
        END IF;
        SET v_ok = CASE OLD.status
            WHEN 'PENDING'   THEN NEW.status IN ('REVIEWING', 'RESOLVED', 'REJECTED')
            WHEN 'REVIEWING' THEN NEW.status IN ('RESOLVED', 'REJECTED')
            ELSE 0 END;
        IF v_ok = 0 THEN
            RAISE CONCAT('Không thể chuyển báo cáo từ ', OLD.status, ' sang ', NEW.status);
        END IF;
        SET NEW.handled_by = IFNULL(NEW.handled_by, v_uid);
        IF NEW.handled_by IS NULL OR fn_is_admin(NEW.handled_by) = 0 THEN
            RAISE 'Người xử lý báo cáo phải là quản trị viên';
        END IF;
        IF NEW.status IN ('RESOLVED', 'REJECTED') THEN
            IF TRIM(IFNULL(NEW.resolution_note, '')) = '' THEN
                RAISE 'Cần ghi chú kết quả xử lý';
            END IF;
            SET NEW.resolved_at = IFNULL(NEW.resolved_at, NOW());
        END IF;
    END IF;
    IF NEW.action_taken = 'PRODUCT_HIDDEN' AND NEW.target_type <> 'PRODUCT' THEN
        RAISE 'Hành động PRODUCT_HIDDEN chỉ áp dụng cho báo cáo sản phẩm';
    END IF;
    IF NEW.action_taken = 'USER_LOCKED' AND NEW.target_type <> 'USER' THEN
        RAISE 'Hành động USER_LOCKED chỉ áp dụng cho báo cáo người dùng';
    END IF;
END$$

CREATE TRIGGER trg_reports_au AFTER UPDATE ON reports FOR EACH ROW
BEGIN
    IF NEW.status IN ('RESOLVED', 'REJECTED') AND OLD.status NOT IN ('RESOLVED', 'REJECTED') THEN
        CALL sp_notify(NEW.reporter_id, 'REPORT_RESULT',
                       IF(NEW.status = 'RESOLVED', 'Báo cáo của bạn đã được xử lý', 'Báo cáo của bạn đã được xem xét'),
                       IFNULL(NEW.resolution_note, ''), 'REPORT', NEW.report_id);
    END IF;
END$$

-- ---------------------------------------------------------------------
-- NOTIFICATIONS: tự điền read_at
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_notifications_bi BEFORE INSERT ON notifications FOR EACH ROW
BEGIN
    IF NEW.is_read = 1 AND NEW.read_at IS NULL THEN
        SET NEW.read_at = NOW();
    END IF;
    IF NEW.is_read = 0 THEN
        SET NEW.read_at = NULL;
    END IF;
END$$

CREATE TRIGGER trg_notifications_bu BEFORE UPDATE ON notifications FOR EACH ROW
BEGIN
    IF NEW.is_read = 1 AND NEW.read_at IS NULL THEN
        SET NEW.read_at = NOW();
    END IF;
    IF NEW.is_read = 0 THEN
        SET NEW.read_at = NULL;
    END IF;
END$$

-- ---------------------------------------------------------------------
-- SELLER_FOLLOWS
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_follows_bi BEFORE INSERT ON seller_follows FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(20) DEFAULT NULL;
    IF NEW.follower_id = NEW.seller_id THEN
        RAISE 'Không thể tự theo dõi chính mình';
    END IF;
    SELECT status INTO v_status FROM users WHERE user_id = NEW.seller_id;
    IF v_status IS NULL OR v_status <> 'ACTIVE' THEN
        RAISE 'Không thể theo dõi tài khoản không hoạt động';
    END IF;
END$$

DELIMITER ;
