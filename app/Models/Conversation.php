<?php

namespace App\Models;

use App\Core\Database;

/**
 * Cuộc trò chuyện theo ngữ cảnh sản phẩm (bảng conversations, view v_conversation_summary).
 *
 * Một hội thoại duy nhất cho bộ ba (sản phẩm, người mua) nên bấm "Nhắn tin" nhiều lần không tạo
 * hộp thư mới. Tạo/đọc đều qua thủ tục: sp_get_or_create_conversation (kèm OUT) và
 * sp_mark_conversation_read; đọc danh sách dùng view vì view đã tính sẵn số tin chưa đọc của từng bên.
 */
final class Conversation
{
    /** @return array<string, mixed>|null */
    public static function find(int $conversationId): ?array
    {
        if ($conversationId <= 0) {
            return null;
        }

        return Database::fetch(
            'SELECT conversation_id, product_id, buyer_id, seller_id, last_message_at, created_at
               FROM conversations
              WHERE conversation_id = ?',
            [$conversationId]
        );
    }

    /**
     * Lấy hội thoại của (bài đăng, người đang chat); tạo mới nếu chưa có.
     * DB từ chối nếu bài không tồn tại, đã bị xóa, hoặc người mua chính là người bán.
     */
    public static function getOrCreate(int $productId, int $userId): int
    {
        $conversationId = Database::callWithOut('sp_get_or_create_conversation', [$productId, $userId, Database::OUT]);

        return (int) $conversationId;
    }

    /**
     * Hộp thư của một người: mỗi hội thoại kèm tin cuối và số tin chưa đọc *của chính người này*.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function inbox(int $userId, int $limit, int $offset): array
    {
        return Database::fetchAll(
            'SELECT conversation_id, product_id, product_title, thumbnail_url, price, product_status,
                    buyer_id, buyer_name, seller_id, seller_name, last_message_at,
                    last_message_type, last_message_preview,
                    IF(buyer_id = ?, seller_id, buyer_id)   AS other_id,
                    IF(buyer_id = ?, seller_name, buyer_name) AS other_name,
                    IF(buyer_id = ?, buyer_unread, seller_unread) AS unread
               FROM v_conversation_summary
              WHERE buyer_id = ? OR seller_id = ?
              ORDER BY last_message_at IS NULL, last_message_at DESC, conversation_id DESC
              LIMIT ? OFFSET ?',
            [$userId, $userId, $userId, $userId, $userId, $limit, $offset]
        );
    }

    public static function countInbox(int $userId): int
    {
        return (int) Database::scalar(
            'SELECT COUNT(*) FROM v_conversation_summary WHERE buyer_id = ? OR seller_id = ?',
            [$userId, $userId]
        );
    }

    /** Tổng tin chưa đọc của mọi hội thoại, dùng cho huy hiệu trên nút "Tin nhắn". */
    public static function unreadTotal(int $userId): int
    {
        return (int) Database::scalar(
            'SELECT COALESCE(SUM(IF(buyer_id = ?, buyer_unread, seller_unread)), 0)
               FROM v_conversation_summary
              WHERE buyer_id = ? OR seller_id = ?',
            [$userId, $userId, $userId]
        );
    }

    /**
     * Hội thoại mà người này là thành viên, gắn thêm thông tin đối phương để render.
     *
     * @return array<string, mixed>|null
     */
    public static function inboxRow(int $userId, int $conversationId): ?array
    {
        return Database::fetch(
            'SELECT conversation_id, product_id, product_title, thumbnail_url, price, product_status,
                    buyer_id, buyer_name, seller_id, seller_name,
                    IF(buyer_id = ?, seller_id, buyer_id)     AS other_id,
                    IF(buyer_id = ?, seller_name, buyer_name) AS other_name
               FROM v_conversation_summary
              WHERE conversation_id = ? AND (buyer_id = ? OR seller_id = ?)',
            [$userId, $userId, $conversationId, $userId, $userId]
        );
    }

    public static function isMember(?array $conversation, int $userId): bool
    {
        if ($conversation === null || $userId <= 0) {
            return false;
        }

        return (int) $conversation['buyer_id'] === $userId || (int) $conversation['seller_id'] === $userId;
    }

    /**
     * Danh mục id hội thoại còn tin chưa đọc của người này; dùng cho nút "đánh dấu tất cả đã đọc".
     *
     * @return array<int, int>
     */
    public static function unreadConversationIds(int $userId): array
    {
        $rows = Database::fetchAll(
            'SELECT conversation_id FROM v_conversation_summary
              WHERE (buyer_id = ? AND buyer_unread > 0) OR (seller_id = ? AND seller_unread > 0)',
            [$userId, $userId]
        );

        return array_map(static fn (array $row): int => (int) $row['conversation_id'], $rows);
    }
}
