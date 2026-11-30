<?php

namespace App\Controllers\Transactions;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Review;
use App\Services\TransactionAccess;

/**
 * POST /transactions/{id}/review - một bên đánh giá bên kia sau khi đơn Hoàn thành.
 *
 * Controller chỉ chặn người ngoài (403) rồi giao hết cho sp_submit_review: tư cách bên tham gia,
 * trạng thái COMPLETED, thời hạn review_window_days và việc tự điền reviewee_id/reviewee_role đều
 * do trg_reviews_bi quyết định. Cột rating và độ dài nhận xét được kiểm ở Review::submit để lỗi
 * hiển thị ngay trên form thay vì để DB trả về thông báo chung.
 */
final class ReviewController extends Controller
{
    public function store(Request $request): Response
    {
        $transaction = TransactionAccess::assertVisible((int) $request->param('id', 0));
        $id = (int) $transaction['transaction_id'];

        Review::submit($id, (int) Auth::id(), $request->int('rating'), $request->str('comment'));

        return $this->redirectWithFlash(
            'transactions/' . $id,
            'success',
            'Đã gửi đánh giá. Điểm trung bình trên hồ sơ của đối phương vừa được cập nhật.'
        );
    }
}
