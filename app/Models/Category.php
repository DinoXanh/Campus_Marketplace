<?php

namespace App\Models;

use App\Core\BusinessException;
use App\Core\Database;
use App\Services\AdminAudit;

/**
 * Danh mục dạng cây, đọc hoàn toàn từ view v_category_tree.
 *
 * Đề bài yêu cầu bộ chọn 2 cấp (cha -> con) nên form chỉ dùng depth 1 và 2;
 * view vẫn có depth 3 cho các giai đoạn sau nhưng dữ liệu demo hiện chỉ có 2 cấp.
 */
final class Category
{
    /** @return array<int, array<string, mixed>> Danh mục cấp 1 đang bật. */
    public static function parents(): array
    {
        return Database::fetchAll(
            'SELECT category_id, name, slug, selling_count
               FROM v_category_tree
              WHERE depth = 1 AND is_active = 1
              ORDER BY sort_path'
        );
    }

    /** @return array<int, array<string, mixed>> Danh mục cấp 2 của một danh mục cha. */
    public static function children(int $parentId): array
    {
        return Database::fetchAll(
            'SELECT category_id, name, slug, selling_count
               FROM v_category_tree
              WHERE depth = 2 AND parent_id = ? AND is_active = 1
              ORDER BY sort_path',
            [$parentId]
        );
    }

    /** @return array<string, mixed>|null */
    public static function find(int $categoryId): ?array
    {
        return Database::fetch(
            'SELECT category_id, parent_id, name, slug, depth, full_path, is_active
               FROM v_category_tree
              WHERE category_id = ?',
            [$categoryId]
        );
    }

    /**
     * Cây 2 cấp cho bộ lọc và lưới danh mục: mỗi danh mục cha kèm danh mục con đang bật và
     * số bài đang bán của cả nhánh (view chỉ đếm theo đúng một danh mục nên phải cộng dồn).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function tree(): array
    {
        $rows = Database::fetchAll(
            'SELECT category_id, parent_id, name, slug, depth, selling_count
               FROM v_category_tree
              WHERE is_active = 1 AND depth IN (1, 2)
              ORDER BY sort_path'
        );

        $tree = [];
        $parents = [];

        foreach ($rows as $row) {
            if ((int) $row['depth'] !== 1) {
                continue;
            }

            $row['children'] = [];
            $row['branch_count'] = (int) $row['selling_count'];
            $parents[(int) $row['category_id']] = count($tree);
            $tree[] = $row;
        }

        foreach ($rows as $row) {
            $parentId = (int) $row['parent_id'];

            if ((int) $row['depth'] !== 2 || !isset($parents[$parentId])) {
                continue;
            }

            $index = $parents[$parentId];
            $tree[$index]['children'][] = $row;
            $tree[$index]['branch_count'] += (int) $row['selling_count'];
        }

        return $tree;
    }

    /**
     * Chốt danh mục sẽ lưu vào bài đăng: ưu tiên danh mục con; danh mục cha chỉ dùng được
     * khi nó không có danh mục con nào đang bật (kiểu "Đồ dùng cá nhân" trong dữ liệu demo).
     *
     * @return array{category_id: int, error: string} error != '' nghĩa là người dùng phải chọn lại
     */
    public static function resolveSelection(int $parentId, int $childId): array
    {
        $parent = self::find($parentId);

        if ($parent === null || (int) $parent['depth'] !== 1 || (int) $parent['is_active'] !== 1) {
            return ['category_id' => 0, 'error' => 'Hãy chọn danh mục cha hợp lệ.'];
        }

        $children = self::children($parentId);

        if ($childId === 0) {
            if ($children !== []) {
                return ['category_id' => 0, 'error' => 'Danh mục "' . (string) $parent['name'] . '" còn có danh mục con, hãy chọn danh mục con cụ thể.'];
            }

            return ['category_id' => $parentId, 'error' => ''];
        }

        $child = self::find($childId);

        if ($child === null
            || (int) $child['depth'] !== 2
            || (int) $child['parent_id'] !== $parentId
            || (int) $child['is_active'] !== 1
        ) {
            return ['category_id' => 0, 'error' => 'Danh mục con không thuộc danh mục cha đã chọn hoặc đã bị tắt.'];
        }

        return ['category_id' => $childId, 'error' => ''];
    }

    // -----------------------------------------------------------------
    // Khu vực quản trị (Giai đoạn 7)
    // -----------------------------------------------------------------

    /**
     * Toàn bộ cây danh mục cho /admin/categories, kể cả mục đã tắt.
     * v_category_tree có depth/sort_path nhưng không có sort_order/is_active cho việc soạn form nên
     * đọc thẳng bảng, JOIN lấy tên cha.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function adminList(): array
    {
        return Database::fetchAll(
            'SELECT c.category_id, c.parent_id, c.name, c.slug, c.description, c.sort_order, c.is_active,
                    p.name AS parent_name,
                    (SELECT COUNT(*) FROM categories k WHERE k.parent_id = c.category_id) AS child_count,
                    (SELECT COUNT(*) FROM products pr WHERE pr.category_id = c.category_id AND pr.deleted_at IS NULL) AS product_count
               FROM categories c
               LEFT JOIN categories p ON p.category_id = c.parent_id
              ORDER BY IFNULL(c.parent_id, c.category_id), c.parent_id IS NULL, c.sort_order, c.category_id'
        );
    }

    /** @return array<int, array<string, mixed>> danh mục cấp 1 để chọn cha, gồm cả mục đang tắt */
    public static function adminParents(): array
    {
        return Database::fetchAll(
            'SELECT category_id, name, slug, is_active, sort_order
               FROM categories
              WHERE parent_id IS NULL
              ORDER BY sort_order, category_id'
        );
    }

    /** @return array<string, mixed>|null bản ghi thô, có đủ cột để điền form sửa */
    public static function findRaw(int $categoryId): ?array
    {
        return Database::fetch('SELECT * FROM categories WHERE category_id = ?', [$categoryId]);
    }

    public static function slugTaken(string $slug, int $exceptId = 0): bool
    {
        return (int) Database::scalar(
            'SELECT COUNT(*) FROM categories WHERE slug = ? AND category_id <> ?',
            [$slug, $exceptId]
        ) > 0;
    }

    /**
     * Thêm danh mục. Depth do trigger kiểm (tối đa 3 cấp) và uq_categories_slug/
     * uq_categories_sibling_name chặn trùng, nên lỗi trả về nguyên văn từ DB.
     */
    public static function create(int $adminId, array $data, ?string $ip = null): int
    {
        Database::execute(
            'INSERT INTO categories (parent_id, name, slug, description, sort_order, is_active)
             VALUES (?, ?, ?, ?, ?, ?)',
            [
                $data['parent_id'] !== null ? (int) $data['parent_id'] : null,
                (string) $data['name'],
                (string) $data['slug'],
                $data['description'] ?? null,
                (int) ($data['sort_order'] ?? 0),
                !empty($data['is_active']) ? 1 : 0,
            ]
        );

        $categoryId = Database::lastInsertId();

        AdminAudit::log($adminId, 'CATEGORY_CREATE', 'CATEGORY', $categoryId, [
            'name' => (string) $data['name'],
            'slug' => (string) $data['slug'],
            'parent_id' => $data['parent_id'] !== null ? (int) $data['parent_id'] : null,
        ], null, $ip);

        return $categoryId;
    }

    /**
     * Sửa tên/slug/cha/bật-tắt/thứ tự. trg_categories_bu vẫn chặn vòng lặp cha-con và depth > 3.
     */
    public static function update(int $adminId, int $categoryId, array $data, ?string $ip = null): void
    {
        Database::execute(
            'UPDATE categories
                SET parent_id = ?, name = ?, slug = ?, description = ?, sort_order = ?, is_active = ?
              WHERE category_id = ?',
            [
                $data['parent_id'] !== null ? (int) $data['parent_id'] : null,
                (string) $data['name'],
                (string) $data['slug'],
                $data['description'] ?? null,
                (int) ($data['sort_order'] ?? 0),
                !empty($data['is_active']) ? 1 : 0,
                $categoryId,
            ]
        );

        AdminAudit::log($adminId, 'CATEGORY_UPDATE', 'CATEGORY', $categoryId, [
            'name' => (string) $data['name'],
            'slug' => (string) $data['slug'],
            'is_active' => !empty($data['is_active']) ? 1 : 0,
        ], null, $ip);
    }

    /**
     * Xóa danh mục. FK products.category_id và fk_categories_parent đều RESTRICT nên DB đã chặn,
     * nhưng kiểm trước ở đây để đưa ra câu tiếng Việt cụ thể thay vì lỗi SQLSTATE 23000 chung chung.
     */
    public static function delete(int $adminId, int $categoryId, ?string $ip = null): void
    {
        $row = self::findRaw($categoryId);

        if ($row === null) {
            throw new BusinessException('Danh mục không tồn tại.');
        }

        $childCount = (int) Database::scalar('SELECT COUNT(*) FROM categories WHERE parent_id = ?', [$categoryId]);

        if ($childCount > 0) {
            throw new BusinessException('Còn ' . $childCount . ' danh mục con. Hãy xóa hoặc chuyển cha chúng trước.');
        }

        $productCount = (int) Database::scalar(
            'SELECT COUNT(*) FROM products WHERE category_id = ? AND deleted_at IS NULL',
            [$categoryId]
        );

        if ($productCount > 0) {
            throw new BusinessException('Còn ' . $productCount . ' bài đăng thuộc danh mục này nên không thể xóa. Hãy tắt danh mục thay vì xóa.');
        }

        Database::execute('DELETE FROM categories WHERE category_id = ?', [$categoryId]);

        AdminAudit::log($adminId, 'CATEGORY_DELETE', 'CATEGORY', $categoryId, [
            'name' => (string) $row['name'],
            'slug' => (string) $row['slug'],
        ], null, $ip);
    }

    /**
     * Đổi thứ tự hiển thị: nhận mảng category_id theo thứ tự mới trong cùng một cấp.
     *
     * @param array<int, int> $orderedIds
     */
    public static function reorder(int $adminId, array $orderedIds, ?string $ip = null): void
    {
        foreach (array_values($orderedIds) as $index => $categoryId) {
            Database::execute('UPDATE categories SET sort_order = ? WHERE category_id = ?', [($index + 1) * 10, (int) $categoryId]);
        }

        AdminAudit::log($adminId, 'CATEGORY_UPDATE', 'CATEGORY', null, [
            'action' => 'reorder',
            'order' => array_values($orderedIds),
        ], null, $ip);
    }
}
