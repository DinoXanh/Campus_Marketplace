<?php

use App\Core\View;

/**
 * /admin/categories — cây danh mục cha/con, thêm sửa xóa và đổi thứ tự trong cùng cấp.
 *
 * Slug tự sinh từ tên đã bỏ dấu (App\Services\Slug) và chỉ giữ nguyên khi form sửa có keep_slug, vì
 * đổi slug làm hỏng đường dẫn /products?category=... đã chia sẻ. Xóa danh mục để DB từ chối
 * (FK RESTRICT với products, trigger với con) — View chỉ báo lại thông báo tiếng Việt.
 *
 * @var array<int, array<string, mixed>> $items
 * @var array<int, array<string, mixed>> $parents
 * @var array<string, mixed>|null $editing
 */
$byParent = [];

foreach ($items as $row) {
    $byParent[(int) ($row['parent_id'] ?? 0)][] = $row;
}

$roots = $byParent[0] ?? [];
$group = static function (int $parentId, string $title, string $levelLabel) use ($byParent): string {
    return View::partial('admin/partials/category-group', [
        'rows' => $byParent[$parentId] ?? [],
        'title' => $title,
        'levelLabel' => $levelLabel,
    ]);
};
$editingId = $editing === null ? 0 : (int) $editing['category_id'];
$action = $editingId > 0 ? '/admin/categories/' . $editingId : '/admin/categories';
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Danh mục</h1>
        <p class="page-head-sub"><?php echo e((string) count($items)); ?> danh mục, tối đa 3 cấp. Slug tự bỏ dấu; xóa chỉ được khi danh mục không còn bài đăng và không có danh mục con.</p>
    </div>
    <?php if ($editingId > 0): ?>
        <a class="btn btn-secondary" href="<?php echo e(url('/admin/categories')); ?>">Hủy sửa, quay lại danh sách</a>
    <?php endif; ?>
</div>

<div class="admin-panel mb-5">
    <div class="admin-panel-head">
        <h2 class="admin-panel-title"><?php echo $editingId > 0 ? 'Sửa danh mục #' . $editingId : 'Thêm danh mục mới'; ?></h2>
        <span class="text-small">
            <?php echo $editingId > 0
                ? 'Bỏ trống ô slug để giữ slug hiện tại.'
                : 'Để trống slug: hệ thống tự sinh từ tên, thêm hậu số nếu đã trùng.'; ?>
        </span>
    </div>
    <div class="admin-panel-body">
        <form method="post" action="<?php echo e(url($action)); ?>">
            <?php echo csrf_field(); ?>
            <div class="form-grid">
                <div class="field">
                    <label for="cat-name">Tên danh mục *</label>
                    <input class="input" id="cat-name" name="name" maxlength="100" required
                           value="<?php echo e((string) ($editing['name'] ?? '')); ?>" placeholder="vd: Sách giáo trình">
                </div>
                <div class="field">
                    <label for="cat-parent">Danh mục cha</label>
                    <select class="select" id="cat-parent" name="parent_id">
                        <option value="">— Cấp 1 (không cha) —</option>
                        <?php foreach ($parents as $parent): ?>
                            <?php $parentId = (int) $parent['category_id']; ?>
                            <?php if ($parentId === $editingId) { continue; } ?>
                            <option value="<?php echo $parentId; ?>"<?php echo (int) ($editing['parent_id'] ?? 0) === $parentId ? ' selected' : ''; ?>>
                                <?php echo e((string) $parent['name']); ?><?php echo (int) $parent['is_active'] === 1 ? '' : ' (đã tắt)'; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="cat-slug">Slug (tùy chọn)</label>
                    <input class="input" id="cat-slug" name="slug" maxlength="120" placeholder="vd: sach-giao-trinh">
                    <?php if ($editingId > 0): ?>
                        <input type="hidden" name="keep_slug" value="<?php echo e((string) $editing['slug']); ?>">
                        <p class="hint mb-0">Slug hiện tại: <code><?php echo e((string) $editing['slug']); ?></code></p>
                    <?php endif; ?>
                </div>
                <div class="field">
                    <label for="cat-sort">Thứ tự hiển thị</label>
                    <input class="input" id="cat-sort" type="number" name="sort_order" min="0" max="999999"
                           value="<?php echo (int) ($editing['sort_order'] ?? 0); ?>">
                </div>
                <div class="field field-full">
                    <label for="cat-desc">Mô tả ngắn</label>
                    <input class="input" id="cat-desc" name="description" maxlength="255"
                           value="<?php echo e((string) ($editing['description'] ?? '')); ?>">
                </div>
                <div class="field field-full">
                    <label class="check">
                        <input type="checkbox" name="is_active" value="1"
                            <?php echo $editingId === 0 || (int) ($editing['is_active'] ?? 0) === 1 ? ' checked' : ''; ?>>
                        <span>Cho phép sinh viên chọn danh mục này</span>
                    </label>
                </div>
            </div>
            <div class="admin-actions mt-4">
                <button class="btn btn-primary" type="submit"><?php echo $editingId > 0 ? 'Lưu thay đổi' : 'Thêm danh mục'; ?></button>
                <?php if ($editingId > 0): ?>
                    <a class="btn btn-ghost" href="<?php echo e(url('/admin/categories')); ?>">Hủy</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<?php echo $group(0, 'Danh mục cấp 1', 'cấp 1'); ?>

<?php foreach ($roots as $root): ?>
    <?php $rootId = (int) $root['category_id']; ?>
    <?php if (!isset($byParent[$rootId])) { continue; } ?>
    <?php echo $group($rootId, 'Danh mục con của "' . (string) $root['name'] . '"', 'cấp 2'); ?>

    <?php foreach ($byParent[$rootId] as $child): ?>
        <?php $childId = (int) $child['category_id']; ?>
        <?php if (!isset($byParent[$childId])) { continue; } ?>
        <?php echo $group($childId, 'Danh mục con của "' . (string) $child['name'] . '"', 'cấp 3'); ?>
    <?php endforeach; ?>
<?php endforeach; ?>
