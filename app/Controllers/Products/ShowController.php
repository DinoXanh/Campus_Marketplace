<?php

namespace App\Controllers\Products;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Favorite;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Transaction;
use App\Services\SearchHistoryService;

/**
 * Trang chi tiết bài đăng /products/{id}.
 *
 * Nguồn dữ liệu là v_product_detail (view này giữ cả bài ẩn và bài đã bán) nên quyền xem
 * quyết định ở đây: bài không còn khả dụng chỉ chủ bài và admin xem được, người khác nhận 404
 * giống như bài không tồn tại để không lộ trạng thái riêng tư của người bán.
 */
final class ShowController extends Controller
{
    private const RELATED_LIMIT = 4;

    public function show(Request $request): Response
    {
        $productId = (int) $request->param('id', 0);
        $product = $productId > 0 ? Product::detail($productId) : null;

        if ($product === null) {
            $this->abort(404, 'Không tìm thấy bài đăng.');
        }

        $userId = Auth::id();
        $isOwner = $userId !== null && (int) $product['seller_id'] === $userId;
        $isHidden = Product::isUnavailable($product);

        if ($isHidden && !$isOwner && !Auth::isAdmin()) {
            $this->abort(404, 'Bài đăng không còn khả dụng.');
        }

        // sp_record_view tự bỏ qua khi người xem là người bán; ghi xong mới đọc lại bài
        // để số lượt hiển trên trang đã bao gồm lượt xem vừa tính.
        SearchHistoryService::recordView($userId, $productId);

        $product = Product::detail($productId);

        if ($product === null) {
            $this->abort(404, 'Không tìm thấy bài đăng.');
        }

        $products = Product::related((int) $product['category_id'], $productId, self::RELATED_LIMIT);
        // Một câu hỏi IN gộp cả bài đang xem và bài liên quan, thay vì hỏi riêng bài đang xem.
        $favoriteIds = Favorite::favoritedIds((int) $userId, array_merge(array_column($products, 'product_id'), [$productId]));

        // Người xem đã gửi yêu cầu mua cho bài này thì trang hiện link theo đơn cũ thay vì mở modal,
        // tránh trùng uq_tx_one_pending_per_buyer; DB vẫn là nơi chặn thật.
        $activeTransaction = (!$isOwner && $userId !== null) ? Transaction::activeForProduct($productId, (int) $userId) : null;

        return $this->view('products/show', [
            'title' => (string) $product['title'],
            'product' => $product,
            'images' => ProductImage::forProduct($productId),
            'related' => $products,
            'favorited' => $favoriteIds,
            'isFavorite' => in_array($productId, $favoriteIds, true),
            'isOwner' => $isOwner,
            'activeTransaction' => $activeTransaction,
            'extraScripts' => ['js/product-detail.js', 'js/favorite.js'],
        ]);
    }
}
