<?php

namespace App\Controllers\Transactions;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Models\Transaction;
use App\Services\TransactionForm;

/**
 * Nút "Mua ngay" trên trang chi tiết bài đăng -> POST /products/{id}/purchase.
 *
 * App không tự kiểm tra "bài của mình", "còn đang bán" hay "đã gửi yêu cầu chưa": cả ba đều là
 * quy tắc DB (trg_transactions_bi + UNIQUE uq_tx_one_active_per_product / uq_tx_one_pending_per_buyer).
 * Handler bắt BusinessException, flashing nguyên văn thông báo tiếng Việt của DB rồi đưa người dùng
 * về trang cũ, nên luồng lỗi không cần try/catch ở đây.
 */
final class PurchaseController extends Controller
{
    /** Độ dài cột transactions.buyer_note. */
    private const NOTE_MAX = 500;

    public function store(Request $request): Response
    {
        $productId = (int) $request->param('id', 0);
        $userId = (int) Auth::id();

        $offer = TransactionForm::price($request->str('offer'), 'giá đề nghị');
        $method = TransactionForm::method($request->str('payment_method'));
        $note = $this->note($request->str('note'));

        $transactionId = Transaction::requestPurchase($productId, $userId, $offer, $method, $note);
        $transaction = Transaction::find($transactionId) ?? [];
        $code = (string) ($transaction['transaction_code'] ?? '');

        Flash::success('Đã gửi yêu cầu mua' . ($code === '' ? '' : ', mã giao dịch ' . $code)
            . '. Người bán sẽ phản hồi trong mục "Tôi bán".');

        return $this->redirect('transactions/' . $transactionId);
    }

    /**
     * Cột buyer_note là VARCHAR(500): cắt quá dài sẽ bị MySQL báo "Data too long" (lỗi hệ thống),
     * nên báo lại bằng thông báo nghiệp vụ tiếng Việt.
     */
    private function note(string $raw): ?string
    {
        $text = trim($raw);

        if ($text === '') {
            return null;
        }

        if (mb_strlen($text) > self::NOTE_MAX) {
            throw new BusinessException('Ghi chú tối đa ' . self::NOTE_MAX . ' ký tự.');
        }

        return $text;
    }
}
