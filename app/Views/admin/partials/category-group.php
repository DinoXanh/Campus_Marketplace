<?php

use App\Core\View;

/**
 * Một cấp danh mục kèm bảng "lên/xuống" và nút sửa/xóa — không cần JavaScript.
 *
 * Toàn bộ bảng nằm trong một form POST /admin/categories/reorder. Nút "Lưu thứ tự" gửi danh sách
 * order[] theo đúng thứ tự đang hiển thị; nút ↑/↓ gửi thêm move=<id>:up|down để server đảo vị trí rồi
 * lưu. Nút Xóa dùng formaction trỏ /admin/categories/{id}/delete nên không cần lồng form (HTML cấm
 * form trong form). order[] gửi kèm bị endpoint xóa bỏ qua.
 *
 * @var array<int, array<string, mixed>> $rows
 * @var string $title
 * @var string $levelLabel
 * @var string $emptyText
 */
$title = (string) ($title ?? 'Danh mục');
$levelLabel = (string) ($levelLabel ?? 'cấp 1');
$rows = is_array($rows ?? null) ? $rows : [];
?>
<div class="admin-panel mb-5">
    <div class="admin-panel-head">
        <h2 class="admin-panel-title"><?php echo e($title); ?></h2>
        <span class="text-small">Đang xếp thứ tự <?php echo e((string) count($rows)); ?> danh mục <?php echo e($levelLabel); ?>.</span>
    </div>

    <?php if ($rows === []): ?>
        <div class="admin-panel-body">
            <p class="mb-0 text-small"><?php echo e((string) ($emptyText ?? 'Chưa có danh mục nào ở cấp này.')); ?></p>
        </div>
    <?php else: ?>
        <form method="post" action="<?php echo e(url('/admin/categories/reorder')); ?>">
            <?php echo csrf_field(); ?>
            <div class="table-wrap">
                <table class="table admin-table">
                    <thead>
                        <tr>
                            <th>Thứ tự</th>
                            <th>Tên</th>
                            <th>Slug</th>
                            <th>Bài đăng</th>
                            <th>Danh mục con</th>
                            <th>Trạng thái</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <?php $categoryId = (int) $row['category_id']; ?>
                            <tr>
                                <td data-label="Thứ tự">
                                    <span class="badge badge-muted"><?php echo e((string) $row['sort_order']); ?></span>
                                    <button class="btn btn-sm btn-ghost" type="submit" name="move"
                                            value="<?php echo $categoryId; ?>:up" aria-label="Đưa lên">↑</button>
                                    <button class="btn btn-sm btn-ghost" type="submit" name="move"
                                            value="<?php echo $categoryId; ?>:down" aria-label="Đưa xuống">↓</button>
                                    <input type="hidden" name="order[]" value="<?php echo $categoryId; ?>">
                                    <?php /* Giữ nguyên order[] của các dòng khác khi bấm ↑/↓ */ ?>
                                    <?php unset($index); ?>
                                </td>
                                <td data-label="Tên">
                                    <?php echo e((string) $row['name']); ?>
                                    <?php if (trim((string) ($row['description'] ?? '')) !== ''): ?>
                                        <span class="cell-sub"><?php echo e((string) $row['description']); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Slug"><code><?php echo e((string) $row['slug']); ?></code></td>
                                <td data-label="Bài đăng"><?php echo e(number_format((int) $row['product_count'], 0, ',', '.')); ?></td>
                                <td data-label="Danh mục con"><?php echo e(number_format((int) $row['child_count'], 0, ',', '.')); ?></td>
                                <td data-label="Trạng thái">
                                    <span class="badge <?php echo (int) $row['is_active'] === 1 ? 'badge-success' : 'badge-muted'; ?>">
                                        <?php echo (int) $row['is_active'] === 1 ? 'Đang dùng' : 'Đã tắt'; ?>
                                    </span>
                                </td>
                                <td data-label="Thao tác">
                                    <div class="admin-actions">
                                        <a class="btn btn-sm btn-secondary" href="<?php echo e(url('/admin/categories?edit=' . $categoryId)); ?>">Sửa</a>
                                        <button class="btn btn-sm btn-danger" type="submit"
                                                formaction="<?php echo e(url('/admin/categories/' . $categoryId . '/delete')); ?>"
                                                data-confirm="Xóa danh mục <?php echo e((string) $row['name']); ?>? DB sẽ chặn nếu còn bài đăng hoặc danh mục con.">Xóa</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="admin-panel-body">
                <button class="btn btn-primary" type="submit">Lưu thứ tự hiện tại</button>
                <span class="text-small">Bấm ↑/↓ nếu chỉ muốn đổi chỗ một danh mục.</span>
            </div>
        </form>
    <?php endif; ?>
</div>
