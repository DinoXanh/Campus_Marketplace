<?php

use App\Core\View;

/**
 * Layout riêng của khu vực quản trị: header site (còn chuông + đăng xuất) + sidebar vuông xanh nhạt
 * + khối nội dung. Menu chia ba nhóm theo tính chất công việc.
 *
 * @var string $content
 * @var string $currentPath
 * @var array<string, int> $adminBadges Nhãn bộ đếm góc cho mục menu, vd ['reports' => 3]
 */
$appName = $appName ?? (string) config('app.name', 'Campus Marketplace');
$title = $title ?? ('Quản trị - ' . $appName);
$currentPath = (string) ($currentPath ?? '/admin');
$badges = is_array($adminBadges ?? null) ? $adminBadges : [];

$adminGroups = [
    'Vận hành' => [
        ['label' => 'Tổng quan', 'path' => '/admin', 'icon' => 'box'],
        ['label' => 'Báo cáo chờ xử lý', 'path' => '/admin/reports', 'icon' => 'alert', 'badge' => 'reports'],
        ['label' => 'Hoàn tiền chờ', 'path' => '/admin/refunds', 'icon' => 'wallet', 'badge' => 'refunds'],
        ['label' => 'Giao dịch', 'path' => '/admin/transactions', 'icon' => 'exchange'],
    ],
    'Kho dữ liệu' => [
        ['label' => 'Bài đăng', 'path' => '/admin/products', 'icon' => 'tag'],
        ['label' => 'Người dùng', 'path' => '/admin/users', 'icon' => 'user'],
        ['label' => 'Danh mục', 'path' => '/admin/categories', 'icon' => 'grid'],
    ],
    'Hệ thống' => [
        ['label' => 'Miền email trường', 'path' => '/admin/domains', 'icon' => 'shield'],
        ['label' => 'Điểm hẹn', 'path' => '/admin/meet-points', 'icon' => 'pin'],
        ['label' => 'Cấu hình', 'path' => '/admin/settings', 'icon' => 'settings'],
        ['label' => 'Nhật ký quản trị', 'path' => '/admin/logs', 'icon' => 'clock'],
    ],
];

/** Trang kích hoạt khi đường dẫn hiện tại đúng bằng path, trừ /admin chỉ khớp tuyệt đối. */
$isActive = static function (string $path) use ($currentPath): bool {
    if ($path === '/admin') {
        return $currentPath === '/admin';
    }

    return $currentPath === $path || str_starts_with($currentPath, $path . '/');
};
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
    <?php foreach (($extraCdnStyles ?? []) as $style): ?>
        <link rel="stylesheet" href="<?php echo e((string) $style); ?>">
    <?php endforeach; ?>
</head>
<body class="body-admin">
<?php echo View::partial('partials/header', [
    'authUser' => $authUser ?? null,
    'currentPath' => $currentPath,
    'searchValue' => '',
    'notificationCount' => (int) ($notificationCount ?? 0),
    'messageUnread' => (int) ($messageUnread ?? 0),
]); ?>

<div class="admin-bar">
    <div class="container admin-bar-inner">
        <p class="admin-bar-title">Khu vực quản trị</p>
        <a class="admin-bar-link" href="<?php echo e(url('')); ?>">Về site người dùng</a>
    </div>
</div>

<div class="page page-tight">
    <div class="container admin-shell">
        <aside class="admin-sidebar">
            <p class="admin-sidebar-title">Quản trị</p>
            <?php foreach ($adminGroups as $groupLabel => $items): ?>
                <p class="admin-nav-group"><?php echo e($groupLabel); ?></p>
                <ul class="admin-nav">
                    <?php foreach ($items as $item): ?>
                        <li class="<?php echo $isActive($item['path']) ? 'is-active' : ''; ?>">
                            <a href="<?php echo e(url($item['path'])); ?>">
                                <?php echo View::partial('partials/icon', ['name' => $item['icon'], 'size' => 18]); ?>
                                <span><?php echo e($item['label']); ?></span>
                                <?php $count = (int) ($badges[$item['badge'] ?? ''] ?? 0); ?>
                                <?php if ($count > 0): ?>
                                    <span class="admin-nav-count"><?php echo $count; ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endforeach; ?>
        </aside>

        <section class="admin-main">
            <?php echo $content; ?>
        </section>
    </div>
</div>

<?php echo View::partial('partials/flash', ['flashes' => $flashes ?? []]); ?>

<script src="<?php echo e(asset('js/app.js')); ?>" defer></script>
<script src="<?php echo e(asset('js/notifications.js')); ?>" defer></script>
<script src="<?php echo e(asset('js/admin.js')); ?>" defer></script>
<?php foreach (($extraScripts ?? []) as $script): ?>
    <script src="<?php echo e(asset((string) $script)); ?>" defer></script>
<?php endforeach; ?>
<?php foreach (($extraCdnScripts ?? []) as $script): ?>
    <script src="<?php echo e((string) $script); ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
