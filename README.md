# Campus Marketplace

Nền tảng trao đổi, mua bán đồ cũ dành cho sinh viên trong cùng trường (xác thực bằng email trường).

Giai đoạn 0 → 8 đã hoàn thành: khung MVC tự xây, design system "vuông, phẳng, xanh nhạt", tài khoản,
đăng bán, khám phá, chat, giao dịch + bản đồ + thanh toán sandbox, đánh giá/báo cáo/theo dõi,
khu quản trị `/admin`, và lượt rà soát cuối (bảo mật, giao diện, hiệu năng, tài liệu, bộ test).

| Muốn biết | Đọc |
| --- | --- |
| Kiến trúc, luồng request, hợp đồng với DB | [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) |
| Cách dùng từng màn hình (sinh viên và admin) | [docs/USER_GUIDE.md](docs/USER_GUIDE.md) |
| Đã làm gì ở mỗi giai đoạn | [docs/CHANGELOG.md](docs/CHANGELOG.md) |
| Danh sách test case + bằng chứng đo được | [docs/TEST_CASES.md](docs/TEST_CASES.md) |
| Chạy lại bộ test / dọn dữ liệu test | mục 16 và mục 17 ở dưới |

## 1. Công nghệ

- PHP 8.1+ thuần, MVC tự xây (`app/Core`), không dùng Laravel/Symfony. Composer chỉ để autoload PSR-4.
- MySQL/MariaDB `campus_marketplace` (schema + trigger + stored procedure có sẵn), truy cập bằng PDO.
- Frontend: HTML + CSS thuần + JavaScript thuần (fetch/AJAX). Bản đồ dùng Leaflet + OpenStreetMap (giai đoạn sau).
- Chạy trên XAMPP (Apache + mod_rewrite), mọi request đi qua `public/index.php`.

## 2. Yêu cầu

- XAMPP: Apache ( bật mod_rewrite ) + MySQL/MariaDB, PHP >= 8.1 với extension `pdo_mysql`, `mbstring`, `fileinfo`.
- Trình duyệt hiện đại (Chrome/Edge/Firefox).

## 3. Cài đặt từng bước trên XAMPP

### Bước 1. Đặt mã nguồn vào htdocs

Copy nguyên thư mục dự án vào `C:\xampp\htdocs\` **và giữ tên `Campus_Marketplace`** — mọi URL, lệnh curl
và script test trong tài liệu này viết theo đường dẫn đó:

```
C:\xampp\htdocs\Campus_Marketplace\
├─ app\  config\  database\  docs\  public\  routes\  scripts\  storage\
├─ .env  .env.example  .htaccess  composer.json
```

(Đổi sang tên khác, ví dụ `campus-marketplace`, vẫn chạy — ứng dụng tự suy ra đường dẫn gốc, không
hard-code — nhưng phải thay `/Campus_Marketplace` bằng tên mới trong mọi lệnh bên dưới.)

### Bước 2. Khởi động Apache + MySQL

Mở XAMPP Control Panel → bấm **Start** ở `Apache` và `MySQL`.

### Bước 3. Tạo database từ file SQL có sẵn

Cách nhanh nhất (Command Prompt, quyền Administrator nếu cần):

```bat
"C:\xampp\mysql\bin\mysql.exe" -u root < "C:\xampp\htdocs\Campus_Marketplace\database\01_schema_full.sql"
```

Hoặc qua phpMyAdmin: chọn **Import** → file `database/01_schema_full.sql`
(bản copy từ `CampusMarketplace_MySQL/sql/campus_marketplace.sql`).

Import thêm dữ liệu demo (tài khoản mẫu, sản phẩm mẫu — mật khẩu chung `Password123!`):

```bat
"C:\xampp\mysql\bin\mysql.exe" -u root campus_marketplace < "C:\xampp\htdocs\Campus_Marketplace\database\02_demo_data.sql"
```

File tham chiếu nghiệp vụ để đọc khi cần gọi procedure:

| File | Nội dung |
| --- | --- |
| `database/01_schema_full.sql` | Toàn bộ schema + function + trigger + procedure + view + event + seed |
| `database/02_demo_data.sql` | Dữ liệu demo |
| `database/03_procedures.sql` | Chữ ký đầy đủ của các `sp_*` (đọc trước khi gọi) |
| `database/04_views.sql` | Các view `v_*` dùng cho màn hình |

### Bước 4. Cấu hình môi trường

```bash
cp .env.example .env
```

`.env` mặc định đã khớp XAMPP (`DB_HOST=127.0.0.1`, `DB_NAME=campus_marketplace`, `DB_USER=root`, `DB_PASS=` trống).
Chỉ sửa khi MySQL của bạn có mật khẩu/khác user. Trang `/_styleguide` cần `APP_ENV=local`; riêng các khối
kiểm tra in ngay trên site (card "Kiểm tra nhanh" ở trang chủ, liên kết demo trong email, stack trace trên
trang lỗi) còn bị chặn thêm bởi `APP_DEV_UI` — để `false` (mặc định) thì site hiển thị như bản phát hành.

### Bước 5. (Tùy chọn) Composer autoload

```bash
composer dump-autoload
```

Chưa có Composer cũng không sao: `public/index.php` tự nạp `app/Core/autoloader.php`
(PSR-4 `App\` → `app/`, kèm `app/Core/helpers.php`).

### Bước 6. Phân quyền thư mục

`storage/logs/` và `public/uploads/` phải ghi được (XAMPP/Windows mặc định đã ổn).

### Bước 7. (Tùy chọn) Seed thêm bài demo có ảnh thật

`02_demo_data.sql` có sản phẩm mẫu nhưng chưa có ảnh. Chạy thêm để lưới sản phẩm hiện hình:

```bash
"C:/xampp/php/php.exe" scripts/seed_demo.php --products=12 --images=3
```

Script sinh JPEG bằng GD rồi ghi đúng cấu trúc của `UploadService` (`public/uploads/products/{yyyy}/{mm}/<32 hex>.jpg`
kèm `<32 hex>_t.jpg`), và mọi dòng nghiệp vụ đi qua `sp_post_product` / `sp_toggle_favorite`. Bài tạo ra mang
`attributes.seed = "demo"`; chạy lại chỉ bù cho đủ `--products` và đánh số "lo N" tiếp tục (không trùng tiêu đề
lượt trước). Người bán nào đã đăng đủ `max_active_products` (50) sẽ nhận thông báo lỗi thật và script bỏ qua bài đó.

### Bước 8. Chạy kịch bản demo end-to-end (≤10 phút)

```bash
"C:/xampp/php/php.exe" scripts/test_demo_flow.php
```

Script tự đăng ký 3 tài khoản probe, tự bấm hết luồng (đăng bài → tìm kiếm → chat → mua → xác nhận →
điểm hẹn → hoàn thành → đánh giá → báo cáo → admin xử lý) và in `KẾT LUẬN: 173 DẠT, 0 KHÔNG`.
Đây cũng là cách nhanh nhất để biết hạ tầng (DB, mail log, uploads, cron) đã nối đúng chưa.
Hướng dẫn bấm tay từng bước cho người dùng ở [docs/USER_GUIDE.md](docs/USER_GUIDE.md).

## 4. Chạy thử

| URL | Nội dung |
| --- | --- |
| `http://localhost/Campus_Marketplace/` | Trang chủ: trạng thái kết nối DB + số sản phẩm đang bán (`v_product_listing`) |
| `http://localhost/Campus_Marketplace/_styleguide` | Style guide: mọi thành phần UI + nút tự quét `border-radius` |
| `http://localhost/Campus_Marketplace/_styleguide/db` | Kiểm tra PDO, view, `sp_as_user`, procedure có OUT, lỗi 45000 |
| `http://localhost/Campus_Marketplace/_styleguide/admin` | Xem trước layout admin (sidebar vuông) khi chưa có trang đăng nhập |
| `http://localhost/Campus_Marketplace/abc-anyway` | Trang 404 theo style của site |
| `http://localhost/Campus_Marketplace/admin` | Layout admin (cần tài khoản ADMIN; chưa đăng nhập → về `/login`) |
| `http://localhost/Campus_Marketplace/register` | Đăng ký tài khoản (chỉ email trường được phép) |
| `http://localhost/Campus_Marketplace/login` | Đăng nhập (`?next=/duong-dan-noi-bo` để quay lại trang cũ) |
| `http://localhost/Campus_Marketplace/verify-email` | Xác thực email + gửi lại liên kết (có cooldown) |
| `http://localhost/Campus_Marketplace/forgot-password` | Gửi liên kết đặt lại mật khẩu |
| `http://localhost/Campus_Marketplace/reset-password?token=...` | Form đổi mật khẩu từ liên kết trong email |
| `http://localhost/Campus_Marketplace/profile` | Sửa hồ sơ, đổi ảnh đại diện, đổi mật khẩu (cần đăng nhập) |
| `http://localhost/Campus_Marketplace/users/2` | Hồ sơ công khai (rating, số giao dịch, số bài đang bán) |

URL không chứa `index.php` nhờ `public/.htaccess`; truy cập trực tiếp `app/`, `config/`, `storage/`,
`routes/`, `database/` bị chặn (`.htaccess` từ chối + rewrite về `public/`).

## 5. Kiểm tra tiêu chí nghiệm thu giai đoạn 0

### 5.1 Không phần tử nào bo góc

Mở `/_styleguide`, F12 → Console, chạy:

```js
(() => {
  let n = 0;
  document.querySelectorAll('*').forEach(el => {
    const cs = getComputedStyle(el);
    ['borderTopLeftRadius','borderTopRightRadius','borderBottomLeftRadius','borderBottomRightRadius']
      .forEach(p => { if (parseFloat(cs[p]) > 0) n++; });
  });
  console.log('Phần tử có border-radius != 0:', n);
})();
```

Kỳ vọng: `0`. (Nút "Chạy kiểm tra border-radius" trong Style guide làm đúng việc này.)

### 5.2 POST thiếu CSRF bị 419

```bash
curl -i -X POST "http://localhost/Campus_Marketplace/_styleguide/flash"
# HTTP/1.1 419
```

Trong trang Style guide có sẵn nút "Gửi form thiếu/sai CSRF (mong đợi 419)".

### 5.3 Thủ tục DB gọi được, lỗi DB ghi log

Mở `/_styleguide/db`: 4 hạng mục phải báo **ĐẠT** — gồm
`CALL sp_as_user(0)` (thủ tục không OUT) và `CALL sp_verify_email(mã giả, OUT o_user_id)`
bắt đúng SQLSTATE `45000` → thông báo tiếng Việt "Mã xác thực không hợp lệ hoặc đã hết hạn".
Mọi lỗi đều ghi vào `storage/logs/app-YYYY-MM-DD.log`.

### 5.4 Responsive

DevTools → device toolbar, kiểm tra 375px (menu hamburger, lưới 1 cột, bảng thành thẻ),
768px (lưới 3 cột, menu vẫn nằm trong hamburger), 1280px (lưới 4 cột, container 1200px,
menu nằm trên header). Không trang nào tràn ngang ở cả ba bề rộng.

Ngưỡng menu: từ 1023px trở xuống, menu chính và nút Đăng nhập/Đăng ký chuyển vào panel
hamburger (một dòng header không đủ chỗ); từ 1024px trở lên menu nằm inline, riêng
1024–1199px chỉ hiện ô "CM" thay cho tên site.

## 6. Cấu trúc thư mục

```
Campus_Marketplace/
├─ public/            index.php, .htaccess, assets/css, assets/js, assets/img, uploads/
├─ app/
│  ├─ Core/           Router, Request, Response, Controller, View, Database, Session, Csrf,
│  │                  Auth, Validator, Flash, Logger, Env, Token, Handler + 4 exception
│  ├─ Controllers/    Auth/ (Register, Login, VerifyEmail, ForgotPassword, ResetPassword, Profile)
│  │                  Products/ (List, Show, Create, Edit, MyProduct, MyFavorites, Favorite, Category)
│  │                  Chat/ (Start, Room, Message, Notification)
│  │                  Transactions/ (Purchase, Show, My, Action, Review, Sandbox)
│  │                  Reports/ (Report, MyReport)  Users/ (Follow, Following)
│  │                  Admin/ (Dashboard, User, Product, Category, Domain, MeetPoint,
│  │                         Transaction, Refund, Report, Log, Setting + AdminController chung)
│  │                  HomeController, StyleguideController, UserController, HistoryController
│  ├─ Models/         User, UniversityDomain, VerificationToken, Setting, Category, Product,
│  │                  ProductImage, Favorite, Conversation, Message, Notification, Transaction,
│  │                  Payment, Review, Report, Follow, BrowseHistory, MeetPoint, AdminLog, AdminStats
│  ├─ Middleware/     AuthMiddleware, GuestMiddleware, AdminMiddleware, CsrfMiddleware
│  ├─ Services/       AuthService, AccountEmail, MailService, UploadService, SearchFilters,
│  │                  SearchHistoryService, ProductForm, ProductAccess, TransactionForm,
│  │                  TransactionAccess, ChatAccess, ReportForm, AdminAudit, AdminGrid,
│  │                  PaginationService, Slug
│  └─ Views/          layouts/, partials/, home/, styleguide/, auth/, profile/, users/,
│                     products/, chat/, notifications/, transactions/, reports/, history/,
│                     admin/ (11 màn + partials), errors/
├─ config/            app.php, database.php, mail.php, map.php (đọc từ .env)
├─ routes/web.php     103 route GET/POST, nhóm theo middleware + prefix
├─ scripts/           cron.php, seed_demo.php, seed_discovery.php, check_error_page.php,
│                     test_procedures.php, test_demo_flow.php, perf_probe.php, ui_audit.ps1
├─ docs/              ARCHITECTURE.md, USER_GUIDE.md, TEST_CASES.md, CHANGELOG.md
├─ storage/           logs/, mails/ (khi MAIL_MAILER=log), tmp/ (cookie jar, output đo)
├─ database/          .sql tham chiếu (schema, demo data, procedures, views)
├─ .env.example / .env
└─ README.md
```

## 7. Quy tắc khi code tiếp (đã cài sẵn trong khung)

1. **Nghiệp vụ đi qua `sp_*`**: không tự `INSERT/UPDATE` các bảng nghiệp vụ; thủ tục tự quản
   transaction nên **không** bọc `sp_*` trong `PDO::beginTransaction()`.
2. Đầu mỗi request đã đăng nhập, `Auth::boot()` gọi `CALL sp_as_user(user_id)` để trigger biết người thao tác.
3. Procedure có tham số OUT: `Database::callWithOut('sp_x', [$a, Database::OUT])`
   (bên trong: `CALL` → `closeCursor()` → `SELECT @out`).
4. Lỗi nghiệp vụ `SQLSTATE 45000` → `Database::handleError()` ném `BusinessException` với message tiếng Việt;
   `Handler` chuyển thành flash error (hoặc JSON 422 cho request AJAX).
5. Giá `DECIMAL` luôn là chuỗi: hiển thị bằng `money()` (`number_format`), không tính bằng float.
6. Dữ liệu hiển thị đọc qua view `v_*`; mọi output HTML qua `e()`; form POST luôn có `csrf_field()`.
7. Controller mỏng: Request → `validate()` → Model/Service → View/JSON. Không viết SQL trong Controller/View.

## 8. Tài khoản demo (sau khi import `02_demo_data.sql`)

Mật khẩu chung: `Password123!`. Danh sách email/role cụ thể xem trong file `database/02_demo_data.sql`.

Riêng `gia.dang@st.vhu.edu.vn` (user_id 8) cố tình ở trạng thái `UNVERIFIED` để test luồng
chưa xác thực email: không đăng nhập được, và mọi thao tác đăng bán/giao dịch/nhắn tin bị DB chặn.

### 8.1 Đổi tên miền email được đăng ký

Miền kiểm tra lúc đăng ký **không hardcode trong PHP** mà lấy từ bảng `university_domains`
(`RegisterController` gọi `UniversityDomain::findByEmail`, trigger `trg_users_bi` chốt lại ở tầng DB).
Có hai cách:

- **Không đụng code (khuyên dùng):** vào `/admin/domains` thêm trường với miền mới (vd `st.vhu.edu.vn`),
  rồi tắt miền cũ bằng checkbox `is_active` — tài khoản cũ vẫn đăng nhập bình thường, chỉ khóa việc đăng ký mới.
- **Đổi hẳn miền duy nhất của môi trường demo:** sửa `email_domain` trong `database/01_schema_full.sql`
  (dòng INSERT `university_domains` + WHERE của INSERT `meeting_points`) và `database/02_demo_data.sql`
  (dòng `SET @dom` + 8 email người dùng), rồi migrate DB đang chạy theo đúng thứ tự:

  ```sql
  START TRANSACTION;
  UPDATE university_domains SET email_domain = 'st.vhu.edu.vn'
   WHERE email_domain = 'student.example.edu.vn';
  -- Phải đổi miền trước, vì trg_users_bu đối chiếu email với domain_id đang trỏ tới
  UPDATE users SET email = REPLACE(email, '@student.example.edu.vn', '@st.vhu.edu.vn')
   WHERE email LIKE '%@student.example.edu.vn';
  COMMIT;
  ```

  Sau đó cập nhật chuỗi miền trong `scripts/test_demo_flow.php`, `scripts/perf_probe.php` và chạy lại
  hai bộ kiểm thử (mục 16) — `test_procedures.php` và `seed_demo.php` chọn user theo `status`/`role`
  nên không cần sửa.

## 9. Giai đoạn 1: Quản lý tài khoản

### 9.1 Route đã có

| Method | URL | Middleware | Nội dung |
| --- | --- | --- | --- |
| GET/POST | `/register` | `guest` | Đăng ký; chặn email ngoài domain trường, chặn email/mã sinh viên trùng |
| GET/POST | `/login` | `guest` | Đăng nhập + đếm sai, khóa tạm; `?next=` chỉ nhận đường dẫn nội bộ |
| POST | `/logout` | `auth` | Đăng xuất (bắt buộc CSRF) |
| GET | `/verify-email` | `guest` | Trang hướng dẫn xác thực + form gửi lại liên kết |
| POST | `/verify-email/resend` | `guest` | Gửi lại mã, có cooldown; luôn trả lời chung chung |
| GET | `/verify-email?token=...` | `guest` | Băm token rồi `CALL sp_verify_email` |
| GET/POST | `/forgot-password` | `guest` | Gửi liên kết đặt lại mật khẩu |
| GET/POST | `/reset-password` | `guest` | `CALL sp_reset_password`, token chỉ dùng một lần |
| GET/POST | `/profile` | `auth` | Sửa họ tên, số điện thoại, ảnh đại diện |
| POST | `/profile/password` | `auth` | Đổi mật khẩu (cần mật khẩu hiện tại) |
| GET | `/users/{id}` | — | Hồ sơ công khai từ `v_user_public_profile` (chỉ tài khoản ACTIVE) |

### 9.2 Email xác thực khi chạy local

`MAIL_MAILER=log` (mặc định trong `.env` local) ghi toàn bộ email ra
`storage/mails/YYYY-MM-DD/HHmmss-xxxx.eml`; đồng thời liên kết kích hoạt/đặt lại hiện ngay trên màn
hình trong khối **"Liên kết trong email (chỉ hiện khi APP_ENV=local)"** để bấm thử không cần SMTP.
Khối này không render khi `APP_ENV` khác `local`.

Cấu hình SMTP thật (chỉ bật ở môi trường thật): `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`,
`MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION`, `MAIL_FROM_NAME`.

### 9.3 Mã token và mật khẩu

- Token sinh bằng `random_bytes(32)` → 64 ký tự hex, chỉ xuất hiện trong liên kết/email một lần.
- DB chỉ lưu `hash('sha256', $plain)` vào `verification_tokens.token_hash`; không lưu bản rõ ở bất kỳ
  cột nào. App đọc token chỉ chấp nhận đúng dạng `[a-f0-9]{64}`.
- Mật khẩu lưu bằng `password_hash(..., PASSWORD_BCRYPT)`; không ghi mật khẩu/token vào log, và
  `Handler::oldInput()` loại các key `password|passwd|token|secret|otp` trước khi giữ lại dữ liệu form.

### 9.4 Số khóa theo cấu hình DB (`system_settings`)

| Khóa | Mặc định | Dùng ở |
| --- | --- | --- |
| `login_max_attempts` | 5 | Số lần sai trước khi khóa tạm (`sp_login_failed`) |
| `login_lock_minutes` | 15 | Thời gian khóa; thông báo ghi rõ mốc mở khóa |
| `verification_ttl_hours` | 24 | Hạn dùng liên kết xác thực / đặt lại mật khẩu |
| `verification_resend_seconds` | 60 (mặc định trong code) | Cooldown bấm "Gửi lại liên kết"; chưa có dòng này trong `system_settings` |

### 9.5 Ảnh đại diện

`public/uploads/avatars/<32 hex>.png|jpg|webp`, tối đa 2MB, kiểm tra MIME bằng `finfo`
(không tin phần mở rộng), tên file sinh ngẫu nhiên, và file cũ bị xóa khi thay ảnh mới.
Thư mục `public/uploads/` phải ghi được (xem Bước 6 mục Cài đặt).

### 9.6 Giới hạn theo trạng thái tài khoản

Tài khoản `UNVERIFIED` / `LOCKED` không thể đăng bán, tạo giao dịch, nhắn tin, báo cáo — rule này
đang được enforce ngay trong trigger `trg_products_bi`, `trg_transactions_bi`,
`trg_conversations_bi`, `trg_reports_bi` (`SQLSTATE 45000`, message tiếng Việt), nên giai đoạn sau
không cần viết lại.

### 9.7 Kiểm tra nhanh bằng curl

```bash
BASE="http://localhost/Campus_Marketplace"

# 1. Email ngoài domain trường -> báo lỗi rõ, form giữ nguyên dữ liệu đã nhập
curl -s -X POST "$BASE/register" -d "email=abc@gmail.com" -d "full_name=Test" -d "password=Matkhau123"

# 2. POST thiếu CSRF -> 419
curl -i -s -X POST "$BASE/login" | head -1

# 3. Hồ sơ công khai: ACTIVE -> 200, UNVERIFIED -> 404
curl -s -o /dev/null -w "%{http_code}\n" "$BASE/users/2" "$BASE/users/8"

# 4. Chưa xác thực không đăng bán được (rule trong DB)
"C:/xampp/mysql/bin/mysql.exe" -u root campus_marketplace -e \
  "INSERT INTO products (seller_id, category_id, title, description, price, item_condition)
   VALUES (8, 1, 'Test', 'test', 10000, 'NEW');"
# -> ERROR 1644 (45000): Chỉ tài khoản đã xác thực email và đang hoạt động mới được đăng bán
```

## 10. Giai đoạn 2: Đăng bán và quản lý bài đăng

### 10.1 Route đã có

| Route | Middleware | Mô tả |
| --- | --- | --- |
| `GET /products` | public | Danh sách sản phẩm đang bán, phân trang 12 bài |
| `GET /categories/{id}/children` | public | Fragment `<option>` danh mục con, JS gọi khi chọn danh mục cha |
| `GET/POST /products/create` | auth | Form đăng bán + lưu bài qua `sp_post_product` |
| `GET/POST /products/{id}/edit` | auth | Chủ sở hữu sửa bài; người khác nhận 403 |
| `POST /products/{id}/images` | auth | Thêm ảnh cho bài đang có |
| `POST /products/{id}/images/{imageId}/primary` | auth | Đổi ảnh đại diện (`sp_set_primary_image`) |
| `POST /products/{id}/images/{imageId}/delete` | auth | Xóa một ảnh + file trên đĩa (`sp_delete_product_image`) |
| `GET /my/products` | auth | Bài đăng của tôi, tab theo trạng thái + phân trang |
| `POST /my/products/{id}/hide` · `/show` · `/renew` · `/delete` | auth | Ẩn / hiện lại / gia hạn / xóa bài của mình |

### 10.2 Ảnh sản phẩm

- Ảnh chấp nhận: jpg, png, webp; MIME thật kiểm tra bằng `finfo` nên file `.php` đổi đuôi `.jpg` bị từ chối;
  tối đa 3MB/ảnh và số ảnh theo `system_settings.max_images_per_product` (mặc định 10).
- Tên file ngẫu nhiên 32 ký tự hex, lưu `public/uploads/products/{yyyy}/{mm}/`.
- Thumbnail JPEG `<base>_t.jpg` cạnh dài nhất 480px tạo bằng extension `gd`; môi trường chưa bật `gd`
  thì dùng lại ảnh gốc. Bật `extension=gd` trong `C:\xampp\php\php.ini` rồi **restart Apache** (PHP CLI
  và Apache đọc `php.ini` riêng theo từng tiến trình).
- Ảnh đầu tiên là ảnh đại diện; ô chọn "ảnh đại diện" trên form cho phép đổi trước khi đăng, và
  `sp_set_primary_image` xử lý đổi sau này.

### 10.3 Khóa nghiệp vụ khi bài đang có giao dịch

Bài còn giao dịch `PENDING`/`CONFIRMED`/`IN_PROGRESS` thì trường giá, tiêu đề, mô tả render `readonly`
kèm cảnh báo; server vẫn chặn lần nữa và lấy thông báo từ DB (`MESSAGE_TEXT`, SQLSTATE 45000).
Trigger `trg_products_bu` trong DB còn chặn: đổi người bán, đổi trạng thái, xóa mềm khi giao
dịch `CONFIRMED`/`IN_PROGRESS`, và đổi giá khi bài ở trạng thái `RESERVED`.

### 10.4 Kiểm tra nhanh bằng curl

```bash
BASE="http://localhost/Campus_Marketplace"

# 1. Chưa đăng nhập -> chuyển về /login?next=/products/create
curl -s -o /dev/null -w "%{http_code} %{redirect_url}\n" "$BASE/products/create"

# 2. Chưa xác thực email không đăng bán được (rule trong DB)
"C:/xampp/mysql/bin/mysql.exe" -u root campus_marketplace -e \
  "CALL sp_post_product(8, 2, 'Bi test', 'Mo ta bi test.', 10000, 'GOOD', 0, 'Co so 1', NULL, NULL, NULL, JSON_ARRAY(), @oid);"
# -> ERROR 1644 (45000): Chỉ tài khoản đã xác thực email và đang hoạt động mới được đăng bán

# 3. Ẩn bài -> biến mất khỏi view danh sách công khai
"C:/xampp/mysql/bin/mysql.exe" -u root campus_marketplace -e \
  "SELECT product_id, status FROM v_product_listing WHERE product_id = 15;"
```

## 11. Giai đoạn 3: Khám phá sản phẩm

### 11.1 Route đã có

| Method | Path | Middleware | Nội dung |
| --- | --- | --- | --- |
| GET | `/` | | Banner tìm kiếm, lưới danh mục (`v_category_tree`), "Mới đăng", "Được xem nhiều" |
| GET | `/products` | | Tìm kiếm + bộ lọc + phân trang (`sp_search_products`) |
| GET | `/products/{id}` | | Trang chi tiết (`v_product_detail`), ghi lượt xem bằng `sp_record_view` |
| POST | `/products/{id}/favorite` | `auth` + `csrf` | Bật/tắt tim (`sp_toggle_favorite`), trả JSON khi gọi AJAX |
| GET | `/my/favorites` | `auth` | Bài đã lưu, có nhãn trạng thái ngoài `SELLING` |
| GET | `/users/{id}` | `auth?` | Hồ sơ công khai + lưới bài đang bán của người đó |

Toàn bộ điều kiện lọc nằm trên query string nên URL chia sẻ được và bấm F5 không mất bộ lọc:
`q, cat, min, max, cond[], sort, point, radius, seller, status, page`.

### 11.2 Hợp đồng với DB

- `sp_search_products` nhận 13 tham số; tổng số bản ghi lấy từ cột `COUNT(*) OVER () AS total_count`
  có trên mọi dòng của cùng result set (không có thủ tục đếm riêng).
- Từ khóa được `fn_vn_normalize` bỏ dấu rồi tách tối đa 5 token nối bằng `AND`, so với cột `search_text`
  đã sinh sẵn lúc đăng bài => gõ "giao trinh" vẫn ra "Giáo trình ...".
- Mặc định `p_statuses = 'SELLING'` và điều kiện `(status <> 'SELLING' OR expires_at > NOW())`,
  nên bài ẩn / đã bán / hết hạn không xuất hiện trên danh sách công khai.
- `sp_log_search` chỉ ghi khi người xem đã đăng nhập; `sp_record_view` tự bỏ qua nếu người xem là chủ bài.
- Trang chủ và trang danh sách dùng tạm 60 id bài đã xem trong session (`_viewedProducts`) để một lần
  bấm F5 không tính thành hai lượt xem.

### 11.3 Seed dữ liệu demo cho nghiệm thu

```bash
"C:/xampp/php/php.exe" scripts/seed_discovery.php --count=240 --views=600 --favorites=120
```

Script tạo bài qua `sp_post_product` (không INSERT trực tiếp), gắn nhãn `attributes.$.seed = 'p3'`
nên chạy lại lần hai chỉ bù lượt xem / yêu thích chứ không tạo bản ghi trùng. Chạy `scripts/seed_discovery.php --count=0` để chỉ xem số bài đã có mà không tạo thêm.

### 11.4 Kế hoạch thực thi (EXPLAIN)

MariaDB bản này không hỗ trợ `EXPLAIN CALL`, vì vậy nghiệm thu chạy `EXPLAIN` trên SELECT tương đương
với thân thủ tục (cùng predicate, cùng thứ tự bảng). Điểm cần biết khi dữ liệu lớn dần:
điều kiện từ khóa là `search_text LIKE '%tok%'` nên không dùng được index; nếu số bài vượt vài chục nghìn
thì chuyển sang `FULLTEXT` (ngram cho tiếng Việt) hoặc dẫn xuất sang bảng search riêng.

### 11.5 Kiểm tra nhanh bằng curl

```bash
BASE="http://localhost/Campus_Marketplace"

# 1. Từ khóa không dấu
curl -s "$BASE/products?q=giao+trinh" | grep -o 'Có [0-9]* bài đang bán'

# 2. Kết hợp danh mục + khoảng giá + tình trạng + giá tăng: link trang 2 phải giữ đủ bộ lọc
curl -s "$BASE/products?cat=1&min=50000&max=400000&cond%5B0%5D=GOOD&cond%5B1%5D=LIKE_NEW&sort=price_asc" \
  | grep -o 'products?cat=1[^"]*page=2' | head -1

# 3. Bài của người khác ở trạng thái SOLD -> 404
curl -s -o /dev/null -w "%{http_code}\n" "$BASE/products/252"

# 4. AJAX favorite thiếu CSRF -> 419
curl -s -o /dev/null -w "%{http_code}\n" -X POST -H 'X-Requested-With: XMLHttpRequest' \
  -d '_token=sai' "$BASE/products/255/favorite"
```

## 12. Giai đoạn 4: Nhắn tin giữa người mua và người bán

### 12.1 Route đã có

| Method | Path | Middleware | Nội dung |
| --- | --- | --- | --- |
| POST | `/products/{id}/chat` | `auth` + `csrf` | Bấm "Nhắn tin cho người bán" -> `sp_get_or_create_conversation` -> 302 `/chat/{id}` |
| GET | `/chat` | `auth` | Hai cột: hộp thư (`v_conversation_summary`) + placeholder |
| GET | `/chat/{id}` | `auth` | Cùng trang nhưng mở sẵn hội thoại `{id}` (`?before=<message_id>` để xem tin cũ) |
| POST | `/chat/{id}/send` | `auth` + `csrf` | Gửi tin (`sp_send_message`), trả JSON khi AJAX, 302 khi không có JS |
| GET | `/chat/{id}/poll?after_id=N` | `auth` | JSON tin mới hơn N + `awaiting_read` + `unread_total` |
| POST | `/chat/{id}/read` | `auth` + `csrf` | `sp_mark_conversation_read` khi tab quay lại trạng thái hiển thị |
| GET | `/notifications` | `auth` | Danh sách thông báo, lọc `?type=`, phân trang 20 |
| GET | `/notifications/count` | `auth` | JSON `{ok,unread}` cho chuông header |
| POST | `/notifications/read` | `auth` + `csrf` | "Đánh dấu tất cả đã đọc" cho thông báo chat |

### 12.2 Hợp đồng với DB

- `sp_get_or_create_conversation(p_product, p_buyer, OUT o_conversation_id)` luôn trả về đúng một hộp
  thư cho bộ (sản phẩm, người mua) nhờ `uq_conversation (product_id, buyer_id)`; ràng buộc "người bán
  không tự nhắn với bài của mình" chặn ở `StartController` (403) trước khi gọi thủ tục.
- `sp_send_message(p_conversation, p_sender, p_type, p_content, p_offered_price, p_meeting_point, OUT o_message_id)`
  với `p_type` theo ENUM `messages.message_type`: `TEXT` / `PRICE_OFFER` / `LOCATION` / `SYSTEM`.
  App chỉ gửi ba loại đầu; `SYSTEM` bị trigger `trg_messages_bi` chặn khi có `@app_user_id`.
- `sp_mark_conversation_read(p_conversation, p_user, OUT o_count)` là **đường duy nhất** để dọn thông báo
  `NEW_MESSAGE`: thủ tục vừa đổi `messages.status` SENT -> READ vừa đặt `notifications.is_read = 1`,
  nên app không tự UPDATE bảng notifications.
- Hộp thư đọc `v_conversation_summary`; cột `buyer_unread` / `seller_unread` được chọn theo
  `IF(buyer_id = ?, buyer_unread, seller_unread)` nên một view dùng được cho cả hai phía.
- Lớp chặn cuối nằm trong DB: trigger `trg_messages_bi` (không phải thành viên, người gửi không ACTIVE,
  `LOCATION` thiếu điểm hẹn hoặc điểm hẹn đã tắt) và CHECK `chk_msg_text` / `chk_msg_offer`
  (TEXT không rỗng, `PRICE_OFFER` phải có giá). `trg_messages_ai` cập nhật `conversations.last_message_at`
  và gọi `sp_notify(..., 'NEW_MESSAGE', ...)`.

### 12.3 Gửi và nhận tin

- Nhận tin theo polling 2,5 giây (`public/assets/js/chat-room.js`) thay vì long-poll 25 giây:
  PHP giữ lock file session suốt một request, nên một request treo sẽ chặn luôn chuông thông báo
  và mọi thao tác khác của chính người dùng đó. Polling dừng khi tab ẩn (`document.hidden`) và
  chạy ngay một vòng khi tab hiện lại.
- Server render sẵn từng bong bóng bằng `app/Views/chat/message.php` rồi gửi mảnh HTML đã `e()`
  trong JSON, JS chỉ chèn nguyên mảnh đó => nội dung `<script>`/`onerror` hiển thị như text.
- "Đã đọc" của tin mình gửi lấy từ `awaiting_read` (số tin đối phương chưa đọc): về 0 là toàn bộ
  bong bóng `.msg-out` chuyển sang "Đã đọc", không cần tin mới mỗi lần.
- Không có JS thì ba form thật (văn bản / đề nghị giá / điểm hẹn) vẫn POST bình thường,
  `MessageController::send()` trả 302 về `/chat/{id}`.

### 12.4 Chặn và giới hạn

| Trường hợp | Kết quả |
| --- | --- |
| Người ngoài cuộc trò chuyện mở `/chat/{id}`, `poll`, `send`, `read` | 403 "Chỉ người mua và người bán của bài đăng này mới đọc được đoạn chat." |
| Hội thoại không tồn tại | 404 |
| Người bán bấm nhắn tin bài của mình | 403, không tạo hội thoại |
| Tài khoản `LOCKED` / chưa xác thực email | 403 khi gửi (`ChatAccess::assertCanSend`); chưa xác thực còn bị chặn ngay ở bước đăng nhập |
| TEXT rỗng, giá sai, điểm hẹn không hợp lệ | 422 kèm thông báo tiếng Việt |
| Nội dung > 2000 ký tự | Cắt còn 2000 (`Message::MAX_CONTENT`), đồng bộ `maxlength` trên textarea |
| > 20 tin trong 60 giây | 429 "Bạn gửi tin quá nhanh..." (đếm theo session, tính cả request thất bại) |
| POST thiếu `_token` | 419 |

### 12.5 Kiểm tra nhanh bằng curl

```bash
B="http://localhost/Campus_Marketplace"

# 1. Đăng nhập hai tài khoản vào hai jar riêng (mật khẩu demo Password123!)
curl -s -c a.jar -o a.html "$B/login"
T=$(grep -o 'name="_token" value="[^"]*"' a.html | head -1 | sed 's/.*value="//;s/"//')
curl -s -b a.jar -c a.jar -o /dev/null -w "%{http_code} %{redirect_url}\n" \
  -d "_token=$T" -d "email=an.nguyen@st.vhu.edu.vn" -d "password=Password123!" "$B/login"

# 2. Đọc hội thoại 1 khi không phải thành viên -> 403 (chưa đăng nhập thì 401)
curl -s -o /dev/null -w "%{http_code}\n" -H 'X-Requested-With: XMLHttpRequest' \
  -H 'Accept: application/json' "$B/chat/1/poll?after_id=0"

# 3. Gửi thiếu CSRF -> 419; giá sai -> 422
curl -s -o /dev/null -w "%{http_code}\n" -X POST -H 'X-Requested-With: XMLHttpRequest' \
  -d '_token=sai' "$B/chat/1/send"

# 4. Chuông thông báo
curl -s -b a.jar -H 'X-Requested-With: XMLHttpRequest' -H 'Accept: application/json' \
  "$B/notifications/count"
```

## 13. Giai đoạn 5: Giao dịch, điểm hẹn trên bản đồ, thanh toán sandbox

### 13.1 Route đã có

| Route | Method | Vai trò | Ghi chú |
| --- | --- | --- | --- |
| `/products/{id}/purchase` | POST | người mua | modal "Mua ngay" -> `sp_request_purchase`, redirect `/transactions/{id}` |
| `/my/transactions` | GET | hai vai | `?side=buy\|sell`, `?status=`, `?page=`; 10 đơn/trang |
| `/transactions/{id}` | GET | mua/bán/admin | 403 với người thứ ba, timeline + nút hành động theo vai trò |
| `/transactions/{id}/confirm` | POST | người bán | `meeting_point_id` hoặc `free_latitude/free_longitude` + `meet_time` |
| `/transactions/{id}/reject` | POST | người bán | để trống lý do thì DB tự ghi lý do mặc định |
| `/transactions/{id}/terms` | POST | hai bên | `price`, `meeting_point_id`, `meet_time`, `payment_method` (trống = giữ nguyên) |
| `/transactions/{id}/start` | POST | hai bên | cần điểm hẹn đã chốt |
| `/transactions/{id}/handover` | POST | hai bên | mỗi bên xác nhận một lần; đủ hai bên -> `COMPLETED` |
| `/transactions/{id}/cancel` | POST | hai bên | `reason` (bắt buộc), `relist` = 1 bán lại / 0 ẩn bài |
| `/transactions/{id}/payment` | GET/POST | người mua | cổng giả lập SANDBOX; đơn không dùng sandbox -> 404 |

### 13.2 Hợp đồng với DB

PHP chỉ gọi thủ tục: `sp_request_purchase`, `sp_confirm_transaction`, `sp_reject_transaction`,
`sp_agree_terms`, `sp_start_transaction`, `sp_confirm_handover` (OUT `o_status`),
`sp_cancel_transaction` (OUT không dùng), `sp_pay_sandbox` (OUT `o_payment_id`). Máy trạng thái,
quy tắc "bài còn đang bán", "phải có điểm hẹn", "chỉ người mua được trả sandbox" và việc chuyển
bài sang `RESERVED`/`SOLD`/`SELLING`/`HIDDEN` nằm hết trong `trg_transactions_au` +
`sp_i_product_reserve|sold|release`; lỗi `SQLSTATE 45000` được `Handler` đưa thẳng về flash tiếng
Việt và dữ liệu giữ nguyên.

Ngoại lệ ghi trực tiếp duy nhất: **điểm hẹn tự do** (bấm trên bản đồ). DB không có thủ tục tạo
`meeting_points` cho user, nên `MeetPoint::createCustom()` INSERT một dòng `is_suggested = 0`
cho chính người thao tác; `trg_meeting_points_bi` vẫn ép `point_type = 'CUSTOM'` và chặn user thường
tạo điểm "gợi ý của trường". Các ràng buộc giao dịch sau đó vẫn do trigger kiểm tra.

Bán kính chọn điểm tự do không có cột nào trong DB, nên lấy từ `config/map.php`
(env `MAP_FREE_POINT_RADIUS_M`, mặc định 1500 m) và kiểm tra lại bằng Haversine ở
`ActionController::assertInsideCampus()` - JS chỉ báo sớm trên giao diện.

Người bán mở một yêu cầu mua đã quá `pending_tx_ttl_hours` (mặc định 72h) mà chưa từng phản hồi thì
chính trang chi tiết gọi `sp_cancel_transaction` hủy đơn (lý do "Quá hạn phản hồi yêu cầu mua") và
hiện thông báo mức `info`; nhờ vậy trang không bày nút "Xác nhận/Từ chối" đã hết hiệu lực.

### 13.3 Bản đồ điểm hẹn

Leaflet ghim cứng một phiên bản qua CDN, cấu hình trong `config/map.php`:

| Biến env | Mặc định | Ý nghĩa |
| --- | --- | --- |
| `MAP_LEAFLET_VERSION` | `1.9.4` | phiên bản Leaflet tải từ unpkg |
| `MAP_TILE_URL` | `https://tile.openstreetmap.org/{z}/{x}/{y}.png` | tile OSM |
| `MAP_FREE_POINT_RADIUS_M` | `1500` | bán kính tối đa quanh tâm trường cho điểm tự chọn |

Tâm + zoom lấy từ `university_domains.campus_latitude / campus_longitude / default_map_zoom`.
Marker là `L.divIcon` vuông (lớp `.map-marker-box`, nền `--blue-100`, viền `--blue-700`,
`border-radius: 0`) và `.leaflet-container` được reset `font: inherit` để không bẻ typography.
Chuột quay bản đồ đã tắt (`scrollWheelZoom: false`) để không cuốn trang khi lướt trên bản đồ;
thu phóng bằng nút +/-, phím `+`/`-` sau khi Tab vào bản đồ, nhấp đúp hoặc chụm hai ngón; phím mũi tên
vẫn kéo bản đồ (`dragging` giữ mặc định vì điểm tự chọn cần căn chính xác). Ảnh tile là `<img>` nên phải
khóa kéo thả bằng `.map-canvas img { -webkit-user-drag: none; user-select: none; pointer-events: none; }`.
Bản đồ chỉ nạp khi hai bên mở modal "Xác nhận yêu cầu" / "Thỏa thuận điều khoản" - admin xem lại
hoặc người ngoài không nhận script CDN nào.

Không theo dõi GPS nền: nút "Vị trí của tôi (một lần)" gọi `getCurrentPosition` đúng một lần để căn
giữa bản đồ, không lưu và không gọi `watchPosition`. Nếu CDN bị chặn, danh sách điểm gợi ý vẫn bấm
chọn được (JS chuyển sang chế độ không bản đồ và giữ nguyên input ẩn).

### 13.4 Cổng thanh toán sandbox

`/transactions/{id}/payment` chỉ mô phỏng: hai nút "Thanh toán thành công" / "Thanh toán thất bại"
(kèm lý do tùy chọn) -> `sp_pay_sandbox`. Không có trường số thẻ, CVV, OTP hay mật khẩu ngân hàng ở
bất kỳ đâu; `payments` chỉ nhận `amount` (DB tự lấy `agreed_price`), `method`, `status` và
`gateway_txn_ref` là mã giả lập `SBX + yyMMddHHmmss + 6 ký tự ngẫu nhiên` do app sinh. Hoàn tiền do
quản trị viên làm ở Giai đoạn 7.

### 13.5 Tác vụ định kỳ `scripts/cron.php`

Script gọi ba thủ tục maintenance và in số dòng bị ảnh hưởng, mỗi bước ghi một dòng `INFO` vào
`storage/logs/app-YYYY-MM-DD.log`; thủ tục nào raise lỗi thì in `LỖI` ra STDERR và thoát code 1.

```bash
C:/xampp/php/php.exe C:/xampp/htdocs/Campus_Marketplace/scripts/cron.php
# Bài đăng hết hạn: 0
# Yêu cầu mua quá hạn phản hồi: 0
# Token hết hạn: 0
```

**Windows Task Scheduler (XAMPP):**

```bat
schtasks /Create /TN "CampusMarketplace\maintenance" /SC DAILY /ST 02:00 ^
  /TR "C:\xampp\php\php.exe C:\xampp\htdocs\Campus_Marketplace\scripts\cron.php" ^
  /RU SYSTEM /F
schtasks /Run /TN "CampusMarketplace\maintenance"
schtasks /Query /TN "CampusMarketplace\maintenance" /V /FO LIST
```

(Trên giao diện đồ họa: Action = *Start a program*, Program/script là đường dẫn `php.exe`,
Add arguments là đường dẫn tuyệt đối tới `scripts\cron.php` - hai ô này bắt buộc tách nhau.)

**Linux/cron** (chạy hằng giờ để đơn quá hạn bị hủy sớm):

```cron
0 * * * * /usr/bin/php /var/www/Campus_Marketplace/scripts/cron.php >> /var/log/campus-marketplace-cron.log 2>&1
```

Cấu hình `system_settings`: `product_ttl_days` (thời gian hiển thị bài đang bán),
`pending_tx_ttl_hours` (số giờ người bán được phép giữ một yêu cầu chờ).

### 13.6 Kiểm tra nhanh bằng curl

```bash
B="http://localhost/Campus_Marketplace"

# 1. Đăng nhập người mua (jar riêng) rồi gửi yêu cầu mua
curl -s -c b.jar -o b.html "$B/login"
T=$(grep -o 'name="_token" value="[^"]*"' b.html | head -1 | sed 's/.*value="//;s/"//')
curl -s -b b.jar -c b.jar -o /dev/null -w "%{http_code} %{redirect_url}\n" \
  -d "_token=$T" -d "email=an.nguyen@st.vhu.edu.vn" -d "password=Password123!" "$B/login"
curl -s -b b.jar -o p.html "$B/products/7"
T=$(grep -o 'name="_token" value="[^"]*"' p.html | head -1 | sed 's/.*value="//;s/"//')
curl -s -b b.jar -o /dev/null -w "%{http_code} %{redirect_url}\n" -X POST \
  -d "_token=$T" -d "offer=350.000" -d "payment_method=SANDBOX" -d "note=Gặp ở thư viện" "$B/products/7/purchase"

# 2. Người thứ ba mở chi tiết giao dịch -> 403
curl -s -o /dev/null -w "%{http_code}\n" "$B/transactions/8"

# 3. Gọi sai thứ tự trạng thái -> DB từ chối, dữ liệu giữ nguyên (xem flash trên trang chi tiết)
curl -s -b a.jar -X POST -d "_token=$T" "$B/transactions/8/start" -o /dev/null -w "%{http_code}\n"
mysql -u root campus_marketplace -e "SELECT status FROM transactions WHERE transaction_id = 8"
```

## 14. Giai đoạn 6: Đánh giá, báo cáo vi phạm, thông báo đầy đủ, theo dõi và lịch sử

### 14.1 Route đã có

| Method | Đường dẫn | Controller | Ghi chú |
| --- | --- | --- | --- |
| POST | `/transactions/{id}/review` | `ReviewController::store` | 1–5 sao + lời nhận xét, form nằm trong trang chi tiết giao dịch |
| POST | `/reports` | `ReportController::store` | Một route cho cả `PRODUCT` và `USER`, kèm ảnh bằng chứng (multipart) |
| GET | `/my/reports` | `MyReportController::index` | Hàng đợi báo cáo của chính người dùng, có thanh tiến trình 3 mốc |
| POST | `/notifications/{id}/read` | `NotificationController::readOne` | AJAX, trả `{ok, marked, unread}` để chuông cập nhật ngay |
| POST | `/users/{id}/follow` | `FollowController::toggle` | Bấm lần hai là bỏ theo dõi; chấp nhận cả HTML form và JSON |
| GET | `/my/following` | `FollowingController::index` | Danh sách người bán đang theo dõi + bài mới của họ |
| GET | `/my/viewed` | `HistoryController::viewed` | "Sản phẩm đã xem gần đây" từ `view_history` |
| GET | `/my/searches` | `HistoryController::searches` | "Tìm kiếm gần đây" từ `search_history` + danh mục hay xem + gợi ý |

### 14.2 Hợp đồng với DB

- `sp_submit_review(p_transaction_id, p_reviewer_id, p_rating, p_comment, OUT p_review_id)` —
  mọi quy tắc đánh giá nằm trong `trg_reviews_bi` (bắt buộc `COMPLETED`, chỉ hai bên của giao dịch,
  mỗi bên một lần, còn trong `review_window_days`); `trg_reviews_ai` gọi `sp_i_refresh_rating` để
  cộng lại điểm trung bình trên `users` và `sp_notify` cho người bị đánh giá.
- `sp_submit_report(p_reporter_id, p_target_type, p_product_id, p_reported_user_id, p_reason,
  p_description, p_evidence_urls, OUT p_report_id)` — `trg_reports_bi` chặn báo cáo chính mình,
  chặn bài đã xóa mềm, chặn tài khoản chưa xác thực và chặn báo cáo trùng khi vụ cũ còn mở
  (`open_flag`). `trg_reports_au` gửi `REPORT_RESULT` cho người báo cáo khi có kết luận.
- `trg_follows_bi` chặn tự theo dõi; `trg_products_ai` bắn `PRODUCT_UPDATE` cho người theo dõi khi
  chủ bài đăng bài mới.
- `sp_notify(user_id, type, title, content, ref_type, ref_id)` là cổng ghi `notifications` duy nhất;
  nhãn loại (dùng cho chip lọc trên `/notifications`) định nghĩa trong `App\Models\Notification`.

### 14.3 Đánh giá

Ngôi sao là ô vuông (`border-radius: 0`), là radio thật nên không cần JavaScript. Sau khi hai bên đã
đánh giá, form được thay bằng dòng "Bạn đã đánh giá giao dịch này rồi; mỗi bên chỉ được đánh giá một
lần." Hồ sơ người bán (`/users/{id}`) hiển thị điểm trung bình dạng `x,y/5` kèm khối nhận xét.

### 14.4 Báo cáo vi phạm

Nút "Báo cáo" ở trang chi tiết bài đăng và trang hồ sơ mở modal vuông (`partials/report_modal.php`):
lý do chọn từ ENUM, mô tả tối thiểu 10 ký tự, tối đa 5 ảnh bằng chứng JPG/PNG/WebP ≤ 2MB mỗi ảnh.
Ảnh lưu ở `public/uploads/reports/` với tên random 32 ký tự; `UploadService` kiểm tra MIME bằng
`finfo` chứ không tin phần mở rộng.

### 14.5 Thông báo

`/notifications` lọc theo loại và theo đã/chưa đọc, phân trang, bấm một dòng là đánh dấu đọc rồi
chuyển tới trang nghiệp vụ nhờ `ref_type`/`ref_id`. Chuông ở header đọc `/notifications/count` mỗi
20 giây; `public/assets/js/notifications.js` đánh dấu đọc từng cái hoặc tất cả mà không tải lại.

### 14.6 Theo dõi, lịch sử và gợi ý

`App\Models\Follow` ghi trực tiếp (không có `sp_*` cho bảng này) nhưng vẫn để trigger chặn cuối.
`BrowseHistory` đọc `view_history`/`search_history` để dựng danh mục hay xem và khối "Gợi ý cho bạn";
lưu ý `v_product_detail` đã tự loại bài xóa mềm nên SQL tầng app không được tham chiếu `deleted_at`.

### 14.7 Kiểm tra nhanh bằng curl

```bash
B="http://localhost/Campus_Marketplace"

# 1. Người mua đánh giá giao dịch đã COMPLETED
curl -s -b buyer.jar -o t.html "$B/transactions/13"
T=$(grep -o 'name="_token" value="[^"]*"' t.html | head -1 | sed 's/.*value="//;s/"//')
curl -s -b buyer.jar -o /dev/null -w "%{http_code} %{redirect_url}\n" -X POST \
  -d "_token=$T" -d "rating=5" -d "comment=Giao nhanh, đồ đúng mô tả" "$B/transactions/13/review"

# 2. Đánh giá lần hai -> chặn, DB trả về thông báo tiếng Việt qua flash
# 3. Báo cáo một bài đăng đang bán
curl -s -b u4.jar -o p.html "$B/products/234"
T=$(grep -o 'name="_token" value="[^"]*"' p.html | head -1 | sed 's/.*value="//;s/"//')
curl -s -b u4.jar -o /dev/null -w "%{http_code} %{redirect_url}\n" -X POST \
  -F "_token=$T" -F "target_type=PRODUCT" -F "product_id=234" \
  -F "reason=SPAM" -F "description=Bai lap lai nhieu lan noi dung quang cao" "$B/reports"

# 4. Theo dõi người bán rồi đăng bài -> người theo dõi nhận PRODUCT_UPDATE
curl -s -b u4.jar -X POST -d "_token=$T" -d "" "$B/users/5/follow" -o /dev/null -w "%{http_code}\n"
mysql --default-character-set=utf8mb4 -u root campus_marketplace \
  -e "SELECT notification_id, type, ref_type, ref_id FROM notifications ORDER BY notification_id DESC LIMIT 3"
```

## 15. Giai đoạn 7: Khu vực quản trị `/admin`

Toàn bộ nhóm route này đi qua `AuthMiddleware` rồi `AdminMiddleware`: khách → 302 về `/login?next=...`,
sinh viên đã đăng nhập → **403** kèm trang lỗi riêng, chỉ `role = ADMIN` vào được.

### 15.1 Route đã có

| Trang | Route |
|---|---|
| Tổng quan | `GET /admin` |
| Tài khoản | `GET /admin/users`, `GET /admin/users/export`, `GET /admin/users/{id}`, `POST /admin/users/{id}/lock`, `POST /admin/users/{id}/unlock` |
| Bài đăng | `GET /admin/products`, `GET /admin/products/export`, `GET /admin/products/{id}`, `POST /admin/products/{id}/hide`, `POST /admin/products/{id}/unhide` |
| Danh mục | `GET /admin/categories`, `POST /admin/categories`, `POST /admin/categories/{id}`, `POST /admin/categories/reorder`, `POST /admin/categories/{id}/delete` |
| Miền email trường | `GET /admin/domains`, `POST /admin/domains`, `POST /admin/domains/{id}`, `POST /admin/domains/{id}/delete` |
| Điểm hẹn | `GET /admin/meet-points`, `POST /admin/meet-points`, `POST /admin/meet-points/{id}`, `POST /admin/meet-points/{id}/delete` |
| Giao dịch | `GET /admin/transactions`, `GET /admin/transactions/export`, `GET /admin/transactions/{id}` (chỉ đọc) |
| Hoàn tiền | `GET /admin/refunds`, `GET /admin/refunds/export`, `POST /admin/refunds/{paymentId}/refund` |
| Báo cáo | `GET /admin/reports`, `GET /admin/reports/export`, `GET /admin/reports/{id}`, `POST /admin/reports/{id}/start`, `POST /admin/reports/{id}/resolve` |
| Nhật ký | `GET /admin/logs`, `GET /admin/logs/export` (không có route POST nào) |
| Cấu hình | `GET /admin/settings`, `POST /admin/settings` |

Route không có `{id}` (`/export`, `/reorder`) khai báo trước để pattern `{id}` không chặn trước; prefix
`/admin` cũng đảm bảo `/admin/users/{id}` không đụng hồ sơ công khai `/users/{id}`.

### 15.2 Hợp đồng với DB

Mọi ghi nghiệp vụ đều gọi thủ tục trong database, PHP không tự `UPDATE` bảng nghiệp vụ:

| Hành động | Thủ tục | Ghi `admin_logs` |
|---|---|---|
| Khóa / mở khóa tài khoản | `sp_admin_lock_user(p_admin, p_user, p_reason)`, `sp_admin_unlock_user` | `LOCK_USER`, `UNLOCK_USER` + `sp_notify` cho người dùng |
| Ẩn / hiện bài đăng | `sp_admin_hide_product(p_admin, p_product, p_reason, p_report)`, `sp_admin_unhide_product` | `HIDE_PRODUCT`, `UNHIDE_PRODUCT` |
| Xem xét / kết luận báo cáo | `sp_admin_start_review_report`, `sp_admin_resolve_report(p_admin, p_report, p_status, p_action, p_note)` | `REPORT_REVIEW`, `REPORT_RESOLVE`, `REPORT_REJECT` |
| Hoàn tiền | `sp_refund_payment(p_payment, p_actor)` | **không có** (ENUM `admin_logs.action` thiếu giá trị REFUND) |
| Danh mục, miền trường, điểm hẹn, cấu hình | `sp_admin_category_*`, `sp_admin_domain_*`, `sp_admin_meeting_point_*`, `Setting::write` | `CATEGORY_*`, `DOMAIN_*`, `MEETING_POINT_*`, `SETTING_UPDATE` |

Thủ tục tự chặn những gì đề bài cấm, trang chỉ hiển thị thông báo tiếng Việt của SQLSTATE 45000:
không tự khóa mình, không khóa quản trị viên khác, lý do khóa bắt buộc, không kết luận lại báo cáo đã
xử lý, không xóa danh mục còn bài đăng hoặc danh mục con.

Đọc số liệu qua view: `v_admin_dashboard`, `v_admin_daily_stats` (biểu đồ), `v_admin_report_queue`,
`v_pending_refunds`, `v_transaction_detail`, `v_product_listing`.

### 15.3 Nền admin

`app/Views/layouts/admin.php` dùng sidebar vuông xanh nhạt, badge đếm báo cáo mở và hoàn tiền chờ.
Biểu đồ 14 ngày vẽ bằng SVG tự viết trong `app/Views/admin/partials/chart.php`, không thư viện, không JS.
Bản đồ chọn tọa độ ở `app/Views/admin/partials/map.php` + `public/assets/js/admin-map.js`: Leaflet CDN
chết thì hai ô vĩ độ/kinh độ vẫn gõ tay được, server vẫn validate -90..90 / -180..180.

### 15.4 Lưới dữ liệu và CSV

`App\Services\AdminGrid` định nghĩa cột sortable cho từng trang; sắp xếp và phân trang là link GET nên
dùng được khi tắt JS. `GET {trang}/export` tái dùng đúng bộ lọc đang hiển thị, giới hạn
`AdminGrid::EXPORT_LIMIT` dòng, file CSV mở đầu bằng BOM UTF-8. Ở màn hình ≤719px, `.admin-table`
chuyển thành thẻ: `thead` ẩn, mỗi `td` in nhãn lấy từ `data-label`.

`public/assets/js/admin.js` chỉ làm thao tác lặp nhanh hơn: `data-confirm` xác nhận ghi (nút ưu tiên hơn
form), `data-auto-submit` gửi form lọc ngay khi đổi select, `data-resolve-*` tắt tùy chọn xử lý khi kết
luận báo cáo là "Từ chối".

### 15.5 Kiểm tra nhanh bằng curl

```bash
B="http://localhost/Campus_Marketplace"

# 1. Sinh viên vào /admin -> 403, khách -> 302 về /login
curl -s -o /dev/null -w "%{http_code}\n" -b student.jar "$B/admin"
curl -s -o /dev/null -w "%{http_code} %{redirect_url}\n" "$B/admin"

# 2. Khóa không lý do -> DB từ chối, dữ liệu giữ nguyên
curl -s -b admin.jar -o p.html "$B/admin/users/2"
T=$(grep -o 'name="_token" value="[^"]*"' p.html | head -1 | sed 's/.*value="//;s/"//')
curl -s -b admin.jar -o f.html -X POST -d "_token=$T" -d "reason=" "$B/admin/users/2/lock"
grep -o 'toast-message[^<]*<[^<]*' f.html | head -1

# 3. Sau khi khóa thật: admin_logs + notifications
mysql --default-character-set=utf8mb4 -u root campus_marketplace \
  -e "SELECT log_id, action, target_type, target_id FROM admin_logs ORDER BY log_id DESC LIMIT 2"

# 4. Ẩn một bài đăng rồi kiểm tra trang công khai
curl -s -b admin.jar -o p.html "$B/admin/products/235"
T=$(grep -o 'name="_token" value="[^"]*"' p.html | head -1 | sed 's/.*value="//;s/"//')
curl -s -b admin.jar -o /dev/null -X POST -d "_token=$T" --data-urlencode "reason=Spam" "$B/admin/products/235/hide"
curl -s -o /dev/null -w "%{http_code}\n" "$B/products/235"

# 5. CSV khớp bộ lọc
curl -s -b admin.jar "$B/admin/logs/export?action=LOCK_USER" | head -2
```

## 16. Kiểm thử tự động

Giai đoạn 8 không mở route hay màn hình mới: phạm vi là rà soát bảo mật, giao diện, hiệu năng, viết lại tài liệu
và dựng bộ kiểm thử. Tóm tắt thay đổi theo từng giai đoạn ở [docs/CHANGELOG.md](docs/CHANGELOG.md), kết quả đo
được ở [docs/TEST_CASES.md](docs/TEST_CASES.md).

Bốn script trong `scripts/` là bằng chứng cho [docs/TEST_CASES.md](docs/TEST_CASES.md). PHP CLI của XAMPP
không nằm trong `PATH`, nên gọi đường dẫn đầy đủ; chạy từ thư mục dự án.

| Script | Điều kiện | Nội dung | Kết quả mong đợi |
| --- | --- | --- | --- |
| `test_procedures.php` | MySQL đang chạy, đã import `01` + `02` | 120 ca ở tầng DB: tài khoản, đăng bán, ảnh, tìm kiếm, chat, giao dịch, đánh giá, báo cáo, cron, quyền admin | `120 DẠT, 0 KHÔNG`, exit code `0` |
| `test_demo_flow.php` | Apache đang phục vụ `http://localhost/Campus_Marketplace`, `APP_ENV=local`, `MAIL_MAILER=log` | 173 ca qua HTTP thật (curl + cookie jar): luồng demo đầy đủ + nhánh từ chối/hủy/báo cáo + CSRF, IDOR, rate limit, cookie, upload | `KẾT LUẬN: 173 DẠT, 0 KHÔNG` |
| `ui_audit.ps1` | Chrome + Apache | quét `border-radius`, tương phản WCAG, overflow ngang trên 7 trang × 3 bề rộng | mọi dòng có `radiusBad=0`, `overflowX=0`, `contrastFail=0` |
| `perf_probe.php` | Apache + MySQL | số query/trang, thử nghiệm N+1, `EXPLAIN`, nén ảnh thumbnail, `Cache-Control`, audit `LIMIT` | bảng chỉ số + `XONG`, không ghi dữ liệu nghiệp vụ |
| `check_error_page.php` | — | in trang lỗi hệ thống để soi rò rỉ đường dẫn file khi bật/tắt `APP_DEBUG` | `lo_duong_dan_file=KHONG` khi `APP_DEBUG=false` |

```bash
# 1. Test thủ tục (không cần web server)
"C:/xampp/php/php.exe" scripts/test_procedures.php

# 2. Test luồng demo qua HTTP
"C:/xampp/php/php.exe" scripts/test_demo_flow.php

# 3. Quét giao diện (Chrome headless + DevTools Protocol)
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/ui_audit.ps1

# 4. Đo hiệu năng (lặp lại 5 lượt mỗi trang)
"C:/xampp/php/php.exe" scripts/perf_probe.php 5
```

Ghim output vào file để đính kèm báo cáo (mục 2 của TEST_CASES.md lấy số liệu từ đây):

```bash
"C:/xampp/php/php.exe" scripts/test_demo_flow.php > storage/tmp/test_demo_flow_run.txt 2>&1
```

## 17. Dọn dữ liệu test

Mỗi lần chạy hai script test để lại tài khoản probe (`e2e.seller.<tag>@…`, `probe.<tag>@…`), bài đăng,
đơn hàng, tin nhắn, thông báo. Có ba điều phải biết trước khi dọn:

1. **`admin_logs`, `transaction_status_history`, `transactions` không thể xóa.** Trigger
   `trg_admin_logs_bd`, `trg_txh_bd`, `trg_transactions_bd` raise `SQLSTATE 45000`
   ("… chỉ cho phép ghi thêm, không được sửa/xóa" / "Giao d?ch khng ???c xa c?ng"). Nhật ký quản trị
   và lịch sử trạng thái là bảng bất biến theo thiết kế.
2. **Bài đã phát sinh giao dịch không xóa được.** `transactions.product_id` là FK `RESTRICT`, mà bản ghi
   giao dịch lại không xóa được theo mục 1, nên `DELETE FROM products` sẽ fail.
3. Vì hai lý do trên, **cách dọn sạch thật sự là dựng lại DB**, không phải DELETE thủ công.

### 17.1 Reset toàn bộ (khuyên dùng khi cần DB sach)

```bat
"C:\xampp\mysql\bin\mysql.exe" -u root -e "DROP DATABASE IF EXISTS campus_marketplace;"
"C:\xampp\mysql\bin\mysql.exe" -u root < "C:\xampp\htdocs\Campus_Marketplace\database\01_schema_full.sql"
"C:\xampp\mysql\bin\mysql.exe" -u root campus_marketplace < "C:\xampp\htdocs\Campus_Marketplace\database\02_demo_data.sql"
"C:/xampp/php/php.exe" scripts/seed_demo.php --products=12 --images=3
```

Xóa kèm ảnh do test sinh ra (thao tác này đụng file trên đĩa — cân nhắc trước khi chạy):

```bash
rm -rf public/uploads/products storage/tmp/*.jar storage/tmp/chrome-profile storage/mails
```

### 17.2 Dọn một phần (giữ nguyên dữ liệu demo, không đụng bảng bất biến)

Chạy qua `mysql.exe -u root campus_marketplace`. CLI không set `@app_user_id` nên các nhánh kiểm tra
quyền trong trigger bỏ qua, còn máy trạng thái và ràng buộc giao dịch vẫn chạy — tức có những câu DELETE
hợp lệ và có những câu bị chặn thật sự.

```sql
-- 1. Bài probe: chỉ cần gán deleted_at, trigger trg_products_bu tự hạ status về HIDDEN
--    (bài đang có giao dịch CONFIRMED/IN_PROGRESS sẽ bị chặn — đó là chủ ý)
UPDATE products SET deleted_at = NOW()
 WHERE deleted_at IS NULL AND (title LIKE 'E2E p8%' OR title LIKE 'Probe p8%');

-- 2. Tài khoản probe: users.status chỉ có ('UNVERIFIED','ACTIVE','LOCKED'), không có giá trị "xóa mềm".
--    Khóa lại là đủ để tài khoản không đăng nhập/đăng bán được.
UPDATE users SET status = 'LOCKED', locked_reason = 'Don data test'
 WHERE email LIKE 'e2e.%@st.vhu.edu.vn' OR email LIKE 'probe.%@st.vhu.edu.vn';

-- 3. Dữ liệu vây quanh bỏ được theo FK (nghĩa là xóa cascade khi xóa user, nhưng xóa gọn trước):
DELETE n FROM notifications n JOIN users u ON u.user_id = n.user_id
 WHERE u.email LIKE 'e2e.%' OR u.email LIKE 'probe.%';
DELETE h FROM search_history h JOIN users u ON u.user_id = h.user_id
 WHERE u.email LIKE 'e2e.%' OR u.email LIKE 'probe.%';
DELETE h FROM view_history h JOIN users u ON u.user_id = h.user_id
 WHERE u.email LIKE 'e2e.%' OR u.email LIKE 'probe.%';
DELETE t FROM verification_tokens t JOIN users u ON u.user_id = t.user_id
 WHERE u.email LIKE 'e2e.%' OR u.email LIKE 'probe.%';
```

Bài có ảnh thì file vẫn nằm trong `public/uploads/products/`; muốn giải phóng dung lượng phải đối chiếu
`product_images.image_url` với danh sách file trên đĩa trước khi xóa, vì DB không còn trỏ tới file đó nữa.

### 17.3 File trung gian an toàn để xóa

| Đường dẫn | Là gì |
| --- | --- |
| `storage/tmp/*.jar` | cookie jar của script test |
| `storage/tmp/chrome-profile/` | profile Chrome do `ui_audit.ps1` tạo |
| `storage/tmp/ui/` | screenshot + output của lượt quét giao diện gần nhất |
| `storage/tmp/*_run.txt` | bằng chứng các lượt test (nên giữ file đang được docs/TEST_CASES.md viện dẫn) |
| `storage/mails/<ngày>/` | email giả lập (`MAIL_MAILER=log`) |

## 18. Gỡ lỗi thường gặp

- **Trang chủ báo "Chưa kết nối được database"** → MySQL chưa Start, sai `DB_USER/DB_PASS`, hoặc chưa import
  `database/01_schema_full.sql`. Chi tiết trong `storage/logs/app-*.log`.
- **404 tất cả route con** → mod_rewrite chưa bật hoặc `AllowOverride` không phải `All`; kiểm tra
  `C:\xampp\apache\conf\httpd.conf`.
- **`/_styleguide` trả 404** → `APP_ENV` đang khác `local`. Nếu route mở được nhưng site không còn link nào
  trỏ tới, đó là do `APP_DEV_UI=false` (mặc định): các điểm vào bị ẩn, không bị xóa.
- **Góc bị bo trở lại** → có CSS bên thứ ba (Leaflet, Bootstrap) override; reset theo biến `--radius: 0`.
  `leaflet.css` nạp SAU các file của dự án nên riêng với Leaflet phải thắng bằng độ đặc hiệu, không bằng
  thứ tự: xem khối `.leaflet-container .leaflet-control-container .leaflet-bar ...` trong `components.css`.

## 19. Bản phát hành cho hội đồng: trang công khai và cờ dev

Mọi liên kết trong footer đều phải mở được. Trước đây tám link trỏ tới trang chưa tồn tại
(`/about`, `/terms`, `/privacy`, `/contact`, `/help/safety`, `/help/faq`, `/categories`, `/meet-points`);
nay chúng là route công khai, không cần đăng nhập:

| Route | Controller | View |
| --- | --- | --- |
| `/categories` | `App\Controllers\Products\BrowseCategoryController` | `app/Views/categories/index.php` |
| `/meet-points` | `App\Controllers\MeetPointListController` | `app/Views/meetpoints/index.php` + `public/assets/js/meet-points-map.js` |
| `/about`, `/terms`, `/privacy`, `/contact`, `/help/safety`, `/help/faq` | `App\Controllers\PageController` | `app/Views/pages/*.php` |

Nội dung điều khoản / quyền riêng tư / FAQ lấy số liệu từ `system_settings` và `university_domains`
nên câu chữ không thể lệch luật đang chạy trong DB; trang điểm hẹn đọc `meeting_points` qua
`MeetPoint::suggested()` và chỉ hiển thị bản đồ, không ghi form.

**Cờ `APP_DEV_UI`.** `is_local_env()` vẫn điều khiển route `/_styleguide`; riêng các khối kiểm tra
in trên site dùng `show_dev_ui()` (= `APP_ENV=local` **và** `APP_DEV_UI=true`). Mặc định `false`, nên
khi trình bày với hội đồng:

- trang chủ không còn card "Kiểm tra nhanh";
- `forgot-password` / `verify-email` không in liên kết demo;
- trang 404/500 không in đường dẫn file và dòng phát sinh lỗi.

Route, handler và `storage/mails` giữ nguyên — chỉ điểm vào bị ẩn. Cần xem lại khi debug: đặt
`APP_DEV_UI=true` trong `.env`.

Kiểm tra nhanh bằng curl (không cần đăng nhập):

```bash
for p in /categories /meet-points /about /terms /privacy /contact /help/safety /help/faq; do
  curl -s -o /dev/null -w "$p -> %{http_code}\n" "http://localhost/Campus_Marketplace$p"
done
```

Tám dòng phải trả `200`, và HTML trang chủ không còn chuỗi `Kiểm tra nhanh`, `_styleguide`, `APP_ENV`.
