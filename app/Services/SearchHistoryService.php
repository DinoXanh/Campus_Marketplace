<?php

namespace App\Services;

use App\Core\Database;
use App\Core\Session;

/**
 * Ghi hoạt động khám phá bài đăng: lịch sử tìm kiếm và lượt xem.
 *
 * Cả hai đều phải đi qua thủ tục DB (sp_log_search, sp_record_view) vì lượt xem còn cộng
 * products.view_count và cập nhật view_history trong cùng transaction của thủ tục.
 */
final class SearchHistoryService
{
    /** Số bài ghi tạm trong session để một người bấm F5 không tính thành nhiều lượt xem. */
    private const DEDUPE_WINDOW = 60;

    /**
     * Lịch sử tìm kiếm chỉ có ý nghĩa với người đã đăng nhập; thủ tục tự bỏ qua khi
     * cả từ khóa và bộ lọc đều rỗng nên không cần kiểm tra lại ở app.
     */
    public static function logSearch(?int $userId, SearchFilters $filters, int $resultCount): void
    {
        if ($userId === null || $userId <= 0) {
            return;
        }

        Database::call('sp_log_search', [
            $userId,
            $filters->keyword() === '' ? null : $filters->keyword(),
            $filters->asJson(),
            $resultCount,
        ]);
    }

    /**
     * Ghi một lượt xem. sp_record_view tự bỏ qua khi người xem chính là người bán.
     */
    public static function recordView(?int $userId, int $productId): void
    {
        $viewed = (array) Session::get('_viewedProducts', []);

        if (in_array($productId, $viewed, true)) {
            return;
        }

        Database::call('sp_record_view', [$userId, $productId]);

        $viewed[] = $productId;

        Session::set('_viewedProducts', array_slice($viewed, -self::DEDUPE_WINDOW));
    }
}
