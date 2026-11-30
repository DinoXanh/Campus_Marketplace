<?php

namespace App\Controllers\Products;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Category;

/**
 * Danh mục cho bộ chọn 2 cấp của form bài đăng.
 *
 * JS gọi GET /categories/{id}/children khi người dùng đổi danh mục cha và nhận trực tiếp
 * các <option> đã escape, tránh dồn logic chọn danh mục vào client.
 */
final class CategoryController extends Controller
{
    public function children(Request $request): Response
    {
        return $this->fragment('products/category_options', [
            'children' => Category::children((int) $request->param('id')),
            'selected' => (int) $request->query('selected', 0),
        ]);
    }
}
