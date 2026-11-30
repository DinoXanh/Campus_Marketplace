<?php

namespace App\Controllers\Transactions;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Setting;
use App\Models\Transaction;
use App\Services\PaginationService;

/**
 * Trang "Giao dịch của tôi" (/my/transactions): hai tab "Tôi mua" / "Tôi bán", lọc theo trạng thái.
 *
 * Nguồn dữ liệu là v_transaction_detail nên một câu hỏi dùng được cho cả hai vai trò; cột cần xem
 * (đối tác, giá, điểm hẹn, trạng thái thanh toán) view đã ghép sẵn.
 */
final class MyController extends Controller
{
    private const PER_PAGE = 10;

    public function index(Request $request): Response
    {
        $userId = (int) Auth::id();
        $side = $this->side($request->query('side'));
        $status = $this->status($request->query('status'));
        $total = Transaction::countForUser($userId, $side, $status);
        $page = PaginationService::clampPage(max(1, $request->int('page')), $total, self::PER_PAGE);

        return $this->view('transactions/mine', [
            'title' => 'Giao dịch của tôi',
            'transactions' => Transaction::forUser($userId, $side, $status, self::PER_PAGE, ($page - 1) * self::PER_PAGE),
            'side' => $side,
            'currentStatus' => $status,
            'statusCounts' => Transaction::statusCounts($userId, $side),
            'pagination' => PaginationService::make($total, self::PER_PAGE, $page, '/my/transactions', $request->queryAll()),
            // Đọc từ system_settings qua fn_setting_int để lời nhắc trên trang khớp đúng sp_cancel_stale_transactions.
            'ttlHours' => Setting::int('pending_tx_ttl_hours', 72),
        ]);
    }

    /** Tab đang mở: buy = làm người mua, sell = làm người bán. */
    private function side(mixed $raw): string
    {
        $side = strtolower(trim((string) $raw));

        return $side === 'sell' ? 'sell' : 'buy';
    }

    /** rỗng = mọi trạng thái; giá trị ngoài ENUM là đánh URL tay nên trả 404. */
    private function status(mixed $raw): string
    {
        $status = strtoupper(trim((string) $raw));

        if ($status === '') {
            return '';
        }

        if (!in_array($status, Transaction::STATUSES, true)) {
            throw new HttpException(404, 'Trạng thái giao dịch không hợp lệ.');
        }

        return $status;
    }
}
