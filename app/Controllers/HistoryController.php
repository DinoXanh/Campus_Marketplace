<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\BrowseHistory;
use App\Models\Favorite;
use App\Services\PaginationService;

/**
 * Hai trang lịch sử khám phá: /my/viewed (bài đã xem) và /my/searches (từ khóa đã tìm).
 *
 * Dữ liệu do DB ghi sẵn qua sp_record_view (trang chi tiết bài đăng) và sp_log_search (trang tìm
 * kiếm); ở đây chỉ đọc. Bài admin ẩn bị loại trừ, trừ khi chính tôi là người bán, nên người dùng
 * không vô tình thấy bài vi phạm của người khác.
 */
final class HistoryController extends Controller
{
    private const PER_PAGE = 12;

    /** Số từ khóa tối đa trên một trang - search_history của một người không dài. */
    private const SEARCH_LIMIT = 50;

    public function viewed(Request $request): Response
    {
        $userId = (int) Auth::id();
        $total = BrowseHistory::countViewed($userId);
        $page = PaginationService::clampPage(max(1, $request->int('page')), $total, self::PER_PAGE);
        $products = BrowseHistory::viewedProducts($userId, self::PER_PAGE, ($page - 1) * self::PER_PAGE);

        return $this->view('history/viewed', [
            'title' => 'Sản phẩm đã xem gần đây',
            'products' => $products,
            'total' => $total,
            'favorited' => Favorite::favoritedIds($userId, array_map('intval', array_column($products, 'product_id'))),
            'extraScripts' => ['js/favorite.js'],
            'pagination' => PaginationService::make($total, self::PER_PAGE, $page, '/my/viewed', $request->queryAll()),
        ]);
    }

    public function searches(Request $request): Response
    {
        $userId = (int) Auth::id();
        $suggestions = BrowseHistory::suggestions($userId, self::PER_PAGE);

        return $this->view('history/searches', [
            'title' => 'Tìm kiếm gần đây',
            'keywords' => BrowseHistory::recentSearches($userId, self::SEARCH_LIMIT),
            'topCategories' => BrowseHistory::topCategoryRows($userId, 6),
            'suggestions' => $suggestions,
            'favorited' => Favorite::favoritedIds($userId, array_map('intval', array_column($suggestions, 'product_id'))),
            'extraScripts' => ['js/favorite.js'],
        ]);
    }
}
