<?php

use App\Core\Auth;
use App\Core\View;

/** @var array<string, mixed>|null $authUser */
$user = $authUser ?? null;
$currentPath = $currentPath ?? '/';
$notificationCount = (int) ($notificationCount ?? 0);
$messageUnread = (int) ($messageUnread ?? 0);

$navItems = [
    ['label' => 'Trang chủ', 'path' => '/', 'icon' => 'home'],
    ['label' => 'Sản phẩm', 'path' => '/products', 'icon' => 'tag'],
    ['label' => 'Tin nhắn', 'path' => '/chat', 'icon' => 'chat', 'badge' => $messageUnread],
    ['label' => 'Giao dịch', 'path' => '/my/transactions', 'icon' => 'exchange'],
];
?>
<header class="site-header">
    <div class="container site-header-inner">
        <button type="button" class="nav-toggle" data-nav-toggle aria-controls="main-nav" aria-expanded="false" aria-label="Mở menu">
            <?php echo View::partial('partials/icon', ['name' => 'menu', 'size' => 20]); ?>
        </button>

        <a class="brand" href="<?php echo e(url('/')); ?>">
            <span class="brand-mark" aria-hidden="true">CM</span>
            <span class="brand-text">
                Campus Marketplace
                <span class="brand-sub">Đồ cũ trong trường</span>
            </span>
        </a>

        <form class="header-search" method="get" action="<?php echo e(url('/products')); ?>" role="search">
            <label class="sr-only" for="site-search">Tìm sản phẩm</label>
            <input class="input" id="site-search" type="search" name="q" maxlength="200"
                   placeholder="Tìm sách, xe đạp, laptop..." value="<?php echo e($searchValue ?? ''); ?>">
            <button class="btn btn-primary" type="submit" aria-label="Tìm kiếm">
                <?php echo View::partial('partials/icon', ['name' => 'search', 'size' => 18]); ?>
            </button>
        </form>

        <div class="header-actions">
            <nav class="main-nav" id="main-nav" data-main-nav>
                <?php foreach ($navItems as $item): ?>
                    <a class="nav-link <?php echo $item['path'] === $currentPath ? 'is-active' : ''; ?>"
                       href="<?php echo e(url(ltrim($item['path'], '/'))); ?>">
                        <?php echo View::partial('partials/icon', ['name' => $item['icon'], 'size' => 18]); ?>
                        <span><?php echo e($item['label']); ?></span>
                        <?php if (isset($item['badge'])): ?>
                            <span class="nav-badge" data-message-unread-badge
                                  <?php echo (int) $item['badge'] > 0 ? '' : 'hidden'; ?>><?php echo (int) $item['badge']; ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>

                <?php if ($user !== null && Auth::isAdmin()): ?>
                    <a class="nav-link" href="<?php echo e(url('admin')); ?>">
                        <?php echo View::partial('partials/icon', ['name' => 'shield', 'size' => 18]); ?>
                        <span>Quản trị</span>
                    </a>
                <?php endif; ?>

                <?php if ($user === null): ?>
                    <div class="nav-auth">
                        <a class="btn btn-secondary" href="<?php echo e(url('login')); ?>">Đăng nhập</a>
                        <a class="btn btn-primary" href="<?php echo e(url('register')); ?>">Đăng ký</a>
                    </div>
                <?php endif; ?>
            </nav>

            <?php if ($user !== null): ?>
                <a class="icon-btn" href="<?php echo e(url('notifications')); ?>"
                   aria-label="Thông báo<?php echo $notificationCount > 0 ? ': ' . $notificationCount . ' tin chưa đọc' : ''; ?>">
                    <?php echo View::partial('partials/icon', ['name' => 'bell', 'size' => 18]); ?>
                    <span class="icon-badge" data-notification-count <?php echo $notificationCount > 0 ? '' : 'hidden'; ?>><?php echo $notificationCount; ?></span>
                </a>
            <?php endif; ?>

            <?php if ($user !== null): ?>
                <div class="dropdown" data-dropdown>
                    <button type="button" class="user-chip" data-dropdown-toggle aria-expanded="false">
                        <?php echo View::partial('partials/avatar', [
                            'avatarPath' => (string) ($user['avatar_url'] ?? ''),
                            'name' => (string) ($user['full_name'] ?? ''),
                            'size' => 'avatar-sm',
                        ]); ?>
                        <span class="user-chip-name"><?php echo e(mb_substr(trim((string) $user['full_name']), 0, 18)); ?></span>
                        <?php echo View::partial('partials/icon', ['name' => 'chevron-down', 'size' => 16]); ?>
                    </button>
                    <ul class="dropdown-menu" data-dropdown-menu hidden>
                        <li><a class="dropdown-item" href="<?php echo e(url('profile')); ?>">Hồ sơ của tôi</a></li>
                        <li><a class="dropdown-item" href="<?php echo e(url('my/products')); ?>">Bài đăng của tôi</a></li>
                        <li><a class="dropdown-item" href="<?php echo e(url('my/transactions')); ?>">Giao dịch của tôi</a></li>
                        <li><a class="dropdown-item" href="<?php echo e(url('my/favorites')); ?>">Sản phẩm đã lưu</a></li>
                        <li><div class="dropdown-divider"></div></li>
                        <li><p class="dropdown-label">Theo dõi &amp; lịch sử</p></li>
                        <li><a class="dropdown-item" href="<?php echo e(url('my/reports')); ?>">Báo cáo của tôi</a></li>
                        <li><a class="dropdown-item" href="<?php echo e(url('my/following')); ?>">Người bán đang theo dõi</a></li>
                        <li><a class="dropdown-item" href="<?php echo e(url('my/viewed')); ?>">Sản phẩm đã xem</a></li>
                        <li><a class="dropdown-item" href="<?php echo e(url('my/searches')); ?>">Tìm kiếm gần đây</a></li>
                        <li><div class="dropdown-divider"></div></li>
                        <li>
                            <form method="post" action="<?php echo e(url('logout')); ?>">
                                <?php echo csrf_field(); ?>
                                <button type="submit" class="dropdown-item dropdown-item-btn">Đăng xuất</button>
                            </form>
                        </li>
                    </ul>
                </div>
            <?php else: ?>
                <a class="btn btn-secondary" href="<?php echo e(url('login')); ?>">Đăng nhập</a>
                <a class="btn btn-primary" href="<?php echo e(url('register')); ?>">Đăng ký</a>
            <?php endif; ?>
        </div>
    </div>
</header>
