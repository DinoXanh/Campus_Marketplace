<?php

namespace App\Controllers\Products;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Category;
use App\Models\Favorite;
use App\Models\MeetPoint;
use App\Models\Product;
use App\Services\PaginationService;
use App\Services\SearchFilters;
use App\Services\SearchHistoryService;

/**
 * Trang tìm kiếm và lọc bài đăng (Giai đoạn 3).
 *
 * Toàn bộ việc lọc nằm trong sp_search_products: mặc định chỉ trả bài Đang bán còn hạn,
 * tìm không dấu qua cột search_text, khoảng giá/tình trạng/danh mục (kèm con)/sắp xếp/phân trang
 * và total_count trên mỗi dòng. Controller chỉ chuẩn hóa input, gọi thủ tục và dựng liên kết.
 */
final class ListController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = SearchFilters::fromRequest($request);
        $result = Product::search($filters);
        $userId = Auth::id();

        SearchHistoryService::logSearch($userId, $filters, $result['total']);

        $products = $result['items'];

        return $this->view('products/index', [
            'title' => $this->pageTitle($filters),
            'filters' => $filters,
            'products' => $products,
            'total' => $result['total'],
            'chips' => $filters->chips(),
            'favorited' => Favorite::favoritedIds((int) $userId, array_column($products, 'product_id')),
            'categoryTree' => Category::tree(),
            'meetPoints' => MeetPoint::suggested(),
            'pagination' => PaginationService::make(
                $result['total'],
                SearchFilters::PER_PAGE,
                $filters->page(),
                '/products',
                $filters->query()
            ),
            'extraScripts' => ['js/product-filters.js', 'js/favorite.js'],
        ]);
    }

    /** Tiêu đề trang phản ánh đúng bộ lọc đang hiện ra. */
    private function pageTitle(SearchFilters $filters): string
    {
        if ($filters->keyword() !== '') {
            return 'Tìm "' . $filters->keyword() . '"';
        }

        if ($filters->categoryId() > 0) {
            $category = Category::find($filters->categoryId());

            if ($category !== null) {
                return (string) $category['name'];
            }
        }

        return 'Sản phẩm đang bán';
    }
}
