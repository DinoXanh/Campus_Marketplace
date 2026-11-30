<?php

use App\Core\View;

/**
 * Toast hiển thị flash message (nhiều thông báo một lần).
 *
 * @var array<int, array{type: string, message: string}> $flashes
 */
$flashes = $flashes ?? [];

// Trang tài khoản hiển thị thông báo trong khối form (flashInline) để không trùng toast
if (!empty($flashInline)) {
    return;
}

if ($flashes === []) {
    return;
}

$icons = ['success' => 'check', 'error' => 'alert', 'warning' => 'alert', 'info' => 'bell'];
?>
<div class="toast-stack" data-toast-stack aria-live="polite" aria-atomic="false">
    <?php foreach ($flashes as $flash): ?>
        <?php $type = (string) ($flash['type'] ?? 'info'); ?>
        <div class="toast toast-<?php echo e($type); ?>" role="<?php echo $type === 'error' ? 'alert' : 'status'; ?>">
            <span aria-hidden="true" class="text-<?php echo $type === 'error' ? 'danger' : ($type === 'success' ? 'success' : 'muted'); ?>">
                <?php echo View::partial('partials/icon', ['name' => $icons[$type] ?? 'bell', 'size' => 18]); ?>
            </span>
            <span class="toast-message"><?php echo e((string) ($flash['message'] ?? '')); ?></span>
            <button type="button" class="toast-close" data-toast-close aria-label="Đóng thông báo">&times;</button>
        </div>
    <?php endforeach; ?>
</div>
