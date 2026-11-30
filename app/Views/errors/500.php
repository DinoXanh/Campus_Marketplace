<?php

/** @var string $message */
?>
<div class="error-page">
    <p class="error-code">500</p>
    <h1>Hệ thống gặp sự cố</h1>
    <p class="text-muted">
        <?php echo e($message !== '' ? $message : 'Chúng tôi đã ghi lại sự cố và sẽ sớm khắc phục. Vui lòng thử lại sau ít phút.'); ?>
    </p>

    <div class="btn-group">
        <a class="btn btn-primary" href="<?php echo e(url('/')); ?>">Về trang chủ</a>
        <a class="btn btn-secondary" href="<?php echo e(url('contact')); ?>">Báo sự cố</a>
    </div>

    <div class="error-state mt-5">
        <strong>Kỹ thuật:</strong> chi tiết lỗi nằm trong <code>storage/logs/app-<?php echo e(date('Y-m-d')); ?>.log</code>.
        <?php if (!empty($debugTrace)): ?>
            <div class="mono text-small mt-4"><?php echo e((string) $debugTrace); ?></div>
        <?php endif; ?>
    </div>
</div>
