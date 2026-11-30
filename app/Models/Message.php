<?php

namespace App\Models;

use App\Core\Database;

/**
 * Tin nhắn trong một cuộc trò chuyện.
 *
 * Ghi luôn qua sp_send_message (thủ tục tự CALL sp_as_user, mở transaction, trả message_id qua OUT);
 * trigger trg_messages_bi là nơi chặn cuối cùng: người gửi phải là thành viên, tài khoản ACTIVE,
 * PRICE_OFFER phải có giá, LOCATION phải có điểm hẹn đang bật, và tin SYSTEM không do user gửi.
 * Vì vậy app chỉ cần gửi đúng loại TEXT | PRICE_OFFER | LOCATION.
 */
final class Message
{
    public const MAX_CONTENT = 2000;

    /** Loại tin người dùng được tự gửi; SYSTEM dành riêng cho nghiệp vụ nội bộ của DB. */
    public const TYPES = ['TEXT', 'PRICE_OFFER', 'LOCATION'];

    /** @return array<string, mixed>|null */
    public static function find(int $messageId): ?array
    {
        return Database::fetch('SELECT message_id, conversation_id, sender_id FROM messages WHERE message_id = ?', [$messageId]);
    }

    /**
     * Gửi một tin nhắn và trả id vừa tạo.
     *
     * @param int|null $offeredPrice chỉ bắt buộc với PRICE_OFFER
     * @param int|null $meetingPointId chỉ bắt buộc với LOCATION
     */
    public static function send(int $conversationId, int $senderId, string $type, ?string $content, ?int $offeredPrice, ?int $meetingPointId): int
    {
        return (int) Database::callWithOut('sp_send_message', [
            $conversationId,
            $senderId,
            $type,
            $content,
            $offeredPrice,
            $meetingPointId,
            Database::OUT,
        ]);
    }

    /**
     * Đánh dấu toàn bộ tin của đối phương đã đọc; trả về số tin vừa chuyển trạng thái.
     * Thủ tục tự kiểm tra thành viên và nâng/hạ read_at cùng thông báo NEW_MESSAGE tương ứng.
     */
    public static function markRead(int $conversationId, int $userId): int
    {
        return (int) Database::callWithOut('sp_mark_conversation_read', [$conversationId, $userId, Database::OUT]);
    }

    /**
     * N tin cuối của hội thoại (hoặc N tin ngay trước $beforeMessageId khi bấm "Xem tin cũ hơn"),
     * trả về theo thứ tự thời gian tăng dần để render thẳng xuống khung chat.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function tail(int $conversationId, int $limit, int $beforeMessageId = 0): array
    {
        $sql = 'SELECT ' . self::COLUMNS . '
                  FROM messages m
                  JOIN users u ON u.user_id = m.sender_id
                  LEFT JOIN meeting_points mp ON mp.point_id = m.meeting_point_id
                 WHERE m.conversation_id = ?';
        $bindings = [$conversationId];

        if ($beforeMessageId > 0) {
            $sql .= ' AND m.message_id < ?';
            $bindings[] = $beforeMessageId;
        }

        $rows = Database::fetchAll($sql . ' ORDER BY m.message_id DESC LIMIT ?', array_merge($bindings, [$limit]));

        return array_reverse($rows);
    }

    /**
     * Tin mới hơn một id (con trỏ polling). message_id tăng dần theo thời gian ghi nên đủ để so sánh,
     * tránh trường hợp hai tin cùng sent_at bị bỏ sót hoặc lặp lại.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function after(int $conversationId, int $afterMessageId, int $limit): array
    {
        return Database::fetchAll(
            'SELECT ' . self::COLUMNS . '
               FROM messages m
               JOIN users u ON u.user_id = m.sender_id
               LEFT JOIN meeting_points mp ON mp.point_id = m.meeting_point_id
              WHERE m.conversation_id = ? AND m.message_id > ?
              ORDER BY m.message_id ASC
              LIMIT ?',
            [$conversationId, $afterMessageId, $limit]
        );
    }

    public static function lastId(int $conversationId): int
    {
        return (int) Database::scalar('SELECT COALESCE(MAX(message_id), 0) FROM messages WHERE conversation_id = ?', [$conversationId]);
    }

    /** Số tin cũ hơn một id — dùng để quyết định có hiện nút "Xem tin cũ hơn" hay không. */
    public static function countBefore(int $conversationId, int $messageId): int
    {
        if ($messageId <= 0) {
            return 0;
        }

        return (int) Database::scalar(
            'SELECT COUNT(*) FROM messages WHERE conversation_id = ? AND message_id < ?',
            [$conversationId, $messageId]
        );
    }

    /**
     * Số tin mình gửi nhưng đối phương chưa đọc; bằng 0 thì mọi bong bóng của mình đều hiện "Đã đọc".
     * Polling trả con số này vì trạng thái READ đổi trên tin cũ (message_id nhỏ hơn con trỏ) nên
     * không xuất hiện trong danh sách tin mới.
     */
    public static function awaitingRead(int $conversationId, int $senderId): int
    {
        return (int) Database::scalar(
            "SELECT COUNT(*) FROM messages WHERE conversation_id = ? AND sender_id = ? AND status <> 'READ'",
            [$conversationId, $senderId]
        );
    }

    /** Cột dùng chung cho các câu SELECT tin nhắn của một hội thoại. */
    private const COLUMNS = 'm.message_id, m.conversation_id, m.sender_id, m.message_type, m.content,
            m.offered_price, m.status, m.sent_at, m.read_at, m.meeting_point_id,
            u.full_name AS sender_name, u.avatar_url AS sender_avatar,
            mp.name AS point_name, mp.address AS point_address';
}
