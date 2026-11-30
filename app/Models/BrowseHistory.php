<?php

namespace App\Models;

use App\Core\Database;

/**
 * Lịch sử khám phá của một người dùng: bài đã xem (view_history) và từ khóa đã tìm (search_history).
 *
 * Hai bảng này do DB ghi: sp_record_view (view_count + view_history trong cùng transaction) và
 * sp_log_search. App chỉ ĐỌC, vì vậy mọi danh sách ở đây là suy ra từ dữ liệu đã có chứ không có
 * đường ghi riêng. Gợi ý sản phẩm cũng chỉ dùng dữ liệu đó - chưa có mô hình chấm điểm nào khác.
 */
final class BrowseHistory
{
    /** Số danh mục gần đây nhất dùng để gợi ý. */
    private const SUGGEST_CATEGORY_LIMIT = 3;

    /**
     * Bài tôi đã xem gần đây, mới nhất trước.
     *
     * Dùng v_product_detail (chứ không phải v_product_listing) để người dùng vẫn thấy bài đã bán
     * hoặc đã hết hạn - card có badge trạng thái. Bài admin ẩn chỉ hiện khi chính tôi là người bán.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function viewedProducts(int $userId, int $limit, int $offset = 0): array
    {
        return Database::fetchAll(
            'SELECT d.*, v.last_viewed_at, v.view_count AS times_viewed
               FROM view_history v
               JOIN v_product_detail d ON d.product_id = v.product_id
              WHERE v.user_id = ?
                AND (d.hidden_by_admin = 0 OR d.seller_id = ?)
              ORDER BY v.last_viewed_at DESC, v.product_id DESC
              LIMIT ? OFFSET ?',
            [$userId, $userId, $limit, $offset]
        );
    }

    public static function countViewed(int $userId): int
    {
        return (int) Database::scalar(
            'SELECT COUNT(*) FROM view_history v
               JOIN v_product_detail d ON d.product_id = v.product_id
              WHERE v.user_id = ? AND (d.hidden_by_admin = 0 OR d.seller_id = ?)',
            [$userId, $userId]
        );
    }

    /**
     * Từ khóa đã tìm, gộp các lần lặp lại để danh sách gọn và hiển thị số lần tìm.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function recentSearches(int $userId, int $limit): array
    {
        return Database::fetchAll(
            'SELECT keyword,
                    COUNT(*) AS times,
                    MAX(searched_at) AS last_searched_at,
                    SUM(COALESCE(result_count, 0)) AS total_results
               FROM search_history
              WHERE user_id = ? AND keyword IS NOT NULL AND TRIM(keyword) <> \'\'
              GROUP BY keyword
              ORDER BY last_searched_at DESC
              LIMIT ?',
            [$userId, $limit]
        );
    }

    /**
     * Bộ lọc của một lần tìm gần đây, trả nguyên chuỗi JSON để view tự decode.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function recentSearchFilters(int $userId, int $limit): array
    {
        return Database::fetchAll(
            'SELECT search_id, keyword, filters, result_count, searched_at
               FROM search_history
              WHERE user_id = ?
              ORDER BY search_id DESC
              LIMIT ?',
            [$userId, $limit]
        );
    }

    /**
     * Danh mục người này xem nhiều gần đây: (category_id => số bài đã xem trong danh mục).
     *
     * @return array<int, int>
     */
    public static function topCategories(int $userId, int $limit = self::SUGGEST_CATEGORY_LIMIT): array
    {
        $rows = Database::fetchAll(
            'SELECT d.category_id, COUNT(*) AS hits
               FROM view_history v
               JOIN v_product_detail d ON d.product_id = v.product_id
              WHERE v.user_id = ?
              GROUP BY d.category_id
              ORDER BY hits DESC, MAX(v.last_viewed_at) DESC
              LIMIT ?',
            [$userId, $limit]
        );

        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row['category_id']] = (int) $row['hits'];
        }

        return $result;
    }

    /**
     * Như topCategories nhưng kèm tên/slug danh mục để view in ra link - trang lịch sử tìm kiếm
     * và khối gợi ý ở trang chủ cần nhãn, không cần con số.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function topCategoryRows(int $userId, int $limit = self::SUGGEST_CATEGORY_LIMIT): array
    {
        return Database::fetchAll(
            'SELECT c.category_id, c.name, c.slug, COUNT(*) AS hits
               FROM view_history v
               JOIN v_product_detail d ON d.product_id = v.product_id
               JOIN v_category_tree c ON c.category_id = d.category_id
              WHERE v.user_id = ? AND c.is_active = 1
              GROUP BY c.category_id, c.name, c.slug
              ORDER BY hits DESC, MAX(v.last_viewed_at) DESC
              LIMIT ?',
            [$userId, $limit]
        );
    }

    /**
     * Gợi ý đơn giản: bài đang bán trong danh mục tôi hay xem, bỏ qua bài của tôi và bài tôi đã xem.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function suggestions(int $userId, int $limit): array
    {
        $categories = array_keys(self::topCategories($userId));

        if ($categories === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($categories), '?'));

        return Database::fetchAll(
            'SELECT l.*
               FROM v_product_listing l
              WHERE l.category_id IN (' . $placeholders . ')
                AND l.seller_id <> ?
                AND NOT EXISTS (
                    SELECT 1 FROM view_history vh WHERE vh.user_id = ? AND vh.product_id = l.product_id
                )
              ORDER BY l.created_at DESC, l.product_id DESC
              LIMIT ?',
            array_merge($categories, [$userId, $userId, $limit])
        );
    }
}
