<?php

namespace App\Controllers\Transactions;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Models\Payment;
use App\Services\TransactionAccess;

/**
 * Cổng thanh toán giả lập cho giao dịch chọn phương thức SANDBOX.
 *
 * Màn hình chỉ có hai lựa chọn "Thanh toán thành công" / "Thanh toán thất bại" và một ô lý do
 * (tùy chọn), tuyệt đối không có trường số thẻ, CVV hay mật khẩu ngân hàng: khoản thanh toán ghi
 * vào DB chỉ gồm số tiền, mã tham chiếu giả lập do app sinh và trạng thái. Toàn bộ quyền và ràng
 * buộc còn lại do sp_pay_sandbox + trg_payments_bi/bu quyết (chỉ người mua, chỉ đơn SANDBOX,
 * chỉ khi đơn còn CONFIRMED/IN_PROGRESS, không trả lại khoản đã PAID).
 */
final class SandboxController extends Controller
{
    private const REASON_MAX = 255;

    /** Trang "cổng" - hiện số tiền, mã đơn và hai nút mô phỏng kết quả. */
    public function show(Request $request): Response
    {
        $transaction = $this->sandboxTransaction();

        return $this->view('transactions/sandbox', [
            'title' => 'Cổng thanh toán giả lập',
            'transaction' => $transaction,
            'payment' => Payment::latest((int) $transaction['transaction_id']),
        ]);
    }

    /**
     * Một lượt mô phỏng: p_success = 1 -> PAID kèm mã tham chiếu, 0 -> FAILED kèm lý do.
     * DB tự tái sử dụng khoản UNPAID cũ nên bấm thất bại rồi bấm thành công không tạo dòng thứ hai.
     */
    public function pay(Request $request): Response
    {
        $transaction = $this->sandboxTransaction();
        $id = (int) $transaction['transaction_id'];
        $success = $request->input('success') === '1';
        $reason = $this->failureReason($request->str('failure_reason'));

        Payment::paySandbox($id, (int) Auth::id(), $success, $success ? null : $reason);

        Flash::success($success
            ? 'Cổng giả lập báo thanh toán thành công. Hai bên xác nhận giao nhận là đơn hoàn thành.'
            : 'Cổng giả lập báo thanh toán thất bại: ' . ($reason ?? 'Thanh toán thất bại') . '.');

        return $this->redirect('transactions/' . $id);
    }

    /** Chỉ mở màn hình này cho đơn sandbox; đơn tiền mặt/chuyển khoản quay về trang chi tiết. */
    private function sandboxTransaction(): array
    {
        $transaction = TransactionAccess::assertVisible((int) $this->request->param('id', 0));

        if ((string) $transaction['payment_method'] !== 'SANDBOX') {
            throw new HttpException(404, 'Giao dịch này không dùng cổng thanh toán sandbox.');
        }

        return $transaction;
    }

    private function failureReason(string $raw): ?string
    {
        $text = trim($raw);

        if ($text === '') {
            return null;
        }

        if (mb_strlen($text) > self::REASON_MAX) {
            throw new BusinessException('Lý do thất bại tối đa ' . self::REASON_MAX . ' ký tự.');
        }

        return $text;
    }
}
