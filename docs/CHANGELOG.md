# Nhật ký thay đổi

Mỗi giai đoạn là một lần giao ban (báo cáo 5 mục + nghiệm thu). Ngày ghi theo mốc chạy nghiệm thu trên
máy phát triển (XAMPP, `C:\xampp\htdocs\Campus_Marketplace`).

## Cập nhật sau Giai đoạn 8 (2026-11-28)

- **Site gọn như bản phát hành, bổ sung đủ trang công khai trong footer.** Thêm cờ `APP_DEV_UI` (mặc định `false`)
  tách khỏi `APP_ENV`: helper `show_dev_ui()` ẩn card "Kiểm tra nhanh" ở trang chủ, liên kết demo trong
  `forgot-password`/`verify-email` và stack trace trên trang 404/500; route `/_styleguide` và handler giữ nguyên.
  Tám link footer trước đây trả 404 nay đã có trang thật: `/categories` (`BrowseCategoryController`),
  `/meet-points` (`MeetPointListController` + `public/assets/js/meet-points-map.js`, bản đồ chỉ xem), và sáu trang
  tĩnh của `PageController` (`/about`, `/terms`, `/privacy`, `/contact`, `/help/safety`, `/help/faq`) — số liệu
  trong điều khoản/FAQ đọc từ `system_settings` và `university_domains` nên không lệch luật DB. Câu chữ lộ nội
  bộ (`v_category_tree`, `v_product_listing`, `sp_record_view`, `sp_confirm_transaction`, `csrf_field()`) trong
  view công khai đã viết lại cho người dùng phổ thông. Đo live: tám route mới trả 200, 23 trang khách + đăng nhập
  không còn chuỗi dev, harness 120/0 và 173/0.

## Cập nhật sau Giai đoạn 8 (2026-11-27)

- **`sp_request_purchase` — sửa thông báo khi người bán tự mua bài của mình.** Thủ tục tạo hội thoại chat
  trước khi kiểm tra quyền mua nên trigger hội thoại trả `Không thể nhắn tin cho chính mình`, che mất
  `Không thể mua sản phẩm của chính mình` của `trg_transactions_bi`. Đã đảo thứ tự (đọc `seller_id` → chặn
  bài không tồn tại → chặn tự mua → tạo hội thoại) trong `database/01_schema_full.sql`,
  `database/03_procedures.sql` và ba bản xuất `CampusMarketplace_MySQL/{sql/campus_marketplace.sql,
  sql/campus_marketplace_no_create_db.sql, source/04_procedures.sql}`; recreate procedure trên DB đang chạy.
  Ràng buộc không đổi, chỉ đổi câu chữ. Harness `scripts/test_procedures.php` siết chuỗi đối chiếu từ
  `chính mình` thành `mua sản phẩm của chính mình`. Chạy lại: 120/0 và 173/0.

## Cập nhật sau Giai đoạn 8 (2026-11-26)

- **Đổi miền email đăng ký** từ `@student.example.edu.vn` sang `@st.vhu.edu.vn`. Quy tắc vẫn do DB quyết
  (`university_domains.email_domain` → `UniversityDomain::findByEmail` → trigger `trg_users_bi`), không có
  chuỗi miền cứng trong controller/view. Đã sửa: `database/01_schema_full.sql` (seed domain + seed điểm hẹn),
  `database/02_demo_data.sql` (`SET @dom` + 8 email demo), `scripts/test_demo_flow.php`, `scripts/perf_probe.php`,
  bộ SQL xuất trong `CampusMarketplace_MySQL/`, README mục 8.1, `docs/USER_GUIDE.md`, `docs/TEST_CASES.md`;
  migrate DB đang chạy: 1 dòng `university_domains` + 39 dòng `users.email`. Chạy lại: 120/0 và 173/0.

## Giai đoạn 8 — Hoàn thiện (2026-11-26)

Không thêm tính năng. Rà soát toàn bộ mã nguồn, sửa lỗi tìm được, dựng bộ test và viết tài liệu.

**Bảo mật**

- `app/Core/Logger.php`: hằng `SECRET_KEY` + `scrubMessage()` bịt giá trị `password|passwd|secret|token|otp|
  cookie|authorization|card` trước khi ghi file log, kể cả khi chuỗi nằm trong message.
- `.htaccess` gốc: `FilesMatch` chặn dotfile/`.env` và các phần mở rộng `sql|log|md|ini|json|lock|sh|bak|old|swp`,
  rewrite trả 403 cho `app|config|routes|storage|database|CampusMarketplace_MySQL` — đo: 5/5 đường dẫn nội bộ
  trả `HTTP 403`.
- `public/uploads/.htaccess`: chặn mọi phần mở rộng thực thi được, `php_flag engine off`,
  `Options -Indexes -ExecCGI` (ảnh nhúng `<?php` không chạy).
- `app/Core/Response.php`: CSP có nonce cho script nội tuyến (`script-src 'self' <CDN> 'nonce-…'`,
  `frame-ancestors 'none'`, `object-src 'none'`, `form-action 'self'`, `img-src 'self' blob: data: <tile>`),
  `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: same-origin`,
  `Cache-Control: no-store` cho trang động, `header_remove('X-Powered-By')`.
- `public/.htaccess`: Apache phục vụ file tĩnh không đi qua `Response::send()`, nên gỡ `X-Powered-By` ngay
  ở tầng này và gắn `Cache-Control: public, max-age=31536000` + `nosniff` cho CSS/JS/ảnh/font.
- `app/Services/PaginationService.php`: thêm `clampPage()`; mọi trang danh sách (admin, `/my/products`,
  `/my/transactions`, `/my/favorites`, `/my/reports`, `/my/viewed`, `/my/searches`, `/my/following`,
  `/notifications`) kẹp `page` vào `[1, lastPage]` trước khi tính LIMIT/OFFSET — `page=-1` hoặc `page=10^9`
  không còn dịch chuyển được con trỏ ra ngoài tập dữ liệu.
- `app/Services/SearchFilters.php` + các controller sản phẩm: `min/max`, `radius`, `seller`, `status`, `sort`
  đều chuẩn hóa về khoảng hợp lệ trước khi xuống thủ tục.
- `app/Views/errors/419.php`: trang riêng cho CSRF hết hạn, thông báo tiếng Việt, không lộ token.
- `public/assets/js/transaction-page.js` + `admin-map.js`: thêm `escapeHtml()` tại chỗ cho chuỗi ghép vào
  popup Leaflet (tên/mô tả điểm hẹn do admin nhập, đi qua `dataset` rồi vào `innerHTML`); các module JS còn lại
  render bằng `textContent`, trừ fragment HTML của server (`/chat/{id}/poll`, `/products/{id}/favorite`) vốn đã
  escape bằng `e()` trước khi gửi.

**Giao diện / accessibility**

- `public/assets/css/variables.css`: `--danger` `#D64545` → `#C62828` (4.21:1 → 5.62:1 trên nền trắng,
  vẫn ≥4.5:1 trên `--danger-bg`).
- `public/assets/css/components.css`: `.error-code` đổi từ `--blue-500` (2.55:1) sang `--blue-700` (5.48:1)
  cho chữ lớn.
- `app/Views/partials/filters.php`: `<fieldset>` của khối sắp xếp có `<legend>` + `<label class="sr-only">`
  cho `<select name="sort">` (trước đó điều khiển không có tên).
- Quét CDP 21 phép đo (7 trang × 375/768/1280px): `border-radius != 0` = 0 phần tử, không tràn ngang,
  mọi ảnh có `alt`, mọi field có label, focus ring vuông kiểm bằng phím Tab thật.

**Hiệu năng**

- `app/Controllers/Products/ShowController.php`: gộp hai truy vấn `favorites` (bài đang xem + bài liên quan)
  thành một câu `IN` — trang chi tiết giảm 1 query.
- `app/Controllers/Chat/RoomController.php`: bỏ truy vấn `Conversation::find()` không view nào dùng.
- `app/Models/AdminLog.php`: `forReport()` thêm `LIMIT 200` (trước đó đọc toàn bộ nhật ký của một báo cáo).
- Đo lại: `sp_search_products` đã dùng `LIMIT/OFFSET` + `COUNT(*) OVER ()` (không có query COUNT riêng);
  `/products` 12 bài = 6 query, `/products` 0 bài = 6 query ⇒ không có N+1; phòng chat 22 tin = 17 query,
  1 tin = 17 query.

**Kiểm thử (mới)**

- `scripts/test_procedures.php` — 120 ca ở tầng DB, không cần web server. Kết quả: 120 ĐẠT / 0 KHÔNG.
- `scripts/test_demo_flow.php` — 173 ca qua HTTP thật (nhiều cookie jar): luồng chính + nhánh từ chối,
  hủy có/không bán lại, sandbox, báo cáo → admin ẩn bài/khóa user, hết hạn, quá hạn, rate limit, cookie,
  CSRF, IDOR, upload. Kết quả: 173 ĐẠT / 0 KHÔNG.
- `scripts/ui_audit.ps1` — Chrome headless + DevTools Protocol (`Emulation.setDeviceMetricsOverride`).
- `scripts/perf_probe.php` — đếm query qua `SHOW GLOBAL STATUS LIKE 'Questions'`, `EXPLAIN`, nén ảnh,
  `Cache-Control`, audit `LIMIT`.
- `scripts/check_error_page.php` — in trang lỗi với `APP_DEBUG` bật/tắt để soi rò rỉ đường dẫn file.
- `docs/TEST_CASES.md` — bảng TC-01…TC-119 kèm bằng chứng đo được, trạng thái tải/lỗi, dữ liệu tồn dư,
  kết quả rà soát giao diện, số liệu hiệu năng và giới hạn đã biết.

**Seed / vận hành**

- `scripts/seed_demo.php`: sinh bài demo kèm **ảnh JPEG thật bằng GD** theo đúng cấu trúc `UploadService`
  (ảnh gốc + `_t.jpg`), mọi ghi đi qua `sp_post_product`/`sp_toggle_favorite`; sửa để nhãn "lo N" đếm tiếp
  số bài đã có, chạy lại không tạo tiêu đề trùng.
- `scripts/cron.php`: ba tác vụ (`sp_expire_products`, `sp_cancel_stale_transactions`, `sp_purge_expired_tokens`),
  in báo cáo tiếng Việt, log mức info/error, không bọc transaction.

**Tài liệu**

- Mới: `docs/ARCHITECTURE.md`, `docs/USER_GUIDE.md`, `docs/CHANGELOG.md`, `docs/TEST_CASES.md`.
- `README.md`: cập nhật trạng thái Giai đoạn 0→8, mục Cài đặt dùng đúng tên thư mục `Campus_Marketplace`,
  thêm Bước 7 (seed ảnh demo) và Bước 8 (chạy kịch bản demo), mục 16 Kiểm thử tự động, mục 17 Dọn dữ liệu
  test (kèm giải thích ba bảng bất biến không xóa được), mục 18 Gỡ lỗi, cấu trúc thư mục cập nhật.

## Giai đoạn 7 — Khu vực quản trị `/admin` (2026-11-26 sáng)

- Layout admin riêng (`app/Views/layouts/admin.php`, sidebar vuông, responsive 375/768/1280), `AdminMiddleware`.
- 11 màn: dashboard (thẻ số liệu + biểu đồ ngày từ `v_admin_daily_stats`), users (+khóa/mở khóa),
  products (+ẩn/hiện), categories, domains, meet-points, transactions, refunds, reports (queue), logs, settings.
- Bảng admin: sắp xếp qua query string, phân trang, xuất CSV, modal xác nhận, mọi thao tác ghi `admin_logs`
  bằng `sp_admin_*`; `AdminAudit` + `AdminGrid` dựng ở `app/Services/`.
- Kiểm chứng: khóa tài khoản → bài và đơn vẫn còn nhưng chủ bài không thao tác được; ẩn bài → 404 ở trang
  công khai; CSV khớp bộ lọc đang áp dụng.

## Giai đoạn 6 — Đánh giá, báo cáo, theo dõi, lịch sử (2026-11-25)

- `sp_submit_review` + `trg_reviews_bi` (chỉ sau `COMPLETED`, trong `review_window_days`, mỗi đơn một lần),
  `products.rating_avg`/`review_count` do trigger đồng bộ.
- Báo cáo vi phạm: modal trên bài đăng/hồ sơ/tin nhắn, `sp_submit_report`, `/my/reports`, hàng đợi admin.
- Theo dõi người bán (`seller_follows`, trigger chặn tự follow), trang `/my/following`, gợi ý theo người theo dõi.
- Lịch sử khám phá: `/my/viewed`, `/my/searches` đọc từ `view_history`/`search_history` do
  `sp_record_view`/`sp_log_search` ghi.

## Giai đoạn 5 — Giao dịch, bản đồ điểm hẹn, thanh toán sandbox (2026-11-25)

- Máy trạng thái giao dịch trong DB: `sp_request_purchase`, `sp_confirm_transaction`, `sp_reject_transaction`,
  `sp_agree_terms`, `sp_start_transaction`, `sp_confirm_handover` (OUT `o_status`), `sp_cancel_transaction`;
  `trg_transactions_au` chuyển bài sang `RESERVED`/`SOLD`/`SELLING`/`HIDDEN`.
- `/my/transactions` (hai vai), `/transactions/{id}` (timeline + nút theo vai trò), tự hủy đơn quá
  `pending_tx_ttl_hours` khi người bán mở trang.
- Leaflet 1.9.4 + OSM, điểm hẹn gợi ý và điểm tự chọn trong bán kính `MAP_FREE_POINT_RADIUS_M` (kiểm
  Haversine ở server), marker/điều khiển bo góc về 0 theo design system.
- Cổng sandbox `/transactions/{id}/payment` — không có bất kỳ trường số thẻ/CVV/OTP nào.
- `scripts/cron.php` + hướng dẫn Task Scheduler/cron.

## Giai đoạn 4 — Nhắn tin và thông báo (2026-11-25 sáng)

- `sp_get_or_create_conversation`, `sp_send_message` (TEXT/PRICE/POINT/SYSTEM), `sp_mark_conversation_read`.
- Hộp thư hai cột `/chat`, phòng chat `/chat/{id}`, polling `?after_id=`, giới hạn gửi dồn dập (app 429 + trigger DB).
- `notifications` + chuông header `/notifications/count`, `POST /notifications/read`, đánh dấu từng dòng.
- Liên kết "Xem giao dịch" nối chat ↔ đơn.

## Giai đoạn 3 — Khám phá sản phẩm (2026-11-23 chiều)

- `sp_search_products` (13 tham số, `COUNT(*) OVER ()`, `fn_vn_normalize` bỏ dấu), `sp_log_search`,
  `sp_record_view`, `sp_toggle_favorite`.
- Trang chủ (banner, lưới danh mục, mới đăng, nhiều lượt xem), `/products` đầy đủ bộ lọc trên URL,
  `/products/{id}`, `/my/favorites`, `/users/{id}`; drawer bộ lọc, chip, lightbox, card + tim.
- `scripts/seed_discovery.php` seed 240 bài qua procedure + `EXPLAIN` các SELECT tương đương.

## Giai đoạn 2 — Đăng bán và quản lý bài (2026-11-23 trưa)

- `sp_post_product`, `sp_set_product_status`, `sp_renew_product`, `sp_delete_product`,
  `sp_set_primary_image`, `sp_delete_product_image`; `UploadService` sinh thumbnail 480px bằng GD.
- Form đăng bán 2 cấp danh mục + upload nhiều ảnh + chọn ảnh đại diện; `/my/products` theo tab trạng thái.
- Khóa nghiệp vụ: bài đang có giao dịch mở thì giá/tiêu đề/mô tả `readonly` và server chặn lại bằng DB.

## Giai đoạn 1 — Quản lý tài khoản (2026-11-23 sáng)

- Đăng ký chỉ nhận email thuộc `university_domains`; xác thực email one-use (`sp_create_verification_token`,
  `sp_verify_email`), quên/đặt lại mật khẩu (`sp_reset_password`), đăng nhập + đếm sai/khóa tạm
  (`sp_login_failed`/`sp_login_success`).
- Phiên: `sp_as_user` mỗi đầu request, rotate session id sau đăng nhập, cookie HttpOnly + SameSite=Lax.
- `/profile` (hồ sơ, ảnh đại diện, đổi mật khẩu), `/users/{id}` công khai từ `v_user_public_profile`.
- Token `random_bytes(32)` → chỉ lưu SHA-256; mật khẩu bcrypt; log và old input không giữ mật khẩu/token.

## Giai đoạn 0 — Khung hạ tầng (2026-11-23 sáng)

- MVC tự xây trong `app/Core` (Router, Request, Response, Controller, View, Database, Session, Csrf, Auth,
  Validator, Flash, Logger, Env, Token, Handler + exception), autoloader PSR-4 không cần Composer.
- Design system "vuông, phẳng, xanh nhạt": `--radius: 0`, grid 8px, container 1200px, breakpoint
  375/768/1024/1280, không phần tử nào bo góc.
- `/_styleguide` (+ `/db`, `/admin`) kiểm tra PDO, view, `sp_as_user`, procedure có OUT, lỗi 45000,
  POST thiếu CSRF → 419, quét `border-radius` bằng nút bấm.
- `.htaccess` gốc + `public/`: URL đẹp không `index.php`, chặn truy cập thư mục nguồn.
