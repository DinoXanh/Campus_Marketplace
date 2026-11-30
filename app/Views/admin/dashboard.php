<?php

use App\Core\View;

/**
 * Trang tổng quan /admin.
 *
 * Số liệu đọc thẳng từ view DB nên luôn khớp với truy vấn COUNT trực tiếp; mỗi thẻ có link
 * đưa admin tới đúng trang nghiệp vụ. Biểu đồ vẽ server-side, không cần JavaScript.
 *
 * @var array<string, mixed> $snapshot
 * @var array<string, mixed> $windows
 * @var int $days
 * @var array<int, array<string, mixed>> $series
 */
$n = static fn (mixed $value): string => number_format((int) $value, 0, ',', '.');
$p = static fn (string $path, array $query = []): string => url($path) . ($query === [] ? '' : '?' . http_build_query($query));

$usersTotal = (int) ($snapshot['users_total'] ?? 0);
$reportsOpen = (int) ($snapshot['reports_pending'] ?? 0) + (int) ($snapshot['reports_reviewing'] ?? 0);
$refundsPending = (int) ($snapshot['refunds_pending'] ?? 0);
$gmvCompleted = (string) ($snapshot['gmv_completed'] ?? '0');

$stats = [
    ['label' => 'Tài khoản', 'value' => $n($usersTotal),
        'hint' => 'Hoạt động ' . $n($snapshot['users_active'] ?? 0) . ' · khóa ' . $n($snapshot['users_locked'] ?? 0),
        'href' => '/admin/users'],
    ['label' => 'Bài đang bán', 'value' => $n($snapshot['products_selling'] ?? 0),
        'hint' => 'Đã bán ' . $n($snapshot['products_sold'] ?? 0) . ' · ẩn ' . $n($snapshot['products_hidden'] ?? 0),
        'href' => '/admin/products'],
    ['label' => 'Giao dịch hôm nay', 'value' => $n($windows['today_count'] ?? 0),
        'hint' => 'Doanh thu hoàn tất ' . money((string) ($windows['today_gmv'] ?? '0')),
        'href' => '/admin/transactions'],
    ['label' => 'Giao dịch tháng này', 'value' => $n($windows['month_count'] ?? 0),
        'hint' => 'Doanh thu hoàn tất ' . money($gmvCompleted) . ' (lũy kế)',
        'href' => '/admin/transactions'],
    ['label' => 'Báo cáo đang mở', 'value' => $n($reportsOpen),
        'hint' => 'Chờ xử lý ' . $n($snapshot['reports_pending'] ?? 0) . ' · đang xem ' . $n($snapshot['reports_reviewing'] ?? 0),
        'href' => '/admin/reports'],
    ['label' => 'Hoàn tiền chờ', 'value' => $n($refundsPending),
        'hint' => 'Khoản PAID của giao dịch CANCELLED',
        'href' => '/admin/refunds'],
];
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Tổng quan quản trị</h1>
        <p class="page-head-sub">Nguồn số liệu: v_admin_dashboard, v_admin_daily_stats, v_pending_refunds. Trang chỉ đọc.</p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e(url('/')); ?>">Về site người dùng</a>
</div>

<div class="stat-grid-6 mb-5">
    <?php foreach ($stats as $stat): ?>
        <a class="stat" href="<?php echo e($p($stat['href'])); ?>">
            <p class="stat-label"><?php echo e($stat['label']); ?></p>
            <p class="stat-value"><?php echo e($stat['value']); ?></p>
            <p class="stat-hint"><?php echo e($stat['hint']); ?></p>
        </a>
    <?php endforeach; ?>
</div>

<div class="admin-panel">
    <div class="admin-panel-head">
        <h2 class="admin-panel-title">Giao dịch hoàn thành theo ngày</h2>
        <div class="chip-row">
            <?php foreach ([7, 14, 30] as $option): ?>
                <a class="chip<?php echo $option === $days ? ' is-active' : ''; ?>"
                   href="<?php echo e($p('/admin', ['days' => $option])); ?>">
                    <?php echo $option; ?> ngày
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="admin-panel-body">
        <?php echo View::partial('admin/partials/chart', ['series' => $series, 'valueLabel' => 'giao dịch hoàn thành']); ?>
    </div>
</div>

<div class="grid-2">
    <div class="admin-panel">
        <div class="admin-panel-head"><h2 class="admin-panel-title">Tài khoản</h2></div>
        <div class="admin-panel-body">
            <dl class="admin-detail">
                <dt>Hoạt động</dt><dd><?php echo e($n($snapshot['users_active'] ?? 0)); ?></dd>
                <dt>Chưa xác minh email</dt><dd><?php echo e($n($snapshot['users_unverified'] ?? 0)); ?></dd>
                <dt>Đang bị khóa</dt><dd><a href="<?php echo e($p('/admin/users', ['status' => 'LOCKED'])); ?>"><?php echo e($n($snapshot['users_locked'] ?? 0)); ?></a></dd>
                <dt>Mới 7 ngày</dt><dd><?php echo e($n($snapshot['users_new_7d'] ?? 0)); ?></dd>
                <dt>Mới hôm nay</dt><dd><?php echo e($n($windows['users_today'] ?? 0)); ?></dd>
            </dl>
        </div>
    </div>

    <div class="admin-panel">
        <div class="admin-panel-head"><h2 class="admin-panel-title">Bài đăng</h2></div>
        <div class="admin-panel-body">
            <dl class="admin-detail">
                <dt>Đang bán</dt><dd><a href="<?php echo e($p('/admin/products', ['status' => 'SELLING'])); ?>"><?php echo e($n($snapshot['products_selling'] ?? 0)); ?></a></dd>
                <dt>Đang giữ chỗ</dt><dd><a href="<?php echo e($p('/admin/products', ['status' => 'RESERVED'])); ?>"><?php echo e($n($snapshot['products_reserved'] ?? 0)); ?></a></dd>
                <dt>Đã bán</dt><dd><?php echo e($n($snapshot['products_sold'] ?? 0)); ?></dd>
                <dt>Đang ẩn</dt><dd><a href="<?php echo e($p('/admin/products', ['status' => 'HIDDEN'])); ?>"><?php echo e($n($snapshot['products_hidden'] ?? 0)); ?></a></dd>
                <dt>Tạo mới hôm nay</dt><dd><?php echo e($n($windows['products_today'] ?? 0)); ?></dd>
            </dl>
        </div>
    </div>

    <div class="admin-panel">
        <div class="admin-panel-head"><h2 class="admin-panel-title">Giao dịch</h2></div>
        <div class="admin-panel-body">
            <dl class="admin-detail">
                <dt>Chờ xác nhận</dt><dd><a href="<?php echo e($p('/admin/transactions', ['status' => 'PENDING'])); ?>"><?php echo e($n($snapshot['tx_pending'] ?? 0)); ?></a></dd>
                <dt>Đang tiến hành</dt><dd><a href="<?php echo e($p('/admin/transactions', ['status' => 'IN_PROGRESS'])); ?>"><?php echo e($n($snapshot['tx_in_progress'] ?? 0)); ?></a></dd>
                <dt>Hoàn thành</dt><dd><?php echo e($n($snapshot['tx_completed'] ?? 0)); ?></dd>
                <dt>Đã hủy</dt><dd><?php echo e($n($snapshot['tx_cancelled'] ?? 0)); ?></dd>
                <dt>Doanh thu hoàn tất</dt><dd><?php echo e(money($gmvCompleted)); ?></dd>
            </dl>
        </div>
    </div>

    <div class="admin-panel">
        <div class="admin-panel-head"><h2 class="admin-panel-title">Việc cần làm</h2></div>
        <div class="admin-panel-body">
            <ul class="mb-0">
                <li>
                    <a href="<?php echo e($p('/admin/reports')); ?>">Hàng đợi báo cáo</a>
                    <?php if ($reportsOpen > 0): ?><span class="badge badge-warning"><?php echo e($n($reportsOpen)); ?></span><?php endif; ?>
                </li>
                <li>
                    <a href="<?php echo e($p('/admin/refunds')); ?>">Hoàn tiền chờ duyệt</a>
                    <?php if ($refundsPending > 0): ?><span class="badge badge-warning"><?php echo e($n($refundsPending)); ?></span><?php endif; ?>
                </li>
                <li><a href="<?php echo e($p('/admin/logs')); ?>">Nhật ký quản trị</a> — chỉ đọc, không sửa được</li>
                <li><a href="<?php echo e($p('/admin/settings')); ?>">Cấu hình hệ thống</a> — hạn giờ xác nhận, số giờ gia hạn…</li>
            </ul>
        </div>
    </div>
</div>
