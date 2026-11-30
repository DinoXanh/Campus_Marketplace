<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\BusinessException;
use App\Core\Database;
use App\Core\DatabaseException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Category;
use App\Services\Slug;

/**
 * /admin/categories - cây danh mục cha-con, thêm/sửa/xóa và đổi thứ tự.
 *
 * Bảng categories không có thủ tục sp_* nên tầng Model ghi prepared statement và trigger của DB vẫn
 * là cổng cuối: trg_categories_bi/bu chặn sâu quá 3 cấp và vòng lặp cha-con, uq_categories_slug chặn
 * trùng slug, uq_categories_sibling_name chặn trùng tên trong cùng cha, FK RESTRICT chặn xóa danh mục
 * còn bài đăng. Hai lỗi UNIQUE (SQLSTATE 23000) đổi thành thông báo tiếng Việt ở đây; lỗi 45000 do
 * trigger raise đã là BusinessException và Handler tự quay lại trang kèm flash.
 */
final class CategoryController extends AdminController
{
    public function index(Request $request): Response
    {
        $items = Category::adminList();
        $editId = $request->int('edit');
        $editing = null;

        foreach ($items as $row) {
            if ((int) $row['category_id'] === $editId) {
                $editing = $row;
                break;
            }
        }

        return $this->adminView('admin/categories/index', [
            'pageTitle' => 'Danh mục',
            'items' => $items,
            'parents' => Category::adminParents(),
            'editing' => $editing,
        ]);
    }

    /** POST /admin/categories */
    public function store(Request $request): Response
    {
        $data = $this->formData($request);
        $data['slug'] = $this->resolveSlug($request, (string) $data['name']);

        try {
            $categoryId = Category::create($this->adminId(), $data, $this->clientIp());
        } catch (DatabaseException $e) {
            return $this->backWithFlash('error', $this->duplicateMessage($e));
        }

        return $this->redirectWithFlash('/admin/categories', 'success', 'Đã thêm danh mục "' . $data['name'] . '" với slug ' . $data['slug'] . '.');
    }

    /** POST /admin/categories/{id} */
    public function update(Request $request): Response
    {
        $categoryId = $request->int('id');

        if (Category::findRaw($categoryId) === null) {
            $this->abort(404, 'Danh mục không tồn tại.');
        }

        $data = $this->formData($request, $categoryId);
        $data['slug'] = $this->resolveSlug($request, (string) $data['name'], $categoryId);

        try {
            Category::update($this->adminId(), $categoryId, $data, $this->clientIp());
        } catch (DatabaseException $e) {
            return $this->backWithFlash('error', $this->duplicateMessage($e));
        }

        return $this->redirectWithFlash('/admin/categories', 'success', 'Đã cập nhật danh mục "' . $data['name'] . '".');
    }

    /** POST /admin/categories/{id}/delete */
    public function destroy(Request $request): Response
    {
        Category::delete($this->adminId(), $request->int('id'), $this->clientIp());

        return $this->redirectWithFlash('/admin/categories', 'success', 'Đã xóa danh mục và ghi nhật ký quản trị.');
    }

    /**
     * POST /admin/categories/reorder — nhận mảng category_id theo thứ tự mới của cùng một cấp.
     * sort_order gán bước 10 để lần sau còn chèn được mục ở giữa.
     *
     * Không cần JS: mỗi dòng trong bảng gửi kèm nút "move=<id>:up|down", server đảo vị trí phần tử đó
     * trong danh sách hiện hành rồi lưu. Nếu gửi order[] thuần (drag-and-drop thêm sau này) thì giữ nguyên.
     */
    public function reorder(Request $request): Response
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('order', [])), static fn (int $id): bool => $id > 0));

        if ($ids === []) {
            return $this->redirectWithFlash('/admin/categories', 'error', 'Chưa có thứ tự danh mục nào để lưu.');
        }

        $moved = $this->applyMove($ids, (string) $request->input('move', ''), $request->int('move_id'));
        Category::reorder($this->adminId(), $moved['ids'], $this->clientIp());

        $notice = $moved['changed']
            ? 'Đã đổi vị trí danh mục #' . $moved['category_id'] . ' trong cùng cấp.'
            : 'Đã lưu thứ tự ' . count($moved['ids']) . ' danh mục.';

        return $this->redirectWithFlash('/admin/categories', 'success', $notice);
    }

    /**
     * Đảo vị trí một danh mục trong danh sách theo "up"/"down".
     *
     * @param array<int, int> $ids
     * @return array{ids: array<int, int>, changed: bool, category_id: int}
     */
    private function applyMove(array $ids, string $move, int $fallbackId = 0): array
    {
        if (!preg_match('/^(\d+):(up|down)$/', $move, $matches)) {
            return ['ids' => $ids, 'changed' => false, 'category_id' => 0];
        }

        $categoryId = (int) $matches[1] > 0 ? (int) $matches[1] : $fallbackId;
        $position = array_search($categoryId, $ids, true);

        if ($position === false) {
            return ['ids' => $ids, 'changed' => false, 'category_id' => $categoryId];
        }

        $target = $matches[2] === 'up' ? $position - 1 : $position + 1;

        if ($target < 0 || $target >= count($ids)) {
            return ['ids' => $ids, 'changed' => false, 'category_id' => $categoryId];
        }

        $ordered = $ids;
        $ordered[$position] = $ids[$target];
        $ordered[$target] = $ids[$position];

        return ['ids' => array_values($ordered), 'changed' => true, 'category_id' => $categoryId];
    }

    /**
     * @return array<string, mixed> dữ liệu đã chuẩn bị cho Model
     */
    private function formData(Request $request, int $exceptId = 0): array
    {
        $data = $this->validate([
            'name' => 'required|max:100',
            'parent_id' => 'integer',
            'description' => 'nullable|max:255',
            'sort_order' => 'integer|min:0|max:999999',
        ], [
            'name' => 'tên danh mục',
            'parent_id' => 'danh mục cha',
            'description' => 'mô tả',
            'sort_order' => 'thứ tự hiển thị',
        ]);

        $parentId = (int) ($data['parent_id'] ?? 0);

        if ($parentId === $exceptId) {
            throw new BusinessException('Danh mục không thể là cha của chính nó.');
        }

        if ($parentId > 0 && Category::findRaw($parentId) === null) {
            $this->abort(404, 'Danh mục cha không tồn tại.');
        }

        return [
            'name' => (string) $data['name'],
            'parent_id' => $parentId > 0 ? $parentId : null,
            'description' => trim((string) ($data['description'] ?? '')) === '' ? null : trim((string) $data['description']),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => $request->input('is_active') !== null,
            'slug' => '',
        ];
    }

    /**
     * Slug tự sinh từ tên (bỏ dấu); admin có thể gõ slug riêng ở ô "slug" nếu muốn ngắn hơn.
     * Giữ nguyên slug cũ khi chỉ đổi tên, tránh làm hỏng đường dẫn đã chia sẻ.
     */
    private function resolveSlug(Request $request, string $name, int $exceptId = 0): string
    {
        $kept = trim($request->str('keep_slug'));

        if ($kept !== '' && preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $kept) === 1) {
            return $kept;
        }

        $manual = Slug::make($request->str('slug'));

        if ($manual !== '' && !Category::slugTaken($manual, $exceptId)) {
            return $manual;
        }

        return Slug::unique($name, static fn (string $candidate): bool => Category::slugTaken($candidate, $exceptId));
    }

    private function duplicateMessage(DatabaseException $e): string
    {
        if (Database::isUniqueViolation($e)) {
            return 'Slug hoặc tên danh mục đã tồn tại trong cùng cấp. Hãy nhập giá trị khác.';
        }

        return $e->getMessage();
    }
}
