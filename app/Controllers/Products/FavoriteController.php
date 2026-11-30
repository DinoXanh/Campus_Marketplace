<?php

namespace App\Controllers\Products;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Favorite;
use App\Models\Product;

/**
 * Bật/tắt bài yêu thích. Nút tim gửi POST kèm CSRF qua fetch(); nếu trình duyệt tắt JS thì
 * form thường vẫn hoạt động (flash + quay lại trang cũ).
 */
final class FavoriteController extends Controller
{
    public function toggle(Request $request): Response
    {
        $productId = (int) $request->param('id', 0);
        $userId = (int) Auth::id();

        $product = $productId > 0 ? Product::find($productId) : null;

        if ($product === null) {
            $this->abort(404, 'Không tìm thấy bài đăng.');
        }

        $isFavorite = Favorite::toggle($userId, $productId);
        $count = Favorite::productCount($productId);

        if ($request->wantsJson()) {
            return $this->json([
                'ok' => true,
                'is_favorite' => $isFavorite,
                'favorite_count' => $count,
                'message' => $isFavorite ? 'Đã lưu vào mục Yêu thích.' : 'Đã bỏ bài khỏi mục Yêu thích.',
            ]);
        }

        return $this->backWithFlash('success', $isFavorite
            ? 'Đã lưu "' . (string) $product['title'] . '" vào mục Yêu thích.'
            : 'Đã bỏ "' . (string) $product['title'] . '" khỏi mục Yêu thích.');
    }
}
