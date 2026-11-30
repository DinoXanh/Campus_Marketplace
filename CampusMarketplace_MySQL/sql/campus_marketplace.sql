-- =====================================================================
--  CAMPUS MARKETPLACE - CƠ SỞ DỮ LIỆU MySQL 8.0.16+ / MariaDB 10.4+ (XAMPP, phpMyAdmin)
--  Import: phpMyAdmin > tab Nhập (Import) > chọn file > bộ ký tự utf-8 > Thực hiện
-- =====================================================================
SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';
CREATE DATABASE IF NOT EXISTS campus_marketplace CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE campus_marketplace;
ALTER DATABASE CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- =====================================================================
--  01. CÁC BẢNG (22 bảng + 1 bảng bộ đếm) – MySQL 8.0.16+ / MariaDB 10.4+
-- =====================================================================

CREATE TABLE system_settings (
    setting_key    VARCHAR(80)  NOT NULL,
    setting_value  JSON         NOT NULL COMMENT 'Giá trị cấu hình dạng JSON (số, chuỗi...)',
    description    VARCHAR(255) NULL,
    updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Cấu hình hệ thống dạng khóa-giá trị (giới hạn ảnh, thời hạn bài đăng, khóa đăng nhập...)';

CREATE TABLE system_counters (
    counter_name   VARCHAR(40)  NOT NULL,
    current_value     BIGINT       NOT NULL DEFAULT 0,
    PRIMARY KEY (counter_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bộ đếm thay cho SEQUENCE (dùng sinh mã giao dịch)';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Danh sách tên miền email trường được phép đăng ký; mỗi trường có toạ độ tâm bản đồ';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Tài khoản người dùng. Một tài khoản vừa là người mua vừa là người bán; Admin phân biệt bằng role';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Phiên đăng nhập (refresh token), chỉ lưu bản băm';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Mã xác thực email / đặt lại mật khẩu, chỉ lưu bản băm, dùng một lần, có hạn';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Danh mục sản phẩm dạng cây cha-con (tối đa 3 cấp)';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Điểm hẹn giao dịch: điểm gợi ý do Admin duyệt hoặc điểm người dùng tự chọn trên bản đồ';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bài đăng bán sản phẩm; xóa mềm bằng deleted_at; máy trạng thái SELLING/RESERVED/SOLD/HIDDEN/EXPIRED';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Ảnh sản phẩm: tối đa 10 ảnh, đúng 1 ảnh chính, mỗi ảnh tối đa 5MB (jpeg/png/webp)';

CREATE TABLE favorites (
    user_id      BIGINT   NOT NULL,
    product_id   BIGINT   NOT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, product_id),
    KEY ix_favorites_product (product_id),
    KEY ix_favorites_user (user_id, created_at),
    CONSTRAINT fk_fav_user    FOREIGN KEY (user_id)    REFERENCES users (user_id)       ON DELETE CASCADE,
    CONSTRAINT fk_fav_product FOREIGN KEY (product_id) REFERENCES products (product_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Sản phẩm người dùng đã lưu yêu thích (quan hệ N-N)';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Cuộc trò chuyện theo ngữ cảnh sản phẩm giữa 1 người mua và người bán; duy nhất theo (product, buyer)';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Tin nhắn: TEXT, PRICE_OFFER (đề xuất giá), LOCATION (chia sẻ điểm hẹn), SYSTEM (tin hệ thống)';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Giao dịch/đơn hàng: PENDING -> CONFIRMED -> IN_PROGRESS -> COMPLETED hoặc CANCELLED';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Lịch sử mọi mốc trạng thái giao dịch; chỉ ghi thêm (append-only)';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Thanh toán sandbox hoặc ghi nhận phương thức thanh toán; không lưu dữ liệu thẻ';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Đánh giá 1-5 sao sau giao dịch hoàn thành; mỗi bên đánh giá một lần';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Báo cáo vi phạm sản phẩm hoặc tài khoản và tiến độ xử lý của Admin';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Thông báo cho người dùng theo sự kiện (tin nhắn, giao dịch, báo cáo...)';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Nhật ký thao tác quản trị; chỉ ghi thêm, dùng để truy vết';

CREATE TABLE seller_follows (
    follower_id  BIGINT   NOT NULL,
    seller_id    BIGINT   NOT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (follower_id, seller_id),
    KEY ix_follow_seller (seller_id),
    CONSTRAINT fk_follow_follower FOREIGN KEY (follower_id) REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT fk_follow_seller   FOREIGN KEY (seller_id)   REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Người dùng theo dõi người bán (mở rộng giai đoạn 3)';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Sản phẩm đã xem gần đây (mở rộng giai đoạn 3)';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Lịch sử tìm kiếm (mở rộng giai đoạn 3)';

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
    DECLARE v_from VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT 'àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩòóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđ';
    DECLARE v_to   VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT 'aaaaaaaaaaaaaaaaaeeeeeeeeeeeiiiiiooooooooooooooooouuuuuuuuuuuyyyyyd';
    DECLARE v_i    INT DEFAULT 1;
    IF p_text IS NULL THEN
        RETURN NULL;
    END IF;
    SET v_s = LOWER(p_text);
    WHILE v_i <= 67 DO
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    SET v_msg = LEFT('Bảng lịch sử trạng thái chỉ cho phép ghi thêm, không được sửa/xóa', 120);
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
END$$
CREATE TRIGGER trg_txh_bd BEFORE DELETE ON transaction_status_history FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    SET v_msg = LEFT('Bảng lịch sử trạng thái chỉ cho phép ghi thêm, không được sửa/xóa', 120);
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
END$$

CREATE TRIGGER trg_admin_logs_bu BEFORE UPDATE ON admin_logs FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    SET v_msg = LEFT('Nhật ký quản trị chỉ cho phép ghi thêm, không được sửa/xóa', 120);
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
END$$
CREATE TRIGGER trg_admin_logs_bd BEFORE DELETE ON admin_logs FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    SET v_msg = LEFT('Nhật ký quản trị chỉ cho phép ghi thêm, không được sửa/xóa', 120);
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
END$$
CREATE TRIGGER trg_admin_logs_bi BEFORE INSERT ON admin_logs FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    IF NEW.admin_id IS NOT NULL AND fn_is_admin(NEW.admin_id) = 0 THEN
        SET v_msg = LEFT('Chỉ quản trị viên (ADMIN, đang hoạt động) mới được ghi nhật ký quản trị', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
END$$

-- Giao dịch không bao giờ bị xóa cứng
CREATE TRIGGER trg_transactions_bd BEFORE DELETE ON transactions FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    SET v_msg = LEFT('Giao dịch không được xóa cứng', 120);
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
END$$

-- ---------------------------------------------------------------------
-- USERS
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_users_bi BEFORE INSERT ON users FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_domain VARCHAR(190) DEFAULT NULL;
    DECLARE v_active TINYINT DEFAULT NULL;
    SELECT email_domain, is_active INTO v_domain, v_active FROM university_domains WHERE domain_id = NEW.domain_id;
    IF v_domain IS NULL OR SUBSTRING_INDEX(NEW.email, '@', -1) <> v_domain THEN
        SET v_msg = LEFT(CONCAT('Email ', NEW.email, ' không thuộc tên miền trường được phép (@', IFNULL(v_domain, '?'), ')'), 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF v_active = 0 THEN
        SET v_msg = LEFT(CONCAT('Tên miền @', v_domain, ' hiện không được phép đăng ký'), 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
END$$

CREATE TRIGGER trg_users_bu BEFORE UPDATE ON users FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_domain VARCHAR(190) DEFAULT NULL;
    -- Email phải thuộc đúng tên miền của trường đã chọn
    IF NOT (NEW.email <=> OLD.email) OR NEW.domain_id <> OLD.domain_id THEN
        SELECT email_domain INTO v_domain FROM university_domains WHERE domain_id = NEW.domain_id;
        IF v_domain IS NULL OR SUBSTRING_INDEX(NEW.email, '@', -1) <> v_domain THEN
            SET v_msg = LEFT(CONCAT('Email ', NEW.email, ' không thuộc tên miền trường được phép (@', IFNULL(v_domain, '?'), ')'), 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
    END IF;

    IF NEW.status <> OLD.status THEN
        IF OLD.status = 'ACTIVE' AND NEW.status = 'UNVERIFIED' THEN
            SET v_msg = LEFT('Không thể chuyển tài khoản đã xác thực về chưa xác thực', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
                SET v_msg = LEFT('Bạn không có quyền thay đổi vai trò/trạng thái/điểm uy tín của tài khoản', 120);
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
            SET v_msg = LEFT('Danh mục chỉ hỗ trợ tối đa 3 cấp', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
    END IF;
END$$

CREATE TRIGGER trg_categories_bu BEFORE UPDATE ON categories FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_cur BIGINT DEFAULT NULL;
    DECLARE v_next BIGINT DEFAULT NULL;
    DECLARE v_depth INT DEFAULT 0;
    IF NEW.parent_id IS NOT NULL AND NOT (NEW.parent_id <=> OLD.parent_id) THEN
        SET v_cur = NEW.parent_id;
        WHILE v_cur IS NOT NULL AND v_depth < 20 DO
            SET v_depth = v_depth + 1;
            IF v_cur = NEW.category_id THEN
                SET v_msg = LEFT('Danh mục cha không hợp lệ: tạo vòng lặp cha-con', 120);
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
            END IF;
            SET v_next = NULL;
            SELECT parent_id INTO v_next FROM categories WHERE category_id = v_cur;
            SET v_cur = v_next;
        END WHILE;
        IF v_depth >= 3 THEN
            SET v_msg = LEFT('Danh mục chỉ hỗ trợ tối đa 3 cấp', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
    END IF;
END$$

-- ---------------------------------------------------------------------
-- PRODUCTS
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_products_bi BEFORE INSERT ON products FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_seller_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_cat_active TINYINT DEFAULT NULL;
    DECLARE v_cnt INT DEFAULT 0;
    SELECT status INTO v_seller_status FROM users WHERE user_id = NEW.seller_id;
    IF v_seller_status IS NULL OR v_seller_status <> 'ACTIVE' THEN
        SET v_msg = LEFT('Chỉ tài khoản đã xác thực email và đang hoạt động mới được đăng bán', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SELECT is_active INTO v_cat_active FROM categories WHERE category_id = NEW.category_id;
    IF IFNULL(v_cat_active, 0) = 0 THEN
        SET v_msg = LEFT('Danh mục này không tồn tại hoặc đang bị tắt', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF NEW.status NOT IN ('SELLING', 'HIDDEN') THEN
        SET v_msg = LEFT('Bài đăng mới chỉ có thể ở trạng thái SELLING hoặc HIDDEN', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SELECT COUNT(*) INTO v_cnt FROM products
     WHERE seller_id = NEW.seller_id AND deleted_at IS NULL AND status IN ('SELLING', 'RESERVED', 'HIDDEN');
    IF v_cnt >= fn_setting_int('max_active_products_per_user', 100) THEN
        SET v_msg = LEFT(CONCAT('Đã đạt giới hạn số bài đăng đang hoạt động (', fn_setting_int('max_active_products_per_user', 100), ')'), 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF NEW.expires_at IS NULL THEN
        SET NEW.expires_at = DATE_ADD(NOW(), INTERVAL fn_setting_int('product_ttl_days', 30) DAY);
    END IF;
    SET NEW.search_text = fn_vn_normalize(CONCAT(NEW.title, ' ', NEW.description));
END$$

CREATE TRIGGER trg_products_bu BEFORE UPDATE ON products FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_cat_active TINYINT DEFAULT NULL;
    DECLARE v_uid BIGINT DEFAULT @app_user_id;
    DECLARE v_ok TINYINT DEFAULT 0;
    DECLARE v_counter_only TINYINT DEFAULT 0;

    IF NEW.seller_id <> OLD.seller_id THEN
        SET v_msg = LEFT('Không được đổi chủ sở hữu bài đăng', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
        SET v_msg = LEFT('Bài đăng đã bị xóa', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    -- Người dùng thường không được tự gỡ cờ "Admin ẩn", và chỉ chủ bài đăng mới được sửa
    IF v_uid IS NOT NULL AND @app_system_job IS NULL AND v_counter_only = 0 AND fn_is_admin(v_uid) = 0 THEN
        IF NEW.hidden_by_admin <> OLD.hidden_by_admin THEN
            SET v_msg = LEFT('Chỉ quản trị viên mới được thay đổi trạng thái ẩn do vi phạm', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
        IF v_uid <> OLD.seller_id THEN
            SET v_msg = LEFT('Bạn không phải chủ sở hữu bài đăng này', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
    END IF;
    IF OLD.hidden_by_admin = 1 AND NEW.hidden_by_admin = 1 AND NEW.status <> 'HIDDEN' THEN
        SET v_msg = LEFT('Bài đăng đang bị quản trị viên ẩn, người bán không thể mở lại', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    -- Xóa mềm
    IF NEW.deleted_at IS NOT NULL AND OLD.deleted_at IS NULL THEN
        IF EXISTS (SELECT 1 FROM transactions WHERE product_id = OLD.product_id AND status IN ('CONFIRMED', 'IN_PROGRESS')) THEN
            SET v_msg = LEFT('Không thể xóa bài đăng đang có giao dịch được xác nhận hoặc đang thực hiện', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
            SET v_msg = LEFT(CONCAT('Không thể chuyển sản phẩm từ ', OLD.status, ' sang ', NEW.status), 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
        -- Đang có giao dịch được xác nhận thì sản phẩm phải giữ nguyên "Đang giữ chỗ" (trừ khi hệ thống tự đổi)
        IF @app_system_job IS NULL AND NEW.status <> 'RESERVED'
           AND EXISTS (SELECT 1 FROM transactions WHERE product_id = OLD.product_id AND status IN ('CONFIRMED', 'IN_PROGRESS')) THEN
            SET v_msg = LEFT('Sản phẩm đang có giao dịch được xác nhận, hãy hủy hoặc hoàn thành giao dịch trước', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
        IF NEW.status = 'SOLD' THEN
            SET NEW.sold_at = IFNULL(NEW.sold_at, NOW());
        END IF;
        -- Mở bán lại / gia hạn: reset hạn hiển thị nếu đã quá hạn
        IF NEW.status = 'SELLING' AND OLD.status IN ('EXPIRED', 'HIDDEN') AND NEW.expires_at <= NOW() THEN
            SET NEW.expires_at = DATE_ADD(NOW(), INTERVAL fn_setting_int('product_ttl_days', 30) DAY);
        END IF;
        IF NEW.status = 'SELLING' AND NEW.hidden_by_admin = 1 THEN
            SET v_msg = LEFT('Bài đăng bị ẩn do vi phạm không thể mở bán', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
    END IF;

    IF NOT (NEW.price <=> OLD.price) AND OLD.status = 'RESERVED' THEN
        SET v_msg = LEFT('Không được đổi giá khi sản phẩm đang được giữ chỗ', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF NOT (NEW.category_id <=> OLD.category_id) THEN
        SELECT is_active INTO v_cat_active FROM categories WHERE category_id = NEW.category_id;
        IF IFNULL(v_cat_active, 0) = 0 THEN
            SET v_msg = LEFT('Danh mục này không tồn tại hoặc đang bị tắt', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_cnt INT DEFAULT 0;
    SELECT COUNT(*) INTO v_cnt FROM product_images WHERE product_id = NEW.product_id;
    IF v_cnt >= fn_setting_int('max_images_per_product', 10) THEN
        SET v_msg = LEFT(CONCAT('Mỗi sản phẩm chỉ được tối đa ', fn_setting_int('max_images_per_product', 10), ' ảnh'), 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE v_deleted DATETIME DEFAULT NULL;
    SELECT seller_id, deleted_at INTO v_seller, v_deleted FROM products WHERE product_id = NEW.product_id;
    IF v_deleted IS NOT NULL THEN
        SET v_msg = LEFT('Bài đăng đã bị xóa', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF v_seller = NEW.user_id THEN
        SET v_msg = LEFT('Không thể yêu thích sản phẩm của chính mình', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    IF NEW.is_suggested = 1 AND NEW.domain_id IS NULL THEN
        SET v_msg = LEFT('Địa điểm gợi ý phải thuộc một trường', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF NEW.is_suggested = 1 AND @app_user_id IS NOT NULL AND fn_is_admin(@app_user_id) = 0 THEN
        SET v_msg = LEFT('Chỉ quản trị viên mới được tạo địa điểm gợi ý', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF NEW.is_suggested = 0 AND NEW.point_type <> 'CUSTOM' THEN
        SET NEW.point_type = 'CUSTOM';
    END IF;
END$$

CREATE TRIGGER trg_meeting_points_bu BEFORE UPDATE ON meeting_points FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    IF NEW.is_suggested = 1 AND NEW.domain_id IS NULL THEN
        SET v_msg = LEFT('Địa điểm gợi ý phải thuộc một trường', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF NEW.is_suggested = 1 AND OLD.is_suggested = 0 AND @app_user_id IS NOT NULL AND fn_is_admin(@app_user_id) = 0 THEN
        SET v_msg = LEFT('Chỉ quản trị viên mới được tạo địa điểm gợi ý', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
END$$

-- ---------------------------------------------------------------------
-- CONVERSATIONS & MESSAGES
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_conversations_bi BEFORE INSERT ON conversations FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE v_deleted DATETIME DEFAULT NULL;
    DECLARE v_buyer_status VARCHAR(20) DEFAULT NULL;
    SELECT seller_id, deleted_at INTO v_seller, v_deleted FROM products WHERE product_id = NEW.product_id;
    IF v_seller IS NULL THEN
        SET v_msg = LEFT('Sản phẩm không tồn tại', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF v_deleted IS NOT NULL THEN
        SET v_msg = LEFT('Bài đăng đã bị xóa', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SET NEW.seller_id = v_seller;
    IF NEW.buyer_id = NEW.seller_id THEN
        SET v_msg = LEFT('Không thể nhắn tin cho chính mình', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SELECT status INTO v_buyer_status FROM users WHERE user_id = NEW.buyer_id;
    IF v_buyer_status IS NULL OR v_buyer_status <> 'ACTIVE' THEN
        SET v_msg = LEFT('Chỉ tài khoản đã xác thực mới được nhắn tin', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
END$$

CREATE TRIGGER trg_conversations_bu BEFORE UPDATE ON conversations FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    IF NEW.product_id <> OLD.product_id OR NEW.buyer_id <> OLD.buyer_id OR NEW.seller_id <> OLD.seller_id THEN
        SET v_msg = LEFT('Không được đổi sản phẩm hoặc người tham gia của cuộc trò chuyện', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
END$$

CREATE TRIGGER trg_messages_bi BEFORE INSERT ON messages FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_buyer BIGINT DEFAULT NULL;
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE v_sender_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_active TINYINT DEFAULT NULL;
    SELECT buyer_id, seller_id INTO v_buyer, v_seller FROM conversations WHERE conversation_id = NEW.conversation_id;
    IF v_buyer IS NULL THEN
        SET v_msg = LEFT('Cuộc trò chuyện không tồn tại', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF NEW.sender_id <> v_buyer AND NEW.sender_id <> v_seller THEN
        SET v_msg = LEFT('Chỉ thành viên cuộc trò chuyện mới được gửi tin nhắn', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SELECT status INTO v_sender_status FROM users WHERE user_id = NEW.sender_id;
    IF v_sender_status IS NULL OR v_sender_status <> 'ACTIVE' THEN
        SET v_msg = LEFT('Tài khoản không thể gửi tin nhắn', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF NEW.message_type = 'LOCATION' THEN
        IF NEW.meeting_point_id IS NULL THEN
            SET v_msg = LEFT('Tin nhắn LOCATION cần có điểm hẹn', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
        SELECT is_active INTO v_active FROM meeting_points WHERE point_id = NEW.meeting_point_id;
        IF IFNULL(v_active, 0) = 0 THEN
            SET v_msg = LEFT('Điểm hẹn không tồn tại hoặc đã bị tắt', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
    END IF;
    IF NEW.message_type = 'SYSTEM' AND @app_user_id IS NOT NULL AND @app_system_job IS NULL THEN
        SET v_msg = LEFT('Người dùng không được gửi tin nhắn hệ thống', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
END$$

CREATE TRIGGER trg_messages_bu BEFORE UPDATE ON messages FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    IF NEW.conversation_id <> OLD.conversation_id OR NEW.sender_id <> OLD.sender_id
       OR NEW.message_type <> OLD.message_type OR NOT (NEW.content <=> OLD.content)
       OR NOT (NEW.offered_price <=> OLD.offered_price) OR NEW.sent_at <> OLD.sent_at THEN
        SET v_msg = LEFT('Không được sửa nội dung tin nhắn đã gửi (chỉ cập nhật trạng thái đọc)', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
        SET v_msg = LEFT('Sản phẩm không tồn tại', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SET NEW.seller_id = v_seller;
    IF NEW.buyer_id = NEW.seller_id THEN
        SET v_msg = LEFT('Không thể mua sản phẩm của chính mình', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SELECT status INTO v_buyer_status FROM users WHERE user_id = NEW.buyer_id;
    IF v_buyer_status IS NULL OR v_buyer_status <> 'ACTIVE' THEN
        SET v_msg = LEFT('Chỉ tài khoản đã xác thực mới được tạo giao dịch', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF v_del IS NOT NULL OR v_pstatus <> 'SELLING' OR v_exp <= NOW() THEN
        SET v_msg = LEFT('Sản phẩm không còn ở trạng thái "Đang bán"', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SET NEW.status = 'PENDING';
    SET NEW.listed_price = v_price;
    SET NEW.agreed_price = IFNULL(NEW.agreed_price, v_price);
    IF v_neg = 0 AND NEW.agreed_price <> v_price THEN
        SET v_msg = LEFT('Sản phẩm không cho trả giá', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
            SET v_msg = LEFT('Cuộc trò chuyện không khớp với sản phẩm hoặc người mua', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
    END IF;
    IF NEW.meeting_point_id IS NOT NULL THEN
        SELECT is_active INTO v_active FROM meeting_points WHERE point_id = NEW.meeting_point_id;
        IF IFNULL(v_active, 0) = 0 THEN
            SET v_msg = LEFT('Điểm hẹn không hợp lệ', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
    END IF;
END$$

CREATE TRIGGER trg_transactions_bu BEFORE UPDATE ON transactions FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_pstatus VARCHAR(20) DEFAULT NULL;
    DECLARE v_pdel DATETIME DEFAULT NULL;
    DECLARE v_neg TINYINT DEFAULT NULL;
    DECLARE v_active TINYINT DEFAULT NULL;
    DECLARE v_ok TINYINT DEFAULT 0;

    IF OLD.status IN ('COMPLETED', 'CANCELLED') THEN
        SET v_msg = LEFT(CONCAT('Giao dịch ', OLD.transaction_code, ' đã kết thúc (', OLD.status, '), không được chỉnh sửa'), 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF NEW.product_id <> OLD.product_id OR NEW.buyer_id <> OLD.buyer_id OR NEW.seller_id <> OLD.seller_id
       OR NEW.transaction_code <> OLD.transaction_code OR NEW.listed_price <> OLD.listed_price
       OR NEW.requested_at <> OLD.requested_at THEN
        SET v_msg = LEFT('Không được thay đổi sản phẩm, người mua, người bán, mã hoặc giá niêm yết của giao dịch', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    -- Chỉ được sửa điều khoản (giá, điểm hẹn, giờ hẹn, phương thức thanh toán) trước khi bắt đầu giao dịch
    IF OLD.status NOT IN ('PENDING', 'CONFIRMED') THEN
        IF NEW.agreed_price <> OLD.agreed_price OR NOT (NEW.meeting_point_id <=> OLD.meeting_point_id)
           OR NOT (NEW.meet_time <=> OLD.meet_time) OR NEW.payment_method <> OLD.payment_method THEN
            SET v_msg = LEFT('Không thể đổi điều khoản khi giao dịch đã bắt đầu', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
    END IF;
    IF NEW.agreed_price <> OLD.agreed_price THEN
        IF EXISTS (SELECT 1 FROM payments WHERE transaction_id = OLD.transaction_id AND status IN ('UNPAID', 'PAID')) THEN
            SET v_msg = LEFT('Đã có thanh toán, không thể đổi giá thỏa thuận', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
        SELECT is_negotiable INTO v_neg FROM products WHERE product_id = OLD.product_id;
        IF v_neg = 0 AND NEW.agreed_price <> OLD.listed_price THEN
            SET v_msg = LEFT('Sản phẩm không cho trả giá', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
    END IF;
    IF NOT (NEW.meeting_point_id <=> OLD.meeting_point_id) AND NEW.meeting_point_id IS NOT NULL THEN
        SELECT is_active INTO v_active FROM meeting_points WHERE point_id = NEW.meeting_point_id;
        IF IFNULL(v_active, 0) = 0 THEN
            SET v_msg = LEFT('Điểm hẹn không hợp lệ', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
    END IF;

    -- Xác nhận hoàn tất từ hai phía: khi đủ cả hai thì tự chuyển COMPLETED
    IF (NOT (NEW.buyer_completed_at <=> OLD.buyer_completed_at)
        OR NOT (NEW.seller_completed_at <=> OLD.seller_completed_at)) AND OLD.status <> 'IN_PROGRESS' THEN
        SET v_msg = LEFT('Chỉ được xác nhận hoàn tất khi giao dịch đang ở trạng thái IN_PROGRESS', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
            SET v_msg = LEFT(CONCAT('Không thể chuyển giao dịch từ ', OLD.status, ' sang ', NEW.status), 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;

        IF NEW.status = 'CONFIRMED' THEN
            SELECT status, deleted_at INTO v_pstatus, v_pdel FROM products WHERE product_id = OLD.product_id FOR UPDATE;
            IF v_pdel IS NOT NULL OR v_pstatus <> 'SELLING' THEN
                SET v_msg = LEFT('Sản phẩm không còn "Đang bán" nên không thể xác nhận giao dịch', 120);
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
            END IF;
            SET NEW.confirmed_at = IFNULL(NEW.confirmed_at, NOW());

        ELSEIF NEW.status = 'IN_PROGRESS' THEN
            IF NEW.meeting_point_id IS NULL THEN
                SET v_msg = LEFT('Cần chốt điểm hẹn trước khi bắt đầu giao dịch', 120);
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
            END IF;
            SET NEW.started_at = IFNULL(NEW.started_at, NOW());

        ELSEIF NEW.status = 'COMPLETED' THEN
            IF NEW.payment_method = 'SANDBOX'
               AND NOT EXISTS (SELECT 1 FROM payments WHERE transaction_id = OLD.transaction_id AND status = 'PAID') THEN
                SET v_msg = LEFT('Giao dịch thanh toán sandbox cần được thanh toán (PAID) trước khi hoàn thành', 120);
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
            END IF;
            SET NEW.completed_at = IFNULL(NEW.completed_at, NOW());

        ELSEIF NEW.status = 'CANCELLED' THEN
            IF NEW.cancelled_by IS NULL THEN
                SET NEW.cancelled_by = @app_user_id;
            END IF;
            IF NEW.cancelled_by IS NULL OR (NEW.cancelled_by <> OLD.buyer_id AND NEW.cancelled_by <> OLD.seller_id) THEN
                SET v_msg = LEFT('Chỉ người mua hoặc người bán của giao dịch mới được hủy', 120);
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_price DECIMAL(12,0) DEFAULT NULL;
    DECLARE v_method VARCHAR(20) DEFAULT NULL;
    SELECT status, agreed_price, payment_method INTO v_status, v_price, v_method
      FROM transactions WHERE transaction_id = NEW.transaction_id;
    IF v_status IS NULL OR v_status NOT IN ('CONFIRMED', 'IN_PROGRESS') THEN
        SET v_msg = LEFT('Chỉ tạo thanh toán cho giao dịch đã được xác nhận và chưa kết thúc', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SET NEW.amount = v_price;
    SET NEW.method = v_method;
    SET NEW.status = 'UNPAID';
    SET NEW.paid_at = NULL;
    SET NEW.refunded_at = NULL;
END$$

CREATE TRIGGER trg_payments_bu BEFORE UPDATE ON payments FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_ok TINYINT DEFAULT 0;
    DECLARE v_tx_status VARCHAR(20) DEFAULT NULL;
    IF NEW.transaction_id <> OLD.transaction_id OR NEW.amount <> OLD.amount OR NEW.method <> OLD.method THEN
        SET v_msg = LEFT('Không được sửa giao dịch, số tiền hoặc phương thức của khoản thanh toán', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF NEW.status <> OLD.status THEN
        SET v_ok = CASE OLD.status
            WHEN 'UNPAID' THEN NEW.status IN ('PAID', 'FAILED')
            WHEN 'PAID'   THEN NEW.status = 'REFUNDED'
            ELSE 0 END;
        IF v_ok = 0 THEN
            SET v_msg = LEFT(CONCAT('Không thể chuyển thanh toán từ ', OLD.status, ' sang ', NEW.status), 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
        IF NEW.status = 'PAID' THEN
            SET NEW.paid_at = IFNULL(NEW.paid_at, NOW());
        END IF;
        IF NEW.status = 'REFUNDED' THEN
            SELECT status INTO v_tx_status FROM transactions WHERE transaction_id = OLD.transaction_id;
            IF v_tx_status <> 'CANCELLED' THEN
                SET v_msg = LEFT('Chỉ hoàn tiền khi giao dịch đã bị hủy', 120);
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_status VARCHAR(20) DEFAULT NULL;
    DECLARE v_buyer BIGINT DEFAULT NULL;
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE v_completed DATETIME DEFAULT NULL;
    SELECT status, buyer_id, seller_id, completed_at INTO v_status, v_buyer, v_seller, v_completed
      FROM transactions WHERE transaction_id = NEW.transaction_id;
    IF v_status IS NULL OR v_status <> 'COMPLETED' THEN
        SET v_msg = LEFT('Chỉ được đánh giá sau khi giao dịch hoàn thành', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF NEW.reviewer_id <> v_buyer AND NEW.reviewer_id <> v_seller THEN
        SET v_msg = LEFT('Chỉ người mua hoặc người bán của giao dịch mới được đánh giá', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF NOW() > DATE_ADD(v_completed, INTERVAL fn_setting_int('review_window_days', 30) DAY) THEN
        SET v_msg = LEFT(CONCAT('Đã quá thời hạn đánh giá (', fn_setting_int('review_window_days', 30), ' ngày)'), 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    IF NEW.transaction_id <> OLD.transaction_id OR NEW.reviewer_id <> OLD.reviewer_id
       OR NEW.reviewee_id <> OLD.reviewee_id OR NEW.rating <> OLD.rating THEN
        SET v_msg = LEFT('Chỉ được sửa phần nhận xét của đánh giá', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_seller BIGINT DEFAULT NULL;
    DECLARE v_deleted DATETIME DEFAULT NULL;
    DECLARE v_status VARCHAR(20) DEFAULT NULL;
    SELECT status INTO v_status FROM users WHERE user_id = NEW.reporter_id;
    IF v_status IS NULL OR v_status <> 'ACTIVE' THEN
        SET v_msg = LEFT('Chỉ tài khoản đã xác thực mới được báo cáo', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF NEW.target_type = 'PRODUCT' THEN
        IF NEW.product_id IS NULL OR NEW.reported_user_id IS NOT NULL THEN
            SET v_msg = LEFT('Báo cáo sản phẩm cần product_id và không được có reported_user_id', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
        SELECT seller_id, deleted_at INTO v_seller, v_deleted FROM products WHERE product_id = NEW.product_id;
        IF v_deleted IS NOT NULL THEN
            SET v_msg = LEFT('Bài đăng đã bị xóa', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
        IF v_seller = NEW.reporter_id THEN
            SET v_msg = LEFT('Không thể báo cáo bài đăng của chính mình', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
    ELSE
        IF NEW.reported_user_id IS NULL OR NEW.product_id IS NOT NULL THEN
            SET v_msg = LEFT('Báo cáo người dùng cần reported_user_id và không được có product_id', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
        IF NEW.reported_user_id = NEW.reporter_id THEN
            SET v_msg = LEFT('Không thể tự báo cáo chính mình', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
    END IF;
    SET NEW.status = 'PENDING';
    SET NEW.action_taken = 'NONE';
    SET NEW.handled_by = NULL;
    SET NEW.resolved_at = NULL;
END$$

CREATE TRIGGER trg_reports_bu BEFORE UPDATE ON reports FOR EACH ROW
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_ok TINYINT DEFAULT 0;
    DECLARE v_uid BIGINT DEFAULT @app_user_id;
    IF NEW.reporter_id <> OLD.reporter_id OR NEW.target_type <> OLD.target_type
       OR NOT (NEW.product_id <=> OLD.product_id) OR NOT (NEW.reported_user_id <=> OLD.reported_user_id) THEN
        SET v_msg = LEFT('Không được đổi người báo cáo hoặc đối tượng bị báo cáo', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF OLD.status IN ('RESOLVED', 'REJECTED') THEN
        SET v_msg = LEFT('Báo cáo đã được xử lý xong', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF NEW.status <> OLD.status THEN
        IF v_uid IS NOT NULL AND fn_is_admin(v_uid) = 0 THEN
            SET v_msg = LEFT('Chỉ quản trị viên mới được xử lý báo cáo', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
        SET v_ok = CASE OLD.status
            WHEN 'PENDING'   THEN NEW.status IN ('REVIEWING', 'RESOLVED', 'REJECTED')
            WHEN 'REVIEWING' THEN NEW.status IN ('RESOLVED', 'REJECTED')
            ELSE 0 END;
        IF v_ok = 0 THEN
            SET v_msg = LEFT(CONCAT('Không thể chuyển báo cáo từ ', OLD.status, ' sang ', NEW.status), 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
        SET NEW.handled_by = IFNULL(NEW.handled_by, v_uid);
        IF NEW.handled_by IS NULL OR fn_is_admin(NEW.handled_by) = 0 THEN
            SET v_msg = LEFT('Người xử lý báo cáo phải là quản trị viên', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
        IF NEW.status IN ('RESOLVED', 'REJECTED') THEN
            IF TRIM(IFNULL(NEW.resolution_note, '')) = '' THEN
                SET v_msg = LEFT('Cần ghi chú kết quả xử lý', 120);
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
            END IF;
            SET NEW.resolved_at = IFNULL(NEW.resolved_at, NOW());
        END IF;
    END IF;
    IF NEW.action_taken = 'PRODUCT_HIDDEN' AND NEW.target_type <> 'PRODUCT' THEN
        SET v_msg = LEFT('Hành động PRODUCT_HIDDEN chỉ áp dụng cho báo cáo sản phẩm', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF NEW.action_taken = 'USER_LOCKED' AND NEW.target_type <> 'USER' THEN
        SET v_msg = LEFT('Hành động USER_LOCKED chỉ áp dụng cho báo cáo người dùng', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_status VARCHAR(20) DEFAULT NULL;
    IF NEW.follower_id = NEW.seller_id THEN
        SET v_msg = LEFT('Không thể tự theo dõi chính mình', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SELECT status INTO v_status FROM users WHERE user_id = NEW.seller_id;
    IF v_status IS NULL OR v_status <> 'ACTIVE' THEN
        SET v_msg = LEFT('Không thể theo dõi tài khoản không hoạt động', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
END$$

DELIMITER ;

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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    IF fn_is_admin(p_admin) = 0 THEN
        SET v_msg = LEFT('Chỉ quản trị viên đang hoạt động mới thực hiện được thao tác này', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    CALL sp_as_user(p_admin);
END$$

-- Khóa dòng giao dịch, kiểm tra quyền của người thao tác (p_who: ANY | BUYER | SELLER)
CREATE PROCEDURE sp_i_tx_party(IN p_tx BIGINT, IN p_user BIGINT, IN p_who VARCHAR(10),
                               OUT o_product BIGINT, OUT o_buyer BIGINT, OUT o_seller BIGINT, OUT o_status VARCHAR(20),
                               OUT o_conv BIGINT, OUT o_code VARCHAR(30), OUT o_method VARCHAR(20), OUT o_price DECIMAL(12,0))
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    SET o_product = NULL; SET o_buyer = NULL; SET o_seller = NULL; SET o_status = NULL;
    SET o_conv = NULL; SET o_code = NULL; SET o_method = NULL; SET o_price = NULL;
    SELECT product_id, buyer_id, seller_id, status, conversation_id, transaction_code, payment_method, agreed_price
      INTO o_product, o_buyer, o_seller, o_status, o_conv, o_code, o_method, o_price
      FROM transactions WHERE transaction_id = p_tx FOR UPDATE;
    IF o_buyer IS NULL THEN
        SET v_msg = LEFT('Giao dịch không tồn tại', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF p_who = 'SELLER' AND o_seller <> p_user THEN
        SET v_msg = LEFT('Chỉ người bán mới được thực hiện thao tác này', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF p_who = 'BUYER' AND o_buyer <> p_user THEN
        SET v_msg = LEFT('Chỉ người mua mới được thực hiện thao tác này', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF p_user <> o_buyer AND p_user <> o_seller THEN
        SET v_msg = LEFT('Bạn không tham gia giao dịch này', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    CALL sp_as_user(p_user);
END$$

CREATE PROCEDURE sp_i_get_or_create_conversation(IN p_product BIGINT, IN p_buyer BIGINT, OUT o_id BIGINT)
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_seller BIGINT DEFAULT NULL;
    SET o_id = NULL;
    CALL sp_as_user(p_buyer);
    SELECT conversation_id INTO o_id FROM conversations WHERE product_id = p_product AND buyer_id = p_buyer;
    IF o_id IS NULL THEN
        SELECT seller_id INTO v_seller FROM products WHERE product_id = p_product;
        IF v_seller IS NULL THEN
            SET v_msg = LEFT('Sản phẩm không tồn tại', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
        INSERT INTO conversations (product_id, buyer_id, seller_id) VALUES (p_product, p_buyer, v_seller);
        SET o_id = LAST_INSERT_ID();
    END IF;
END$$

CREATE PROCEDURE sp_i_hide_product(IN p_admin BIGINT, IN p_product BIGINT, IN p_reason VARCHAR(255), IN p_report BIGINT)
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_seller BIGINT DEFAULT NULL;
    CALL sp_i_require_admin(p_admin);
    IF TRIM(IFNULL(p_reason, '')) = '' THEN
        SET v_msg = LEFT('Cần nhập lý do ẩn bài đăng', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    UPDATE products SET status = 'HIDDEN', hidden_by_admin = 1, admin_hidden_reason = p_reason
     WHERE product_id = p_product AND deleted_at IS NULL AND status IN ('SELLING', 'HIDDEN', 'EXPIRED');
    IF ROW_COUNT() = 0 THEN
        SET v_msg = LEFT('Không thể ẩn bài đăng này (không tồn tại, đã bán hoặc đang giữ chỗ)', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    CALL sp_i_cancel_pending(p_product, 'Sản phẩm không còn khả dụng');
    SELECT seller_id INTO v_seller FROM products WHERE product_id = p_product;
    CALL sp_notify(v_seller, 'PRODUCT_UPDATE', 'Bài đăng của bạn đã bị ẩn', p_reason, 'PRODUCT', p_product);
    CALL sp_admin_log(p_admin, 'HIDE_PRODUCT', 'PRODUCT', p_product, JSON_OBJECT('reason', p_reason), p_report, NULL);
END$$

CREATE PROCEDURE sp_i_lock_user(IN p_admin BIGINT, IN p_user BIGINT, IN p_reason VARCHAR(255), IN p_report BIGINT)
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE v_role VARCHAR(10) DEFAULT NULL;
    CALL sp_i_require_admin(p_admin);
    IF p_user = p_admin THEN
        SET v_msg = LEFT('Không thể tự khóa tài khoản của mình', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF TRIM(IFNULL(p_reason, '')) = '' THEN
        SET v_msg = LEFT('Cần nhập lý do khóa tài khoản', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SELECT role INTO v_role FROM users WHERE user_id = p_user;
    IF v_role = 'ADMIN' THEN
        SET v_msg = LEFT('Không thể khóa tài khoản quản trị viên khác', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    UPDATE users SET status = 'LOCKED', locked_reason = p_reason, locked_by = p_admin, locked_at = NOW()
     WHERE user_id = p_user AND status <> 'LOCKED';
    IF ROW_COUNT() = 0 THEN
        SET v_msg = LEFT('Tài khoản không tồn tại hoặc đã bị khóa', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
        SET v_msg = LEFT('Mã xác thực không hợp lệ hoặc đã hết hạn', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    UPDATE verification_tokens SET used_at = NOW() WHERE token_id = v_tid;
    UPDATE users SET email_verified_at = IFNULL(email_verified_at, NOW()),
                     status = IF(status = 'UNVERIFIED', 'ACTIVE', status)
     WHERE user_id = o_user_id;
    COMMIT;
END$$

CREATE PROCEDURE sp_reset_password(IN p_token_hash VARCHAR(255), IN p_new_password_hash VARCHAR(255), OUT o_user_id BIGINT)
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
        SET v_msg = LEFT('Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
        SET v_msg = LEFT('Bài đăng không tồn tại', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF v_seller <> p_user THEN
        SET v_msg = LEFT('Bạn không phải chủ sở hữu bài đăng này', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF p_status = 'SOLD' THEN
        CALL sp_i_cancel_pending(p_product, 'Sản phẩm không còn khả dụng');
    END IF;
    UPDATE products SET status = p_status WHERE product_id = p_product;
    COMMIT;
END$$

CREATE PROCEDURE sp_renew_product(IN p_user BIGINT, IN p_product BIGINT, OUT o_expires_at DATETIME)
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
        SET v_msg = LEFT('Bạn không phải chủ sở hữu bài đăng này', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SET o_expires_at = DATE_ADD(NOW(), INTERVAL fn_setting_int('product_ttl_days', 30) DAY);
    IF v_status IN ('EXPIRED', 'HIDDEN') THEN
        UPDATE products SET status = 'SELLING', expires_at = o_expires_at WHERE product_id = p_product;
    ELSEIF v_status = 'SELLING' THEN
        UPDATE products SET expires_at = o_expires_at WHERE product_id = p_product;
    ELSE
        SET v_msg = LEFT(CONCAT('Không thể gia hạn bài đăng ở trạng thái ', v_status), 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    COMMIT;
END$$

CREATE PROCEDURE sp_delete_product(IN p_user BIGINT, IN p_product BIGINT)
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
        SET v_msg = LEFT('Bài đăng không tồn tại', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF v_seller <> p_user AND fn_is_admin(p_user) = 0 THEN
        SET v_msg = LEFT('Bạn không phải chủ sở hữu bài đăng này', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
        SET v_msg = LEFT('Ảnh không tồn tại', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF v_seller <> p_user THEN
        SET v_msg = LEFT('Bạn không phải chủ sở hữu bài đăng này', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    UPDATE product_images SET is_primary = 0 WHERE product_id = v_product AND is_primary = 1;
    UPDATE product_images SET is_primary = 1 WHERE image_id = p_image;
    COMMIT;
END$$

CREATE PROCEDURE sp_delete_product_image(IN p_user BIGINT, IN p_image BIGINT)
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
        SET v_msg = LEFT('Ảnh không tồn tại', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    IF v_seller <> p_user THEN
        SET v_msg = LEFT('Bạn không phải chủ sở hữu bài đăng này', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
        SET v_msg = LEFT('Chỉ thành viên cuộc trò chuyện mới được đọc nội dung chat', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
        SET v_msg = LEFT('Sản phẩm không tồn tại hoặc đã bị xóa', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    -- Chặn người bán mua bài của mình TRƯỚC khi tạo hội thoại, nếu không trigger hội thoại
    -- sẽ trả lời "Không thể nhắn tin cho chính mình" và che mất thông báo nghiệp vụ đúng.
    IF v_seller = p_buyer THEN
        SET v_msg = LEFT('Không thể mua sản phẩm của chính mình', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
        SET v_msg = LEFT('Chỉ từ chối được yêu cầu đang chờ xác nhận', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
        SET v_msg = LEFT('Cần nhập lý do hủy giao dịch', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
        SET v_msg = LEFT('Giao dịch này không dùng thanh toán sandbox', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SET v_gateway = IFNULL(p_gateway, 'SANDBOX-GATEWAY');
    SET o_payment_id = NULL;
    SELECT payment_id INTO o_payment_id FROM payments WHERE transaction_id = p_tx AND status = 'UNPAID' LIMIT 1;
    IF o_payment_id IS NULL THEN
        SELECT COUNT(*) INTO v_paid FROM payments WHERE transaction_id = p_tx AND status = 'PAID';
        IF v_paid > 0 THEN
            SET v_msg = LEFT('Giao dịch đã được thanh toán', 120);
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
        SET v_msg = LEFT('Khoản thanh toán không tồn tại', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SELECT COUNT(*) INTO v_is_seller FROM transactions WHERE transaction_id = v_tx AND seller_id = p_actor;
    IF fn_is_admin(p_actor) = 0 AND v_is_seller = 0 THEN
        SET v_msg = LEFT('Chỉ người bán hoặc quản trị viên mới được hoàn tiền', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
        SET v_msg = LEFT('Giao dịch không tồn tại', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    CALL sp_i_require_admin(p_admin);
    UPDATE users SET status = 'ACTIVE' WHERE user_id = p_user AND status = 'LOCKED';
    IF ROW_COUNT() = 0 THEN
        SET v_msg = LEFT('Tài khoản không tồn tại hoặc không bị khóa', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
        SET v_msg = LEFT('Bài đăng không bị ẩn bởi quản trị viên', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    CALL sp_admin_log(p_admin, 'UNHIDE_PRODUCT', 'PRODUCT', p_product, NULL, NULL, NULL);
    COMMIT;
END$$

CREATE PROCEDURE sp_admin_start_review_report(IN p_admin BIGINT, IN p_report BIGINT)
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;
    START TRANSACTION;
    CALL sp_i_require_admin(p_admin);
    UPDATE reports SET status = 'REVIEWING', handled_by = p_admin WHERE report_id = p_report AND status = 'PENDING';
    IF ROW_COUNT() = 0 THEN
        SET v_msg = LEFT('Báo cáo không tồn tại hoặc không ở trạng thái chờ xử lý', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    CALL sp_admin_log(p_admin, 'REPORT_REVIEW', 'REPORT', p_report, NULL, NULL, NULL);
    COMMIT;
END$$

-- Xử lý báo cáo: p_status = RESOLVED | REJECTED ; p_action = NONE | WARNING | PRODUCT_HIDDEN | USER_LOCKED
CREATE PROCEDURE sp_admin_resolve_report(IN p_admin BIGINT, IN p_report BIGINT, IN p_status VARCHAR(10),
                                         IN p_action VARCHAR(20), IN p_note VARCHAR(1000))
BEGIN
    DECLARE v_msg VARCHAR(255) DEFAULT NULL;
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
        SET v_msg = LEFT('Trạng thái kết thúc phải là RESOLVED hoặc REJECTED', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;
    SELECT target_type, product_id, reported_user_id, reason INTO v_target, v_product, v_user, v_reason
      FROM reports WHERE report_id = p_report FOR UPDATE;
    IF v_target IS NULL THEN
        SET v_msg = LEFT('Báo cáo không tồn tại', 120);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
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

