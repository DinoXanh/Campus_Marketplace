<?php

/** @var string $message */
?>
<div class="error-page">
    <p class="error-code">403</p>
    <h1>Bạn không có quyền</h1>
    <p class="text-muted"><?php echo e($message ?? 'Nội dung này dành cho quản trị viên hoặc người liên quan trực tiếp tới giao dịch.'); ?></p>

    <div class="btn-group">
        <a class="btn btn-primary" href="<?php echo e(url('/')); ?>">Về trang chủ</a>
        <a class="btn btn-secondary" href="<?php echo e(url('help/safety')); ?>">Quy tắc an toàn</a>
    </div>

    <div class="alert alert-warning mt-5">
        <span>Nếu bạn cho rằng đây là nhầm lẫn, hãy chụp màn hình trang này và gửi báo cáo vi phạm để admin kiểm tra.</span>
    </div>
</div>
