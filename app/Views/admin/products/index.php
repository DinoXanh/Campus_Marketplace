<?php

use App\Core\View;
use App\Models\Category;
use App\Models\Product;
use App\Services\AdminGrid;

/**
 * Bảng bài đăng /admin/products: xem cả bài đang ẩn, hết hạn và xóa mềm (điều v_product_listing không trả).
 *
 * Lọc "flag" tách riêng bài admin đang ẩn và bài đã xóa mềm; form ẩn bài có ô lý do bắt buộc nên đặt ở
 * trang chi tiết, tại đây chỉ mở nhanh bài cần xem.
 *
 * @var array<int, array<string, mixed>> $items
 * @var int $total
 * @var array<int, array<string, mixed>> $categories
 * @var array<string, mixed> $filters
 * @var AdminGrid $grid
 * @var string $sortKey
 * @var string $sortDir
 * @var array<string, mixed> $gridQuery
 * @var array<string, mixed> $paginator
 */
$path = '/admin/products';
$n = static fn (mixed $value): string => number_format((int) $value, 0, ',', '.');
$q = static fn (array $extra = []): string => url($path) . '?' . http_build_query($gridQuery + $extra);
$export = static fn (): string => url($path . '/export') . ($gridQuery === [] ? '' : '?' . http_build_query($gridQuery));
$th = static fn (string $key, string $label): string => View::partial('admin/partials/sort', [
    'grid' => $grid, 'path' => $path, 'query' => $gridQuery, 'key' => $key, 'label' => $label,
    'sort' => $sortKey, 'dir' => $sortDir,
]);
$status = strtoupper((string) ($filters['status'] ?? ''));
$flag = strtoupper((string) ($filters['flag'] ?? ''));
$rootCategories = array_values(array_filter($categories, static fn (array $row): bool => trim((string) ($row['parent_name'] ?? '')) === ''));
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Bài đăng</h1>
        <p class="page-head-sub"><?php echo e($n($total)); ?> kết quả, tính cả bài đang ẩn và đã xóa mềm.</p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e($export()); ?>">Xuất CSV <?php echo e($n(min($total, AdminGrid::EXPORT_LIMIT))); ?> dòng</a>
</div>

<div class="chip-row mb-4">
    <?php foreach (['' => 'Tất cả', 'ADMIN_HIDDEN' => 'Đang bị admin ẩn', 'DELETED' => 'Đã xóa mềm'] as $chipKey => $chipLabel): ?>
        <a class="chip<?php echo $flag === $chipKey ? ' is-active' : ''; ?>"
           href="<?php echo e($chipKey === '' ? url($path) : $q(['flag' => $chipKey])); ?>"><?php echo e($chipLabel); ?></a>
    <?php endforeach; ?>
    <?php foreach (Product::STATUS_LABELS as $value => $label): ?>
        <a class="chip<?php echo $status === $value ? ' is-active' : ''; ?>" href="<?php echo e($q(['status' => $value])); ?>">
            <?php echo e($label); ?>
        </a>
    <?php endforeach; ?>
</div>

<form class="admin-toolbar" method="get" action="<?php echo e(url($path)); ?>">
    <label class="field">
        <span>Tìm kiếm</span>
        <input class="input" type="search" name="q" value="<?php echo e((string) ($filters['q'] ?? '')); ?>"
               placeholder="tiêu đề, mô tả hoặc email người bán">
    </label>
    <label class="field">
        <span>Trạng thái</span>
        <select class="select" name="status">
            <option value="">Mọi trạng thái</option>
            <?php foreach (Product::STATUS_LABELS as $value => $label): ?>
                <option value="<?php echo e($value); ?>"<?php echo $status === $value ? ' selected' : ''; ?>><?php echo e($label); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="field">
        <span>Danh mục</span>
        <select class="select" name="category">
            <option value="">Mọi danh mục</option>
            <?php foreach ($rootCategories as $root): ?>
                <?php $rootId = (int) $root['category_id']; ?>
                <option value="<?php echo $rootId; ?>"<?php echo (int) ($filters['category'] ?? 0) === $rootId ? ' selected' : ''; ?>>
                    <?php echo e((string) $root['name']); ?> (cả danh mục con)
                </option>
            <?php endforeach; ?>
            <?php foreach ($categories as $child): ?>
                <?php
                $parentName = trim((string) ($child['parent_name'] ?? ''));
                if ($parentName === '') {
                    continue;
                }
                $childId = (int) $child['category_id'];
                ?>
                <option value="<?php echo $childId; ?>"<?php echo (int) ($filters['category'] ?? 0) === $childId ? ' selected' : ''; ?>>
                    — <?php echo e($parentName . ' / ' . (string) $child['name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="field">
        <span>Cờ</span>
        <select class="select" name="flag">
            <option value="">Không lọc cờ</option>
            <?php foreach (Product::ADMIN_FLAGS as $value): ?>
                <option value="<?php echo e($value); ?>"<?php echo $flag === $value ? ' selected' : ''; ?>>
                    <?php echo $value === 'ADMIN_HIDDEN' ? 'Đang bị admin ẩn' : 'Đã xóa mềm'; ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <label class="field">
        <span>ID người bán</span>
        <input class="input" type="number" name="seller" min="1" value="<?php echo (int) ($filters['seller'] ?? 0) > 0 ? (int) $filters['seller'] : ''; ?>">
    </label>
    <button class="btn btn-primary" type="submit">Lọc</button>
    <?php if ($gridQuery !== []): ?>
        <a class="btn btn-ghost" href="<?php echo e(url($path)); ?>">Xóa lọc</a>
    <?php endif; ?>
</form>

<?php if ($items === []): ?>
    <?php echo View::partial('partials/empty_state', [
        'emptyTitle' => 'Không có bài đăng nào khớp bộ lọc',
        'emptyText' => 'Thử bỏ bớt trạng thái hoặc cờ đang lọc.',
        'emptyIcon' => 'tag',
    ]); ?>
<?php else: ?>
    <div class="table-wrap">
        <table class="table admin-table">
            <thead>
                <tr>
                    <th><?php echo $th('product_id', 'ID'); ?></th>
                    <th><?php echo $th('title', 'Bài đăng'); ?></th>
                    <th><?php echo $th('price', 'Giá'); ?></th>
                    <th><?php echo $th('status', 'Trạng thái'); ?></th>
                    <th><?php echo $th('seller', 'Người bán'); ?></th>
                    <th><?php echo $th('reports', 'Báo cáo'); ?></th>
                    <th><?php echo $th('views', 'Xem'); ?></th>
                    <th><?php echo $th('created_at', 'Ngày đăng'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $row): ?>
                    <?php $productId = (int) $row['product_id']; ?>
                    <tr>
                        <td data-label="ID">#<?php echo $productId; ?></td>
                        <td data-label="Bài đăng">
                            <a href="<?php echo e(url('/admin/products/' . $productId)); ?>"><?php echo e((string) $row['title']); ?></a>
                            <span class="cell-sub">
                                <?php echo e(Product::CONDITION_LABELS[$row['item_condition']] ?? (string) $row['item_condition']); ?>
                                · <?php echo e(trim((string) ($row['category_path'] ?? '')) === '' ? 'Không rõ danh mục' : (string) $row['category_path']); ?>
                            </span>
                        </td>
                        <td data-label="Giá">
                            <?php echo e(money((string) $row['price'])); ?>
                            <?php if ((int) $row['is_negotiable'] === 1): ?><span class="cell-sub">Có thương lượng</span><?php endif; ?>
                        </td>
                        <td data-label="Trạng thái">
                            <span class="badge <?php echo (int) $row['hidden_by_admin'] === 1 ? 'badge-danger' : 'badge-muted'; ?>">
                                <?php echo e(Product::STATUS_LABELS[$row['status']] ?? (string) $row['status']); ?>
                            </span>
                            <?php if ($row['deleted_at'] !== null): ?>
                                <span class="badge badge-muted">Đã xóa mềm</span>
                            <?php endif; ?>
                            <?php if (trim((string) ($row['admin_hidden_reason'] ?? '')) !== ''): ?>
                                <span class="cell-sub"><?php echo e((string) $row['admin_hidden_reason']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Người bán">
                            <a href="<?php echo e(url('/admin/users/' . (int) $row['seller_id'])); ?>"><?php echo e((string) $row['seller_name']); ?></a>
                            <span class="cell-sub"><?php echo e((string) $row['seller_email']); ?></span>
                        </td>
                        <td data-label="Báo cáo">
                            <?php $reportCount = (int) $row['report_count']; ?>
                            <?php if ($reportCount > 0): ?>
                                <span class="badge badge-warning"><?php echo e($n($reportCount)); ?></span>
                            <?php else: ?>
                                0
                            <?php endif; ?>
                        </td>
                        <td data-label="Lượt xem"><?php echo e($n($row['view_count'])); ?></td>
                        <td data-label="Ngày đăng"><?php echo e(format_datetime((string) $row['created_at'])); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php echo View::partial('partials/pagination', ['paginator' => $paginator, 'label' => 'bài đăng']); ?>
<?php endif; ?>
