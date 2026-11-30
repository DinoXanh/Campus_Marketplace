<?php

namespace App\Controllers\Users;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Favorite;
use App\Models\Follow;
use App\Services\PaginationService;

/**
 * GET /my/following - danh sách người bán tôi theo dõi cùng bài mới của họ.
 *
 * "Bài mới trong 7 ngày" là cột đếm trực tiếp trên products (Follow::followingList), còn lưới bên
 * dưới lấy từ v_product_listing nên bài đã ẩn/đã bán/hết hạn tự nhiên biến mất. Thẻ sản phẩm dùng
 * lại partial card của toàn site, kể cả nút tim qua js/favorite.js.
 */
final class FollowingController extends Controller
{
    private const PER_PAGE = 12;
    private const PRODUCT_LIMIT = 8;

    public function index(Request $request): Response
    {
        $userId = (int) Auth::id();
        $total = Follow::countFollowing($userId);
        $page = PaginationService::clampPage(max(1, $request->int('page')), $total, self::PER_PAGE);

        $sellers = Follow::followingList($userId, self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        $newProducts = Follow::newProducts($userId, self::PRODUCT_LIMIT);

        return $this->view('users/following', [
            'title' => 'Người bán đang theo dõi',
            'sellers' => $sellers,
            'total' => $total,
            'products' => $newProducts,
            'favorited' => Favorite::favoritedIds($userId, array_map('intval', array_column($newProducts, 'product_id'))),
            'extraScripts' => ['js/favorite.js'],
            'pagination' => PaginationService::make($total, self::PER_PAGE, $page, '/my/following', $request->queryAll()),
        ]);
    }
}
