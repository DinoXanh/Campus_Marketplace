<?php

use App\Core\View;
use App\Models\Report;

/**
 * Trang "Báo cáo của tôi" (/my/reports, Giai đoạn 6): mọi báo cáo người đang đăng nhập đã gửi,
 * kèm tiến trình xử lý và kết luận của quản trị viên.
 *
 * Trang chỉ ĐỌC bảng reports. Trạng thái do admin đổi qua sp_admin_start_review_report và
 * sp_admin_resolve_report (trigger trg_reports_bu chặn mọi lối khác), còn người báo cáo nhận kết
 * quả qua thông báo REPORT_RESULT - dòng đó liên kết ngược về đây nhờ neo #report-{id}.
 *
 * @var array<int, array<string, mixed>> $items
 * @var int                              $total
 * @var array<string, int>               $statusCounts
 * @var string                           $currentStatus
 * @var array<string, mixed>             $pagination
 */
$items = is_array($items ?? null) ? $items : [];
$total = (int) ($total ?? 0);
$statusCounts = is_array($statusCounts ?? null) ? $statusCounts : [];
$currentStatus = trim((string) ($currentStatus ?? ''));

/** Ba mốc tiến trình, ánh xạ từ trạng thái thật của báo cáo. */
$steps = ['Gửi báo cáo', 'Quản trị viên xem xét', 'Có kết luận'];
$stepReached = static function (string $status): int {
    return match ($status) {
        'PENDING' => 1,
        'REVIEWING' => 2,
        default => 3,
    };
};

$statusUrl = static fn (string $status): string => url('my/reports' . ($status === '' ? '' : '?status=' . $status));
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Báo cáo của tôi</h1>
        <p class="page-head-sub">
            <?php echo $total; ?> báo cáo đã gửi. Mỗi vụ đi qua ba mốc và chỉ quản trị viên đổi được
            trạng thái; khi có kết luận bạn còn nhận được một thông báo riêng.
        </p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e(url('notifications')); ?>">Xem thông báo</a>
</div>

<nav class="chip-row mb-4" aria-label="Lọc theo trạng thái">
    <a class="chip <?php echo $currentStatus === '' ? 'is-active' : ''; ?>"
       href="<?php echo e($statusUrl('')); ?>">Tất cả <span class="tab-count"><?php echo array_sum($statusCounts); ?></span></a>
    <?php foreach (Report::STATUSES as $status): ?>
        <a class="chip <?php echo $currentStatus === $status ? 'is-active' : ''; ?>"
           href="<?php echo e($statusUrl($status)); ?>">
            <?php echo e(Report::STATUS_LABELS[$status]); ?>
            <span class="tab-count"><?php echo (int) ($statusCounts[$status] ?? 0); ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<?php if ($items === []): ?>
    <?php echo View::partial('partials/empty_state', [
        'emptyIcon' => 'alert',
        'emptyTitle' => $currentStatus === '' ? 'Chưa gửi báo cáo nào' : 'Không có báo cáo ở trạng thái này',
        'emptyText' => 'Bạn mở bài đăng hoặc hồ sơ người bán rồi bấm "Báo cáo vi phạm" khi thấy hàng giả, lừa đảo, quấy rối hoặc mặt hàng cấm.',
        'emptyActionLabel' => 'Xem sản phẩm',
        'emptyActionUrl' => 'products',
    ]); ?>
<?php else: ?>
    <div class="report-list">
        <?php foreach ($items as $report): ?>
            <?php
            $reportId = (int) $report['report_id'];
            $status = (string) $report['status'];
            $targetType = (string) $report['target_type'];
            $reached = $stepReached($status);
            $description = trim((string) ($report['description'] ?? ''));
            $note = trim((string) ($report['resolution_note'] ?? ''));
            $action = (string) ($report['action_taken'] ?? 'NONE');
            $evidence = Report::evidenceOf($report['evidence_urls'] ?? null);
            $targetId = $targetType === 'USER' ? (int) ($report['reported_user_id'] ?? 0) : (int) ($report['product_id'] ?? 0);
            $targetName = $targetType === 'USER'
                ? (string) ($report['reported_user_name'] ?? 'Tài khoản đã bị xóa')
                : (string) ($report['product_title'] ?? 'Bài đăng đã bị xóa');
            ?>
            <article class="card report-card" id="report-<?php echo $reportId; ?>">
                <div class="card-header">
                    <h2 class="card-title">
                        Báo cáo #<?php echo $reportId; ?>
                        <span class="badge <?php echo e(Report::STATUS_BADGES[$status] ?? 'badge-muted'); ?>">
                            <?php echo e(Report::STATUS_LABELS[$status] ?? $status); ?>
                        </span>
                    </h2>
                    <ol class="report-steps" aria-label="Tiến trình xử lý">
                        <?php foreach ($steps as $index => $step): ?>
                            <li class="report-step <?php echo $index < $reached ? 'is-done' : ''; ?>">
                                <?php echo e($step); ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </div>

                <div class="card-body">
                    <dl class="kv">
                        <dt>Đối tượng</dt>
                        <dd>
                            <span class="badge badge-muted"><?php echo e(Report::TARGET_LABELS[$targetType] ?? $targetType); ?></span>
                            <?php if ($targetId > 0): ?>
                                <a href="<?php echo e(url(($targetType === 'USER' ? 'users/' : 'products/') . $targetId)); ?>">
                                    <?php echo e($targetName); ?>
                                </a>
                            <?php else: ?>
                                <?php echo e($targetName); ?>
                            <?php endif; ?>
                        </dd>

                        <dt>Lý do</dt>
                        <dd><?php echo e(Report::REASON_LABELS[(string) $report['reason']] ?? (string) $report['reason']); ?></dd>

                        <?php if ($description !== ''): ?>
                            <dt>Mô tả của bạn</dt>
                            <dd><?php echo nl2br(e($description)); ?></dd>
                        <?php endif; ?>

                        <?php if ($evidence !== []): ?>
                            <dt>Ảnh bằng chứng</dt>
                            <dd>
                                <div class="report-evidence">
                                    <?php foreach ($evidence as $path): ?>
                                        <a href="<?php echo e(url($path)); ?>" target="_blank" rel="noopener noreferrer">
                                            <img src="<?php echo e(url($path)); ?>" alt="Ảnh bằng chứng báo cáo #<?php echo $reportId; ?>" loading="lazy">
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </dd>
                        <?php endif; ?>

                        <dt>Gửi lúc</dt>
                        <dd><?php echo e(format_datetime((string) $report['created_at'])); ?></dd>

                        <?php if ($report['resolved_at'] !== null): ?>
                            <dt>Kết luận</dt>
                            <dd>
                                <?php echo e(Report::ACTION_LABELS[$action] ?? $action); ?>
                                <span class="text-small text-muted">· <?php echo e(format_datetime((string) $report['resolved_at'])); ?></span>
                                <?php if ($note !== ''): ?>
                                    <div class="report-note"><?php echo nl2br(e($note)); ?></div>
                                <?php endif; ?>
                            </dd>
                        <?php elseif ($status === 'PENDING'): ?>
                            <dt>Trạng thái</dt>
                            <dd class="text-muted">Chưa tới lượt quản trị viên xem; bạn không cần gửi trùng báo cáo.</dd>
                        <?php else: ?>
                            <dt>Trạng thái</dt>
                            <dd class="text-muted">Đang được xem xét.</dd>
                        <?php endif; ?>
                    </dl>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <?php echo View::partial('partials/pagination', ['paginator' => $pagination ?? [], 'label' => 'báo cáo']); ?>
<?php endif; ?>
