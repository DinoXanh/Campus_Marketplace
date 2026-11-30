<?php

namespace App\Controllers\Users;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Follow;
use App\Models\User;

/**
 * POST /users/{id}/follow - nút "Theo dõi"/"Bỏ theo dõi" trên hồ sơ người bán.
 *
 * Làm ngoại lệ ghi đã ghi trong App\Models\Follow: bảng seller_follows không có thủ tục sp_*,
 * nên app bật/tắt bằng prepared INSERT/DELETE trên đúng cặp khóa. trg_follows_bi vẫn chặn tự theo
 * dõi và tài khoản ngoài ACTIVE; bài mới của người được theo dõi do trg_products_ai thông báo.
 */
final class FollowController extends Controller
{
    public function toggle(Request $request): Response
    {
        $userId = (int) Auth::id();
        $sellerId = (int) $request->param('id', 0);
        $seller = $sellerId > 0 ? User::publicProfile($sellerId) : null;

        if ($seller === null) {
            $this->abort(404, 'Hồ sơ không tồn tại hoặc không khả dụng.');
        }

        $isFollowing = Follow::toggle($userId, $sellerId);
        $followers = (int) ($seller['follower_count'] ?? 0) + ($isFollowing ? 1 : -1);

        if ($request->wantsJson()) {
            return $this->json([
                'ok' => true,
                'is_following' => $isFollowing,
                'follower_count' => max(0, $followers),
                'message' => $isFollowing
                    ? 'Đã theo dõi ' . (string) $seller['full_name'] . '.'
                    : 'Đã bỏ theo dõi ' . (string) $seller['full_name'] . '.',
            ]);
        }

        return $this->backWithFlash('success', $isFollowing
            ? 'Đã theo dõi ' . (string) $seller['full_name'] . ', bài mới của người này sẽ hiện trong mục "Người bán đang theo dõi".'
            : 'Đã bỏ theo dõi ' . (string) $seller['full_name'] . '.');
    }
}
