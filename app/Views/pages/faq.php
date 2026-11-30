<?php

/**
 * Câu hỏi thường gặp, trả lời theo đúng luật nghiệp vụ đang chạy trong hệ thống.
 *
 * @var array<string, int> $rules
 */
$rules = is_array($rules ?? null) ? $rules : [];
$rule = static fn (string $key, int $fallback): int => (int) ($rules[$key] ?? $fallback);

$items = [
    [
        'Ai được dùng Campus Marketplace?',
        'Sinh viên, giảng viên và cán bộ của trường có email thuộc miền nhà trường. Đăng ký bằng email ngoài miền'
            . ' sẽ bị từ chối ngay ở bước nhập, vì toàn bộ sàn dựa trên giả định hai bên cùng khuôn viên.',
    ],
    [
        'Vì sao phải xác thực email?',
        'Xác thực chứng minh bạn đang học ở trường. Liên kết gửi về hộp thư có hiệu lực '
            . $rule('verify_hours', 24) . ' giờ và chỉ dùng một lần; quá hạn thì mở trang xác thực để xin liên kết mới.',
    ],
    [
        'Tìm đồ thế nào cho nhanh?',
        'Ô tìm kiếm trên header bỏ được dấu: "giao trinh" vẫn ra "Giáo trình". Sau khi có kết quả, lọc thêm theo'
            . ' danh mục, khoảng giá, tình trạng, người bán đang nhận giao dịch hoặc sắp xếp theo giá và độ mới.',
    ],
    [
        'Đăng bán mất bao lâu?',
        'Một phút: chọn danh mục hai cấp, đặt tiêu đề, mô tả, giá và tình trạng, tải ảnh lên (tối đa '
            . $rule('max_images', 10) . ' ảnh, mỗi ảnh tự đổi tên và nén). Bài vào hàng đợi kiểm duyệt,'
            . ' thường hiện công khai trong vài phút.',
    ],
    [
        'Vì sao bài của tôi biến mất?',
        'Bốn lý do thường gặp: bạn tự ẩn, bài hết hạn sau ' . $rule('ttl_days', 30) . ' ngày (bấm gia hạn là hiện lại),'
            . ' quản trị viên ẩn vì vi phạm, hoặc tài khoản bị khóa. Lý do cụ thể hiện trong ngoặc đơn ở trang Bài đăng của tôi.',
    ],
    [
        'Người mua liên hệ bằng cách nào?',
        'Nút "Nhắn tin" trên bài đăng mở phòng chat riêng cho hai người. Số điện thoại trong hồ sơ không hiển thị'
            . ' công khai, nên chat là kênh liên lạc chính và cũng là bằng chứng khi có khiếu nại.',
    ],
    [
        'Yêu cầu mua bị hủy vì đâu?',
        'Người bán từ chối, bạn tự hủy, hoặc yêu cầu chờ quá ' . $rule('pending_hours', 72) . ' giờ mà không được xác nhận'
            . ' thì hệ thống tự hủy và bài quay lại trạng thái đang bán.',
    ],
    [
        'Sàn có giữ tiền của tôi không?',
        'Không. Thanh toán trong ứng dụng là môi trường mô phỏng phục vụ trình diễn, chỉ ghi nhận kết quả đơn.'
            . ' Hai bên trả tiền trực tiếp khi gặp nhau. Không ai được hỏi bạn số thẻ, CVV, mật khẩu ngân hàng hay mã OTP.',
    ],
    [
        'Đánh giá người bán ra sao?',
        'Sau khi đơn hoàn tất, trong vòng ' . $rule('review_days', 30) . ' ngày bạn chấm 1 đến 5 sao kèm nhận xét.'
            . ' Mỗi đơn chỉ đánh giá một lần; điểm trung bình và số lượt đánh giá hiện ngay trên hồ sơ người bán.',
    ],
    [
        'Gặp người bán ảo thì làm gì?',
        'Bấm "Báo cáo" trên bài đăng hoặc hồ sơ, chọn lý do và mô tả. Kết quả xử lý hiện ở mục Báo cáo của tôi;'
            . ' bài vi phạm bị ẩn và tài khoản có thể bị khóa tạm hoặc khóa vĩnh viễn.',
    ],
    [
        'Quên mật khẩu thì sao?',
        'Dùng "Quên mật khẩu", liên kết đặt lại gửi về email trường, hết hạn sau ' . $rule('verify_hours', 24)
            . ' giờ. Nhập sai mật khẩu ' . $rule('login_attempts', 5) . ' lần liên tiếp sẽ bị khóa tạm '
            . $rule('lock_minutes', 15) . ' phút để chặn dò mật khẩu.',
    ],
    [
        'Dữ liệu của tôi có ai xem được không?',
        'Bài đăng và hồ sơ là công khai trong trường; chat, giao dịch, lịch sử xem và tìm kiếm chỉ mình bạn và người'
            . ' trong cuộc thấy. Quản trị viên xem được nội dung bị báo cáo, và mỗi thao tác của họ đều có nhật ký.',
    ],
];
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Câu hỏi thường gặp</h1>
        <p class="page-head-sub">
            <?php echo count($items); ?> tình huống người dùng mới hay hỏi khi lần đầu dùng sàn.
        </p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e(url('help/safety')); ?>">Mẹo an toàn giao dịch</a>
</div>

<section class="card">
    <div class="card-body">
        <?php foreach ($items as $index => $item): ?>
            <?php if ($index > 0): ?>
                <div class="divider" aria-hidden="true"></div>
            <?php endif; ?>
            <h2 class="card-title"><?php echo e((string) $item[0]); ?></h2>
            <p class="text-small mb-0"><?php echo e((string) $item[1]); ?></p>
        <?php endforeach; ?>
    </div>
</section>

<section class="mt-5">
    <div class="btn-group">
        <a class="btn btn-primary" href="<?php echo e(url('register')); ?>">Bắt đầu với email trường</a>
        <a class="btn btn-secondary" href="<?php echo e(url('contact')); ?>">Vẫn cần hỗ trợ?</a>
    </div>
</section>
