<?php

use App\Core\View;
use App\Models\Transaction;
use App\Services\AdminGrid;

/**
 * /admin/transactions — bảng giao dịch CHỈ ĐỌC.
 *
 * Không có nút sửa ở bất kỳ đâu: đề bài cấm admin sửa tùy ý giao dịch đã hoàn thành và DB cũng không có
 * thủ tục nào cho việc đó. Giá trị hiển thị lấy từ v_transaction_detail nên trùng với trang
 * "Giao dịch của tôi" của người dùng; ô tổng giá trị áp dụng đúng bộ lọc đang dùng.
 *
 * @var array<int, array<string, mixed>> $items
 * @var int $total
 * @var string $sum
 * @var array<string, int> $statusCounts
 * @var array<string, mixed> $filters
 * @var AdminGrid $grid
 * @var string $sortKey
 * @var string $sortDir
 * @var array<string, mixed> $gridQuery
 * @var array<string, mixed> $paginator
 */
$path = '/admin/transactions';
$n = static fn (mixed $value): string => number_format((int) $value, 0, ',', '.');
$q = static fn (array $extra = []): string => url($path) . '?' . http_build_query($gridQuery + $extra);
$export = static fn (): string => url($path . '/export') . ($gridQuery === [] ? '' : '?' . http_build_query($gridQuery));
$th = static fn (string $key, string $label): string => View::partial('admin/partials/sort', [
    'grid' => $grid, 'path' => $path, 'query' => $gridQuery, 'key' => $key, 'label' => $label,
    'sort' => $sortKey, 'dir' => $sortDir,
]);
$status = strtoupper((string) ($filters['status'] ?? ''));
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Giao dịch</h1>
        <p class="page-head-sub"><?php echo e($n($total)); ?> giao dịch khớp bộ lọc · tổng giá chốt <?php echo e(money($sum)); ?>.</p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e($export()); ?>">Xuất CSV <?php echo e($n(min($total, AdminGrid::EXPORT_LIMIT))); ?> dòng</a>
</div>

<div class="chip-row mb-4">
    <a class="chip<?php echo $status === '' ? ' is-active' : ''; ?>" href="<?php echo e(url($path)); ?>">
        Tất cả · <?php echo e($n((int) ($statusCounts['ALL'] ?? 0))); ?>
    </a>
    <?php foreach (Transaction::STATUS_LABELS as $value => $label): ?>
        <a class="chip<?php echo $status === $value ? ' is-active' : ''; ?>" href="<?php echo e($q(['status' => $value])); ?>">
            <?php echo e($label); ?> · <?php echo e($n((int) ($statusCounts[$value] ?? 0))); ?>
        </a>
    <?php endforeach; ?>
</div>

<form class="admin-toolbar" method="get" action="<?php echo e(url($path)); ?>">
    <label class="field">
        <span>Tìm kiếm</span>
        <input class="input" type="search" name="q" value="<?php echo e((string) ($filters['q'] ?? '')); ?>"
               placeholder="mã đơn, tên bài, người mua hoặc người bán">
    </label>
    <label class="field">
        <span>Trạng thái</span>
        <select class="select" name="status">
            <option value="">Mọi trạng thái</option>
            <?php foreach (Transaction::STATUS_LABELS as $value => $label): ?>
                <option value="<?php echo e($value); ?>"<?php echo $status === $value ? ' selected' : ''; ?>><?php echo e($label); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="field">
        <span>Phương thức</span>
        <select class="select" name="method">
            <option value="">Mọi phương thức</option>
            <?php foreach (Transaction::METHODS as $value): ?>
                <option value="<?php echo e($value); ?>"<?php echo strtoupper((string) ($filters['method'] ?? '')) === $value ? ' selected' : ''; ?>>
                    <?php echo e(Transaction::METHOD_LABELS[$value]); ?>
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
        'emptyTitle' => 'Không có giao dịch nào khớp bộ lọc',
        'emptyText' => 'Thử bỏ điều kiện ngày hoặc chọn trạng thái khác.',
        'emptyIcon' => 'exchange',
    ]); ?>
<?php else: ?>
    <div class="table-wrap">
        <table class="table admin-table">
            <thead>
                <tr>
                    <th><?php echo $th('code', 'Mã đơn'); ?></th>
                    <th><?php echo $th('status', 'Trạng thái'); ?></th>
                    <th>Bài đăng</th>
                    <th><?php echo $th('buyer', 'Người mua'); ?></th>
                    <th><?php echo $th('seller', 'Người bán'); ?></th>
                    <th><?php echo $th('price', 'Giá chốt'); ?></th>
                    <th>Thanh toán</th>
                    <th><?php echo $th('requested_at', 'Khởi tạo'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $row): ?>
                    <tr>
                        <td data-label="Mã đơn">
                            <a href="<?php echo e(url('/admin/transactions/' . (int) $row['transaction_id'])); ?>">
                                <?php echo e((string) $row['transaction_code']); ?>
                            </a>
                            <span class="cell-sub"><?php echo e(Transaction::METHOD_SHORT[$row['payment_method']] ?? (string) $row['payment_method']); ?></span>
                        </td>
                        <td data-label="Trạng thái">
                            <span class="badge <?php echo e(Transaction::STATUS_BADGES[$row['status']] ?? 'badge-muted'); ?>">
                                <?php echo e(Transaction::STATUS_LABELS[$row['status']] ?? (string) $row['status']); ?>
                            </span>
                            <?php if ($row['cancelled_at'] !== null): ?>
                                <span class="cell-sub">Hủy: <?php echo e((string) $row['cancel_reason']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Bài đăng">
                            <a href="<?php echo e(url('/admin/products/' . (int) $row['product_id'])); ?>"><?php echo e((string) $row['product_title']); ?></a>
                            <?php if (trim((string) ($row['meeting_point_name'] ?? '')) !== ''): ?>
                                <span class="cell-sub"><?php echo e((string) $row['meeting_point_name']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Người mua"><a href="<?php echo e(url('/admin/users/' . (int) $row['buyer_id'])); ?>"><?php echo e((string) $row['buyer_name']); ?></a></td>
                        <td data-label="Người bán"><a href="<?php echo e(url('/admin/users/' . (int) $row['seller_id'])); ?>"><?php echo e((string) $row['seller_name']); ?></a></td>
                        <td data-label="Giá chốt">
                            <?php echo e(money((string) $row['agreed_price'])); ?>
                            <?php if ((string) $row['listed_price'] !== (string) $row['agreed_price']): ?>
                                <span class="cell-sub">niêm yết <?php echo e(money((string) $row['listed_price'])); ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Thanh toán"><?php echo e((string) ($row['payment_status'] ?? '—')); ?></td>
                        <td data-label="Khởi tạo"><?php echo e(format_datetime((string) $row['requested_at'])); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <p class="text-small mt-4">Đã hiển thị <?php echo e((string) ($paginator['from'] ?? 0)); ?>-<?php echo e((string) ($paginator['to'] ?? 0)); ?> trong số <?php echo e($n($total)); ?> giao dịch.</p>
    <?php echo View::partial('partials/pagination', ['paginator' => $paginator, 'label' => 'giao dịch']); ?>
<?php endif; ?>
