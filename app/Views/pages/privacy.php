<?php

/**
 * Chính sách quyền riêng tư: những dữ liệu thật sự đang nằm trong database của sàn.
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
        <h1 class="page-head-title">Quyền riêng tư</h1>
        <p class="page-head-sub">
            Chúng tôi chỉ thu thập những gì cần thiết để hai sinh viên gặp nhau an toàn, và nói rõ ai nhìn thấy gì.
        </p>
    </div>
</div>

<section class="card">
    <div class="card-header">
        <h2 class="card-title">1. Dữ liệu chúng tôi lưu</h2>
    </div>
    <div class="card-body">
        <div class="grid grid-auto">
            <?php foreach ([
                ['Tài khoản', 'Email thuộc miền ' . $school['domain'] . ', họ tên, mã sinh viên, khoa, mật khẩu đã băm, trạng thái xác thực.'],
                ['Hồ sơ', 'Ảnh đại diện, giới thiệu bản thân, số điện thoại (tùy chọn).'],
                ['Bài đăng', 'Tiêu đề, mô tả, giá, tình trạng, vị trí, ảnh và số lượt xem.'],
                ['Nội dung bạn tạo', 'Tin nhắn chat, đánh giá sao, báo cáo vi phạm, danh sách yêu thích, người bán đang theo dõi.'],
                ['Lịch sử khám phá', 'Bài bạn đã xem và từ khóa bạn đã tìm, dùng để gợi ý ngay trên trang chủ.'],
                ['Nhật ký hệ thống', 'Thời điểm đăng nhập, thao tác của quản trị viên, lỗi nghiệp vụ phát sinh.'],
            ] as $item): ?>
                <article class="card">
                    <div class="card-body">
                        <h3 class="card-title"><?php echo e($item[0]); ?></h3>
                        <p class="text-small text-muted mb-0"><?php echo e($item[1]); ?></p>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <p class="mt-5 mb-0">
            Chúng tôi <strong>không</strong> thu thập số thẻ ngân hàng, CVV, mật khẩu email, mật khẩu ngân hàng
            hay mã OTP. Cổng thanh toán của sàn là môi trường mô phỏng và chỉ lưu số tiền, mã tham chiếu giả lập
            cùng trạng thái.
        </p>
    </div>
</section>

<section class="card mt-5">
    <div class="card-header">
        <h2 class="card-title">2. Ai nhìn thấy gì</h2>
    </div>
    <div class="card-body">
        <ul class="list-group mb-0">
            <li class="list-item">
                <strong>Công khai:</strong> bài đăng đang bán, hồ sơ người bán (họ tên, khoa, điểm đánh giá,
                số đã bán) và các bài còn hiệu lực của họ.
            </li>
            <li class="list-item">
                <strong>Chỉ hai bên trong cuộc trò chuyện:</strong> nội dung chat và tệp đính kèm trong phòng chat
                của một bài đăng.
            </li>
            <li class="list-item">
                <strong>Chỉ mình bạn:</strong> bài nháp, bài đang ẩn, giao dịch của bạn, lịch sử xem và tìm kiếm.
            </li>
            <li class="list-item">
                <strong>Quản trị viên của <?php echo e($school['short']); ?>:</strong> dữ liệu tài khoản và nội dung
                bị báo cáo, chỉ để xác minh vi phạm; mỗi thao tác đều được ghi vào nhật ký quản trị.
            </li>
            <li class="list-item">
                Số điện thoại bạn nhập ở hồ sơ <strong>không hiển thị công khai</strong>; liên lạc mặc định đi qua
                chat của sàn.
            </li>
        </ul>
    </div>
</section>

<section class="card mt-5">
    <div class="card-header">
        <h2 class="card-title">3. Thời gian lưu</h2>
    </div>
    <div class="card-body">
        <ul class="list-group mb-0">
            <li class="list-item">
                Liên kết xác thực email và liên kết đặt lại mật khẩu hết hạn sau
                <?php echo $rule('verify_hours', 24); ?> giờ và chỉ dùng được một lần.
            </li>
            <li class="list-item">
                Bài đăng tự hết hạn sau <?php echo $rule('ttl_days', 30); ?> ngày nếu không gia hạn;
                bài xóa mềm không còn xuất hiện ở bất kỳ danh sách công khai nào.
            </li>
            <li class="list-item">
                Yêu cầu mua chờ quá <?php echo $rule('pending_hours', 72); ?> giờ bị hệ thống hủy tự động.
            </li>
            <li class="list-item">
                Lịch sử xem và tìm kiếm chỉ dùng để gợi ý cho chính bạn và không hiển thị với thành viên khác;
                bạn xem lại nó ở <a href="<?php echo e(url('my/viewed')); ?>">Sản phẩm đã xem</a>
                và <a href="<?php echo e(url('my/searches')); ?>">Tìm kiếm gần đây</a>.
            </li>
        </ul>
    </div>
</section>

<section class="card mt-5">
    <div class="card-header">
        <h2 class="card-title">4. Cookie và phiên làm việc</h2>
    </div>
    <div class="card-body">
        <p class="mb-0">
            Sàn dùng một cookie phiên để bạn không phải đăng nhập lại ở mỗi trang, kèm một mã chống giả mạo
            form (CSRF) gắn chặt với phiên đó. Không có cookie quảng cáo, không theo dõi bạn sang website khác,
            không chia sẻ dữ liệu cho đơn vị thứ ba vì mục đích thương mại.
        </p>
    </div>
</section>

<section class="card mt-5">
    <div class="card-header">
        <h2 class="card-title">5. Quyền của bạn</h2>
    </div>
    <div class="card-body">
        <ul class="list-group mb-0">
            <li class="list-item">Sửa họ tên, mã sinh viên, khoa, ảnh đại diện, giới thiệu ở <a href="<?php echo e(url('profile')); ?>">Hồ sơ của tôi</a>.</li>
            <li class="list-item">Ẩn hoặc xóa từng bài đăng tại <a href="<?php echo e(url('my/products')); ?>">Bài đăng của tôi</a>, kể cả bài đang giữ chỗ.</li>
            <li class="list-item">Gỡ khỏi danh sách yêu thích, ngừng theo dõi người bán bất cứ lúc nào.</li>
            <li class="list-item">Báo cáo bài đăng hoặc thành viên vi phạm và theo dõi kết quả xử lý.</li>
            <li class="list-item">Đặt lại mật khẩu bằng email trường khi quên, tại <a href="<?php echo e(url('forgot-password')); ?>">Quên mật khẩu</a>.</li>
        </ul>
    </div>
</section>
