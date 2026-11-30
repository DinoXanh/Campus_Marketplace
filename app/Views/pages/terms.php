<?php

/**
 * Điều khoản sử dụng: các quy tắc mà tầng database thật sự đang ép thi hành.
 *
 * @var array{name: string, short: string, domain: string} $school
 * @var array<string, int>                                   $rules
 */
$school = is_array($school ?? null) ? $school : ['name' => 'nhà trường', 'short' => 'trường', 'domain' => 'email trường'];
$rules = is_array($rules ?? null) ? $rules : [];
$rule = static fn (string $key, int $fallback): int => (int) ($rules[$key] ?? $fallback);
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Điều khoản sử dụng</h1>
        <p class="page-head-sub">
            Áp dụng cho thành viên <?php echo e($school['name']); ?> khi dùng Campus Marketplace.
        </p>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h2 class="card-title">1. Tư cách thành viên</h2>
    </div>
    <div class="card-body">
        <ul class="list-group mb-0">
            <li class="list-item">
                Tài khoản chỉ được đăng ký bằng email thuộc miền <code>@<?php echo e($school['domain']); ?></code>.
                Email ngoài miền này bị từ chối ngay khi nhập.
            </li>
            <li class="list-item">
                Liên kết xác thực có hiệu lực <?php echo $rule('verify_hours', 24); ?> giờ. Quá hạn, bạn xin gửi lại
                liên kết mới ở trang xác thực.
            </li>
            <li class="list-item">
                Mỗi tài khoản chịu trách nhiệm về mật khẩu của mình. Đăng nhập sai <?php echo $rule('login_attempts', 5); ?>
                lần liên tiếp sẽ bị khóa tạm <?php echo $rule('lock_minutes', 15); ?> phút.
            </li>
            <li class="list-item">Một người chỉ lập một tài khoản; tài khoản trùng lặp có thể bị ẩn bài và khóa.</li>
        </ul>
    </div>
</section>

<section class="card mt-5">
    <div class="card-header">
        <h2 class="card-title">2. Đăng bài và nội dung được phép</h2>
    </div>
    <div class="card-body">
        <ul class="list-group mb-0">
            <li class="list-item">
                Mỗi thành viên có tối đa <?php echo $rule('max_active', 100); ?> bài đang hoạt động,
                mỗi bài tối đa <?php echo $rule('max_images', 10); ?> ảnh.
            </li>
            <li class="list-item">
                Bài đăng hiển thị <?php echo $rule('ttl_days', 30); ?> ngày rồi chuyển sang hết hạn;
                bạn bấm gia hạn để bài quay lại danh sách.
            </li>
            <li class="list-item">
                Chỉ bán đồ dùng hợp pháp, còn thuộc quyền sở hữu của mình, mô tả đúng tình trạng
                (mới, như mới, cần sửa chữa) và không ghi số điện thoại, địa chỉ nhà riêng vào mô tả.
            </li>
            <li class="list-item">
                Cấm bán văn bằng, thuốc kê đơn, vũ khí, động vật, tài khoản thi, đồ không rõ nguồn gốc
                và mọi nội dung vi phạm quy chế sinh viên.
            </li>
        </ul>
    </div>
</section>

<section class="card mt-5">
    <div class="card-header">
        <h2 class="card-title">3. Giao dịch giữa hai thành viên</h2>
    </div>
    <div class="card-body">
        <ul class="list-group mb-0">
            <li class="list-item">
                Người mua gửi yêu cầu; người bán chấp nhận, từ chối hoặc bỏ ngỏ. Yêu cầu chờ quá
                <?php echo $rule('pending_hours', 72); ?> giờ sẽ tự hủy và bài trở lại trạng thái đang bán.
            </li>
            <li class="list-item">
                Hai bên tự thỏa thuận thời gian và một điểm hẹn công cộng trong trường. Nhà trường
                không chứng kiến, không bảo lãnh và không chịu trách nhiệm về chất lượng món đồ.
            </li>
            <li class="list-item">
                Trạng thái đơn chỉ đổi bằng các thao tác có kiểm quyền: xác nhận, bắt đầu, bàn giao,
                hoàn tất, hủy. Sau khi bàn giao, không còn tự sửa nội dung đơn.
            </li>
            <li class="list-item">
                Người bán không thể mua chính bài của mình; hệ thống báo rõ lý do khi bạn thử.
            </li>
        </ul>
    </div>
</section>

<section class="card mt-5">
    <div class="card-header">
        <h2 class="card-title">4. Thanh toán và tiền thật</h2>
    </div>
    <div class="card-body">
        <p>
            Cổng thanh toán trong ứng dụng là môi trường mô phỏng, phục vụ trình diễn học thuật: nó chỉ ghi nhận
            kết quả "thành công" hoặc "thất bại" của một đơn, không trừ tiền, không chuyển khoản và không
            liên kết với ngân hàng nào.
        </p>
        <p class="mb-0">
            Campus Marketplace <strong>tuyệt đối không yêu cầu số thẻ, CVV, mật khẩu ngân hàng hay mã OTP</strong>.
            Nếu một thành viên nào hỏi những thông tin đó, đó là dấu hiệu lừa đảo; hãy dừng giao dịch và báo cáo.
        </p>
    </div>
</section>

<section class="card mt-5">
    <div class="card-header">
        <h2 class="card-title">5. Vi phạm, xử lý và chấm dứt</h2>
    </div>
    <div class="card-body">
        <ul class="list-group mb-0">
            <li class="list-item">
                Mọi bài đăng, cuộc trò chuyện và hồ sơ đều có nút báo cáo kèm lý do; kết quả xử lý hiện ở
                <a href="<?php echo e(url('my/reports')); ?>">Báo cáo của tôi</a>.
            </li>
            <li class="list-item">
                Bài vi phạm bị quản trị viên ẩn khỏi danh sách, người bán bị nhắc, khóa tạm hoặc khóa vĩnh viễn
                tùy mức độ; bài bị ẩn vì khóa tài khoản sẽ tự hiện lại khi tài khoản được mở khóa.
            </li>
            <li class="list-item">
                Đánh giá chỉ được viết trong <?php echo $rule('review_days', 30); ?> ngày sau khi đơn hoàn tất,
                mỗi đơn một lần, và không gỡ được sau khi đã gửi.
            </li>
            <li class="list-item">
                Bạn có thể ẩn hoặc xóa bài của mình bất cứ lúc nào; dữ liệu tài khoản được giữ lại để phục vụ
                tra soát khiếu nại theo quy chế nhà trường.
            </li>
        </ul>
    </div>
</section>

<section class="card mt-5">
    <div class="card-header">
        <h2 class="card-title">6. Thay đổi điều khoản</h2>
    </div>
    <div class="card-body">
        <p class="mb-0">
            Khi ngưỡng nghiệp vụ hoặc luồng giao dịch thay đổi, trang này được cập nhật và thông báo ở
            mục Thông báo. Tiếp tục dùng sàn sau khi điều khoản có hiệu lực nghĩa là bạn đồng ý với bản mới.
        </p>
    </div>
</section>
