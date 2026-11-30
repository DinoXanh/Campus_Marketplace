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
