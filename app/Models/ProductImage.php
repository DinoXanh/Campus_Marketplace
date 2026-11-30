<?php

namespace App\Models;

use App\Core\Database;

/**
 * Ảnh của bài đăng.
 *
 * Thêm ảnh cho bài đã đăng không có thủ tục riêng nên dùng INSERT chuẩn bị sẵn với đầy đủ
 * cột bắt buộc (product_id, image_url, file_size_bytes, mime_type, width, height, sort_order);
 * trg_images_bi vẫn chặn vượt max_images_per_product và tự đặt ảnh đầu tiên làm ảnh chính,
 * còn products.thumbnail_url do trg_images_ai/au/ad đồng bộ.
 */
final class ProductImage
{
    /** @return array<int, array<string, mixed>> Ảnh của bài, xếp theo thứ tự hiển thị. */
    public static function forProduct(int $productId): array
    {
        return Database::fetchAll(
            'SELECT image_id, product_id, image_url, mime_type, file_size_bytes, width, height,
                    is_primary, sort_order, created_at
               FROM product_images
              WHERE product_id = ?
              ORDER BY is_primary DESC, sort_order, image_id',
            [$productId]
        );
    }

    /**
     * Một ảnh kèm seller_id của bài để Controller so sánh quyền sở hữu trước khi đụng tới DB.
     *
     * @return array<string, mixed>|null
     */
    public static function find(int $imageId): ?array
    {
        return Database::fetch(
            'SELECT i.image_id, i.product_id, i.image_url, i.is_primary, p.seller_id, p.status
               FROM product_images i
               JOIN products p ON p.product_id = i.product_id
              WHERE i.image_id = ? AND p.deleted_at IS NULL',
            [$imageId]
        );
    }

    /**
     * Thêm ảnh vào bài đã đăng.
     *
     * @param array<string, mixed> $image kết quả UploadService::storeProductImage()
     */
    public static function add(int $productId, array $image): int
    {
        $nextSort = (int) Database::scalar(
            'SELECT IFNULL(MAX(sort_order), -1) + 1 FROM product_images WHERE product_id = ?',
            [$productId]
        );

        Database::execute(
            'INSERT INTO product_images (product_id, image_url, is_primary, sort_order, mime_type, file_size_bytes, width, height)
             VALUES (?, ?, 0, ?, ?, ?, ?, ?)',
            [
                $productId,
                (string) $image['url'],
                $nextSort,
                (string) $image['mime'],
                (int) $image['size'],
                (int) $image['width'],
                (int) $image['height'],
            ]
        );

        return Database::lastInsertId();
    }

    /**
     * Ảnh theo đúng vị trí người dùng chọn lúc upload. sp_post_product ghi sort_order = chỉ số
     * phần tử trong mảng p_images nên suy ra được image_id của ảnh đại diện người dùng đã chọn.
     *
     * @return array<string, mixed>|null
     */
    public static function byUploadIndex(int $productId, int $index): ?array
    {
        return Database::fetch(
            'SELECT image_id, is_primary FROM product_images WHERE product_id = ? AND sort_order = ?',
            [$productId, $index]
        );
    }

    /** Đổi ảnh đại diện: thủ tục tự kiểm tra chủ bài và bật/tắt cờ is_primary. */
    public static function setPrimary(int $userId, int $imageId): void
    {
        Database::call('sp_set_primary_image', [$userId, $imageId]);
    }

    /** Xóa ảnh qua sp_delete_product_image; thủ tục tự chọn ảnh chính mới nếu ảnh bị xóa là ảnh chính. */
    public static function delete(int $userId, int $imageId): void
    {
        Database::call('sp_delete_product_image', [$userId, $imageId]);
    }

    /**
     * Đường dẫn thumbnail của một ảnh bài đăng. Ảnh sản phẩm luôn được lưu kèm file <tên>_t.jpg
     * (quy ước của UploadService); thiếu file thumbnail thì trả về ảnh gốc.
     */
    public static function thumbnailOf(?string $imageUrl): string
    {
        if ($imageUrl === null || $imageUrl === '') {
            return '';
        }

        $thumb = preg_replace('/\.[a-z0-9]+$/i', '', $imageUrl) . '_t.jpg';

        if ($thumb !== $imageUrl && is_file(PUBLIC_PATH . '/' . $thumb)) {
            return $thumb;
        }

        return $imageUrl;
    }
}
