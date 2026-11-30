# Hướng dẫn sử dụng Campus Marketplace

Dành cho người dùng thật (sinh viên) và quản trị viên. Muốn biết hệ thống chạy thế nào, đọc
[ARCHITECTURE.md](ARCHITECTURE.md); muốn chạy bộ test, đọc `../README.md` mục 16.

## 0. Chuẩn bị

- Địa chỉ site: `http://localhost/Campus_Marketplace/` (theo README mục 3).
- Tài khoản demo sau khi import `database/02_demo_data.sql`: mật khẩu chung **`Password123!`**.
  Danh sách email/role nằm trong đầu file `02_demo_data.sql`. Riêng `gia.dang@st.vhu.edu.vn`
  ở trạng thái `UNVERIFIED` để thử luồng "chưa xác thực email".
- Chỉ email thuộc domain trường đã bật (bảng `university_domains`, mặc định `@st.vhu.edu.vn`) mới
  đăng ký được. Gmail/Yahoo và các đuôi khác bị từ chối ngay ở form. Quản trị viên thêm tên miền
  khác tại `/admin/domains`.
- Khi chạy `APP_ENV=local`, liên kết kích hoạt/đặt lại mật khẩu hiện luôn trên màn hình và được ghi ra
  `storage/mails/YYYY-MM-DD/*.eml` — không cần SMTP thật.

## 1. Tài khoản

### 1.1 Đăng ký — `/register`

Điền: họ tên, email trường, mật khẩu (×2), mã sinh viên, khoa (tùy chọn), số điện thoại (tùy chọn).
Xong bấm **Đăng ký**. Hệ thống tạo tài khoản `UNVERIFIED` và gửi email kích hoạt.

> Đăng nhập chỉ được sau khi bấm liên kết xác thực. Tài khoản chưa xác thực vẫn duyệt sản phẩm được,
> nhưng không đăng bán, không nhắn tin, không tạo giao dịch — DB chặn bằng trigger.

### 1.2 Đăng nhập / đăng xuất — `/login`, POST `/logout`

- Sai mật khẩu nhiều lần (mặc định 5) → khóa tạm 15 phút, thông báo ghi rõ mốc mở khóa.
- Đăng xuất là nút trong menu avatar (request POST, không phải link) để trình duyệt preview không bấm nhầm.
- Vào trang cần đăng nhập khi chưa đăng nhập → 302 `/login?next=/duong-dan-cu`, sau khi login quay lại đúng trang đó.

### 1.3 Quên mật khẩu — `/forgot-password`, `/reset-password`

Nhập email → nhận liên kết (hạn `verification_ttl_hours`, mặc định 24h). Liên kết chỉ dùng một lần;
mở lại lần hai sẽ báo mã không hợp lệ/hết hạn.

### 1.4 Hồ sơ của tôi — `/profile`

Sửa họ tên, số điện thoại, ảnh đại diện (jpg/png/webp, ≤2MB, kiểm tra MIME thật), đổi mật khẩu
(cần mật khẩu hiện tại). Ảnh đại diện cũ bị xóa khỏi đĩa khi thay ảnh mới.

### 1.5 Trang cá nhân công khai — `/users/{id}`

Rating trung bình, số giao dịch hoàn thành, số bài đang bán, lưới sản phẩm, nút **Theo dõi**.
Chỉ tài khoản `ACTIVE` hiển thị; tài khoản ẩn danh/bị khóa trả 404.

## 2. Mua

### 2.1 Tìm và lọc — `/products`

| Bộ lọc | Cách dùng |
| --- | --- |
| Từ khóa | không cần gõ dấu: "giao trinh" vẫn ra "Giáo trình…" |
| Danh mục | chọn danh mục cha → danh mục con nạp động |
| Giá | khoảng min–max (VND) |
| Tình trạng | Mới 100% / Like new / Còn tốt / Bình thường / Cần sửa chữa (tick được nhiều ô) |
| Sắp xếp | Mới nhất, Giá tăng/giảm dần, Gần tôi nhất (theo điểm hẹn đã chọn), Được yêu thích nhiều |
| Điểm hẹn + bán kính | lọc bài có vị trí nằm trong bán kính quanh điểm hẹn của trường |

Toàn bộ bộ lọc nằm trên URL (`?q=&cat=&min=&max=&cond[]=&sort=&point=&radius=&page=`) nên chia sẻ được
và F5 không mất kết quả. Mỗi trang 12 bài.

### 2.2 Trang chi tiết — `/products/{id}`

Gallery (lightbox), giá, tình trạng, mô tả, lượt xem, thông tin người bán, bài liên quan, nút
**Lưu yêu thích** (♡), **Nhắn tin cho người bán**, **Mua ngay**.

- Bài của người khác ở trạng thái đã bán/ẩn/hết hạn → 404.
- Bấm **Mua ngay** tạo *yêu cầu mua* (trạng thái `PENDING`) — chưa trừ tiền, chưa chốt đơn.
- Đã có yêu cầu đang chờ thì nút chuyển thành lien kết tới đơn cũ, tránh trùng.

### 2.3 Luồng sau khi gửi yêu cầu

```
PENDING ──người bán Xác nhận──> CONFIRMED ──hai bên chốt điều khoản──> IN_PROGRESS
        ──người bán Từ chối──> REJECTED          │
        ──quá 72h không phản hồi──> CANCELLED    ├──hai bên xác nhận đã giao──> COMPLETED
                                                └──một bên Hủy──> CANCELLED (chọn bán lại hoặc ẩn bài)
```

| Việc | Ai làm | Màn hình |
| --- | --- | --- |
| Xác nhận / Từ chối (kèm điểm hẹn + giờ gặp) | người bán | `/transactions/{id}` |
| Thỏa thuận điều khoản (giá chốt, điểm hẹn, cách thanh toán) | hai bên | `/transactions/{id}` |
| Bắt đầu giao dịch | hai bên | cần điểm hẹn đã chốt |
| Xác nhận đã giao hàng | mỗi bên bấm một lần | đủ hai bên → `COMPLETED` |
| Hủy (lý do bắt buộc, chọn bán lại hay ẩn bài) | hai bên | `/transactions/{id}` |
| Thanh toán sandbox | người mua | `/transactions/{id}/payment` |
| Đánh giá sao + lời nhận xét | hai bên, sau khi `COMPLETED` và trong `review_window_days` (30 ngày) | `/transactions/{id}` |

Cổng thanh toán chỉ mô phỏng: hai nút "Thanh toán thành công" / "Thanh toán thất bại".
**Không có chỗ nhập số thẻ, CVV, OTP** ở bất kỳ màn nào.

Danh sách đơn của mình: `/my/transactions?side=buy|sell&status=&page=`.

## 3. Bán

### 3.1 Đăng bán — `/products/create`

Tiêu đề, giá (VND), tình trạng, danh mục cha → con, mô tả, "có thương lượng", vị trí (điểm hẹn hoặc
tọa độ tự chọn), và tối đa `max_images_per_product` ảnh (mặc định 10, mỗi ảnh ≤3MB).
Ảnh đầu tiên là ảnh đại diện; muốn đổi thì tick vào ô "ảnh đại diện" trên chính form trước khi đăng.

Bài đăng tự hết hạn sau `product_ttl_days` (mặc định 30 ngày) và biến mất khỏi danh sách công khai; còn
`SELLING` tới khi người mua chốt đơn. Mỗi tài khoản tối đa `max_active_products_per_user` bài đang hoạt
động (mặc định 50) — vượt ngưỡng, DB trả thông báo "Đã đạt giới hạn số bài đăng đang hoạt động (50)".

### 3.2 Quản lý bài — `/my/products`

Tab theo trạng thái (Đang bán / Đã ẩn / Đã bán / Hết hạn / Xóa). Mỗi bài có: **Sửa**, **Ẩn/Hiện**,
**Gia hạn**, **Xóa**, quản lý ảnh (thêm, đặt ảnh đại diện, xóa từng ảnh).

> Khi bài đang có giao dịch `PENDING`/`CONFIRMED`/`IN_PROGRESS`, trường giá/tiêu đề/mô tả bị khóa
> (`readonly` + cảnh báo). Server chặn lại lần nữa bằng thông báo lấy từ DB.

### 3.3 Nhắn tin — `/chat`, `/chat/{id}`

Hộp thư hai cột: danh sách hội thoại (kèm tin mới nhất, số chưa đọc) và phòng chat. Vào từ nút
"Nhắn tin cho người bán" sẽ tự tạo/đáp lại hội thoại theo sản phẩm. Tin gửi theo kiểu polling,
tự đánh dấu đã đọc khi tab trở lại. Giới hạn chống spam: gửi dồn dập bị chặn 429.
Người ngoài cuộc trò chuyện dù biết URL `/chat/{id}` vẫn nhận 403.

### 3.4 Thông báo — `/notifications`, chuông trên header

Gồm tin nhắn mới, yêu cầu mua, xác nhận/từ chối/hủy, được đánh giá, báo cáo được xử lý.
`/notifications/count` nuôi badge; bấm từng dòng sẽ đánh dấu đã đọc rồi nhảy tới trang nghiệp vụ.

## 4. Khi có vấn đề

| Hiện tượng | Nguyên nhân thường gặp | Cách xử lý |
| --- | --- | --- |
| "Chỉ tài khoản đã xác thực email…" | chưa bấm link kích hoạt | `/verify-email` → gửi lại liên kết |
| "Tài khoản đang bị khóa…" | admin khóa hoặc sai mật khẩu quá nhiều lần | chờ hết thời gian, hoặc liên hệ admin |
| Trang `/admin` báo 403 | tài khoản không có role ADMIN | đăng nhập bằng account admin demo |
| Ảnh không hiển thị | chưa chạy `scripts/seed_demo.php`, hoặc `public/uploads/` không đọc được | seed lại / kiểm tra Apache docroot |
| Bản đồ trống | CDN unpkg/tile OSM bị chặn | danh sách điểm gợi ý vẫn bấm được; bật mạng hoặc đổi `MAP_TILE_URL` trong `.env` |
| "Phiên làm việc đã hết hạn…" (419) | form gửi thiếu/sai CSRF token | tải lại trang rồi thao tác lại |

Bốn trang tự phục vụ mở được ngay cả khi chưa đăng nhập, trả lời gần hết các câu hỏi trên:
`/help/faq` (12 tình huống thường gặp), `/help/safety` (cách chọn điểm hẹn và xử lý khi bị lừa),
`/meet-points` (bản đồ + danh sách điểm hẹn công cộng), `/contact` (kênh liên hệ theo từng loại vấn đề).
`/categories` liệt kê toàn bộ ngành hàng kèm số bài; `/about`, `/terms`, `/privacy` là trang tĩnh của site.

## 5. Khu vực quản trị `/admin`

Chỉ role `ADMIN`. Layout riêng (sidebar vuông, bảng có sắp xếp/phân trang/Xuất CSV).

| Màn | Dùng để | Hành động chính |
| --- | --- | --- |
| `/admin` (Dashboard) | sức khỏe hệ thống | thẻ số liệu + biểu đồ ngày (user mới, bài đăng, đơn, báo cáo) |
| `/admin/users` | tài khoản | xem chi tiết, **Khóa**, **Mở khóa** (lý do ghi vào `admin_logs`) |
| `/admin/products` | bài đăng | xem, **Ẩn bài vi phạm**, hiện lại; lọc theo trạng thái |
| `/admin/categories` | danh mục | thêm/sửa, đổi thứ tự (kéo/thăng bằng form), xóa khi không còn bài |
| `/admin/domains` | domain email trường | thêm/sửa/ngừng kích hoạt — quyết định ai được đăng ký |
| `/admin/meet-points` | điểm hẹn | thêm/sửa/xóa điểm gợi ý, tọa độ, loại |
| `/admin/transactions` | giao dịch | xem theo trạng thái, đối chiếu thanh toán |
| `/admin/refunds` | hoàn tiền | hàng đợi `v_pending_refunds` = đơn đã **PAID** nhưng giao dịch **CANCELLED** → **Hoàn tiền** cho từng payment |
| `/admin/reports` | hàng đợi báo cáo | **Bắt đầu xử lý**, **Resolve** kèm hướng xử lý (ẩn bài / khóa user / bỏ qua) |
| `/admin/logs` | nhật ký quản trị | ai làm gì, lúc nào, với đối tượng nào — bảng chỉ ghi thêm |
| `/admin/settings` | cấu hình | sửa `system_settings`: giới hạn bài/ảnh, số lần đăng nhập sai, TTL xác thực, TTL đơn chờ |

Lưu ý nghiệp vụ:

- Khóa tài khoản không xóa dữ liệu; bài đang bán vẫn còn cho tới khi admin ẩn, nhưng chủ bài không
  thao tác được (trigger chặn).
- Nhật ký quản trị (`admin_logs`) và lịch sử trạng thái giao dịch **không sửa/xóa được** — thiết kế có chủ đích.
- Một báo cáo có thể dẫn tới nhiều hành động; mỗi hành động ghi một dòng `admin_logs` và thông báo cho người bị xử lý.

## 6. Kịch bản demo 15 phút (bấm tay)

Cần hai trình duyệt: một đăng nhập người bán, một đăng nhập người mua (dùng chế độ ẩn danh để tách phiên).

1. **Người mua**: `/register` với email trường → bấm liên kết kích hoạt hiện trên màn hình → `/login`.
2. **Người bán**: `/login` → `/products/create` → đặt giá 250.000đ, tình trạng "Như mới", upload 2–3 ảnh → **Đăng bán**.
3. **Người mua**: `/products?q=<từ khóa>` (gõ không dấu) → mở bài → bấm ♡ → **Nhắn tin cho người bán**, gửi một tin.
4. **Người bán**: chuông thông báo → trả lời trong `/chat/{id}`.
5. **Người mua**: bấm **Mua ngay** → sang `/transactions/{id}` trạng thái `PENDING`.
6. **Người bán**: bấm **Xác nhận**, chọn điểm hẹn trên bản đồ + giờ gặp → `CONFIRMED`.
7. **Người mua**: **Thỏa thuận điều khoản** (giá chốt, điểm hẹn, thanh toán) → bấm **Bắt đầu** → `IN_PROGRESS`.
8. **Người mua**: `/transactions/{id}/payment` → "Thanh toán thành công" (mã giả lập `SBX…`).
9. **Hai bên**: mỗi người bấm **Xác nhận đã giao hàng** → đơn `COMPLETED`, bài chuyển `SOLD`.
10. **Hai bên**: đánh giá 5 sao + lời nhận xét → `/users/{sellerId}` hiện rating mới.
11. **Nhánh phụ**: ở một đơn khác bấm **Từ chối** rồi **Hủy (bán lại)** để xem bài quay về `SELLING`;
    mở `/reports` (modal "Báo cáo vi phạm") trên một bài của người khác.
12. **Admin**: `/login` account admin → `/admin/reports` → **Bắt đầu xử lý** → **Resolve** bằng **Ẩn bài**;
    `/admin/users` khóa một tài khoản thử nghiệm; `/admin/logs` đối chiếu hai hành động vừa làm;
    `/admin/products` mở lại bài vừa ẩn.
13. **Cron**: `C:/xampp/php/php.exe scripts/cron.php` — xem báo cáo bài hết hạn, đơn chờ quá hạn, token dọn dẹp.

Toàn bộ kịch bản này có bản tự động trong `scripts/test_demo_flow.php` (173 ca) và bảng kết quả đo được
trong [TEST_CASES.md](TEST_CASES.md).
