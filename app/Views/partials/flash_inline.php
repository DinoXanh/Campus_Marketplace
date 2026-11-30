<?php

use App\Core\View;

/**
 * Hiển thị flash message ngay trong khối nội dung (dùng ở trang tài khoản, nơi thông báo
 * quan trọng hơn hiệu ứng toast).
 *
 * @var array<int, array{type: string, message: string}> $flashes
 */
$flashes = $flashes ?? [];

if ($flashes === []) {
    return;
}

$styles = [
    'success' => 'alert alert-success',
    'error' => 'alert alert-danger',
    'warning' => 'alert alert-warning',
    'info' => 'alert',
];

$icons = ['success' => 'check', 'error' => 'alert', 'warning' => 'alert', 'info' => 'bell'];
?>
<?php foreach ($flashes as $flash): ?>
    <?php $type = (string) ($flash['type'] ?? 'info'); ?>
    <div class="<?php echo e($styles[$type] ?? 'alert'); ?>"
         role="<?php echo $type === 'error' || $type === 'warning' ? 'alert' : 'status'; ?>">
        <span aria-hidden="true">
            <?php echo View::partial('partials/icon', ['name' => $icons[$type] ?? 'bell', 'size' => 18]); ?>
        </span>
        <span><?php echo e((string) ($flash['message'] ?? '')); ?></span>
    </div>
<?php endforeach; ?>
