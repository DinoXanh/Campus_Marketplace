-- =====================================================================
--  01. CÁC BẢNG (22 bảng + 1 bảng bộ đếm) – MySQL 8.0.16+ / MariaDB 10.4+
-- =====================================================================

CREATE TABLE system_settings (
    setting_key    VARCHAR(80)  NOT NULL,
    setting_value  JSON         NOT NULL COMMENT 'Giá trị cấu hình dạng JSON (số, chuỗi...)',
    description    VARCHAR(255) NULL,
    updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key)
) @@TBL@@ COMMENT='Cấu hình hệ thống dạng khóa-giá trị (giới hạn ảnh, thời hạn bài đăng, khóa đăng nhập...)';

CREATE TABLE system_counters (
    counter_name   VARCHAR(40)  NOT NULL,
    current_value     BIGINT       NOT NULL DEFAULT 0,
    PRIMARY KEY (counter_name)
) @@TBL@@ COMMENT='Bộ đếm thay cho SEQUENCE (dùng sinh mã giao dịch)';

INSERT INTO system_counters (counter_name, current_value) VALUES ('transaction_code', 0);

CREATE TABLE university_domains (
    domain_id          BIGINT       NOT NULL AUTO_INCREMENT,
    university_name    VARCHAR(150) NOT NULL,
    short_name         VARCHAR(30)  NULL,
    email_domain       VARCHAR(190) NOT NULL COMMENT 'Tên miền email trường, vd student.abc.edu.vn',
    campus_latitude    DECIMAL(9,6) NULL COMMENT 'Tâm bản đồ khi mở trang chọn điểm hẹn',
    campus_longitude   DECIMAL(9,6) NULL,
    default_map_zoom   SMALLINT     NOT NULL DEFAULT 16,
    is_active          TINYINT(1)   NOT NULL DEFAULT 1,
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (domain_id),
    UNIQUE KEY uq_domain_email_domain (email_domain),
    CONSTRAINT chk_domain_format CHECK (email_domain REGEXP '^[a-z0-9]([a-z0-9-]*[a-z0-9])?([.][a-z0-9]([a-z0-9-]*[a-z0-9])?)+$'),
    CONSTRAINT chk_domain_coords CHECK ((campus_latitude IS NULL) = (campus_longitude IS NULL)
                                        AND (campus_latitude  IS NULL OR campus_latitude  BETWEEN -90  AND 90)
                                        AND (campus_longitude IS NULL OR campus_longitude BETWEEN -180 AND 180)),
    CONSTRAINT chk_domain_zoom   CHECK (default_map_zoom BETWEEN 1 AND 21)
) @@TBL@@ COMMENT='Danh sách tên miền email trường được phép đăng ký; mỗi trường có toạ độ tâm bản đồ';

CREATE TABLE users (
    user_id                BIGINT       NOT NULL AUTO_INCREMENT,
    domain_id              BIGINT       NOT NULL,
    email                  VARCHAR(190) NOT NULL COMMENT 'Email trường, không phân biệt hoa/thường (collation _ci), phải thuộc tên miền của domain_id',
    password_hash          VARCHAR(255) NOT NULL COMMENT 'Mật khẩu đã băm (bcrypt/argon2) - tuyệt đối không lưu mật khẩu gốc',
    full_name              VARCHAR(100) NOT NULL,
    student_code           VARCHAR(20)  NULL COMMENT 'Mã sinh viên, duy nhất trong từng trường',
    faculty                VARCHAR(100) NULL,
    phone                  VARCHAR(20)  NULL,
    avatar_url             VARCHAR(500) NULL,
    bio                    VARCHAR(500) NULL,
    role                   ENUM('STUDENT','ADMIN') NOT NULL DEFAULT 'STUDENT' COMMENT 'STUDENT hoặc ADMIN',
    status                 ENUM('UNVERIFIED','ACTIVE','LOCKED') NOT NULL DEFAULT 'UNVERIFIED' COMMENT 'UNVERIFIED chưa xác thực email, ACTIVE, LOCKED bị Admin khóa',
    email_verified_at      DATETIME     NULL,
    locked_at              DATETIME     NULL,
    locked_by              BIGINT       NULL,
    locked_reason          VARCHAR(255) NULL,
    failed_login_attempts  SMALLINT     NOT NULL DEFAULT 0 COMMENT 'Số lần đăng nhập sai liên tiếp; vượt ngưỡng sẽ khóa tạm',
    login_locked_until     DATETIME     NULL COMMENT 'Khóa đăng nhập tạm đến thời điểm này (khác với LOCKED do Admin)',
    last_login_at          DATETIME     NULL,
    rating_avg             DECIMAL(3,2) NOT NULL DEFAULT 0 COMMENT 'Điểm đánh giá trung bình 0-5, tự cập nhật khi có đánh giá',
    rating_count           INT          NOT NULL DEFAULT 0,
    created_at             DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at             DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_student_code (domain_id, student_code),
    KEY ix_users_status (status),
    KEY ix_users_role (role),
    CONSTRAINT fk_users_domain    FOREIGN KEY (domain_id) REFERENCES university_domains (domain_id) ON DELETE RESTRICT,
    CONSTRAINT fk_users_locked_by FOREIGN KEY (locked_by) REFERENCES users (user_id) ON DELETE SET NULL,
    CONSTRAINT chk_users_email_format CHECK (email REGEXP '^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+[.][A-Za-z]{2,}$'),
    CONSTRAINT chk_users_phone  CHECK (phone IS NULL OR phone REGEXP '^[+]?[0-9]{9,15}$'),
    CONSTRAINT chk_users_name   CHECK (CHAR_LENGTH(TRIM(full_name)) >= 2),
    CONSTRAINT chk_users_active_verified CHECK (status <> 'ACTIVE' OR email_verified_at IS NOT NULL),
    CONSTRAINT chk_users_locked_info     CHECK (status <> 'LOCKED' OR (locked_at IS NOT NULL AND locked_reason IS NOT NULL)),
    CONSTRAINT chk_users_rating  CHECK (rating_avg BETWEEN 0 AND 5 AND rating_count >= 0),
    CONSTRAINT chk_users_failed  CHECK (failed_login_attempts >= 0)
) @@TBL@@ COMMENT='Tài khoản người dùng. Một tài khoản vừa là người mua vừa là người bán; Admin phân biệt bằng role';

CREATE TABLE refresh_tokens (
    token_id      BIGINT       NOT NULL AUTO_INCREMENT,
    user_id       BIGINT       NOT NULL,
    token_hash    VARCHAR(255) NOT NULL,
    user_agent    VARCHAR(300) NULL,
    ip_address    VARCHAR(45)  NULL,
    expires_at    DATETIME     NOT NULL,
    revoked_at    DATETIME     NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (token_id),
    UNIQUE KEY uq_refresh_token_hash (token_hash),
    KEY ix_refresh_user (user_id, revoked_at),
    KEY ix_refresh_expires (expires_at),
    CONSTRAINT fk_refresh_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT chk_refresh_expiry CHECK (expires_at > created_at)
) @@TBL@@ COMMENT='Phiên đăng nhập (refresh token), chỉ lưu bản băm';

CREATE TABLE verification_tokens (
    token_id      BIGINT       NOT NULL AUTO_INCREMENT,
    user_id       BIGINT       NOT NULL,
    token_type    ENUM('VERIFY_EMAIL','RESET_PASSWORD') NOT NULL,
    token_hash    VARCHAR(255) NOT NULL COMMENT 'Chỉ lưu bản băm của mã/liên kết gửi qua email',
    expires_at    DATETIME     NOT NULL,
    used_at       DATETIME     NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (token_id),
    UNIQUE KEY uq_verification_token_hash (token_hash),
    KEY ix_verif_user_type (user_id, token_type, created_at),
    KEY ix_verif_expires (expires_at),
    CONSTRAINT fk_verif_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT chk_verification_expiry CHECK (expires_at > created_at)
) @@TBL@@ COMMENT='Mã xác thực email / đặt lại mật khẩu, chỉ lưu bản băm, dùng một lần, có hạn';

CREATE TABLE categories (
    category_id   BIGINT       NOT NULL AUTO_INCREMENT,
    parent_id     BIGINT       NULL,
    name          VARCHAR(100) NOT NULL,
    slug          VARCHAR(120) NOT NULL,
    description   VARCHAR(255) NULL,
    icon_url      VARCHAR(500) NULL,
    sort_order    INT          NOT NULL DEFAULT 0,
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    parent_key    BIGINT GENERATED ALWAYS AS (IFNULL(parent_id, 0)) STORED,
    PRIMARY KEY (category_id),
    UNIQUE KEY uq_categories_slug (slug),
    UNIQUE KEY uq_categories_sibling_name (parent_key, name),
    KEY ix_categories_parent (parent_id, sort_order),
    CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories (category_id) ON DELETE RESTRICT,
    CONSTRAINT chk_categories_slug CHECK (slug REGEXP '^[a-z0-9]+(-[a-z0-9]+)*$')
) @@TBL@@ COMMENT='Danh mục sản phẩm dạng cây cha-con (tối đa 3 cấp)';

CREATE TABLE meeting_points (
    point_id       BIGINT       NOT NULL AUTO_INCREMENT,
    domain_id      BIGINT       NULL,
    created_by     BIGINT       NULL,
    name           VARCHAR(150) NOT NULL,
    description    VARCHAR(255) NULL,
    address        VARCHAR(255) NULL,
    latitude       DECIMAL(9,6) NOT NULL,
    longitude      DECIMAL(9,6) NOT NULL,
    map_place_id   VARCHAR(120) NULL COMMENT 'place_id của Google Maps (nếu chọn từ bản đồ)',
    point_type     ENUM('GATE','LIBRARY','CANTEEN','STUDENT_AREA','DORMITORY','OTHER','CUSTOM') NOT NULL DEFAULT 'CUSTOM',
    is_suggested   TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = địa điểm gợi ý an toàn do Admin duyệt',
    is_active      TINYINT(1)   NOT NULL DEFAULT 1,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (point_id),
    KEY ix_mp_domain_active (domain_id, is_active),
    KEY ix_mp_suggested (domain_id, is_suggested, is_active, point_type),
    KEY ix_mp_created_by (created_by),
    CONSTRAINT fk_mp_domain  FOREIGN KEY (domain_id)  REFERENCES university_domains (domain_id) ON DELETE CASCADE,
    CONSTRAINT fk_mp_creator FOREIGN KEY (created_by) REFERENCES users (user_id) ON DELETE SET NULL,
    CONSTRAINT chk_mp_coords CHECK (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180)
) @@TBL@@ COMMENT='Điểm hẹn giao dịch: điểm gợi ý do Admin duyệt hoặc điểm người dùng tự chọn trên bản đồ';

CREATE TABLE products (
    product_id        BIGINT        NOT NULL AUTO_INCREMENT,
    seller_id         BIGINT        NOT NULL,
    category_id       BIGINT        NOT NULL,
    title             VARCHAR(200)  NOT NULL,
    description       VARCHAR(5000) NOT NULL DEFAULT '',
    price             DECIMAL(12,0) NOT NULL COMMENT 'Giá bán (VND), 0 đến 999.999.999',
    is_negotiable     TINYINT(1)    NOT NULL DEFAULT 1 COMMENT 'Cho phép người mua đề xuất giá khác',
    item_condition    ENUM('NEW','LIKE_NEW','GOOD','FAIR','POOR') NOT NULL COMMENT 'Tình trạng sản phẩm',
    status            ENUM('SELLING','RESERVED','SOLD','HIDDEN','EXPIRED') NOT NULL DEFAULT 'SELLING' COMMENT 'SELLING đang bán, RESERVED giữ chỗ, SOLD đã bán, HIDDEN ẩn, EXPIRED hết hạn',
    hidden_by_admin   TINYINT(1)    NOT NULL DEFAULT 0 COMMENT '1 nếu bài bị Admin ẩn do vi phạm; người bán không tự mở lại được',
    admin_hidden_reason VARCHAR(255) NULL,
    location_text     VARCHAR(255)  NULL COMMENT 'Khu vực giao dịch, không lưu địa chỉ nhà',
    latitude          DECIMAL(9,6)  NULL,
    longitude         DECIMAL(9,6)  NULL,
    attributes        JSON          NOT NULL DEFAULT ('{}') COMMENT 'Thuộc tính mở rộng dạng JSON (tác giả, hãng, cấu hình...)',
    thumbnail_url     VARCHAR(500)  NULL COMMENT 'Ảnh đại diện, tự đồng bộ từ ảnh chính',
    view_count        INT           NOT NULL DEFAULT 0,
    favorite_count    INT           NOT NULL DEFAULT 0 COMMENT 'Số lượt yêu thích, tự cập nhật',
    expires_at        DATETIME      NULL COMMENT 'Hạn hiển thị; để trống thì trigger tự điền theo cấu hình product_ttl_days',
    sold_at           DATETIME      NULL,
    deleted_at        DATETIME      NULL COMMENT 'Xóa mềm; NULL = chưa xóa',
    created_at        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    search_text       TEXT          NULL COMMENT 'Tiêu đề + mô tả đã bỏ dấu, chữ thường - do trigger tự điền, phục vụ tìm kiếm không dấu',
    PRIMARY KEY (product_id),
    KEY ix_products_seller (seller_id, status, created_at),
    KEY ix_products_category (category_id, status, created_at),
    KEY ix_products_listing (status, created_at),
    KEY ix_products_price (status, price),
    KEY ix_products_condition (status, item_condition),
    KEY ix_products_expiry (status, expires_at),
    KEY ix_products_geo (latitude, longitude),
    CONSTRAINT fk_products_seller   FOREIGN KEY (seller_id)   REFERENCES users (user_id)          ON DELETE RESTRICT,
    CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories (category_id) ON DELETE RESTRICT,
    CONSTRAINT chk_products_title  CHECK (CHAR_LENGTH(TRIM(title)) BETWEEN 5 AND 200),
    CONSTRAINT chk_products_desc   CHECK (CHAR_LENGTH(description) <= 5000),
    CONSTRAINT chk_products_price  CHECK (price >= 0 AND price <= 999999999),
    CONSTRAINT chk_products_coords CHECK ((latitude IS NULL) = (longitude IS NULL)
                                          AND (latitude  IS NULL OR latitude  BETWEEN -90  AND 90)
                                          AND (longitude IS NULL OR longitude BETWEEN -180 AND 180)),
    CONSTRAINT chk_products_sold   CHECK ((status = 'SOLD') = (sold_at IS NOT NULL)),
    CONSTRAINT chk_products_admin_hidden CHECK (hidden_by_admin = 0 OR status = 'HIDDEN'),
    CONSTRAINT chk_products_counters CHECK (view_count >= 0 AND favorite_count >= 0),
    CONSTRAINT chk_products_attrs  CHECK (JSON_TYPE(attributes) = 'OBJECT'),
    CONSTRAINT chk_products_expires CHECK (expires_at IS NOT NULL)
) @@TBL@@ COMMENT='Bài đăng bán sản phẩm; xóa mềm bằng deleted_at; máy trạng thái SELLING/RESERVED/SOLD/HIDDEN/EXPIRED';

CREATE TABLE product_images (
    image_id         BIGINT       NOT NULL AUTO_INCREMENT,
    product_id       BIGINT       NOT NULL,
    image_url        VARCHAR(500) NOT NULL,
    is_primary       TINYINT(1)   NOT NULL DEFAULT 0 COMMENT 'Ảnh chính (đúng một ảnh mỗi sản phẩm)',
    sort_order       INT          NOT NULL DEFAULT 0,
    mime_type        VARCHAR(30)  NOT NULL DEFAULT 'image/jpeg',
    file_size_bytes  INT          NOT NULL,
    width            INT          NULL,
    height           INT          NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    primary_flag     TINYINT GENERATED ALWAYS AS (IF(is_primary = 1, 1, NULL)) STORED,
    PRIMARY KEY (image_id),
    UNIQUE KEY uq_product_primary_image (product_id, primary_flag),
    KEY ix_product_images_product (product_id, sort_order, image_id),
    CONSTRAINT fk_images_product FOREIGN KEY (product_id) REFERENCES products (product_id) ON DELETE CASCADE,
    CONSTRAINT chk_img_mime CHECK (mime_type IN ('image/jpeg', 'image/png', 'image/webp')),
    CONSTRAINT chk_img_size CHECK (file_size_bytes > 0 AND file_size_bytes <= 5242880),
    CONSTRAINT chk_img_dim  CHECK ((width IS NULL OR width > 0) AND (height IS NULL OR height > 0))
) @@TBL@@ COMMENT='Ảnh sản phẩm: tối đa 10 ảnh, đúng 1 ảnh chính, mỗi ảnh tối đa 5MB (jpeg/png/webp)';

CREATE TABLE favorites (
    user_id      BIGINT   NOT NULL,
    product_id   BIGINT   NOT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, product_id),
    KEY ix_favorites_product (product_id),
    KEY ix_favorites_user (user_id, created_at),
    CONSTRAINT fk_fav_user    FOREIGN KEY (user_id)    REFERENCES users (user_id)       ON DELETE CASCADE,
    CONSTRAINT fk_fav_product FOREIGN KEY (product_id) REFERENCES products (product_id) ON DELETE CASCADE
) @@TBL@@ COMMENT='Sản phẩm người dùng đã lưu yêu thích (quan hệ N-N)';

CREATE TABLE conversations (
    conversation_id  BIGINT   NOT NULL AUTO_INCREMENT,
    product_id       BIGINT   NOT NULL,
    buyer_id         BIGINT   NOT NULL,
    seller_id        BIGINT   NOT NULL,
    last_message_at  DATETIME NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (conversation_id),
    UNIQUE KEY uq_conversation (product_id, buyer_id),
    KEY ix_conv_buyer (buyer_id, last_message_at),
    KEY ix_conv_seller (seller_id, last_message_at),
    CONSTRAINT fk_conv_product FOREIGN KEY (product_id) REFERENCES products (product_id) ON DELETE CASCADE,
    CONSTRAINT fk_conv_buyer   FOREIGN KEY (buyer_id)   REFERENCES users (user_id)       ON DELETE CASCADE,
    CONSTRAINT fk_conv_seller  FOREIGN KEY (seller_id)  REFERENCES users (user_id)       ON DELETE CASCADE
) @@TBL@@ COMMENT='Cuộc trò chuyện theo ngữ cảnh sản phẩm giữa 1 người mua và người bán; duy nhất theo (product, buyer)';

CREATE TABLE messages (
    message_id        BIGINT        NOT NULL AUTO_INCREMENT,
    conversation_id   BIGINT        NOT NULL,
    sender_id         BIGINT        NOT NULL,
    message_type      ENUM('TEXT','PRICE_OFFER','LOCATION','SYSTEM') NOT NULL DEFAULT 'TEXT',
    content           VARCHAR(2000) NULL,
    offered_price     DECIMAL(12,0) NULL COMMENT 'Giá đề xuất, bắt buộc khi message_type = PRICE_OFFER',
    meeting_point_id  BIGINT        NULL COMMENT 'Điểm hẹn được chia sẻ, bắt buộc khi message_type = LOCATION',
    status            ENUM('SENT','DELIVERED','READ') NOT NULL DEFAULT 'SENT',
    sent_at           DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at           DATETIME      NULL,
    PRIMARY KEY (message_id),
    KEY ix_msg_conv_time (conversation_id, sent_at, message_id),
    KEY ix_msg_unread (conversation_id, status, sender_id),
    KEY ix_msg_sender (sender_id),
    KEY ix_msg_point (meeting_point_id),
    CONSTRAINT fk_msg_conv   FOREIGN KEY (conversation_id)  REFERENCES conversations (conversation_id) ON DELETE CASCADE,
    CONSTRAINT fk_msg_sender FOREIGN KEY (sender_id)        REFERENCES users (user_id)                 ON DELETE CASCADE,
    CONSTRAINT fk_msg_point  FOREIGN KEY (meeting_point_id) REFERENCES meeting_points (point_id)       ON DELETE SET NULL,
    CONSTRAINT chk_msg_text  CHECK (message_type <> 'TEXT' OR CHAR_LENGTH(TRIM(IFNULL(content, ''))) > 0),
    CONSTRAINT chk_msg_offer CHECK (message_type <> 'PRICE_OFFER' OR (offered_price IS NOT NULL AND offered_price >= 0)),
    CONSTRAINT chk_msg_read  CHECK ((status = 'READ') = (read_at IS NOT NULL))
) @@TBL@@ COMMENT='Tin nhắn: TEXT, PRICE_OFFER (đề xuất giá), LOCATION (chia sẻ điểm hẹn), SYSTEM (tin hệ thống)';

CREATE TABLE transactions (
    transaction_id      BIGINT        NOT NULL AUTO_INCREMENT,
    transaction_code    VARCHAR(30)   NULL COMMENT 'Mã giao dịch hiển thị, dạng TXyymmdd + 6 số, do trigger tự sinh',
    product_id          BIGINT        NOT NULL,
    buyer_id            BIGINT        NOT NULL,
    seller_id           BIGINT        NOT NULL,
    conversation_id     BIGINT        NULL,
    meeting_point_id    BIGINT        NULL,
    listed_price        DECIMAL(12,0) NOT NULL COMMENT 'Giá niêm yết tại thời điểm tạo yêu cầu (snapshot)',
    agreed_price        DECIMAL(12,0) NOT NULL COMMENT 'Giá thỏa thuận giữa hai bên',
    payment_method      ENUM('CASH','BANK_TRANSFER','SANDBOX') NOT NULL DEFAULT 'CASH',
    status              ENUM('PENDING','CONFIRMED','IN_PROGRESS','COMPLETED','CANCELLED') NOT NULL DEFAULT 'PENDING' COMMENT 'PENDING chờ xác nhận, CONFIRMED đã xác nhận, IN_PROGRESS đang giao dịch, COMPLETED hoàn thành, CANCELLED đã hủy',
    buyer_note          VARCHAR(500)  NULL,
    meet_time           DATETIME      NULL,
    relist_on_cancel    TINYINT(1)    NOT NULL DEFAULT 1 COMMENT 'Khi hủy sau xác nhận: 1 = đưa sản phẩm về Đang bán, 0 = ẩn sản phẩm',
    requested_at        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    confirmed_at        DATETIME      NULL,
    started_at          DATETIME      NULL,
    buyer_completed_at  DATETIME      NULL COMMENT 'Người mua xác nhận đã nhận hàng',
    seller_completed_at DATETIME      NULL COMMENT 'Người bán xác nhận đã giao hàng; đủ cả hai thì giao dịch tự COMPLETED',
    completed_at        DATETIME      NULL,
    cancelled_at        DATETIME      NULL,
    cancelled_by        BIGINT        NULL COMMENT 'Người hủy/từ chối giao dịch',
    cancel_reason       VARCHAR(255)  NULL,
    updated_at          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    active_flag         TINYINT GENERATED ALWAYS AS (IF(status IN ('CONFIRMED','IN_PROGRESS','COMPLETED'), 1, NULL)) STORED,
    pending_flag        TINYINT GENERATED ALWAYS AS (IF(status = 'PENDING', 1, NULL)) STORED,
    PRIMARY KEY (transaction_id),
    UNIQUE KEY uq_transactions_code (transaction_code),
    UNIQUE KEY uq_tx_one_active_per_product (product_id, active_flag),
    UNIQUE KEY uq_tx_one_pending_per_buyer (product_id, buyer_id, pending_flag),
    KEY ix_tx_buyer (buyer_id, status, requested_at),
    KEY ix_tx_seller (seller_id, status, requested_at),
    KEY ix_tx_product (product_id, status),
    KEY ix_tx_conv (conversation_id),
    KEY ix_tx_point (meeting_point_id),
    KEY ix_tx_cancelled_by (cancelled_by),
    CONSTRAINT fk_tx_product FOREIGN KEY (product_id)       REFERENCES products (product_id)         ON DELETE RESTRICT,
    CONSTRAINT fk_tx_buyer   FOREIGN KEY (buyer_id)         REFERENCES users (user_id)               ON DELETE RESTRICT,
    CONSTRAINT fk_tx_seller  FOREIGN KEY (seller_id)        REFERENCES users (user_id)               ON DELETE RESTRICT,
    CONSTRAINT fk_tx_conv    FOREIGN KEY (conversation_id)  REFERENCES conversations (conversation_id) ON DELETE SET NULL,
    CONSTRAINT fk_tx_point   FOREIGN KEY (meeting_point_id) REFERENCES meeting_points (point_id)     ON DELETE SET NULL,
    CONSTRAINT fk_tx_cancelled_by FOREIGN KEY (cancelled_by) REFERENCES users (user_id)              ON DELETE SET NULL,
    CONSTRAINT chk_tx_code      CHECK (transaction_code IS NOT NULL),
    CONSTRAINT chk_tx_prices    CHECK (listed_price >= 0 AND agreed_price >= 0),
    CONSTRAINT chk_tx_confirmed CHECK (status NOT IN ('CONFIRMED','IN_PROGRESS','COMPLETED') OR confirmed_at IS NOT NULL),
    CONSTRAINT chk_tx_started   CHECK (status NOT IN ('IN_PROGRESS','COMPLETED') OR started_at IS NOT NULL),
    CONSTRAINT chk_tx_completed CHECK ((status = 'COMPLETED') = (completed_at IS NOT NULL)
                                       AND (status <> 'COMPLETED' OR (buyer_completed_at IS NOT NULL AND seller_completed_at IS NOT NULL))),
    CONSTRAINT chk_tx_cancelled CHECK ((status = 'CANCELLED') = (cancelled_at IS NOT NULL)
                                       AND (status <> 'CANCELLED' OR cancel_reason IS NOT NULL))
) @@TBL@@ COMMENT='Giao dịch/đơn hàng: PENDING -> CONFIRMED -> IN_PROGRESS -> COMPLETED hoặc CANCELLED';

CREATE TABLE transaction_status_history (
    history_id      BIGINT       NOT NULL AUTO_INCREMENT,
    transaction_id  BIGINT       NOT NULL,
    old_status      ENUM('PENDING','CONFIRMED','IN_PROGRESS','COMPLETED','CANCELLED') NULL,
    new_status      ENUM('PENDING','CONFIRMED','IN_PROGRESS','COMPLETED','CANCELLED') NOT NULL,
    changed_by      BIGINT       NULL COMMENT 'NULL = hệ thống',
    note            VARCHAR(255) NULL,
    changed_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (history_id),
    KEY ix_tx_history (transaction_id, changed_at),
    KEY ix_tx_history_user (changed_by),
    CONSTRAINT fk_txh_tx   FOREIGN KEY (transaction_id) REFERENCES transactions (transaction_id) ON DELETE CASCADE,
    CONSTRAINT fk_txh_user FOREIGN KEY (changed_by)     REFERENCES users (user_id)               ON DELETE SET NULL
) @@TBL@@ COMMENT='Lịch sử mọi mốc trạng thái giao dịch; chỉ ghi thêm (append-only)';

CREATE TABLE payments (
    payment_id       BIGINT        NOT NULL AUTO_INCREMENT,
    transaction_id   BIGINT        NOT NULL,
    amount           DECIMAL(12,0) NOT NULL COMMENT 'Số tiền thu, luôn bằng agreed_price của giao dịch',
    method           ENUM('CASH','BANK_TRANSFER','SANDBOX') NOT NULL,
    status           ENUM('UNPAID','PAID','REFUNDED','FAILED') NOT NULL DEFAULT 'UNPAID',
    gateway_name     VARCHAR(50)   NULL,
    gateway_txn_ref  VARCHAR(100)  NULL COMMENT 'Mã tham chiếu cổng thanh toán (không lưu số thẻ)',
    failure_reason   VARCHAR(255)  NULL,
    paid_at          DATETIME      NULL,
    refunded_at      DATETIME      NULL,
    created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    live_flag        TINYINT GENERATED ALWAYS AS (IF(status IN ('UNPAID','PAID'), 1, NULL)) STORED,
    PRIMARY KEY (payment_id),
    UNIQUE KEY uq_pay_one_live_per_tx (transaction_id, live_flag),
    UNIQUE KEY uq_pay_gateway_ref (gateway_name, gateway_txn_ref),
    CONSTRAINT fk_pay_tx FOREIGN KEY (transaction_id) REFERENCES transactions (transaction_id) ON DELETE RESTRICT,
    CONSTRAINT chk_pay_amount  CHECK (amount >= 0),
    CONSTRAINT chk_pay_paid    CHECK ((status IN ('PAID','REFUNDED')) = (paid_at IS NOT NULL)),
    CONSTRAINT chk_pay_refund  CHECK ((status = 'REFUNDED') = (refunded_at IS NOT NULL)),
    CONSTRAINT chk_pay_gateway CHECK (method <> 'SANDBOX' OR gateway_name IS NOT NULL)
) @@TBL@@ COMMENT='Thanh toán sandbox hoặc ghi nhận phương thức thanh toán; không lưu dữ liệu thẻ';

CREATE TABLE reviews (
    review_id       BIGINT       NOT NULL AUTO_INCREMENT,
    transaction_id  BIGINT       NOT NULL,
    reviewer_id     BIGINT       NOT NULL,
    reviewee_id     BIGINT       NOT NULL,
    reviewee_role   ENUM('BUYER','SELLER') NOT NULL COMMENT 'Vai trò của người được đánh giá trong giao dịch',
    rating          SMALLINT     NOT NULL COMMENT 'Số sao từ 1 đến 5',
    comment         VARCHAR(1000) NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (review_id),
    UNIQUE KEY uq_review_once (transaction_id, reviewer_id),
    KEY ix_reviews_reviewee (reviewee_id, reviewee_role, created_at),
    KEY ix_reviews_reviewer (reviewer_id),
    CONSTRAINT fk_review_tx       FOREIGN KEY (transaction_id) REFERENCES transactions (transaction_id) ON DELETE RESTRICT,
    CONSTRAINT fk_review_reviewer FOREIGN KEY (reviewer_id)    REFERENCES users (user_id)               ON DELETE CASCADE,
    CONSTRAINT fk_review_reviewee FOREIGN KEY (reviewee_id)    REFERENCES users (user_id)               ON DELETE CASCADE,
    CONSTRAINT chk_review_rating CHECK (rating BETWEEN 1 AND 5)
) @@TBL@@ COMMENT='Đánh giá 1-5 sao sau giao dịch hoàn thành; mỗi bên đánh giá một lần';

CREATE TABLE reports (
    report_id          BIGINT        NOT NULL AUTO_INCREMENT,
    reporter_id        BIGINT        NOT NULL,
    target_type        ENUM('PRODUCT','USER') NOT NULL COMMENT 'PRODUCT (báo cáo bài đăng) hoặc USER (báo cáo tài khoản)',
    product_id         BIGINT        NULL,
    reported_user_id   BIGINT        NULL,
    reason             ENUM('SPAM','FAKE_ITEM','PROHIBITED_ITEM','SCAM','HARASSMENT','WRONG_CATEGORY','OTHER') NOT NULL,
    description        VARCHAR(2000) NOT NULL,
    evidence_urls      JSON          NOT NULL DEFAULT ('[]') COMMENT 'Mảng JSON các đường dẫn ảnh bằng chứng (tối đa 5)',
    status             ENUM('PENDING','REVIEWING','RESOLVED','REJECTED') NOT NULL DEFAULT 'PENDING',
    action_taken       ENUM('NONE','WARNING','PRODUCT_HIDDEN','USER_LOCKED') NOT NULL DEFAULT 'NONE',
    handled_by         BIGINT        NULL COMMENT 'Admin xử lý báo cáo',
    resolution_note    VARCHAR(1000) NULL,
    created_at         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at        DATETIME      NULL,
    updated_at         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    open_flag          TINYINT GENERATED ALWAYS AS (IF(status IN ('PENDING','REVIEWING'), 1, NULL)) STORED,
    PRIMARY KEY (report_id),
    UNIQUE KEY uq_report_open_product (reporter_id, product_id, open_flag),
    UNIQUE KEY uq_report_open_user (reporter_id, reported_user_id, open_flag),
    KEY ix_reports_queue (status, created_at),
    KEY ix_reports_product (product_id),
    KEY ix_reports_user (reported_user_id),
    KEY ix_reports_handler (handled_by),
    CONSTRAINT fk_report_reporter FOREIGN KEY (reporter_id)      REFERENCES users (user_id)       ON DELETE CASCADE,
    CONSTRAINT fk_report_product  FOREIGN KEY (product_id)       REFERENCES products (product_id) ON DELETE CASCADE,
    CONSTRAINT fk_report_user     FOREIGN KEY (reported_user_id) REFERENCES users (user_id)       ON DELETE CASCADE,
    CONSTRAINT fk_report_handler  FOREIGN KEY (handled_by)       REFERENCES users (user_id)       ON DELETE SET NULL,
    CONSTRAINT chk_report_desc     CHECK (CHAR_LENGTH(TRIM(description)) >= 10),
    CONSTRAINT chk_report_evidence CHECK (JSON_TYPE(evidence_urls) = 'ARRAY' AND JSON_LENGTH(evidence_urls) <= 5),
    CONSTRAINT chk_report_resolved CHECK ((status IN ('RESOLVED','REJECTED')) = (resolved_at IS NOT NULL))
) @@TBL@@ COMMENT='Báo cáo vi phạm sản phẩm hoặc tài khoản và tiến độ xử lý của Admin';

CREATE TABLE notifications (
    notification_id  BIGINT       NOT NULL AUTO_INCREMENT,
    user_id          BIGINT       NOT NULL,
    `type`           ENUM('NEW_MESSAGE','TRANSACTION_REQUEST','TRANSACTION_UPDATE','REVIEW_RECEIVED','REPORT_RESULT','PRODUCT_UPDATE','ACCOUNT','SYSTEM') NOT NULL,
    title            VARCHAR(150) NOT NULL,
    content          VARCHAR(500) NOT NULL,
    ref_type         VARCHAR(30)  NULL COMMENT 'Loại đối tượng liên quan: PRODUCT, TRANSACTION, CONVERSATION, REPORT, USER',
    ref_id           BIGINT       NULL COMMENT 'Khóa chính của đối tượng liên quan',
    is_read          TINYINT(1)   NOT NULL DEFAULT 0,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at          DATETIME     NULL,
    PRIMARY KEY (notification_id),
    KEY ix_notif_user (user_id, created_at),
    KEY ix_notif_unread (user_id, is_read, created_at),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT chk_notif_ref  CHECK ((ref_type IS NULL) = (ref_id IS NULL)),
    CONSTRAINT chk_notif_read CHECK (is_read = (read_at IS NOT NULL))
) @@TBL@@ COMMENT='Thông báo cho người dùng theo sự kiện (tin nhắn, giao dịch, báo cáo...)';

CREATE TABLE admin_logs (
    log_id        BIGINT       NOT NULL AUTO_INCREMENT,
    admin_id      BIGINT       NULL COMMENT 'Quản trị viên thực hiện; NULL nếu tài khoản đã bị gỡ',
    action        ENUM('LOCK_USER','UNLOCK_USER','HIDE_PRODUCT','UNHIDE_PRODUCT','DELETE_PRODUCT',
                       'REPORT_REVIEW','REPORT_RESOLVE','REPORT_REJECT',
                       'CATEGORY_CREATE','CATEGORY_UPDATE','CATEGORY_DELETE',
                       'DOMAIN_CREATE','DOMAIN_UPDATE','DOMAIN_DELETE',
                       'MEETING_POINT_CREATE','MEETING_POINT_UPDATE','MEETING_POINT_DELETE',
                       'SETTING_UPDATE') NOT NULL,
    target_type   VARCHAR(30)  NULL,
    target_id     BIGINT       NULL,
    report_id     BIGINT       NULL,
    detail        JSON         NOT NULL DEFAULT ('{}') COMMENT 'Chi tiết hành động dạng JSON (lý do, giá trị trước/sau)',
    ip_address    VARCHAR(45)  NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (log_id),
    KEY ix_adminlog_admin (admin_id, created_at),
    KEY ix_adminlog_action (action, created_at),
    KEY ix_adminlog_target (target_type, target_id),
    KEY ix_adminlog_report (report_id),
    CONSTRAINT fk_adminlog_admin  FOREIGN KEY (admin_id)  REFERENCES users (user_id)     ON DELETE SET NULL,
    CONSTRAINT fk_adminlog_report FOREIGN KEY (report_id) REFERENCES reports (report_id) ON DELETE SET NULL
) @@TBL@@ COMMENT='Nhật ký thao tác quản trị; chỉ ghi thêm, dùng để truy vết';

CREATE TABLE seller_follows (
    follower_id  BIGINT   NOT NULL,
    seller_id    BIGINT   NOT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (follower_id, seller_id),
    KEY ix_follow_seller (seller_id),
    CONSTRAINT fk_follow_follower FOREIGN KEY (follower_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT fk_follow_seller   FOREIGN KEY (seller_id)   REFERENCES users (user_id) ON DELETE CASCADE
) @@TBL@@ COMMENT='Người dùng theo dõi người bán (mở rộng giai đoạn 3)';

CREATE TABLE view_history (
    user_id          BIGINT   NOT NULL,
    product_id       BIGINT   NOT NULL,
    view_count       INT      NOT NULL DEFAULT 1,
    first_viewed_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_viewed_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, product_id),
    KEY ix_view_user_time (user_id, last_viewed_at),
    KEY ix_view_product (product_id),
    CONSTRAINT fk_view_user    FOREIGN KEY (user_id)    REFERENCES users (user_id)       ON DELETE CASCADE,
    CONSTRAINT fk_view_product FOREIGN KEY (product_id) REFERENCES products (product_id) ON DELETE CASCADE
) @@TBL@@ COMMENT='Sản phẩm đã xem gần đây (mở rộng giai đoạn 3)';

CREATE TABLE search_history (
    search_id     BIGINT       NOT NULL AUTO_INCREMENT,
    user_id       BIGINT       NOT NULL,
    keyword       VARCHAR(200) NULL,
    filters       JSON         NOT NULL DEFAULT ('{}'),
    result_count  INT          NULL,
    searched_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (search_id),
    KEY ix_search_user_time (user_id, searched_at),
    CONSTRAINT fk_search_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT chk_search_not_empty CHECK (keyword IS NOT NULL OR JSON_LENGTH(filters) > 0)
) @@TBL@@ COMMENT='Lịch sử tìm kiếm (mở rộng giai đoạn 3)';
