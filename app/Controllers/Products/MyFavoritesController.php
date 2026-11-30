<?php

namespace App\Controllers\Products;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Favorite;
use App\Services\PaginationService;

/**
 * Trang "Sản phẩm đã lưu" /my/favorites.
 *
 * Danh sách đọc thẳng từ bảng favorites (không qua v_product_listing) vì bài đã bán, đang ẩn
 * hoặc hết hạn vẫn phải hiện, kèm nhãn trạng thái để người dùng biết vì sao không bấm vào được.
 */
final class MyFavoritesController extends Controller
{
    private const PER_PAGE = 12;

    public function index(Request $request): Response
    {
        $userId = (int) Auth::id();
        $total = Favorite::count($userId);
        $page = PaginationService::clampPage(max(1, $request->int('page')), $total, self::PER_PAGE);
        $products = Favorite::list($userId, self::PER_PAGE, ($page - 1) * self::PER_PAGE);

        return $this->view('products/favorites', [
            'title' => 'Sản phẩm đã lưu',
            'products' => $products,
            'total' => $total,
            'favorited' => array_map('intval', array_column($products, 'product_id')),
            'pagination' => PaginationService::make($total, self::PER_PAGE, $page, '/my/favorites', $request->queryAll()),
            'extraScripts' => ['js/favorite.js'],
        ]);
    }
}
