<?php

use App\Core\View;

/**
 * Empty state dạng khối vuông: icon + hướng dẫn + (tùy chọn) nút hành động.
 *
 * @var string      $emptyTitle
 * @var string|null $emptyText
 * @var string|null $emptyIcon
 * @var string|null $emptyActionLabel
 * @var string|null $emptyActionUrl
 */
?>
<div class="empty-state">
    <span class="empty-state-icon" aria-hidden="true">
        <?php echo View::partial('partials/icon', ['name' => $emptyIcon ?? 'box', 'size' => 24]); ?>
    </span>
    <p class="empty-state-title text-strong"><?php echo e($emptyTitle ?? 'Chưa có dữ liệu'); ?></p>
    <?php if (!empty($emptyText)): ?>
        <p class="mb-0 text-small"><?php echo e((string) $emptyText); ?></p>
    <?php endif; ?>
    <?php if (!empty($emptyActionLabel) && !empty($emptyActionUrl)): ?>
        <a class="btn btn-primary" href="<?php echo e(url((string) $emptyActionUrl)); ?>"><?php echo e((string) $emptyActionLabel); ?></a>
    <?php endif; ?>
</div>
