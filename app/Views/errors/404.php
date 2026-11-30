<?php

use App\Core\View;

/** @var string $message */
?>
<div class="error-page">
    <p class="error-code">404</p>
    <h1>Không tìm thấy trang</h1>
    <p class="text-muted"><?php echo e($message ?? 'Đường dẫn bạn mở không tồn tại hoặc đã bị gỡ khỏi Campus Marketplace.'); ?></p>

    <div class="btn-group">
        <a class="btn btn-primary" href="<?php echo e(url('/')); ?>">Về trang chủ</a>
        <a class="btn btn-secondary" href="<?php echo e(url('products')); ?>">Xem sản phẩm đang bán</a>
    </div>

    <?php echo View::partial('partials/empty_state', [
        'emptyIcon' => 'search',
        'emptyTitle' => 'Có thể bạn muốn tìm lại',
        'emptyText' => 'Thử ô tìm kiếm trên header, hoặc mở danh mục để xem các món đồ đang bán trong trường.',
    ]); ?>

    <?php if (!empty($debugTrace)): ?>
        <p class="text-small text-danger mono mt-4"><?php echo e((string) $debugTrace); ?></p>
    <?php endif; ?>
</div>
