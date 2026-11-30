<?php

use App\Core\View;

/**
 * Layout chính của site (header + nội dung + footer + toast).
 *
 * @var string $content HTML đã render từ view trang
 */
$appName = $appName ?? (string) config('app.name', 'Campus Marketplace');
$title = $title ?? $appName;
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <meta name="base-url" content="<?php echo e(url('')); ?>">
    <title><?php echo e($title); ?></title>
    <link rel="icon" href="<?php echo e(asset('img/favicon.svg')); ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?php echo e(asset('css/variables.css')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('css/base.css')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('css/components.css')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('css/layout.css')); ?>">
    <link rel="stylesheet" href="<?php echo e(asset('css/responsive.css')); ?>">
    <?php foreach (($extraStyles ?? []) as $style): ?>
        <link rel="stylesheet" href="<?php echo e(asset((string) $style)); ?>">
    <?php endforeach; ?>
    <?php /* Leaflet và các thư viện CDN khác ghim đúng phiên bản nên truyền URL tuyệt đối, không qua asset(). */ ?>
    <?php foreach (($extraCdnStyles ?? []) as $style): ?>
        <link rel="stylesheet" href="<?php echo e((string) $style); ?>">
    <?php endforeach; ?>
</head>
<body>
<?php echo View::partial('partials/header', [
    'authUser' => $authUser ?? null,
    'currentPath' => $currentPath ?? '/',
    'searchValue' => $searchValue ?? '',
    'notificationCount' => (int) ($notificationCount ?? 0),
    'messageUnread' => (int) ($messageUnread ?? 0),
]); ?>

<main class="page" id="main">
    <div class="container">
        <?php echo $content; ?>
    </div>
</main>

<?php echo View::partial('partials/footer'); ?>
<?php echo View::partial('partials/flash', ['flashes' => $flashes ?? []]); ?>

<script src="<?php echo e(asset('js/app.js')); ?>" defer></script>
<?php if (($authUser ?? null) !== null): ?>
    <?php /* Chuông header cần polling trên mọi trang, không riêng /notifications. */ ?>
    <script src="<?php echo e(asset('js/notifications.js')); ?>" defer></script>
<?php endif; ?>
<?php foreach (($extraScripts ?? []) as $script): ?>
    <script src="<?php echo e(asset((string) $script)); ?>" defer></script>
<?php endforeach; ?>
<?php foreach (($extraCdnScripts ?? []) as $script): ?>
    <script src="<?php echo e((string) $script); ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
