<?php

declare(strict_types=1);

namespace App\Controllers\Products;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Category;

/**
 * Trang danh mục công khai (/categories): cây hai cấp kèm số bài đang bán của từng nhánh.
 *
 * Đọc nguyên cây từ Category::tree() (view v_category_tree) thay vì gọi lại từng cấp, nên một
 * request chỉ có một câu SELECT. Mỗi dòng liên kết tới /products?cat=... là bộ lọc đã có sẵn.
 */
final class BrowseCategoryController extends Controller
{
    public function index(Request $request): Response
    {
        $categories = [];

        try {
            $categories = Category::tree();
        } catch (\Throwable) {
            // Chưa import database thì trang vẫn hiện khung, chỉ thiếu danh sách.
        }

        return $this->view('categories/index', [
            'title' => 'Danh mục - ' . (string) config('app.name', 'Campus Marketplace'),
            'categories' => $categories,
        ]);
    }
}
