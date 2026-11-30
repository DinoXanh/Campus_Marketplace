<?php

use App\Core\View;
use App\Models\Report;
use App\Services\AdminGrid;

/**
 * Hàng đợi báo cáo /admin/reports.
 *
 * Hai tab dùng hai nguồn khác nhau: "đang mở" đọc v_admin_report_queue (PENDING + REVIEWING, báo cáo
 * trùng đối tượng đẩy lên đầu), "đã xử lý" đọc thẳng bảng reports vì view không chứa RESOLVED/REJECTED.
 * Trang này chỉ có liên kết tới form xử lý ở trang chi tiết - sp_admin_start_review_report và
 * sp_admin_resolve_report đòi kết luận + hành động nên không làm tắt từ bảng danh sách.
 *
 * @var array<int, array<string, mixed>> $items
 * @var int $total
 * @var array<string, int> $statusCounts
 * @var string $scope
 * @var AdminGrid $grid
 * @var string $sortKey
 * @var string $sortDir
 * @var array<string, mixed> $gridQuery
 * @var array<string, mixed> $paginator
 */
$path = '/admin/reports';
$n = static fn (mixed $value): string => number_format((int) $value, 0, ',', '.');
$isOpen = $scope === 'open';
$th = static fn (string $key, string $label): string => View::partial('admin/partials/sort', [
    'grid' => $grid, 'path' => $path, 'query' => $gridQuery, 'key' => $key, 'label' => $label,
    'sort' => $sortKey, 'dir' => $sortDir,
]);
$target = static fn (array $row): string => match ((string) $row['target_type']) {
    'PRODUCT' => 'Bài đăng',
    'USER' => 'Tài khoản',
    default => (string) $row['target_type'],
};
$waiting = static fn (mixed $hours): string => (float) $hours >= 24
    ? number_format((float) $hours / 24, 1, ',', '.') . ' ngày'
    : $n((float) $hours) . ' giờ';
$closedTotal = (int) ($statusCounts['RESOLVED'] ?? 0) + (int) ($statusCounts['REJECTED'] ?? 0);
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Báo cáo vi phạm</h1>
        <p class="page-head-sub">
            <?php echo e($n((int) ($statusCounts['OPEN'] ?? 0))); ?> vụ đang mở, <?php echo e($n($closedTotal)); ?> vụ đã có kết luận.
            Xử lý phải ghi kết luận và hành động, thực hiện ở trang chi tiết.
        </p>
    </div>
    <?php if ($isOpen): ?>
        <a class="btn btn-secondary" href="<?php echo e(url('/admin/reports/export')); ?>">
            Xuất CSV <?php echo e($n(min((int) ($statusCounts['OPEN'] ?? 0), AdminGrid::EXPORT_LIMIT))); ?> dòng báo cáo đang mở
        </a>
    <?php endif; ?>
</div>

<div class="chip-row mb-4">
    <a class="chip<?php echo $isOpen ? ' is-active' : ''; ?>" href="<?php echo e(url($path)); ?>">
        Đang mở · <?php echo e($n((int) ($statusCounts['OPEN'] ?? 0))); ?>
    </a>
    <a class="chip<?php echo $isOpen ? '' : ' is-active'; ?>" href="<?php echo e(url($path . '?scope=closed')); ?>">
        Đã xử lý · <?php echo e($n($closedTotal)); ?>
    </a>
    <?php foreach (['PENDING' => 'Chờ xử lý', 'REVIEWING' => 'Đang xem xét'] as $value => $label): ?>
        <?php if ($isOpen): ?>
            <span class="chip"><?php echo e($label); ?> · <?php echo e($n((int) ($statusCounts[$value] ?? 0))); ?></span>
        <?php endif; ?>
    <?php endforeach; ?>
</div>

<?php if ($items === []): ?>
    <?php echo View::partial('partials/empty_state', [
        'emptyTitle' => $isOpen ? 'Hàng đợi trống' : 'Chưa có báo cáo nào được kết luận',
        'emptyText' => $isOpen
            ? 'Không còn vụ PENDING hay REVIEWING nào - người dùng chưa gửi báo cáo hoặc admin đã xử lý hết.'
            : 'Sau khi bấm "Kết luận" ở trang chi tiết, vụ việc sẽ xuất hiện ở tab này.',
        'emptyIcon' => 'shield',
    ]); ?>
<?php else: ?>
    <div class="table-wrap">
        <table class="table admin-table">
            <thead>
                <tr>
                    <th><?php echo $th('report_id', 'Mã'); ?></th>
                    <th>Đối tượng</th>
                    <th><?php echo $th('reason', 'Lý do'); ?></th>
                    <th>Nội dung</th>
                    <th>Người báo cáo</th>
                    <?php if ($isOpen): ?>
                        <th><?php echo $th('waiting', 'Chờ'); ?></th>
                        <th><?php echo $th('same_target', 'Cùng đối tượng'); ?></th>
                    <?php else: ?>
                        <th>Hành động</th>
                        <th>Người xử lý</th>
                    <?php endif; ?>
                    <th><?php echo $th('status', 'Trạng thái'); ?></th>
                    <th><?php echo $th($isOpen ? 'created_at' : 'resolved_at', $isOpen ? 'Gửi lúc' : 'Kết luận lúc'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $row): ?>
                    <?php $reportId = (int) $row['report_id']; ?>
                    <tr>
                        <td data-label="Mã">
                            <a href="<?php echo e(url('/admin/reports/' . $reportId)); ?>">#<?php echo $reportId; ?></a>
                            <span class="cell-sub"><?php echo e($target($row)); ?></span>
                        </td>
                        <td data-label="Đối tượng">
                            <?php if ((int) ($row['product_id'] ?? 0) > 0): ?>
                                <a href="<?php echo e(url('/admin/products/' . (int) $row['product_id'])); ?>">
                                    <?php echo e((string) $row['product_title']); ?>
                                </a>
                                <span class="cell-sub">bài #<?php echo (int) $row['product_id']; ?></span>
                            <?php elseif ((int) ($row['reported_user_id'] ?? 0) > 0): ?>
                                <a href="<?php echo e(url('/admin/users/' . (int) $row['reported_user_id'])); ?>">
                                    <?php echo e((string) $row['reported_user_name']); ?>
                                </a>
                                <span class="cell-sub">tài khoản #<?php echo (int) $row['reported_user_id']; ?></span>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td data-label="Lý do"><?php echo e(Report::REASON_LABELS[$row['reason']] ?? (string) $row['reason']); ?></td>
                        <td data-label="Nội dung"><?php echo e(trim((string) ($row['description_preview'] ?? '')) === '' ? '—' : (string) $row['description_preview']); ?></td>
                        <td data-label="Người báo cáo">
                            <a href="<?php echo e(url('/admin/users/' . (int) $row['reporter_id'])); ?>">
                                <?php echo e((string) $row['reporter_name']); ?>
                            </a>
                        </td>
                        <?php if ($isOpen): ?>
                            <td data-label="Chờ"><?php echo e($waiting($row['waiting_hours'] ?? 0)); ?></td>
                            <td data-label="Cùng đối tượng">
                                <?php $same = (int) ($row['other_reports_same_target'] ?? 0); ?>
                                <?php echo $same > 0 ? '<span class="badge badge-danger">' . e($n($same)) . ' khác</span>' : '—'; ?>
                            </td>
                        <?php else: ?>
                            <td data-label="Hành động">
                                <?php echo e(Report::ACTION_LABELS[$row['action_taken'] ?? 'NONE'] ?? '—'); ?>
                            </td>
                            <td data-label="Người xử lý">
                                <?php if ((int) ($row['handled_by'] ?? 0) > 0): ?>
                                    <a href="<?php echo e(url('/admin/users/' . (int) $row['handled_by'])); ?>">
                                        <?php echo e((string) ($row['handled_by_name'] ?? ('#' . (int) $row['handled_by']))); ?>
                                    </a>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                        <td data-label="Trạng thái">
                            <span class="badge <?php echo e(Report::STATUS_BADGES[$row['status']] ?? 'badge-muted'); ?>">
                                <?php echo e(Report::STATUS_LABELS[$row['status']] ?? (string) $row['status']); ?>
                            </span>
                        </td>
                        <td data-label="<?php echo $isOpen ? 'Gửi lúc' : 'Kết luận lúc'; ?>">
                            <?php echo e(format_datetime((string) ($isOpen ? $row['created_at'] : ($row['resolved_at'] ?? $row['created_at'])))); ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <p class="text-small mt-4">
        Đã hiển thị <?php echo e((string) ($paginator['from'] ?? 0)); ?>-<?php echo e((string) ($paginator['to'] ?? 0)); ?>
        trong số <?php echo e($n($total)); ?> báo cáo <?php echo $isOpen ? 'đang mở' : 'đã kết luận'; ?>.
    </p>
    <?php echo View::partial('partials/pagination', ['paginator' => $paginator, 'label' => 'báo cáo']); ?>
<?php endif; ?>
