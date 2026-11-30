<?php

/**
 * Trang liên hệ: chỉ liệt kê những kênh thật sự tồn tại trong sàn.
 *
 * @var array{name: string, short: string, domain: string} $school
 */
$school = is_array($school ?? null) ? $school : ['name' => 'nhà trường', 'short' => 'trường', 'domain' => 'st.vhu.edu.vn'];
$adminEmail = 'admin@' . $school['domain'];
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Liên hệ</h1>
        <p class="page-head-sub">
            Tùy việc bạn đang gặp, hãy chọn đúng kênh để được xử lý nhanh nhất.
        </p>
    </div>
</div>

<div class="grid grid-auto">
    <?php foreach ([
        ['Bài đăng hoặc người bán vi phạm', 'Bấm "Báo cáo" ở trang chi tiết bài đăng hoặc trang hồ sơ người bán, chọn lý do và mô tả. Hàng đợi xử lý dành cho quản trị viên.', url('products'), 'Tới bài đăng'],
        ['Theo dõi kết quả báo cáo', 'Mọi báo cáo bạn gửi đều có trạng thái: đang chờ, đang xem xét, đã xử lý hoặc bị từ chối kèm lý do.', url('my/reports'), 'Báo cáo của tôi'],
        ['Tranh chấp khi giao dịch', 'Mở đơn giao dịch tương ứng, dùng nút hủy hoặc báo cáo ngay trong đơn; lịch sử trạng thái của đơn là căn cứ để xử lý.', url('my/transactions'), 'Giao dịch của tôi'],
        ['Không đăng nhập được', 'Sai mật khẩu nhiều lần sẽ khóa tạm. Chờ hết thời gian khóa rồi dùng liên kết đặt lại mật khẩu gửi về email trường.', url('forgot-password'), 'Quên mật khẩu'],
        ['Chưa nhận được email xác thực', 'Mở trang xác thực để xin gửi lại liên kết mới; liên kết cũ tự vô hiệu sau 24 giờ.', url('verify-email'), 'Xác thực email'],
        ['Muốn ngừng bán tạm thời', 'Ẩn bài đăng mà không xóa; bài hiện lại ngay khi bạn bật trở lại.', url('my/products'), 'Bài đăng của tôi'],
    ] as $channel): ?>
        <article class="card">
            <div class="card-body">
                <h2 class="card-title"><?php echo e($channel[0]); ?></h2>
                <p class="text-small text-muted"><?php echo e($channel[1]); ?></p>
                <a class="btn btn-sm btn-secondary" href="<?php echo e($channel[2]); ?>"><?php echo e($channel[3]); ?></a>
            </div>
        </article>
    <?php endforeach; ?>
</div>

<section class="card mt-5">
    <div class="card-header">
        <h2 class="card-title">Đầu mối vận hành</h2>
    </div>
    <div class="card-body">
        <dl class="kv mb-0">
            <dt>Đơn vị vận hành</dt>
            <dd>Đội phát triển Campus Marketplace, trực thuộc <?php echo e($school['name']); ?>.</dd>

            <dt>Tài khoản quản trị</dt>
            <dd><code><?php echo e($adminEmail); ?></code> — dùng cho phản biện, khiếu nại kéo dài và yêu cầu tra soát.</dd>

            <dt>Thời gian xử lý</dt>
            <dd>Báo cáo vi phạm được xem xét trong vòng một ngày làm việc; đơn tranh chấp cần thêm ảnh chụp và nội dung chat liên quan.</dd>

            <dt>Phạm vi hỗ trợ</dt>
            <dd>Sàn hỗ trợ công cụ kết nối và ghi nhận bằng chứng; việc kiểm tra món đồ và thỏa thuận giá cả là trách nhiệm của hai thành viên.</dd>
        </dl>
    </div>
</section>

<section class="card mt-5">
    <div class="card-header">
        <h2 class="card-title">Gặp trực tiếp</h2>
    </div>
    <div class="card-body">
        <p class="mb-0">
            Nếu bạn cần bàn giao món đồ lớn hoặc muốn xem trước khi mua, hãy hẹn ở một
            <a href="<?php echo e(url('meet-points')); ?>">điểm hẹn công cộng trong trường</a>:
            cổng chính, thư viện trung tâm, căn tin hoặc khu sinh hoạt. Đó cũng là nơi an toàn nhất để
            kiểm tra đồ, vì có camera và đông người qua lại.
        </p>
    </div>
</section>
