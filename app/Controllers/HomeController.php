<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Models\BrowseHistory;
use App\Models\Category;
use App\Models\Favorite;
use App\Models\Follow;
use App\Models\Product;

/**
 * Trang chủ: banner tìm kiếm, lưới danh mục, bài mới đăng, bài được xem nhiều và hai khối cá nhân
 * (gợi ý theo danh mục đã xem + bài mới của người bán đang theo dõi).
 *
 * Hai khối sản phẩm chung đọc từ v_product_listing nên mặc định đã loại bài ẩn, bài đã bán,
 * bài hết hạn và bài xóa mềm; chủ site không cần lọc thêm. Hai khối cá nhân chỉ hiện khi đã đăng
 * nhập và tự rỗng khi người dùng chưa có lịch sử.
 */
final class HomeController extends Controller
{
    private const SECTION_LIMIT = 8;

    public function index(Request $request): Response
    {
        $dbError = null;
        $userId = (int) Auth::id();

        try {
            $categories = Category::tree();
            $newest = Product::newFromListing(self::SECTION_LIMIT);
            $popular = Product::mostViewed(self::SECTION_LIMIT);
            // $userId = 0 khi chưa đăng nhập: hai truy vấn này trả về mảng rỗng, view sẽ ẩn cả khối.
            $suggested = BrowseHistory::suggestions($userId, self::SECTION_LIMIT);
            $fromFollows = Follow::newProducts($userId, self::SECTION_LIMIT);
        } catch (\Throwable $e) {
            // Trang chủ phải hiển thị được ngay cả khi chưa import database
            $dbError = Database::isConnected() ? $e->getMessage() : null;
            $categories = [];
            $newest = [];
            $popular = [];
            $suggested = [];
            $fromFollows = [];
        }

        $favoritedIds = array_merge(
            array_column($newest, 'product_id'),
            array_column($popular, 'product_id'),
            array_column($suggested, 'product_id'),
            array_column($fromFollows, 'product_id')
        );

        return $this->view('home/index', [
            'title' => (string) config('app.name', 'Campus Marketplace'),
            'dbError' => $dbError,
            'dbConnected' => Database::isConnected(),
            'sellingCount' => $dbError === null ? Product::sellingCount() : 0,
            'categories' => $categories,
            'newest' => $newest,
            'popular' => $popular,
            'suggested' => $suggested,
            'fromFollows' => $fromFollows,
            'favorited' => Favorite::favoritedIds($userId, array_map('intval', $favoritedIds)),
            'extraScripts' => ['js/favorite.js'],
        ]);
    }
}
