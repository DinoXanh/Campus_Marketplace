<?php

namespace App\Models;

use App\Core\BusinessException;
use App\Core\Database;
use App\Core\DatabaseException;

/**
 * Đánh giá lẫn nhau sau giao dịch (bảng reviews).
 *
 * Ghi duy nhất qua sp_submit_review: thủ tục tự CALL sp_as_user, tự mở transaction và để
 * trg_reviews_bi kiểm toàn bộ quy tắc (chỉ đơn COMPLETED, chỉ hai bên, còn trong
 * review_window_days, tự điền reviewee_id/reviewee_role). App vì thế không bao giờ INSERT
 * trực tiếp và cũng không tự tính reviewee.
 *
 * users.rating_avg / rating_count do trigger gọi sp_i_refresh_rating cập nhật, nên điểm trung bình
 * trên hồ sơ luôn là số DB tính, không phải số PHP suy đoán.
 */
final class Review
{
    /** Cột rating SMALLINT và chk_review_rating chỉ nhận 1..5. */
    public const MIN_RATING = 1;
    public const MAX_RATING = 5;

    /** VARCHAR(1000) của reviews.comment. */
    public const MAX_COMMENT = 1000;

    /** @return array<int, int> danh sách mức sao để vẽ ô vuông 1..5 */
    public static function levels(): array
    {
        return range(self::MIN_RATING, self::MAX_RATING);
    }

    /** Nhãn tiếng Việt cho từng mức sao, dùng làm aria-label trên ô chọn. */
    public const LEVEL_LABELS = [
        1 => '1 sao - Rất tệ',
        2 => '2 sao - Kém',
        3 => '3 sao - Bình thường',
        4 => '4 sao - Tốt',
        5 => '5 sao - Rất tốt',
    ];

    /**
     * Ghi một đánh giá. Trả về review_id mới.
     *
     * uq_review_once (transaction_id, reviewer_id) là chìa khóa UNIQUE chứ không phải trigger, nên
     * lần đánh giá thứ hai bay ra SQLSTATE 23000; ở đây đổi thành thông báo tiếng Việt để người
     * dùng không thấy trang 500.
     */
    public static function submit(int $transactionId, int $reviewerId, int $rating, ?string $comment): int
    {
        if ($rating < self::MIN_RATING || $rating > self::MAX_RATING) {
            throw new BusinessException('Số sao phải từ 1 đến 5.');
        }

        $comment = $comment === null ? null : trim($comment);

        if ($comment !== null && $comment !== '' && mb_strlen($comment) > self::MAX_COMMENT) {
            throw new BusinessException('Nhận xét tối đa ' . self::MAX_COMMENT . ' ký tự.');
        }

        try {
            $reviewId = Database::callWithOut('sp_submit_review', [
                $transactionId,
                $reviewerId,
                $rating,
                $comment === '' ? null : $comment,
                Database::OUT,
            ]);
        } catch (DatabaseException $e) {
            if (Database::isUniqueViolation($e)) {
                throw new BusinessException('Bạn đã đánh giá giao dịch này rồi; mỗi bên chỉ được đánh giá một lần.');
            }

            throw $e;
        }

        return (int) $reviewId;
    }

    /**
     * Hai đánh giá của một giao dịch (kèm tên người viết) cho khối "Đánh giá" ở trang chi tiết.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forTransaction(int $transactionId): array
    {
        return Database::fetchAll(
            'SELECT r.review_id, r.transaction_id, r.reviewer_id, r.reviewee_id, r.reviewee_role,
                    r.rating, r.`comment`, r.created_at, u.full_name AS reviewer_name, u.avatar_url AS reviewer_avatar
               FROM reviews r
               JOIN users u ON u.user_id = r.reviewer_id
              WHERE r.transaction_id = ?
              ORDER BY r.review_id',
            [$transactionId]
        );
    }

    /**
     * Đánh giá mà một người nhận được (dùng cho hồ sơ công khai). reviewee_role = SELLER để lọc
     * riêng nhận xét về vai trò người bán nếu sau này cần tách.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forReviewee(int $userId, int $limit, int $offset = 0): array
    {
        return Database::fetchAll(
            'SELECT r.review_id, r.transaction_id, r.reviewee_role, r.rating, r.`comment`, r.created_at,
                    u.user_id AS reviewer_id, u.full_name AS reviewer_name, u.avatar_url AS reviewer_avatar
               FROM reviews r
               JOIN users u ON u.user_id = r.reviewer_id
              WHERE r.reviewee_id = ?
              ORDER BY r.review_id DESC
              LIMIT ? OFFSET ?',
            [$userId, $limit, $offset]
        );
    }

    public static function countForReviewee(int $userId): int
    {
        return (int) Database::scalar('SELECT COUNT(*) FROM reviews WHERE reviewee_id = ?', [$userId]);
    }

    /**
     * Điểm trung bình do chính DB tính (users.rating_avg, bản chất là AVG(rating) của sp_i_refresh_rating).
     */
    public static function averageFor(int $userId): float
    {
        return (float) Database::scalar(
            'SELECT IFNULL((SELECT ROUND(AVG(rating), 2) FROM reviews WHERE reviewee_id = ?), 0)',
            [$userId]
        );
    }

    /**
     * Người này còn đánh giá được giao dịch không, kèm lý do tiếng Việt để in ra UI.
     *
     * v_transaction_detail đã có sẵn buyer_reviewed / seller_reviewed nên không cần SELECT thêm.
     * Đây chỉ là tầng "ẩn nút"; trg_reviews_bi vẫn kiểm lại toàn bộ khi ghi.
     *
     * @param array<string, mixed> $transaction
     * @return array{allowed: bool, reason: string, reviewee_id: int, window_days: int}
     */
    public static function state(array $transaction, int $userId): array
    {
        $status = (string) ($transaction['status'] ?? '');
        $isBuyer = (int) ($transaction['buyer_id'] ?? 0) === $userId;
        $isSeller = (int) ($transaction['seller_id'] ?? 0) === $userId;
        $windowDays = Setting::int('review_window_days', 30);

        $state = [
            'allowed' => false,
            'reason' => '',
            'reviewee_id' => $isBuyer ? (int) ($transaction['seller_id'] ?? 0) : (int) ($transaction['buyer_id'] ?? 0),
            'window_days' => $windowDays,
        ];

        if (!$isBuyer && !$isSeller) {
            $state['reason'] = 'Chỉ người mua và người bán của giao dịch này mới đánh giá được.';

            return $state;
        }

        if ($status !== 'COMPLETED') {
            $state['reason'] = 'Chỉ được đánh giá sau khi giao dịch hoàn thành.';

            return $state;
        }

        $already = $isBuyer ? (int) ($transaction['buyer_reviewed'] ?? 0) : (int) ($transaction['seller_reviewed'] ?? 0);

        if ($already === 1) {
            $state['reason'] = 'Bạn đã đánh giá giao dịch này rồi; mỗi bên chỉ được đánh giá một lần.';

            return $state;
        }

        $completedAt = strtotime((string) ($transaction['completed_at'] ?? ''));

        if ($completedAt === false) {
            $state['reason'] = 'Giao dịch chưa ghi thời điểm hoàn thành nên chưa mở form đánh giá.';

            return $state;
        }

        if (time() > $completedAt + $windowDays * 86400) {
            $state['reason'] = 'Đã quá thời hạn đánh giá (' . $windowDays . ' ngày kể từ khi giao dịch hoàn thành).';

            return $state;
        }

        $state['allowed'] = true;

        return $state;
    }
}
