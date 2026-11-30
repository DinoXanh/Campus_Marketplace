# Kiến trúc Campus Marketplace

Tài liệu này mô tả cách mã nguồn chạy thật, không lặp lại hướng dẫn cài đặt (xem `../README.md`).
Số liệu đối tượng DB đo trực tiếp trên `campus_marketplace` ngày 2026-11-26.

## 1. Toàn cảnh

```
Trình duyệt ──HTTP──> Apache (.htaccess gốc) ──> public/index.php ──> Router ──> Controller
                                                                              │
                     Response (+ security headers, CSP nonce) <── View <──────┤
                                                                              │
                                                    Model / Service ── PDO ──> MariaDB
                                                       │                       (sp_*, trigger, view)
                                                       └──> public/uploads/ (ảnh gốc + thumbnail)
```

| Tầng | Vị trí | Số lượng | Vai trò |
| --- | --- | --- | --- |
| Bootstrap | `public/index.php` | 48 dòng | autoload, `.env`, timezone, `display_errors`, dựng Request, mở Session, `Auth::boot()`, dispatch, `Handler` |
| Core MVC | `app/Core/` | 20 file | Router, Request, Response, Controller, View, Database, Session, Csrf, Auth, Validator, Flash, Logger, Env, Token, Handler + 4 exception, autoloader, helpers |
| Controller | `app/Controllers/` (7 nhóm) | 44 file | Nhận Request → validate → gọi Service/Model → trả View hoặc JSON |
| Model | `app/Models/` | 20 file | Một lớp mỏng bao đóng `CALL sp_*` / `SELECT` trên view |
| Service | `app/Services/` | 16 file | Nghiệp vụ nhiều bước: auth, upload, filter, quyền truy cập, audit, grid |
| Middleware | `app/Middleware/` | 4 file | CSRF, Auth, Guest, Admin |
| View | `app/Views/` (16 thư mục) | 71 template | PHP thuần, escape bằng `e()`, layout `layouts/main.php` + `layouts/admin.php` |
| Tài nguyên tĩnh | `public/assets/` | 5 CSS, 10 JS | Design system vuông/phẳng + JS thuần (fetch) |
| Route | `routes/web.php` | 103 khai báo GET/POST | Nhóm theo middleware/prefix |
| Database | MariaDB `campus_marketplace` | 23 bảng, 10 view, 44 trigger, 51 procedure, 4 function | Nơi cư trú chính của ràng buộc nghiệp vụ |

## 2. Vòng đời một request

1. **Apache**: `.htaccess` gốc chặn dotfile/`.env`/`*.sql|log|md|ini|json|lock` và rewrite mọi thứ vào `public/`.
   `public/.htaccess` phục vụ file tĩnh trực tiếp (kèm `Cache-Control: public, max-age=31536000`, `nosniff`,
   `Header unset X-Powered-By`), cái còn lại đưa về `index.php`.
2. **`public/index.php`**: nạp `vendor/autoload.php` nếu có, nếu không thì `app/Core/autoloader.php`
   (PSR-4 `App\` → `app/`); đọc `.env` qua `Env::load()`; `display_errors` chỉ bật khi `APP_DEBUG=true`.
3. **`Request::capture()`**: dựng method, đường dẫn (tự trừ prefix thư mục con của htdocs), query, body, header.
4. **`Session::start($request->isSecure())`**: tên cookie `campus_market`, `lifetime=0`, `path=/`,
   `httponly=true`, `samesite=Lax`, `secure` bật khi chạy HTTPS/production.
5. **`Auth::boot()`** (`app/Core/Auth.php:21`): nếu session có `user_id` thì `CALL sp_as_user(user_id)` để
   biến phiên DB (`@current_user_id`) được set trước mọi trigger; DB lỗi → logout ngay, không giữ phiên "ma".
6. **Router::dispatch**: khớp theo thứ tự khai báo, `{id}` chỉ khớp một khúc URL, nên route nhiều khúc
   (`/admin/users/export`, `/chat/{id}/poll`, `/transactions/{id}/payment`) phải đặt trước route `{id}`.
7. **Middleware**: `CsrfMiddleware` bọc toàn bộ nhóm POST (thiếu/sai token → `HttpException 419`),
   `AuthMiddleware` → 302 `/login?next=…`, `GuestMiddleware` → 302 `/`, `AdminMiddleware` → 403 nếu role khác ADMIN.
8. **Controller** (`app/Core/Controller.php`): `$this->validate()` → Model/Service → `$this->view()` /
   `$this->json()` / `$this->redirect()`; mọi trang lỗi ném `HttpException` qua `$this->abort()`.
9. **View**: `View::render($template, $data, $layout)` ekstrak biến vào template, escape thủ công bằng `e()`;
   `asset()` nối `?v=<mtime>` để trình duyệt tự nhận bản CSS/JS mới.
10. **Response::send()**: gắn `Content-Security-Policy` (nonce cho script nội tuyến), `X-Content-Type-Options: nosniff`,
    `X-Frame-Options: DENY`, `Referrer-Policy: same-origin`, `Cache-Control: no-store` cho trang động; gỡ
    `X-Powered-By`; rồi flush flash message đã đọc từ session.
11. **Khi có exception**: `Handler::render()` (`app/Core/Handler.php:13`) quyết định theo loại —
    `BusinessException` → flash error + 302 (hoặc JSON 422 cho request AJAX), `HttpException` → trang lỗi tương ứng,
    còn lại → 500. Chi tiết kỹ thuật (`file:line`, message gốc) **chỉ** hiện khi `config('app.debug')`
    (`Handler.php:62` và `Handler.php:103`); luôn ghi log đầy đủ, có nonce log id để đối chiếu.

## 3. Hợp đồng với database (điểm khác biệt lớn nhất của dự án)

Nguyên tắc: **DB là nơi quyết định nghiệp vụ, PHP là lớp trình bày có kiểm soát.**

| Cơ chế | Cách dùng | Ví dụ đã kiểm chứng |
| --- | --- | --- |
| `sp_*` cho mọi ghi nghiệp vụ | `Database::call('sp_x', [...])` | `sp_post_product`, `sp_request_purchase`, `sp_confirm_transaction`, `sp_admin_hide_product` |
| Thủ tục tự quản transaction | **không** bọc `sp_*` trong `PDO::beginTransaction()` | `scripts/cron.php` chỉ đọc số dòng bị ảnh hưởng |
| Tham số OUT | `Database::callWithOut('sp_x', [$a, Database::OUT])` (CALL → `closeCursor()` → `SELECT @out`) | `sp_verify_email`, `sp_login_failed` trả `locked_until` |
| Lỗi nghiệp vụ | `SIGNAL SQLSTATE '45000'` → `Database::handleError()` (`Database.php:232`) ném `BusinessException` giữ nguyên message tiếng Việt | "Chỉ tài khoản đã xác thực email và đang hoạt động mới được đăng bán" |
| Vi phạm uniqueness | `Database::isUniqueViolation()` dịch 1062 sang thông báo thân thiện | `uq_review_once`, `uq_report_open_product` |
| Trigger là cổng cuối | `trg_products_bi`, `trg_transactions_bi`, `trg_conversations_bi`, `trg_reports_bi` chặn tài khoản UNVERIFIED/LOCKED, kể cả INSERT tay từ CLI | đã test bằng `mysql.exe` trực tiếp |
| View cho đọc | `v_product_listing`, `v_product_detail`, `v_conversation_summary`, `v_user_public_profile`, `v_admin_dashboard`, `v_pending_refunds` | danh sách công khai chỉ bài `SELLING` chưa hết hạn |
| Định danh theo phiên | `sp_as_user` + `@current_user_id` | audit `admin_logs`, `search_history` chỉ ghi khi đã đăng nhập |
| Giá tiền | `DECIMAL` luôn là chuỗi, hiển thị qua `money()`, không cộng trừ float | đơn hàng, sandbox payment |

Bốn function DB — `fn_vn_normalize` (bỏ dấu), `fn_haversine_km` (khoảng cách điểm hẹn), `fn_setting_int`
và `fn_is_admin` (quyền trong trigger) — nằm ngay trong thân procedure. Cột `products.search_text` lưu chuỗi
đã chuẩn hóa nên từ khóa không dấu vẫn khớp ("giao trinh" → "Giáo trình …").

Trong 51 procedure của schema, 10 cái là helper nội bộ (`sp_i_*`: giữ rating, trừ `favorite_count`, đổi trạng
thái bài theo giao dịch, ép quyền admin…) và `sp_notify` được các procedure khác gọi — tức **40 procedure
public còn lại đều có phía app gọi**, không có thủ tục "treo". Danh sách chỗ đăng ký tài khoản ghi thẳng bằng
prepared statement (`User::register`, xem ghi chú ở đầu `app/Models/User.php`) vì schema không có
`sp_register_user`; mọi ràng buộc vẫn do trigger và unique key của DB kiểm.

## 4. Mô hình phân quyền

| Hành động | Tầng UI | Tầng app | Tầng DB |
| --- | --- | --- | --- |
| Xem bài ẩn/hết hạn của người khác | không có link | `Product::detail()` trả null → 404 | view đã lọc |
| Sửa/xóa/ẩn bài | ẩn nút | `ProductAccess` → 403 thông báo tiếng Việt | trigger kiểm `seller_id` + trạng thái |
| Vào phòng chat không phải thành viên | — | `ChatAccess::assertMember()` → 403 | `sp_send_message` từ chối |
| Xác nhận/hủy/tăng ca giao dịch | ẩn nút theo `v_transaction_detail` | `TransactionAccess` | máy trạng thái trong `sp_*`, `transaction_status_history` bất biến |
| Vào `/admin/*` | sidebar chỉ hiện cho ADMIN | `AuthMiddleware` + `AdminMiddleware` | `sp_as_user` + trigger `trg_admin_logs_bi` |

Quy ước nhất quán: **mọi route có `{id}` đều kiểm tra quyền ở Service/Model, không dựa vào việc người dùng
không nhìn thấy link.** 403 trả message tiếng Việt, không lộ sự tồn tại của bản ghi khi người đó không có quyền xem.

## 5. Bảo mật đã cài sẵn

- **SQLi**: 100% query PDO prepared, tên bảng/cột là literal trong source; tham số tìm kiếm đi qua
  `SearchFilters` (chuẩn hóa + bind), không nối chuỗi.
- **XSS**: output qua `e()`; CSP `script-src 'self' <CDN> 'nonce-…'`, `frame-ancestors 'none'`,
  `object-src 'none'`, `form-action 'self'`; `img-src 'self' blob: data: <tile host>` cho Leaflet.
- **CSRF**: `_token` (form) / `X-CSRF-Token` (AJAX) do `Csrf::validate()` soi, sai → 419. Đăng xuất chỉ nhận POST.
- **Session**: `HttpOnly` + `SameSite=Lax` + `Secure` khi production, `session_regenerate_id()` sau đăng nhập
  (`Session::regenerate()`, chống fixation), cookie tên `campus_market`.
- **Mật khẩu & token**: `password_hash(..., PASSWORD_BCRYPT)`; token verification/reset sinh bằng
  `random_bytes(32)`, DB chỉ lưu `SHA-256`, app chỉ nhận đúng dạng `[a-f0-9]{64}`; `Handler::oldInput()` loại
  key `password|passwd|token|secret|otp`; Logger không ghi mật khẩu/token.
- **Upload**: `finfo` đoán MIME thật (file `.php` đổi đuôi `.jpg` bị từ chối), giới hạn kích thước và số ảnh theo
  `system_settings`, tên file ngẫu nhiên 32 hex, `public/uploads/.htaccess` chặn script + `php_flag engine off`.
- **Rate limit**: đăng nhập (`sp_login_failed` + `login_max_attempts`/`login_lock_minutes`, DB khóa tài khoản tạm),
  gửi lại email xác thực (cooldown `verification_resend_seconds`), chat (`ChatAccess::assertRateLimit()` → 429,
  đếm cả request thất bại), và trigger DB 20 tin/60s.
- **Lộ thông tin**: `.env`/`app/`/`config/`/`storage/`/`database/`/`routes/` trả 403 qua `.htaccess`;
  trang 500 ẩn trace khi `APP_DEBUG=false`.
- **Thanh toán**: chỉ sandbox, không nhập/lưu số thẻ ở bất kỳ tầng nào (rule Giai đoạn 5).

## 6. Frontend

- Design system: `variables.css` (`--radius: 0`, bảng màu xanh nhạt, grid 8px, container 1200px),
  `base.css`, `components.css`, `layout.css`, `responsive.css`. Notion-style "vuông, phẳng".
- Breakpoint: ≤375px lưới 1 cột + menu hamburger; 768px 3 cột; ≥1024px menu inline; 1280px 4 cột.
  Leaflet bắt buộc reset bằng độ đặc hiệu (`.leaflet-container .leaflet-control-container .leaflet-bar …`)
  vì `leaflet.css` nạp sau.
- JS thuần, mỗi màn một module: `product-filters.js` (drawer + chip + fetch fragment danh mục con),
  `product-form.js` (preview ảnh, chọn ảnh đại diện), `product-detail.js` (lightbox, modal mua),
  `favorite.js` (POST JSON + optimistic UI), `chat-room.js` (polling `?after_id=`, tự dừng khi tab ẩn),
  `notifications.js` (chuông header), `transaction-page.js` (bản đồ Leaflet chọn điểm hẹn),
  `admin.js` / `admin-map.js` (grid sắp xếp, CSV, bản đồ admin).
- AJAX nhận JSON; request có `X-Requested-With: XMLHttpRequest` được `Handler` trả JSON 422 thay vì flash.

## 7. Dữ liệu định kỳ

`scripts/cron.php` gọi ba thủ tục và in số dòng bị ảnh hưởng:

| Thủ tục | Ý nghĩa |
| --- | --- |
| `sp_expire_products` | bài `SELLING` quá `expires_at` → `EXPIRED` + thông báo người bán |
| `sp_cancel_stale_transactions` | yêu cầu `PENDING` quá `pending_tx_ttl_hours` → `CANCELLED` |
| `sp_purge_expired_tokens` | dọn `verification_tokens`, `refresh_tokens` hết hạn |

Đăng ký Windows: `schtasks /Create /SC DAILY /TN CampusMarketplaceCron /TR "C:\xampp\php\php.exe C:\xampp\htdocs\Campus_Marketplace\scripts\cron.php" /ST 02:00`.
Linux: `0 2 * * * /usr/bin/php /var/www/Campus_Marketplace/scripts/cron.php >> /var/log/cm-cron.log 2>&1`.

## 8. Cấu hình runtime

| Nguồn | Khóa | Dùng ở |
| --- | --- | --- |
| `.env` | `APP_ENV`, `APP_DEBUG`, `APP_URL`, `DB_*`, `MAIL_*` | `config/app.php`, `config/database.php`, `config/mail.php` |
| `.env` | `MAP_*` (tile host, attribution) | `config/map.php` → CSP + `transaction-page.js` |
| `system_settings` | `product_ttl_days` (30), `max_active_products_per_user` (50), `max_images_per_product` (10), `login_max_attempts` (5), `login_lock_minutes` (15), `verification_ttl_hours` (24), `pending_tx_ttl_hours` (72), `review_window_days` (30) | Model/Service đọc qua `Setting::int/string` mỗi lần cần (admin sửa ngay tại `/admin/settings`) |
| `system_counters` | số thứ tự hiển thị | procedure cấp số |

## 9. Điểm cần nhớ khi mở rộng

1. Viết nghiệp vụ mới: thêm `sp_*` trước, rồi Model gọi — không `INSERT` trực tiếp bảng nghiệp vụ.
2. Route mới có `{id}`: khai báo sau các route nhiều khúc và luôn gọi Service kiểm quyền.
3. Bảng mới có audit/history: đặt trigger "chỉ ghi thêm" — khi đó dữ liệu test không xóa được, phải reset DB.
4. Ảnh: đi qua `UploadService` để có thumbnail `_t.jpg`; cột `products.thumbnail_url` do trigger đồng bộ từ ảnh
   đại diện, không tự gán.
5. Tìm kiếm: điều kiện `LIKE '%tok%'` không dùng được index. Vài chục nghìn bài thì chuyển `FULLTEXT` (ngram)
   hoặc bảng search riêng — xem `docs/TEST_CASES.md` mục 6 cho `EXPLAIN` hiện tại.
6. Test: mọi thay đổi nghiệp vụ phải chạy lại `scripts/test_procedures.php` (120 ca) và
   `scripts/test_demo_flow.php` (173 ca) trước khi báo cáo.
