<?php

namespace App\Models;

use App\Core\Database;

/**
 * Khoản thanh toán sandbox.
 *
 * Chỉ ghi qua sp_pay_sandbox: thủ tục tự khóa dòng giao dịch, tự kiểm tra người thao tác là
 * người mua, bài dùng phương thức SANDBOX và chưa có khoản PAID. App không INSERT/UPDATE
 * bảng payments, nên không có đường nào lưu số thẻ: cột gateway_txn_ref chỉ chứa mã tham chiếu
 * giả lập do cổng trả về (chk_pay_paid, chk_pay_gateway trong DB cũng chặn ghi tay).
 */
final class Payment
{
    /** ENUM status của bảng payments. */
    public const STATUSES = ['UNPAID', 'PAID', 'REFUNDED', 'FAILED'];

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        'UNPAID' => 'Chưa thanh toán',
        'PAID' => 'Đã thanh toán',
        'REFUNDED' => 'Đã hoàn tiền',
        'FAILED' => 'Thanh toán thất bại',
    ];

    /** @var array<string, string> Lớp badge vuông ứng với từng trạng thái. */
    public const STATUS_BADGES = [
        'UNPAID' => 'badge-warning',
        'PAID' => 'badge-success',
        'REFUNDED' => 'badge-muted',
        'FAILED' => 'badge-danger',
    ];

    /**
     * Khoản thanh toán gần nhất của giao dịch - đúng dòng mà v_transaction_detail hiển thị,
     * để trạng thái trên màn chi tiết và trên cổng giả lập không lệch nhau.
     */
    public static function latest(int $transactionId): ?array
    {
        return Database::fetch(
            'SELECT payment_id, transaction_id, amount, method, status, gateway_name, gateway_txn_ref,
                    failure_reason, paid_at, created_at
               FROM payments
              WHERE transaction_id = ?
              ORDER BY payment_id DESC
              LIMIT 1',
            [$transactionId]
        );
    }

    /**
     * Mô phỏng một lượt thanh toán ở cổng sandbox.
     *
     * p_success = 0 => khoản ở FAILED và DB tự điền lý do "Thanh toán thất bại" khi để trống.
     * Mã tham chiếu tự sinh theo thời gian + ngẫu nhiên vì uq_pay_gateway_ref cấm trùng
     * (gateway_name, gateway_txn_ref) và DB không có thủ tục sinh mã.
     *
     * @return int payment_id của khoản vừa xử lý
     */
    public static function paySandbox(int $transactionId, int $buyerId, bool $success, ?string $failureReason = null): int
    {
        $reference = 'SBX' . date('ymdHis') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

        return (int) Database::callWithOut(
            'sp_pay_sandbox',
            [
                $transactionId,
                $buyerId,
                null,
                $success ? $reference : null,
                $success ? 1 : 0,
                $failureReason,
                Database::OUT,
            ]
        );
    }

    /**
     * Danh sách "đã trả nhưng giao dịch bị hủy" - hàng đợi hoàn tiền của admin (v_pending_refunds).
     *
     * View không có cột trạng thái riêng nên chỉ lọc/sắp xếp theo các cột nó expose;
     * tên người mua/bán lấy thêm bằng JOIN để admin khỏi mở từng giao dịch.
     *
     * @param string $orderBy chuỗi đã whitelist ở AdminGrid, KHÔNG nối request trực tiếp
     * @return array<int, array<string, mixed>>
     */
    public static function pendingRefunds(string $orderBy = 'r.payment_id DESC', int $limit = 25, int $offset = 0): array
    {
        return Database::fetchAll(
            'SELECT r.payment_id, r.transaction_id, r.transaction_code, r.amount, r.paid_at, r.cancelled_at,
                    r.cancel_reason, r.buyer_id, r.seller_id,
                    bu.full_name AS buyer_name, se.full_name AS seller_name
               FROM v_pending_refunds r
               LEFT JOIN users bu ON bu.user_id = r.buyer_id
               LEFT JOIN users se ON se.user_id = r.seller_id
              ORDER BY ' . $orderBy . '
              LIMIT ? OFFSET ?',
            [$limit, $offset]
        );
    }

    public static function pendingRefundCount(): int
    {
        return (int) Database::scalar('SELECT COUNT(*) FROM v_pending_refunds');
    }

    /** Tổng số tiền đang chờ hoàn - DECIMAL nên trả về chuỗi, view dùng money(). */
    public static function pendingRefundSum(): string
    {
        return (string) Database::scalar('SELECT IFNULL(SUM(amount), 0) FROM v_pending_refunds');
    }

    /**
     * Hoàn tiền một khoản.
     *
     * sp_refund_payment tự CALL sp_as_user, tự kiểm tra "chỉ người bán hoặc quản trị viên" và
     * đổi payments.status = 'REFUNDED'. App không UPDATE bảng payments ở bất kỳ đâu khác.
     */
    public static function refund(int $paymentId, int $actorId): void
    {
        Database::call('sp_refund_payment', [$paymentId, $actorId]);
    }
}
