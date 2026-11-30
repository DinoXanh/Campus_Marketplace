<?php

namespace App\Services;

use App\Core\HttpException;
use App\Models\Product;
use App\Models\ProductImage;

/**
 * Kiểm tra quyền trên bài đăng, đặt ở tầng Service để mọi action sửa/xóa/ẩn dùng chung một quy tắc.
 *
 * Đề bài yêu cầu tài khoản B mở URL sửa/xóa bài của tài khoản A phải nhận 403, kể cả GET lẫn POST:
 * bài không tồn tại -> 404, bài tồn tại nhưng của người khác -> 403.
 */
final class ProductAccess
{
    /**
     * Bài đăng thuộc về người dùng này, đồng thời lấy cả ảnh để khỏi truy vấn lại.
     *
     * @return array{product: array<string, mixed>, images: array<int, array<string, mixed>>}
     */
    public static function ownedWithImages(int $userId, int $productId): array
    {
        $product = self::assertOwned($userId, $productId);

        return ['product' => $product, 'images' => ProductImage::forProduct($productId)];
    }

    /**
     * @return array<string, mixed> bài đăng của chính người dùng
     */
    public static function assertOwned(int $userId, int $productId): array
    {
        $product = Product::find($productId);

        if ($product === null) {
            throw new HttpException(404, 'Không tìm thấy bài đăng bạn muốn quản lý.');
        }

        if ((int) $product['seller_id'] !== $userId) {
            throw new HttpException(403, 'Bài đăng này thuộc về người bán khác, bạn không có quyền sửa, ẩn hoặc xóa.');
        }

        return $product;
    }

    /**
     * Ảnh thuộc về bài đăng của chính người dùng; dùng cho route /products/{id}/images/{imageId}/...
     *
     * @return array<string, mixed>
     */
    public static function assertOwnedImage(int $userId, int $imageId): array
    {
        $image = ProductImage::find($imageId);

        if ($image === null) {
            throw new HttpException(404, 'Không tìm thấy ảnh bạn muốn thao tác.');
        }

        if ((int) $image['seller_id'] !== $userId) {
            throw new HttpException(403, 'Ảnh thuộc bài đăng của người bán khác, bạn không có quyền sửa đổi.');
        }

        return $image;
    }
}
