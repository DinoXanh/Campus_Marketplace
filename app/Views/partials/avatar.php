<?php

/**
 * Avatar vuông theo design system: hiện ảnh nếu có đường dẫn, ngược lại hiển thị chữ cái đầu.
 *
 * @var string|null $avatarPath đường dẫn trong cột avatar_url
 * @var string      $name       họ tên (lấy chữ cái đầu)
 * @var string      $size       'avatar-sm' | '' | 'avatar-lg'
 */
$avatarPath = trim((string) ($avatarPath ?? ''));
$size = (string) ($size ?? '');
$name = trim((string) ($name ?? '?'));
?>
<?php if ($avatarPath !== ''): ?>
    <img class="avatar <?php echo e($size); ?>" src="<?php echo e(avatar_url($avatarPath)); ?>"
         alt="Ảnh đại diện của <?php echo e($name); ?>">
<?php else: ?>
    <span class="avatar <?php echo e($size); ?>" aria-hidden="true">
        <?php echo e($name === '' ? '?' : mb_strtoupper(mb_substr($name, 0, 1))); ?>
    </span>
<?php endif; ?>
