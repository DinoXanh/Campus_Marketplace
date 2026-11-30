<?php

/**
 * Mẹo an toàn giao dịch: những rủi ro thật của một sàn đồ cũ trong trường và cách phòng.
 */
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">An toàn giao dịch</h1>
        <p class="page-head-sub">
            Bảy tình huống hay gặp nhất khi mua bán đồ cũ giữa sinh viên, và cách xử lý an toàn.
        </p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e(url('meet-points')); ?>">Xem điểm hẹn an toàn</a>
</div>

<section class="card">
    <div class="card-header">
        <h2 class="card-title">Trước khi gặp nhau</h2>
    </div>
    <div class="card-body">
        <ul class="list-group mb-0">
            <li class="list-item">
                <span>Giữ mọi trao đổi trong chat của sàn. Tin nhắn ngoài nền tảng không phải là bằng chứng
                khi bạn cần báo cáo.</span>
                <span class="badge badge-info">Bắt buộc</span>
            </li>
            <li class="list-item">
                <span>Hẹn ở điểm công cộng do trường gợi ý: cổng chính, thư viện trung tâm, căn tin,
                khu sinh hoạt. Tránh bãi xe vắng và ký túc xá nam lúc đêm muộn.</span>
                <span class="badge badge-info">Nên làm</span>
            </li>
            <li class="list-item">
                <span>Xem hồ sơ người bán: điểm đánh giá trung bình, số giao dịch đã hoàn tất,
                thời gian tham gia. Hồ sơ mới tinh và giá rẻ bất thường là dấu hiệu cần cảnh giác.</span>
                <span class="badge badge-info">Nên làm</span>
            </li>
        </ul>
    </div>
</section>

<section class="card mt-5">
    <div class="card-header">
        <h2 class="card-title">Khi kiểm tra món đồ</h2>
    </div>
    <div class="card-body">
        <ul class="list-group mb-0">
            <li class="list-item"><span>Laptop, điện thoại: kiểm tra IMEI, iCloud/Google Lock, màn hình, pin, bàn phím.</span></li>
            <li class="list-item"><span>Xe đạp, xe điện: chạy thử, xem số khung, hỏi giấy tờ mua bán gốc.</span></li>
            <li class="list-item"><span>Giáo trình, tài liệu: đối chiếu lần tái bản và tình trạng ghi trong bài đăng.</span></li>
            <li class="list-item"><span>Nếu món đồ khác mô tả, bạn có quyền hủy trước khi xác nhận bàn giao; bài đăng trở lại danh sách ngay.</span></li>
        </ul>
    </div>
</section>

<section class="card mt-5">
    <div class="card-header">
        <h2 class="card-title">Về tiền</h2>
    </div>
    <div class="card-body">
        <div class="alert alert-danger">
            <span>
                <strong>Tuyệt đối không nhập hoặc đọc số thẻ, CVV, mật khẩu ngân hàng hay mã OTP</strong>
                cho bất kỳ ai, kể cả người tự xưng là quản trị viên của sàn.
            </span>
        </div>
        <ul class="list-group mb-0">
            <li class="list-item">
                <span>Thanh toán trực tiếp bằng tiền mặt hoặc chuyển khoản khi đã cầm món đồ ở điểm hẹn.
                Cổng thanh toán trong ứng dụng là môi trường mô phỏng, không trừ tiền thật.</span>
            </li>
            <li class="list-item">
                <span>Không đặt cọc trước cho người lạ. Yêu cầu "chuyển khoản giữ chỗ" là dấu hiệu lừa đảo phổ biến nhất.</span>
            </li>
            <li class="list-item">
                <span>Chỉ bấm "Xác nhận đã bàn giao" khi món đồ đã ở tay bạn và đã kiểm tra xong.</span>
            </li>
        </ul>
    </div>
</section>

<section class="card mt-5">
    <div class="card-header">
        <h2 class="card-title">Nếu có chuyện không ổn</h2>
    </div>
    <div class="card-body">
        <p>
            Bấm nút <strong>Báo cáo</strong> trên chính bài đăng hoặc trang hồ sơ người bán, chọn lý do
            (hàng giả, giá sai, nội dung vi phạm, lừa đảo), mô tả ngắn và đính kèm ảnh chụp nếu có.
            Bạn theo dõi kết quả ở <a href="<?php echo e(url('my/reports')); ?>">Báo cáo của tôi</a>;
            quản trị viên có thể ẩn bài, nhắc nhở, khóa tạm hoặc khóa vĩnh viễn tài khoản vi phạm.
        </p>
        <p class="mb-0">
            Với giao dịch đang mở, khiếu nại nên gửi kèm mã đơn và ảnh chụp màn hình cuộc trò chuyện,
            vì lịch sử trạng thái của đơn được hệ thống ghi lại tự động và không sửa được.
        </p>
    </div>
</section>

<section class="mt-5">
    <div class="btn-group">
        <a class="btn btn-primary" href="<?php echo e(url('products')); ?>">Xem bài đang bán</a>
        <a class="btn btn-secondary" href="<?php echo e(url('help/faq')); ?>">Câu hỏi thường gặp</a>
        <a class="btn btn-secondary" href="<?php echo e(url('contact')); ?>">Liên hệ ban quản trị</a>
    </div>
</section>
