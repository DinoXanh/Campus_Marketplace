<?php

namespace App\Controllers\Transactions;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\MeetPoint;
use App\Models\Payment;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\UniversityDomain;
use App\Services\TransactionAccess;

/**
 * Trang chi tiết giao dịch /transactions/{id}.
 *
 * Quyền xem xử lý ngay ở TransactionAccess::assertVisible (404 khi không có đơn, 403 khi người
 * thứ ba gõ tay URL) và admin xem được để đối chiếu. Ngoài ra trang còn cần dữ liệu cho tiện ích
 * chọn điểm hẹn trên bản đồ: danh sách điểm nhà trường gợi ý, tâm + zoom của trường và điểm đang
 * chọn để JS không phải đoán tọa độ.
 */
final class ShowController extends Controller
{
    public function show(Request $request): Response
    {
        $transaction = TransactionAccess::assertVisible((int) $request->param('id', 0));
        $userId = (int) Auth::id();
        $domainId = (int) (Auth::user()['domain_id'] ?? 0);

        $transaction = $this->expirePendingRequest($transaction, $userId);

        $isParty = TransactionAccess::role($transaction, $userId) !== TransactionAccess::ROLE_ADMIN;
        $transactionId = (int) $transaction['transaction_id'];

        return $this->view('transactions/show', [
            'title' => 'Giao dịch ' . (string) $transaction['transaction_code'],
            'transaction' => $transaction,
            'role' => TransactionAccess::role($transaction, $userId),
            'actions' => TransactionAccess::actions($transaction, $userId),
            'history' => Transaction::history($transactionId),
            'payment' => Payment::latest($transactionId),
            // Hai đánh giá của đơn (nếu có) + vì sao form không hiện, để view in đúng lý do bằng tiếng Việt.
            'reviews' => Review::forTransaction($transactionId),
            'reviewState' => Review::state($transaction, $userId),
            // Bản đồ chỉ hiện trong modal xác nhận/điều khoản của hai bên, admin xem lại không cần nạp Leaflet.
            'points' => $isParty ? MeetPoint::suggestedForDomain($domainId) : [],
            'campus' => $isParty ? UniversityDomain::campus($domainId > 0 ? $domainId : null) : null,
            'extraScripts' => ['js/transaction-page.js'],
            'extraCdnStyles' => $isParty ? [(string) config('map.css')] : [],
            'extraCdnScripts' => $isParty ? [(string) config('map.js')] : [],
        ]);
    }

    /**
     * Yêu cầu mua quá hạn phản hồi (pending_tx_ttl_hours) được hủy ngay khi người bán mở trang,
     * bằng đúng sp_cancel_transaction mà scripts/cron.php vẫn gọi.
     *
     * Làm ở bước hiển thị để trang không bày ra nút "Xác nhận/Từ chối" đã hết hiệu lực: thủ tục sẽ
     * từ chối trên đơn CANCELLED, người bán chỉ nhận được lỗi tiếng Việt mà không hiểu vì sao.
     * Người mua và admin không kích hoạt hủy vì họ không phải người có trách nhiệm phản hồi.
     *
     * @param array<string, mixed> $transaction
     * @return array<string, mixed>
     */
    private function expirePendingRequest(array $transaction, int $userId): array
    {
        $id = (int) $transaction['transaction_id'];

        if ((string) $transaction['status'] !== 'PENDING' || (int) $transaction['seller_id'] !== $userId) {
            return $transaction;
        }

        $requestedAt = strtotime((string) $transaction['requested_at']);

        if ($requestedAt === false
            || $requestedAt + Setting::int('pending_tx_ttl_hours', 72) * 3600 > time()) {
            return $transaction;
        }

        Transaction::cancel($id, $userId, 'Quá hạn phản hồi yêu cầu mua', false);
        Flash::info('Yêu cầu mua đã quá hạn phản hồi nên hệ thống hủy đơn này khi bạn mở trang. '
            . 'Bài đăng vẫn đang bán và bạn có thể nhận yêu cầu mới.');

        return TransactionAccess::assertVisible($id);
    }
}
