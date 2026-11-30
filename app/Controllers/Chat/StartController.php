<?php

namespace App\Controllers\Chat;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Conversation;
use App\Models\Product;

/**
 * Nút "Nhắn tin cho người bán" ở trang chi tiết bài đăng: POST /products/{id}/chat.
 *
 * Luôn đi qua sp_get_or_create_conversation để bộ (sản phẩm, người mua) chỉ có một hộp thư duy nhất,
 * và để ràng buộc "không thể nhắn tin cho chính mình" trong DB vẫn là lớp chặn cuối cùng.
 */
final class StartController extends Controller
{
    public function store(Request $request): Response
    {
        $userId = (int) Auth::id();
        $productId = (int) $request->param('id', 0);
        $product = $productId > 0 ? Product::find($productId) : null;

        if ($product === null) {
            $this->abort(404, 'Không tìm thấy bài đăng bạn muốn hỏi.');
        }

        if ((int) $product['seller_id'] === $userId) {
            $this->abort(403, 'Bạn là người bán của bài đăng này nên không thể tự nhắn tin cho mình.');
        }

        // Chặn IDOR: bài đã bán, bị admin ẩn hoặc hết hạn vẫn còn trong DB nên nếu chỉ kiểm tra
        // "tồn tại" thì người lạ dò product_id và mở được hộp thư kèm thông báo cho người bán.
        if (Product::isUnavailable($product) && !Auth::isAdmin()) {
            $this->abort(404, 'Bài đăng không còn khả dụng.');
        }

        $conversationId = Conversation::getOrCreate($productId, $userId);

        return $this->redirect('chat/' . $conversationId);
    }
}
