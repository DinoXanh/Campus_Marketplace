<?php

namespace App\Models;

use App\Core\Database;

/**
 * Bài yêu thích của người dùng.
 *
 * Bật/tắt luôn đi qua sp_toggle_favorite (thủ tục tự CALL sp_as_user, tự mở transaction và
 * trả về trạng thái mới qua tham số OUT). Cột products.favorite_count do trigger trên bảng
 * favorites đồng bộ nên app không tự cộng/trừ.
 */
final class Favorite
{
    /**
     * Bật/tắt yêu thích; trả về true nếu bài vừa được thêm vào danh sách.
     */
    public static function toggle(int $userId, int $productId): bool
    {
        $isFavorite = Database::callWithOut('sp_toggle_favorite', [$userId, $productId, Database::OUT]);

        return (int) $isFavorite === 1;
    }

    /**
     * Tập id bài viết người dùng đã yêu thích trong một danh sách, để render nút tim một lần
     * cho cả trang thay vì hỏi DB từng card.
     *
     * @param array<int, int> $productIds
     * @return array<int, int>
     */
    public static function favoritedIds(int $userId, array $productIds): array
    {
        if ($userId <= 0 || $productIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($productIds), '?'));

        $rows = Database::fetchAll(
            'SELECT product_id FROM favorites WHERE user_id = ? AND product_id IN (' . $placeholders . ')',
            array_merge([$userId], array_map('intval', $productIds))
        );

        return array_map(static fn (array $row): int => (int) $row['product_id'], $rows);
    }

    public static function isFavorite(int $userId, int $productId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        return Database::fetch('SELECT 1 FROM favorites WHERE user_id = ? AND product_id = ?', [$userId, $productId]) !== null;
    }

    /**
     * Danh sách bài đã lưu, giữ cả bài đang ẩn / đã bán / hết hạn vì người dùng vẫn cần nhìn thấy
     * để biết tình trạng món đồ (view công khai v_product_listing sẽ loại các bài này).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function list(int $userId, int $limit, int $offset): array
    {
        return Database::fetchAll(
            'SELECT p.product_id, p.title, p.price, p.is_negotiable, p.item_condition, p.status,
                    p.thumbnail_url, p.location_text, p.view_count, p.favorite_count,
                    p.expires_at, f.created_at AS favorited_at,
                    c.full_path AS category_path, p.seller_id, u.full_name AS seller_name,
                    u.avatar_url AS seller_avatar
               FROM favorites f
               JOIN products p ON p.product_id = f.product_id AND p.deleted_at IS NULL
               JOIN users u ON u.user_id = p.seller_id
               LEFT JOIN v_category_tree c ON c.category_id = p.category_id
              WHERE f.user_id = ?
              ORDER BY f.created_at DESC, f.product_id DESC
              LIMIT ? OFFSET ?',
            [$userId, $limit, $offset]
        );
    }

    public static function count(int $userId): int
    {
        return (int) Database::scalar('SELECT COUNT(*) FROM favorites WHERE user_id = ?', [$userId]);
    }

    /**
     * Số người yêu thích của một bài, đọc lại sau khi bật/tắt để AJAX cập nhật đúng con số
     * (products.favorite_count do trigger đồng bộ nên giá trị này luôn khớp với bảng favorites).
     */
    public static function productCount(int $productId): int
    {
        return (int) Database::scalar('SELECT favorite_count FROM products WHERE product_id = ?', [$productId]);
    }
}
