<?php

namespace App\Models;

use App\Core\BusinessException;
use App\Core\Database;
use App\Core\DatabaseException;

/**
 * Theo dõi người bán (bảng seller_follows).
 *
 * database/ không có thủ tục sp_* nào cho bảng này (sp_toggle_favorite chỉ dành cho favorites),
 * nên đây là ngoại lệ có chủ đích giống MeetPoint::createCustom: bật/tắt bằng INSERT/DELETE có
 * prepared statement trên đúng cặp khóa (follower_id, seller_id). trg_follows_bi vẫn là cổng cuối:
 * chặn tự theo dõi chính mình và chặn theo dõi tài khoản không ACTIVE.
 *
 * Notification "người bán bạn theo dõi có bài mới" do trg_products_ai ghi, app không tự INSERT.
 */
final class Follow
{
    /** Bật/tắt theo dõi; trả về true nếu vừa theo dõi. */
    public static function toggle(int $followerId, int $sellerId): bool
    {
        if ($followerId <= 0) {
            throw new BusinessException('Hãy đăng nhập để theo dõi người bán.');
        }

        if ($followerId === $sellerId) {
            throw new BusinessException('Bạn không thể tự theo dõi chính mình.');
        }

        // v_user_public_profile chỉ chứa tài khoản ACTIVE, nên phép kiểm này đủ chặn theo dõi
        // tài khoản bị khóa/chưa xác thực trước khi trigger của DB lên tiếng.
        if (User::publicProfile($sellerId) === null) {
            throw new BusinessException('Không tìm thấy người bán này.');
        }

        if (self::isFollowing($followerId, $sellerId)) {
            Database::execute(
                'DELETE FROM seller_follows WHERE follower_id = ? AND seller_id = ?',
                [$followerId, $sellerId]
            );

            return false;
        }

        try {
            Database::execute(
                'INSERT INTO seller_follows (follower_id, seller_id) VALUES (?, ?)',
                [$followerId, $sellerId]
            );
        } catch (DatabaseException $e) {
            // Hai cú nhấp liên tiếp: lần thứ hai va khóa PRIMARY KEY, coi như đã theo dõi.
            if (Database::isUniqueViolation($e)) {
                return true;
            }

            throw $e;
        }

        return true;
    }

    public static function isFollowing(int $followerId, int $sellerId): bool
    {
        if ($followerId <= 0 || $sellerId <= 0) {
            return false;
        }

        return Database::fetch(
            'SELECT 1 FROM seller_follows WHERE follower_id = ? AND seller_id = ?',
            [$followerId, $sellerId]
        ) !== null;
    }

    /**
     * Tập id người bán tôi đang theo dõi trong một danh sách, để trang nào có nhiều nút cũng chỉ
     * hỏi DB một lần.
     *
     * @param array<int, int> $sellerIds
     * @return array<int, int>
     */
    public static function followedIds(int $followerId, array $sellerIds): array
    {
        if ($followerId <= 0 || $sellerIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($sellerIds), '?'));

        $rows = Database::fetchAll(
            'SELECT seller_id FROM seller_follows WHERE follower_id = ? AND seller_id IN (' . $placeholders . ')',
            array_merge([$followerId], array_map('intval', $sellerIds))
        );

        return array_map(static fn (array $row): int => (int) $row['seller_id'], $rows);
    }

    /**
     * Danh sách người bán tôi đang theo dõi, kèm số bài đang bán và số bài mới 7 ngày gần đây.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function followingList(int $followerId, int $limit, int $offset = 0): array
    {
        return Database::fetchAll(
            "SELECT f.seller_id, u.full_name, u.avatar_url, u.faculty, f.created_at AS followed_at,
                    (SELECT COUNT(*) FROM products p
                      WHERE p.seller_id = f.seller_id AND p.status = 'SELLING' AND p.deleted_at IS NULL) AS selling_count,
                    (SELECT COUNT(*) FROM products p
                      WHERE p.seller_id = f.seller_id AND p.status = 'SELLING' AND p.deleted_at IS NULL
                        AND p.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) AS new_week_count,
                    (SELECT COUNT(*) FROM seller_follows x WHERE x.seller_id = f.seller_id) AS follower_count
               FROM seller_follows f
               JOIN users u ON u.user_id = f.seller_id
              WHERE f.follower_id = ? AND u.status = 'ACTIVE'
              ORDER BY f.created_at DESC
              LIMIT ? OFFSET ?",
            [$followerId, $limit, $offset]
        );
    }

    public static function countFollowing(int $followerId): int
    {
        return (int) Database::scalar(
            "SELECT COUNT(*) FROM seller_follows f
               JOIN users u ON u.user_id = f.seller_id
              WHERE f.follower_id = ? AND u.status = 'ACTIVE'",
            [$followerId]
        );
    }

    /**
     * Bài mới của những người tôi theo dõi (chỉ bài Đang bán còn hạn, theo v_product_listing).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function newProducts(int $followerId, int $limit): array
    {
        return Database::fetchAll(
            'SELECT l.*, f.created_at AS followed_at
               FROM v_product_listing l
               JOIN seller_follows f ON f.seller_id = l.seller_id
              WHERE f.follower_id = ?
              ORDER BY l.created_at DESC, l.product_id DESC
              LIMIT ?',
            [$followerId, $limit]
        );
    }
}
