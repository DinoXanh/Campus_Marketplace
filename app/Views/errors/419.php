<?php

/** @var string $message */
?>
<div class="error-page">
    <p class="error-code">419</p>
    <h1>Phiên làm việc đã hết hạn</h1>
    <p class="text-muted">
        <?php echo e($message ?? 'CSRF token của form không khớp với phiên hiện tại. Đây là cơ chế chống giả mạo request.'); ?>
    </p>

    <div class="btn-group">
        <a class="btn btn-primary" href="<?php echo e(url('/')); ?>">Tải lại trang chủ</a>
        <button class="btn btn-secondary" type="button" data-back>Quay lại form</button>
    </div>

    <div class="alert alert-warning mt-5">
        <span>
            Trang này đã mở quá lâu nên thao tác gửi bị chặn để bảo vệ tài khoản của bạn.
            Hãy tải lại trang rồi gửi lại form; nếu vừa đăng xuất hoặc đổi máy, hãy đăng nhập lại.
        </span>
    </div>
</div>
