<?php

namespace App\Models;

use App\Core\Database;

/**
 * Thông báo trong bảng notifications (chuông trên header + trang /notifications).
 *
 * Việc GHI thông báo luôn do trigger/thủ tục trong DB làm (sp_notify, trg_products_ai,
 * trg_reports_au, trg_transactions_au...), app không bao giờ INSERT. Đọc là phía duy nhất app chạm tới:
 * - thông báo chat để nguyên đường cũ sp_mark_conversation_read, vì đó là thủ tục duy nhất vừa đổi
 *   messages.status vừa dọn notification NEW_MESSAGE;
 * - các loại khác đánh dấu bằng UPDATE notifications.is_read = 1 (DB chưa có sp_* cho việc này).
 *   chk_notif_read (is_read = read_at IS NOT NULL) không phải viết tay: trg_notifications_bu tự điền
 *   read_at, nên chỉ cần đổi cờ. UPDATE luôn có điều kiện user_id = ? nên không ai đánh dấu hộ ai.
 */
final class Notification
{
    /** Nhãn tiếng Việt cho từng loại thông báo, dùng ở trang /notifications. */
    public const TYPE_LABELS = [
        'NEW_MESSAGE' => 'Tin nhắn',
        'TRANSACTION_REQUEST' => 'Yêu cầu giao dịch',
        'TRANSACTION_UPDATE' => 'Giao dịch',
        'REVIEW_RECEIVED' => 'Đánh giá',
        'REPORT_RESULT' => 'Báo cáo',
        'PRODUCT_UPDATE' => 'Bài đăng',
        'ACCOUNT' => 'Tài khoản',
        'SYSTEM' => 'Hệ thống',
    ];

    /** @return array<int, array<string, mixed>> */
    public static function list(int $userId, int $limit, int $offset, string $type = '', string $read = ''): array
    {
        $sql = 'SELECT notification_id, `type`, title, content, ref_type, ref_id, is_read, created_at
                  FROM notifications
                 WHERE user_id = ?';
        $bindings = [$userId];

        if ($type !== '') {
            $sql .= ' AND `type` = ?';
            $bindings[] = $type;
        }

        if ($read === '0' || $read === '1') {
            $sql .= ' AND is_read = ?';
            $bindings[] = (int) $read;
        }

        $sql .= ' ORDER BY notification_id DESC LIMIT ? OFFSET ?';

        return Database::fetchAll($sql, array_merge($bindings, [$limit, $offset]));
    }

    public static function count(int $userId): int
    {
        return (int) Database::scalar('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$userId]);
    }

    public static function countByType(int $userId, string $type): int
    {
        return (int) Database::scalar('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND `type` = ?', [$userId, $type]);
    }

    /** Số thông báo theo cặp bộ lọc (kiểu + trạng thái đọc) để đếm trên chip lọc. */
    public static function countFiltered(int $userId, string $type = '', string $read = ''): int
    {
        $sql = 'SELECT COUNT(*) FROM notifications WHERE user_id = ?';
        $bindings = [$userId];

        if ($type !== '') {
            $sql .= ' AND `type` = ?';
            $bindings[] = $type;
        }

        if ($read === '0' || $read === '1') {
            $sql .= ' AND is_read = ?';
            $bindings[] = (int) $read;
        }

        return (int) Database::scalar($sql, $bindings);
    }

    /**
     * Số thông báo chưa đọc theo từng kiểu, dùng cho nhãn bộ lọc trên /notifications.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function unreadTypeCounts(int $userId): array
    {
        return Database::fetchAll(
            'SELECT `type`, COUNT(*) AS total FROM notifications
              WHERE user_id = ? AND is_read = 0
              GROUP BY `type`',
            [$userId]
        );
    }

    public static function unreadCount(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        return (int) Database::scalar('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$userId]);
    }

    /** Một thông báo của đúng người đang xem; người khác nhận null để controller trả 404/403. */
    public static function findForUser(int $notificationId, int $userId): ?array
    {
        return Database::fetch(
            'SELECT notification_id, `type`, title, content, ref_type, ref_id, is_read, created_at
               FROM notifications
              WHERE notification_id = ? AND user_id = ?',
            [$notificationId, $userId]
        );
    }

    /**
     * Đánh dấu đã đọc theo id, chỉ trong phạm vi thông báo của chính người dùng.
     *
     * read_at do trg_notifications_bu tự điền nên câu UPDATE chỉ đổi cờ is_read.
     *
     * @param array<int, int> $ids
     */
    public static function markRead(int $userId, array $ids): int
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($ids))));

        if ($ids === []) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        return Database::execute(
            'UPDATE notifications SET is_read = 1
              WHERE user_id = ? AND is_read = 0 AND notification_id IN (' . $placeholders . ')',
            array_merge([$userId], $ids)
        );
    }

    /**
     * Đánh dấu đã đọc mọi thông báo không thuộc nhóm chat (nhóm chat đi qua
     * sp_mark_conversation_read để messages.status đổi theo).
     */
    public static function markAllReadExceptMessages(int $userId): int
    {
        return Database::execute(
            "UPDATE notifications SET is_read = 1
              WHERE user_id = ? AND is_read = 0 AND `type` <> 'NEW_MESSAGE'",
            [$userId]
        );
    }

    /**
     * id các hội thoại còn thông báo chưa đọc của người này; mở hội thoại sẽ dọn hết nhóm này.
     *
     * @return array<int, int>
     */
    public static function unreadConversationIds(int $userId): array
    {
        $rows = Database::fetchAll(
            "SELECT DISTINCT ref_id FROM notifications
              WHERE user_id = ? AND is_read = 0 AND `type` = 'NEW_MESSAGE' AND ref_type = 'CONVERSATION'",
            [$userId]
        );

        return array_map(static fn (array $row): int => (int) $row['ref_id'], $rows);
    }
}
