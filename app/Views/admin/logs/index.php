<?php

use App\Core\View;
use App\Models\AdminLog;
use App\Services\AdminGrid;

/**
 * /admin/logs - nhật ký thao tác quản trị, CHỈ ĐỌC.
 *
 * trg_admin_logs_bu và trg_admin_logs_bd chặn UPDATE/DELETE bằng thông báo tiếng Việt nên không có route
 * POST nào cho bảng này; muốn ghi thêm thì phải làm một thao tác thật (khóa tài khoản, ẩn bài, đổi cấu
 * hình). Bộ lọc khớp đúng cột có index: admin_id + created_at và action + created_at.
 *
 * @var array<int, array<string, mixed>> $items
 * @var int $total
 * @var array<int, array<string, mixed>> $actors
 * @var array<string, string> $actions
 * @var array<string, mixed> $filters
 * @var AdminGrid $grid
 * @var string $sortKey
 * @var string $sortDir
 * @var array<string, mixed> $gridQuery
 * @var array<string, mixed> $paginator
 */
$path = '/admin/logs';
$n = static fn (mixed $value): string => number_format((int) $value, 0, ',', '.');
$q = static fn (array $extra = []): string => url($path) . '?' . http_build_query($gridQuery + $extra);
$export = static fn (): string => url($path . '/export') . ($gridQuery === [] ? '' : '?' . http_build_query($gridQuery));
$th = static fn (string $key, string $label): string => View::partial('admin/partials/sort', [
    'grid' => $grid, 'path' => $path, 'query' => $gridQuery, 'key' => $key, 'label' => $label,
    'sort' => $sortKey, 'dir' => $sortDir,
]);
$target = static function (array $row): string {
    $type = (string) ($row['target_type'] ?? '');
    $id = (int) ($row['target_id'] ?? 0);
    $reportId = (int) ($row['report_id'] ?? 0);
    $link = static fn (string $label, string $href): string =>
        '<a href="' . e(url($href)) . '">' . e($label) . '</a>';

    if ($type === 'USER' && $id > 0) {
        return $link('Tài khoản #' . $id, '/admin/users/' . $id);
    }

    if ($type === 'PRODUCT' && $id > 0) {
        return $link('Bài đăng #' . $id, '/admin/products/' . $id);
    }

    if ($type === 'REPORT' && $id > 0) {
        return $link('Báo cáo #' . $id, '/admin/reports/' . $id);
    }

    if ($type === 'CATEGORY') {
        return $link('Danh mục' . ($id > 0 ? ' #' . $id : ''), '/admin/categories');
    }

    if ($type === 'DOMAIN') {
        return $link('Tên miền trường' . ($id > 0 ? ' #' . $id : ''), '/admin/domains');
    }

    if ($type === 'MEETING_POINT') {
        return $link('Điểm hẹn' . ($id > 0 ? ' #' . $id : ''), '/admin/meet-points');
    }

    if ($type === 'SETTING') {
        return $link('Cấu hình hệ thống', '/admin/settings');
    }

    if ($type === '' && $reportId > 0) {
        return $link('Báo cáo #' . $reportId, '/admin/reports/' . $reportId);
    }

    return e($type === '' ? '—' : $type . ($id > 0 ? ' #' . $id : ''));
};
$selectedAction = (string) ($filters['action'] ?? '');
$selectedAdmin = (string) ($filters['admin'] ?? '');
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Nhật ký quản trị</h1>
        <p class="page-head-sub">
            <?php echo e($n($total)); ?> dòng. Bảng chỉ cho ghi thêm: mọi sửa hay xóa đều bị trigger chặn,
            nên trang này không có nút thao tác nào.
        </p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e($export()); ?>">Xuất CSV <?php echo e($n(min($total, AdminGrid::EXPORT_LIMIT))); ?> dòng</a>
</div>

<form class="admin-toolbar" method="get" action="<?php echo e(url($path)); ?>">
    <label class="field">
        <span>Quản trị viên</span>
        <select class="select" name="admin">
            <option value="">Mọi admin</option>
            <?php foreach ($actors as $actor): ?>
                <?php $actorId = (string) (int) $actor['admin_id']; ?>
                <option value="<?php echo e($actorId); ?>"<?php echo $selectedAdmin === $actorId ? ' selected' : ''; ?>>
                    <?php echo e((string) ($actor['admin_name'] ?? ('Tài khoản #' . $actorId))); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="field">
        <span>Hành động</span>
        <select class="select" name="action">
            <option value="">Mọi hành động</option>
            <?php foreach ($actions as $value => $label): ?>
                <option value="<?php echo e($value); ?>"<?php echo $selectedAction === $value ? ' selected' : ''; ?>>
                    <?php echo e($label); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="field">
        <span>Từ ngày</span>
        <input class="input" type="date" name="from" value="<?php echo e((string) ($filters['from'] ?? '')); ?>">
    </label>
    <label class="field">
        <span>Đến ngày</span>
        <input class="input" type="date" name="to" value="<?php echo e((string) ($filters['to'] ?? '')); ?>">
    </label>
    <button class="btn btn-primary" type="submit">Lọc</button>
    <?php if ($gridQuery !== []): ?>
        <a class="btn btn-ghost" href="<?php echo e(url($path)); ?>">Xóa lọc</a>
    <?php endif; ?>
</form>

<?php if ($items === []): ?>
    <?php echo View::partial('partials/empty_state', [
        'emptyTitle' => 'Chưa có dòng nhật ký nào khớp bộ lọc',
        'emptyText' => 'Thử bỏ điều kiện ngày, hoặc chọn hành động khác trong danh sách.',
        'emptyIcon' => 'shield',
    ]); ?>
<?php else: ?>
    <div class="table-wrap">
        <table class="table admin-table">
            <thead>
                <tr>
                    <th><?php echo $th('created_at', 'Thời điểm'); ?></th>
                    <th><?php echo $th('admin', 'Quản trị viên'); ?></th>
                    <th><?php echo $th('action', 'Hành động'); ?></th>
                    <th><?php echo $th('target', 'Đối tượng'); ?></th>
                    <th>Chi tiết</th>
                    <th>IP</th>
                    <th><?php echo $th('log_id', 'Mã'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $row): ?>
                    <tr>
                        <td data-label="Thời điểm"><?php echo e(format_datetime((string) $row['created_at'])); ?></td>
                        <td data-label="Quản trị viên">
                            <?php if ((int) ($row['admin_id'] ?? 0) > 0): ?>
                                <a href="<?php echo e(url('/admin/users/' . (int) $row['admin_id'])); ?>">
                                    <?php echo e((string) ($row['admin_name'] ?? ('#' . (int) $row['admin_id']))); ?>
                                </a>
                            <?php else: ?>
                                <span class="text-muted">Hệ thống</span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Hành động">
                            <?php echo e(AdminLog::ACTION_LABELS[$row['action']] ?? (string) $row['action']); ?>
                            <?php if ((int) ($row['report_id'] ?? 0) > 0): ?>
                                <span class="cell-sub">báo cáo #<?php echo (int) $row['report_id']; ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Đối tượng"><?php echo $target($row); ?></td>
                        <td data-label="Chi tiết"><?php echo e(AdminLog::detailText($row) === '' ? '—' : AdminLog::detailText($row)); ?></td>
                        <td data-label="IP"><?php echo e(trim((string) ($row['ip_address'] ?? '')) === '' ? '—' : (string) $row['ip_address']); ?></td>
                        <td data-label="Mã">#<?php echo (int) $row['log_id']; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <p class="text-small mt-4">
        Đã hiển thị <?php echo e((string) ($paginator['from'] ?? 0)); ?>-<?php echo e((string) ($paginator['to'] ?? 0)); ?>
        trong số <?php echo e($n($total)); ?> dòng nhật ký.
    </p>
    <?php echo View::partial('partials/pagination', ['paginator' => $paginator, 'label' => 'dòng nhật ký']); ?>
<?php endif; ?>
