<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Favorite;
use App\Models\Follow;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;

/**
 * Trang hồ sơ công khai /users/{id}: tên, avatar, điểm uy tín, số giao dịch, số bài đang bán,
 * nhận xét người khác viết về người này và lưới bài đăng dùng lại đúng component thẻ sản phẩm
 * của toàn site.
 *
 * Nguồn dữ liệu là view v_user_public_profile nên chỉ tài khoản ACTIVE mới hiển thị. Điểm trung bình
 * và số lượt đánh giá lấy nguyên từ cột users.rating_avg / rating_count do sp_i_refresh_rating cập
 * nhật khi có đánh giá mới - app không tự tính lại.
 */
final class UserController extends Controller
{
    private const PRODUCT_LIMIT = 8;

    /** Số nhận xét hiển thị ngay trên hồ sơ; phần còn lại xem theo từng giao dịch. */
    private const REVIEW_LIMIT = 10;

    public function show(Request $request): Response
    {
        $userId = (int) $request->param('id', 0);
        $profile = $userId > 0 ? User::publicProfile($userId) : null;

        if ($profile === null) {
            $this->abort(404, 'Hồ sơ không tồn tại hoặc không khả dụng.');
        }

        $viewerId = (int) Auth::id();

        // Bài đang bán của người này đi qua đúng bộ lọc mặc định của trang tìm kiếm
        $products = Product::bySeller($userId, self::PRODUCT_LIMIT);
        $reviews = Review::forReviewee($userId, self::REVIEW_LIMIT);

        return $this->view('users/show', [
            'title' => (string) $profile['full_name'] . ' | Campus Marketplace',
            'profile' => $profile,
            'products' => $products,
            'favorited' => Favorite::favoritedIds($viewerId, array_map('intval', array_column($products, 'product_id'))),
            'reviews' => $reviews,
            'reviewCount' => Review::countForReviewee($userId),
            // Chỉ người khác mới có nút theo dõi / báo cáo; chính mình thì không có gì để báo cáo.
            'isSelf' => $viewerId > 0 && $viewerId === $userId,
            'isFollowing' => $viewerId > 0 && $viewerId !== $userId && Follow::isFollowing($viewerId, $userId),
            'extraScripts' => ['js/favorite.js'],
        ]);
    }
}
