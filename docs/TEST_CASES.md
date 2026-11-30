# Tài liệu kiểm thử — Campus Marketplace

Tài liệu này liệt kê toàn bộ kịch bản kiểm thử đã chạy thật cho dự án (Giai đoạn 8) và **kết quả đo được**, không phải mô tả dự kiến.

Hai bộ tự động:

| Bộ | File | Phạm vi | Kết quả |
| --- | --- | --- | --- |
| Test stored procedure (CLI, gọi thẳng DB) | [scripts/test_procedures.php](file:///C:/xampp/htdocs/Campus_Marketplace/scripts/test_procedures.php) | Hợp đồng tầng dữ liệu: `sp_*`, trigger, view | **120 ĐẠT / 0 KHÔNG** |
| Test luồng nghiệp vụ (HTTP end-to-end) | [scripts/test_demo_flow.php](file:///C:/xampp/htdocs/Campus_Marketplace/scripts/test_demo_flow.php) | Toàn stack: route → middleware → controller → `sp_*` → view/flash, upload thật, header, cookie | **173 ĐẠT / 0 KHÔNG** |

## 1. Cách chạy lại

Điều kiện: Apache đang chạy (`http://localhost/Campus_Marketplace/`), MySQL/MariaDB đang chạy, DB `campus_marketplace` đã import `database/01_schema_full.sql` + `03_procedures.sql`, đã `php scripts/seed_demo.php`.

```bat
C:\xampp\php\php.exe scripts\test_procedures.php
C:\xampp\php\php.exe scripts\test_demo_flow.php
```

`test_demo_flow.php` tự tạo tài khoản probe theo timestamp (`e2e.seller.<YYMMDDHHMMSS>@st.vhu.edu.vn`, mật khẩu `Password123!`), tự đăng bài, tự xóa mềm bài cuối run, và tự khôi phục `pending_tx_ttl_hours = 72` sau khi đo cron. Exit code `0` = tất cả ĐẠT, `1` = có mục KHÔNG.

Muốn lưu bằng chứng:

```bat
C:\xampp\php\php.exe scripts\test_demo_flow.php > storage\tmp\test_demo_flow_run.txt 2>&1
```

## 2. Bảng test case nghiệp vụ (kết quả đo thật)

Ký hiệu: **Đạt** = có bằng chứng trong run ngày 26/11/2026.

### TC-01 → TC-06: Nền tảng an toàn

| ID | Kịch bản | Kỳ vọng | Kết quả | Bằng chứng đo được |
| --- | --- | --- | --- | --- |
| TC-01 | GET trang chủ | 200, có CSRF token cho form/JS | Đạt | `HTTP 200`, `token cf93119da011...` |
| TC-02 | Đọc header an toàn | CSP + nonce, XFO DENY, nosniff, không X-Powered-By, Referrer-Policy | Đạt | `Content-Security-Policy: default-src 'self'; script-src 'self' https://unpkg.com 'nonce-d44c2bf3276e7bb808214145eeb8e8a5'; style-src 's…`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin`, X-Powered-By "đã gỡ" |
| TC-03 | Gọi file nội bộ qua HTTP | 403 với `.env`, `app/`, `storage/`, `database/`, `config/` | Đạt | 5/5 đều `HTTP 403` (`/.env`, `/app/Core/Database.php`, `/storage/logs`, `/database/01_schema_full.sql`, `/config/app.php`) |
| TC-04 | POST thiếu/sai `_token` | Chặn, không thực thi thao tác | Đạt | `POST /login` thiếu token → `HTTP 419`; token sai → `HTTP 419` |
| TC-05 | Tài nguyên tĩnh | Cache-Control dài hạn | Đạt | `/assets/css/layout.css?v=e2e` → `HTTP 200 public, max-age=31536000` |
| TC-06 | GET `/logout` | Không chấp nhận GET | Đạt | `HTTP 405` |

### TC-10 → TC-19: Đăng ký — xác thực — đăng nhập

| ID | Kịch bản | Kỳ vọng | Kết quả | Bằng chứng |
| --- | --- | --- | --- | --- |
| TC-10 | Đăng ký tài khoản mới | 302 `/verify-email`, user `UNVERIFIED` | Đạt | `HTTP 302 -> /Campus_Marketplace/verify-email`, `user_id=30 status=UNVERIFIED` |
| TC-11 | Email xác thực được gửi | File `.eml` trong `storage/mails/<ngày>`, link `?token=<64 hex>` | Đạt | `token=3d2237e2dc84aa92...` |
| TC-12 | Mở link xác thực | 302 `/login`, DB `ACTIVE`, flash tiếng Việt | Đạt | `Email e2e.seller.261126135001@st.vhu.edu.vn đã được xác thực. Bạn có thể đăng nhập để sử dụng đầy đủ chức năng.` |
| TC-13 | Dùng lại token | Từ chối | Đạt | `Mã xác thực không hợp lệ hoặc đã hết hạn` |
| TC-14 | Sai tên miền email | Chặn | Đạt | `Email phải thuộc tên miền trường được phép (@st.vhu.edu.vn).` |
| TC-15 | Trùng email | Chặn | Đạt | `Email này đã có tài khoản. Vui lòng đăng nhập hoặc dùng emai…` |
| TC-16 | Đăng nhập đúng | 302 trang chủ + flash chào | Đạt | `Chào mừng E2E Seller trở lại Campus Marketplace.` |
| TC-17 | Đăng nhập sai mật khẩu | Không mở phiên | Đạt | `Email hoặc mật khẩu không đúng.` |
| TC-18 | Khách vào trang cần phiên | 302 `/login?next=` | Đạt | `-> /Campus_Marketplace/login?next=%2Fproducts%2Fcreate`, `?next=%2Fadmin` |
| TC-19 | Cookie phiên | HttpOnly + SameSite=Lax, rotate id khi đăng nhập | Đạt | `campus_market=tu45vdn472g203iapl7fp3man9; path=/; HttpOnly; SameSite=Lax`; rotate: `truoc=8a31b1uk… sau=hbgmkqhe…` |

### TC-20 → TC-29: Đăng sản phẩm + upload ảnh

| ID | Kịch bản | Kỳ vọng | Kết quả | Bằng chứng |
| --- | --- | --- | --- | --- |
| TC-20 | Đăng bài kèm 2 ảnh | 302 `/my/products`, `SELLING` | Đạt | `Đã đăng bán "E2E p8 Ban hoc gap - khach san th". Bài hiển thị công khai 30 ngày trước khi cần gia hạn.` / `product_id=321 status=SELLING` |
| TC-21 | Lưu file ảnh | 2 file trong `public/uploads/products/YYYY/MM` | Đạt | `so anh=2: uploads/products/2026/11/c842…jpg, uploads/products/2026/11/f1f6…jpg` |
| TC-22 | Ảnh chính theo `primary_index` | `thumbnail_url` = ảnh được chọn, không phải ảnh đầu | Đạt | `primary=f1f679f52c947a120c8c2b83ca06c5e9.jpg` |
| TC-23 | Thumbnail tự sinh | `_t.jpg` cạnh dài 480, nhỏ hơn bản gốc | Đạt | `480x360 12.4 KB so với 106.8 KB` |
| TC-24 | Hạn bài đăng | `expires_at = now + product_ttl_days` | Đạt | `expires_at=2026-12-26 12:14:55` |
| TC-25 | File PHP đổi đuôi `.jpg` | Bị từ chối, không tạo bài | Đạt | `Ảnh sản phẩm phải là file JPG, PNG hoặc WebP (không chấp nhận file đổi đuôi).`, `product_id vẫn=321` |
| TC-26 | Không có `.php` trong uploads | 0 file | Đạt | `Không có file .php nào nằm trong uploads` |
| TC-27 | Ảnh > 3MB | Chặn ở validate | Đạt | `Mỗi ảnh sản phẩm tối đa 3MB.` |

### TC-30 → TC-38: Tìm kiếm, chi tiết, lịch sử, yêu thích

| ID | Kịch bản | Kỳ vọng | Kết quả | Bằng chứng |
| --- | --- | --- | --- | --- |
| TC-30 | `/products?q=` | 200, có card kết quả | Đạt | `HTTP 200 co 10 card` |
| TC-31 | Ghi lịch sử tìm kiếm | Có dòng `search_history` | Đạt | `so dong=1` |
| TC-32 | Lọc danh mục + khoảng giá | 200 | Đạt | `HTTP 200` |
| TC-33 | Trang chi tiết | 200, đúng giá + người bán | Đạt | `HTTP 200` |
| TC-34 | Ghi lượt xem | `sp_record_view` tăng `view_count` | Đạt | `view_count=1` |
| TC-35 | XSS trong tiêu đề | Escape toàn bộ | Đạt | `XSS trong title bị escape` |
| TC-36 | Bài không tồn tại | 404 | Đạt | `HTTP 404 code=404 msg="Không tìm thấy bài đăng."` |
| TC-37 | Khách xem bài công khai | 200 | Đạt | `HTTP 200` |
| TC-38 | Bật/tắt yêu thích (AJAX) | Toggle đúng, `favorite_count` đồng bộ | Đạt | `bat=1 tat=0`, `favorite_count=0` |

### TC-40 → TC-50: Chat theo ngữ cảnh sản phẩm

| ID | Kịch bản | Kỳ vọng | Kết quả | Bằng chứng |
| --- | --- | --- | --- | --- |
| TC-40 | Mở chat từ trang bài | 302 `/chat/{id}`, có dòng `conversations` | Đạt | `-> /Campus_Marketplace/chat/75`, `conversation_id=75` |
| TC-41 | Gửi tin (JSON) | `{"ok":true,"message":{…}}` | Đạt | `HTTP 200 body={"ok":true,"message":{"id":118,…` |
| TC-42 | Hai chiều hội thoại | Bên kia trả lời được | Đạt | `id=119` |
| TC-43 | `/chat/{id}/poll` | Trả về cả 2 tin | Đạt | `so tin=2` |
| TC-44 | Đánh dấu đã đọc | `unread = 0` | Đạt | `Tin của người bán đã đọc => unread của buyer = 0` |
| TC-45 | IDOR đọc chat người lạ | 403 + thông báo tiếng Việt | Đạt | `HTTP 403 msg="Chỉ người mua và người bán của bài đăng này mới đọc được đoạn chat."` |
| TC-46 | IDOR gửi chat người lạ | 403 | Đạt | cùng thông báo ở TC-45 |
| TC-47 | Tự nhắn cho bài của mình | 403 | Đạt | `msg="Bạn là người bán của bài đăng này nên không thể tự nhắn tin cho mình."` |
| TC-48 | Tin LOCATION thiếu điểm hẹn | 422 JSON | Đạt | `{"ok":false,"message":"Hãy chọn một điểm hẹn đang hoạt động."}` |
| TC-49 | Tin LOCATION hợp lệ | 200 | Đạt | `HTTP 200` |
| TC-50 | Spaming chat | 429 sau 20 tin/60s | Đạt | `tin thứ 18 body={"ok":false,"message":"Bạn gửi tin quá nhanh, hãy chờ một chút rồi thử lại."}` (hạn mức `ChatAccess::RATE_LIMIT = 20/60s`; script bấm nhanh nên trigger ở tin thứ 18 của phiên đo — xem mục 5, giới hạn) |

### TC-60 → TC-76: Luồng mua bán chính (happy path)

| ID | Kịch bản | Kỳ vọng | Kết quả | Bằng chứng |
| --- | --- | --- | --- | --- |
| TC-60 | Buyer gửi yêu cầu mua + offer | 302 `/transactions/{id}`, `PENDING` | Đạt | `Đã gửi yêu cầu mua, mã giao dịch TX261126000064. Người bán sẽ phản hồi trong mục "Tôi bán".` |
| TC-61 | Giá lưu đúng | `listed_price` = giá đăng, `agreed_price` = offer | Đạt | `status=PENDING listed=250000 ma=TX261126000064` / `agreed_price=230000` |
| TC-62 | Bài vẫn đang bán | `SELLING` khi chỉ có yêu cầu chờ | Đạt | `SELLING` |
| TC-63 | Seller nhận thông báo | `notifications` loại `TRANSACTION_REQUEST` | Đạt | `so thong bao=3` |
| TC-64 | Buyer gửi yêu cầu lần 2 | Bị chặn | Đạt | `Người mua không gửi yêu cầu thứ hai cho cùng bài` |
| TC-65 | IDOR xem giao dịch | 403 | Đạt | `msg="Chỉ người mua, người bán hoặc quản trị viên mới xem được giao dịch này."` |
| TC-66 | Giao dịch ảo | 404 | Đạt | `msg="Không tìm thấy giao dịch."` |
| TC-67 | Seller xác nhận | `CONFIRMED` + bài `RESERVED` + auto-hủy yêu cầu chờ khác | Đạt | `Đã xác nhận yêu cầu mua. Bài đăng chuyển sang "Đang giữ chỗ" và các yêu cầu chờ khác bị hủy.` / `tx=CONFIRMED product=RESERVED` |
| TC-68 | Buyer không tự xác nhận thay | 302 + flash chặn | Đạt | `Chỉ người bán mới được thực hiện thao tác này` |
| TC-69 | Thống nhất điều khoản | `agreed_price` mới + tin hệ thống vào chat | Đạt | `Đã cập nhật điều khoản giao dịch và tin hệ thống vào khung chat.` / `agreed_price=235000` / `so tin SYSTEM=1` |
| TC-70 | Bắt đầu giao dịch (chọn điểm hẹn) | `IN_PROGRESS` | Đạt | `Giao dịch đang diễn ra. Hai bên gặp nhau tại điểm hẹn đã chốt.` |
| TC-71 | Một bên xác nhận | Chưa hoàn thành, chờ bên kia | Đạt | `Đã ghi nhận bạn xác nhận giao hàng, chờ người mua xác nhận nhận hàng.` |
| TC-72 | Cả hai xác nhận | `COMPLETED` + bài `SOLD` | Đạt | `Cả hai bên đã xác nhận, giao dịch hoàn thành và bài đăng chuyển sang "Đã bán".` |
| TC-73 | Mốc thời gian | `buyer_completed_at` + `seller_completed_at` đều có | Đạt | `DB ghi đủ buyer_completed_at + seller_completed_at` |
| TC-74 | Đánh giá | Có dòng `reviews`, `reviewee` tự điền, `rating_avg` cộng | Đạt | `review_id=34 rating=5` / `reviewee=30 role=SELLER` / `rating_avg=5.00 count=1` |
| TC-75 | Đánh giá lần 2 | Chặn | Đạt | `Bạn đã đánh giá giao dịch này rồi; mỗi bên chỉ được đánh giá một lần.` |
| TC-76 | Trang "của tôi" | `/my/transactions`, `/my/products`, `/users/{id}`, `/notifications` đều 200 | Đạt | `HTTP 200` (notifications `so dong=9`) |

### TC-80 → TC-89: Nhánh biên

| ID | Kịch bản | Kỳ vọng | Kết quả | Bằng chứng |
| --- | --- | --- | --- | --- |
| TC-80 | Seller từ chối yêu cầu | `CANCELLED` kèm lý do, bài vẫn `SELLING` | Đạt | `Đã từ chối yêu cầu mua. Bài đăng vẫn ở trạng thái "Đang bán".` / `reason=Mình đổi lịch không kịp giao tuần này.` |
| TC-81 | Bài bị từ chối vẫn công khai | còn trong `v_product_listing` | Đạt | `Bài B vẫn hiện ở danh sách công khai` |
| TC-82 | Từ chối lại đơn đã hủy | Chặn | Đạt | `Chỉ từ chối được yêu cầu đang chờ xác nhận` |
| TC-83 | Hủy thiếu lý do | Chặn | Đạt | `Cần nhập lý do hủy giao dịch` |
| TC-84 | Hủy, không bán lại | `CANCELLED`, bài `HIDDEN`, mất khỏi view, vẫn còn trong DB | Đạt | `Đã hủy giao dịch. Trạng thái bài đăng được cập nhật theo lựa chọn bán lại.` / `HIDDEN` |
| TC-85 | Sandbox: bên thứ 2 xác nhận khi chưa trả | Chặn hoàn thành | Đạt | `Giao dịch thanh toán sandbox cần được thanh toán (PAID) trước khi hoàn thành status=IN_PROGRESS` |
| TC-86 | Sandbox: cổng giả lập FAILED | Ghi lý do thất bại | Đạt | `Cổng giả lập báo thanh toán thất bại: Tai ngan hang loi.` |
| TC-87 | Sandbox: PAID | `payments.status=PAID`, `paid_at` do trigger điền | Đạt | `payment_id=25 amount=300000 ref=SBX261126121456AB475B` / `paid_at=2026-11-26 12:14:56` |
| TC-88 | Sandbox sau PAID | Hai bên xác nhận → `COMPLETED`, bài `SOLD` | Đạt | `COMPLETED product=SOLD` |
| TC-89 | Báo cáo bài | `reports` PENDING + flash, không tự báo bài mình | Đạt | `Đã gửi báo cáo #27. Quản trị viên sẽ phản hồi trong hàng đợi xử lý.` / `Bạn không thể báo cáo bài đăng của chính mình.` |

### TC-90 → TC-99: Quản trị

| ID | Kịch bản | Kỳ vọng | Kết quả | Bằng chứng |
| --- | --- | --- | --- | --- |
| TC-90 | STUDENT gọi route admin | 403 | Đạt | `HTTP 403 status=SELLING` |
| TC-91 | Admin ẩn bài | `HIDDEN` + `hidden_by_admin` + lý do + `admin_logs` | Đạt | `Đã ẩn bài đăng. Người bán nhận được thông báo kèm lý do.` / `hidden_by=1 reason=Ảnh sản phẩm không đúng mô tả, nghi ngờ lừa đảo.` |
| TC-92 | Bài ẩn khỏi danh sách công khai | không còn trong `v_product_listing` | Đạt | `HTTP danh sach=200` (card biến mất) |
| TC-93 | Admin hiện lại bài | `SELLING`, `hidden_by=0` | Đạt | `status=SELLING hidden_by=0` |
| TC-94 | Admin khóa tài khoản | `LOCKED`, thông báo cho user, hồ sơ 404, ghi log | Đạt | `Đã khóa tài khoản 30. Người dùng sẽ nhận được thông báo và không đăng nhập được nữa.` / `HTTP trang ho so=404` |
| TC-95 | Admin mở khóa | `ACTIVE` + đăng lại bài bị ẩn vì khóa | Đạt | `Đã mở khóa tài khoản và đăng lại các bài bị ẩn vì khóa.` |
| TC-96 | Xử lý báo cáo | `start` → `ING`, `resolve` → `RESOLVED` + `action_taken`, báo người báo cáo | Đạt | `{"status":"RESOLVED","action_taken":"WARNING","handled_by":1}` / `loai=REPORT_RESULT` |
| TC-97 | Xử lý lại báo cáo đã đóng | Chặn | Đạt | `Báo cáo đã được xử lý xong` |
| TC-98 | `/admin/logs` | 200 | Đạt | `HTTP 200` |
| TC-99 | `/admin/settings` | Lưu + ghi log; ngoài khoảng bị chặn | Đạt | `Đã lưu cấu hình hệ thống và ghi nhật ký quản trị. ttl=48` / `Trường Thời gian chờ người bán xác nhận phải trong khoảng từ 1 đến 720.` |

### TC-100 → TC-106: Hết hạn, quá hạn, khóa tạm

| ID | Kịch bản | Kỳ vọng | Kết quả | Bằng chứng |
| --- | --- | --- | --- | --- |
| TC-100 | `scripts/cron.php` | Chạy hết, in báo cáo 3 bước | Đạt | `Bài đăng hết hạn: 1 \| Yêu cầu mua quá hạn phản hồi: 0 \| Token hết hạn: 0` |
| TC-101 | Bài quá hạn | `EXPIRED`, rời danh sách, seller nhận notification | Đạt | `product_id=320 status=EXPIRED` / `noi dung=Bài đăng đã hết hạn` |
| TC-102 | Truy cập bài hết hạn (user thường) | 404 | Đạt | `HTTP 404 msg="Bài đăng không còn khả dụng."` |
| TC-103 | Gia hạn bài | `SELLING` + `expires_at` tương lai | Đạt | `Đã gia hạn bài đăng đến 26/12/2026 12:14. expires=2026-12-26 12:14:57` |
| TC-104 | Chủ bài tự ẩn / tự hiện | flash + status đúng | Đạt | `Đã ẩn bài đăng. Bài không còn xuất hiện ở danh sách công khai.` / `Đã mở bán lại bài đăng.` |
| TC-105 | Đăng nhập sai ≥5 lần | `failed_login_attempts`, `login_locked_until` | Đạt | `failed=5 locked_until=2026-11-26 12:29:58` |
| TC-106 | Vào khi đang khóa | Bị chặn dù đúng mật khẩu | Đạt | `Tài khoản đang tạm khóa vì nhập sai nhiều lần. Vui lòng thử lại sau 26/11/2026 12:29.` |

### TC-110 → TC-119: Stored procedure (bộ CLI)

120 kiểm tra mức DB — nhóm chính đều Đạt, gọi đúng tên thủ tục có trong schema: `sp_create_verification_token`/`sp_verify_email` (single-use), `sp_login_success`/`sp_login_failed` (khóa tạm), `sp_post_product`/`sp_set_product_status`/`sp_delete_product`/`sp_renew_product`/`sp_set_primary_image`/`sp_delete_product_image`, `sp_search_products` (từ khóa, danh mục, giá, khoảng cách địa lý, phân trang), `sp_record_view`, `sp_toggle_favorite`, `sp_get_or_create_conversation`, `sp_send_message`, `sp_mark_conversation_read`, `sp_request_purchase`, `sp_confirm_transaction`, `sp_reject_transaction`, `sp_agree_terms`, `sp_start_transaction`, `sp_confirm_handover`, `sp_cancel_transaction`, `sp_pay_sandbox`/`sp_refund_payment` (điều kiện SANDBOX cần `PAID`), `sp_submit_review`, `sp_submit_report`, `sp_expire_products`, `sp_cancel_stale_transactions`, `sp_purge_expired_tokens`, và `sp_admin_lock_user`/`sp_admin_unlock_user`/`sp_admin_hide_product`/`sp_admin_unhide_product`/`sp_admin_start_review_report`/`sp_admin_resolve_report`/`sp_admin_log`. Đăng ký tài khoản không có `sp_register_user` nên `User::register` dùng prepared INSERT (đã ghi rõ trong chú thích đầu `app/Models/User.php`), phần trùng email/domain do unique key và trigger `trg_users_bi` chặn. Xem [storage/tmp/test_procedures_run.txt](file:///C:/xampp/htdocs/Campus_Marketplace/storage/tmp/test_procedures_run.txt).

Trích các bất biến đã chứng minh bằng CLI harness:

- `pending_tx_ttl_hours` được đọc thật: đổi giá trị → hành vi thay đổi → khôi phục về `72` (`[ĐẠT ] pending_tx_ttl_hours được khôi phục`).
- `requested_at` của giao dịch là bất biến: `[ĐẠT ] Không lùi được requested_at của giao dịch (bất biến lịch sử)`.
- Trigger tự đồng bộ: `products.thumbnail_url` ← ảnh chính, `favorite_count`/`rating_avg` ← bảng con, `payments.paid_at` ← khi `PAID`.
- `max_active_products_per_user` được đọc thật trong `trg_products_bi`: đặt trần đúng bằng số bài đang có của
  người bán → bài kế tiếp bị chặn `[ĐẠT ] Trần max_active_products_per_user chặn bài đăng vượt mức`,
  nới trần → `sp_post_product` tạo lại bình thường, kết thúc run khôi phục về giá trị ban đầu.
  Hai ca này thêm vào ở lượt rà soát 26/11, nâng bộ CLI từ 118 lên **120**.

**Lỗi làm lại (rerun) đã sửa trong lượt rà soát**: trước đó bộ CLI chạy trên user demo `seller_id = 3` và
bài probe tích dần qua mỗi lượt; sau vài lần seed (`seed_discovery.php` + `seed_demo.php`) người bán chạm
trần 50 bài nên `sp_post_product` trả `Đã đạt giới hạn số bài đăng đang hoạt động (50)` và cả nhóm A/B fail.
Harness bây giờ tự nới trần trong khuôn khổ run rồi khôi phục, nên chạy lại bao nhiêu lần cũng ra cùng kết quả.

**Lỗi thông báo nghiệp vụ đã sửa (đối chiếu bảng TC01–TC16 ngày 27/11)**: `sp_request_purchase` gọi
`sp_i_get_or_create_conversation` *trước* khi kiểm tra quyền mua, nên khi người bán tự mua bài của mình,
thông báo nhảy ra là `Không thể nhắn tin cho chính mình` (trigger hội thoại) thay vì
`Không thể mua sản phẩm của chính mình` (trigger `trg_transactions_bi`). Ràng buộc vẫn chặn đúng, chỉ sai câu chữ.
Đã đảo thứ tự: đọc `seller_id` → chặn "sản phẩm không tồn tại" → chặn "tự mua" → rồi mới tạo hội thoại,
trong `database/01_schema_full.sql`, `database/03_procedures.sql` và ba bản xuất ở `CampusMarketplace_MySQL/`.
Đo lại sau khi recreate thủ tục: `POST /products/3/purchase` với chính chủ bài → 302, flash
`Không thể mua sản phẩm của chính mình`, `COUNT(transactions WHERE product_id=3)` vẫn bằng 1 dòng cũ.
Chuỗi đối chiếu trong harness cũng siết từ `chính mình` xuống `mua sản phẩm của chính mình` để lỗi tương
tự không lọt qua được nữa.

## 3. Trạng thái tải và trạng thái lỗi

| Trường hợp | Kết quả | Ghi nhận |
| --- | --- | --- |
| Rỗng (không có kết quả tìm kiếm, không có chat/thông báo/bài đăng) | Đạt | 20 view dùng chung `app/Views/partials/empty_state.php` (home, products, favorites, mine, transactions, notifications, chat, history, reports, 8 bảng admin) — mỗi khối có hướng dẫn hành động kế tiếp. |
| Đang tải | Đạt (có ghi chú) | `public/assets/js/app.js:115-127`: form `data-disable-on-submit` đổi nhãn nút thành `Đang xử lý...` + `disabled` (hồi sau 3s); `chat-room.js:187`, `favorite.js:112` disable khi gửi. Component `.skeleton` có trong design system ([public/assets/css/components.css:643](file:///C:/xampp/htdocs/Campus_Marketplace/public/assets/css/components.css#L643)) và trang styleguide; lưới bài render phía server nên không hiện skeleton khi chờ. |
| Lỗi 403/404/419/429/500 | Đạt | Trang lỗi tiếng Việt, có `code`, không lộ stack. Ví dụ `code=404 msg="Bài đăng không còn khả dụng."` |
| Lỗi validate field | Đạt | Render `<p class="field-error">`, ví dụ `Trường Thời gian chờ người bán xác nhận phải trong khoảng từ 1 đến 720.` |
| Lỗi nghiệp vụ `SQLSTATE 45000` | Đạt | Thông báo của `SIGNAL` hiện nguyên văn: `Chỉ người bán mới được thực hiện thao tác này`, `Giao dịch thanh toán sandbox cần được thanh toán (PAID) trước khi hoàn thành`. |

## 4. Dữ liệu tồn dư sau khi chạy test

Mỗi lần chạy để lại (cần dọn thủ công — xem README, mục "Dọn dữ liệu test"):

- `test_demo_flow.php`: 3 tài khoản probe (`e2e.seller|buyer|lock.<tag>@st.vhu.edu.vn`), ~6 bài `E2E p8 …` (đã xóa mềm cuối run, vẫn còn dòng trong DB), ~10 ảnh + thumbnail trong `public/uploads/products/`, các dòng `notifications`, `transactions`, `reports`, `admin_logs`, `search_history`, `view_history`, `messages`.
- `test_procedures.php`: các dòng probe `probe.*@st.vhu.edu.vn` + bài/đơn tương ứng.
- `seed_demo.php`: các bản ghi có `seed = 'demo'`.
- `storage/tmp/*.jar` (cookie jar), `storage/tmp/*_run.txt` (bằng chứng run).
- `storage/mails/<ngày>/*.eml` (mail giả lập do `MAIL_MAILER=log`).

## 5. Rà soát giao diện (đo bằng Chrome DevTools Protocol)

Công cụ: [scripts/ui_audit.ps1](file:///C:/xampp/htdocs/Campus_Marketplace/scripts/ui_audit.ps1) — nạp Chrome headless, qua CDP đặt `Emulation.setDeviceMetricsOverride` đúng 375/768/1280 px rồi đo computed style của từng phần tử. Output thô: [storage/tmp/ui_audit_run.txt](file:///C:/xampp/htdocs/Campus_Marketplace/storage/tmp/ui_audit_run.txt).

```bat
powershell -NoProfile -ExecutionPolicy Bypass -File scripts\ui_audit.ps1
```

Kết quả đo (26/11/2026, 7 trang × 3 chiều rộng = 21 lần đo):

| Trang | overflowX @375/768/1280 | Phần tử bo tròn | Text dưới ngưỡng WCAG | Field thiếu label | Ảnh thiếu alt |
| --- | --- | --- | --- | --- | --- |
| `/login` | 0 / 0 / 0 | 0 | 0 (tỷ lệ nhỏ nhất 5.48:1) | 0/3 | 0 |
| `/register` | 0 / 0 / 0 | 0 | 0 (5.48:1) | 0/8 | 0 |
| `/` (trang chủ) | 0 / 0 / 0 | 0 | 0 (5.03:1) | 0/2 | 0 |
| `/products` | 0 / 0 / 0 | 0 | 0 (5.03:1) | 0/13 | 0 |
| `/products/1` | 0 / 0 / 0 | 0 | 0 (5.03:1) | 0/1 | 0 |
| trang 404 | 0 / 0 / 0 | 0 | 0 (5.03:1) | 0/1 | 0 |
| `/_styleguide` | 0 / 0 / 0 | 0 | 0 (5.03:1) | 0/1 | 0 |

Ba lỗi tìm thấy **trong lần quét đầu** và đã sửa:

| Lỗi | Bằng chứng trước khi sửa | Đã sửa |
| --- | --- | --- |
| `.error-code` (số 404/403/500, 72px) dùng `--blue-500` → 2.55:1, dưới ngưỡng 3:1 cho chữ lớn | `contrast: 404 2.55 (can 3)` | [public/assets/css/components.css:790](file:///C:/xampp/htdocs/Campus_Marketplace/public/assets/css/components.css#L790) đổi sang `--blue-700` |
| `--danger: #D64545` → 4.21:1, áp cho `text-danger`, `field-error`, `error-text` (chữ nhỏ, cần 4.5:1) | `contrast: C:\xampp\htdocs\Campus 4.21 (can 4.5)` | [public/assets/css/variables.css:29](file:///C:/xampp/htdocs/Campus_Marketplace/public/assets/css/variables.css#L29) đổi thành `#C62828` (5.62:1 nền trắng, 4.83:1 trên `--danger-bg`) |
| `<select name="sort">` trong bộ lọc chỉ có `<legend>` bao ngoài, không có label | `noLabel: SELECT#sort` | [app/Views/partials/filters.php:86](file:///C:/xampp/htdocs/Campus_Marketplace/app/Views/partials/filters.php#L86) thêm `<label class="sr-only" for="filter-sort">` |

Góc vuông: `border-radius` chỉ xuất hiện ở `base.css` (4 lần, đều là `var(--radius)`) và 2 lần gán `0` trong `components.css`; token `--radius: 0` ([public/assets/css/variables.css:34](file:///C:/xampp/htdocs/Campus_Marketplace/public/assets/css/variables.css#L34)). Leaflet tự bo tròn control/popup nên dự án ghi đè có độ đặc hiệu cao tại [public/assets/css/components.css:1806-1813](file:///C:/xampp/htdocs/Campus_Marketplace/public/assets/css/components.css#L1806). Không còn phần tử nào computed radius > 0 trên cả 21 lượt đo.

Bàn phím (đo trong trình duyệt thật bằng phím Tab, không phải `element.focus()` — chỉ `:focus-visible` thật mới bật vòng viền):

| Điểm dừng Tab | Kết quả |
| --- | --- |
| `button.nav-toggle` | `outline: solid 2px rgb(21,101,192)`, `outline-offset: 1px`, `matches(':focus-visible') = true` |
| `input[type=search].input` | `outline: none` nhưng `border: 2px rgb(21,101,192)` (viền thay outline, 5.48:1) |
| `input[type=text].input` (họ tên) | `border: 2px rgb(21,101,192)` |

Quy tắc nền tảng: `:focus-visible { outline: 2px solid var(--blue-700) }` ([public/assets/css/base.css:88-92](file:///C:/xampp/htdocs/Campus_Marketplace/public/assets/css/base.css#L88)) — vuông, không bo, đủ tương phản.

## 6. Hiệu năng

Công cụ: [scripts/perf_probe.php](file:///C:/xampp/htdocs/Campus_Marketplace/scripts/perf_probe.php); output thô [storage/tmp/perf_probe_run.txt](file:///C:/xampp/htdocs/Campus_Marketplace/storage/tmp/perf_probe_run.txt). Số query lấy từ hiệu số `SHOW GLOBAL STATUS LIKE 'Questions'` quanh từng request (median 3 lượt).

```bat
C:\xampp\php\php.exe scripts\perf_probe.php 3
```

| Trang | HTTP | ms | Query |
| --- | --- | --- | --- |
| Khách: trang chủ | 200 | 19 | 9 |
| Khách: danh sách sản phẩm | 200 | 15 | 6 |
| Khách: danh sách + bộ lọc giá/danh mục | 200 | 15 | 6 |
| Khách: tìm từ khóa | 200 | 15 | 6 |
| Khách: trang 2 | 200 | 15 | 6 |
| Khách: chi tiết sản phẩm | 200 | 13 | 7 |
| Khách: hồ sơ công khai | 200 | 10 | 7 |
| Khách: đường dẫn sai | 404 | 6 | 1 |
| Seller: tôi đang bán / giao dịch / thông báo | 200 | 11 | 10 |
| Seller: yêu thích | 200 | 9 | 8 |
| Seller: danh sách chat | 200 | 10 | 9 |
| Seller: phòng chat | 200 | 13 | 16 |
| Seller: form đăng bài | 200 | 11 | 9 |
| Admin: dashboard / products / reports / logs | 200 | 13 | 11 |
| Admin: users / transactions | 200 | 14 | 12 |

Không có N+1 theo số dòng:

- `/products` (12 card) = 6 query; `/products?q=zzzzkhongcoitem` (0 card) = 6 query → **0 query cho mỗi kết quả**.
- Phòng chat nhiều tin nhất (22 tin) = 17 query; phòng 1 tin = 17 query → số query không đổi theo số tin.

EXPLAIN (MariaDB, 326 dòng `products`, 21 dòng đang bán):

| Truy vấn | Kế hoạch | Thời gian |
| --- | --- | --- |
| `v_product_listing` mặc định (status SELLING, sort mới nhất) | `p type=ref key=ix_products_category`, `u type=eq_ref key=PRIMARY`, `c1/c2/c3 key=ix_categories_parent`; derived 21 dòng `Using temporary; Using filesort` | 1 ms |
| Lọc giá + sort yêu thích | như trên, 21 dòng | 1 ms |
| Tìm từ khóa (`search_text LIKE '%xe%'`) | `p type=ref key=ix_products_category`, `u type=eq_ref PRIMARY`, `c type=index key=ix_categories_parent rows=17` | 1 ms |
| Lọc danh mục cha | `p type=range key=ix_products_listing rows=236 Using where` | 0 ms |
| `COUNT(*) FROM products` (đếm admin) | `type=ALL rows=326` — full scan có chủ đích để lấy con số | 0 ms |

`Using temporary; Using filesort` chỉ áp lên ~21 dòng đã lọc trước đó, không áp lên toàn bảng; ở quy mô trường (vài nghìn bài) vẫn dưới 5 ms.

Phân trang/LIMIT: sau khi quét `app/`, **0 câu SELECT chưa giới hạn** trên bảng nghiệp vụ. Hai chỗ đã bổ sung trong đợt rà soát:

- [app/Models/AdminLog.php:115](file:///C:/xampp/htdocs/Campus_Marketplace/app/Models/AdminLog.php#L115) — `forReport()` thêm `LIMIT 200` (trước đó lấy mọi dòng nhật ký của một báo cáo).
- Các trang danh sách còn lại đều `LIMIT ? OFFSET ?` + `COUNT(*)` cho phân trang (`SearchFilters::PER_PAGE = 12`, admin 20).

Nén ảnh (đo trên 39 cặp file thật trong `public/uploads/products/2026/11`):

- Ảnh gốc 1024×768 ≈ **69.5 KB**; thumbnail `_t.jpg` cạnh dài 480 ≈ **10.5 KB** → giảm **84.9%** dung lượng, thẻ `<img>` trong lưới dùng thumbnail, trang chi tiết dùng ảnh gốc (lightbox).
- Ảnh upload > 3 MB bị chặn trước khi ghi đĩa (`Mỗi ảnh sản phẩm tối đa 3MB.`).

`Cache-Control`:

- CSS/JS: `public, max-age=31536000`; `asset()` gắn `?v=<mtime file>` ([app/Core/helpers.php:104-110](file:///C:/xampp/htdocs/Campus_Marketplace/app/Core/helpers.php#L104)) nên đổi file là cache bị phá ngay.
- Ảnh trong `public/uploads`: `public, max-age=31536000`, HTTP 200.
- Trang động (`/products`, trang lỗi): `Cache-Control: no-store` — đo trực tiếp trên `GET /products` và `scripts/check_error_page.php`.

Hai truy vấn trùng đã gỡ trong đợt rà soát:

- [app/Controllers/Products/ShowController.php:55](file:///C:/xampp/htdocs/Campus_Marketplace/app/Controllers/Products/ShowController.php#L55) — gộp `Favorite::favoritedIds()` (bài liên quan) và `Favorite::isFavorite()` (bài đang xem) thành một câu `IN`, trang chi tiết giảm 8 → 7 query.
- [app/Controllers/Chat/RoomController.php:50](file:///C:/xampp/htdocs/Campus_Marketplace/app/Controllers/Chat/RoomController.php#L50) — bỏ `Conversation::find()` thừa (view chỉ đọc `v_conversation_summary`), phòng chat giảm 17 → 16 query.

Sau các sửa đổi này, `scripts/test_demo_flow.php` vẫn **173 ĐẠT / 0 KHÔNG**.

## 7. Giới hạn đã biết của bộ test

1. `test_demo_flow.php` chạy tuần tự bằng curl đơn luồng; định mức chat 20 tin/60s tính theo **phiên**, nên khi script bấm nhanh thì giới hạn trigger ở tin ~18 của cửa sổ đang đo, không phải đúng tin 21. Kiểm tra chỉ cần "bị chặn 429 + thông báo đúng", không đo ngưỡng chính xác.
2. Không test song tranh (hai buyer bấm xác nhận cùng lúc). Tính đúng được bảo đảm bởi `sp_confirm_transaction` chạy trong DB (auto-hủy PENDING khác) — đã chứng minh ở tầng CLI, chưa chứng minh ở tầng HTTP.
3. Không test gửi email SMTP thật: `MAIL_MAILER=log`, mail chỉ ghi ra `storage/mails/`.
4. Không test trên HTTPS; cờ `Secure` của cookie chỉ bật khi `APP_ENV=production` + HTTPS, chưa kiểm chứng thực tế trên máy chủ có chứng chỉ.
5. Không test trình duyệt thật cho polling/chat realtime: chỉ kiểm HTTP JSON + DOM render.
6. Ảnh test là fixture GD tự sinh (1280×960, 1024×768), chưa đo với ảnh EXIF xoay/ảnh CMYK thật.
