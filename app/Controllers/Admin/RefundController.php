<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Models\Payment;
use App\Services\AdminGrid;

/**
 * /admin/refunds - khoản sandbox đã thu tiền nhưng giao dịch bị hủy, cần hoàn.
 *
 * Danh sách lấy nguyên từ v_pending_refunds (payments.status = 'PAID' AND transactions.status =
 * 'CANCELLED'), nút Hoàn tiền gọi sp_refund_payment: thủ tục tự CALL sp_as_user, tự kiểm tra "chỉ
 * người bán hoặc quản trị viên" và đổi payments.status = 'REFUNDED'. App không UPDATE bảng payments,
 * nên sau khi hoàn thì dòng đó tự rời khỏi hàng đợi.
 */
final class RefundController extends AdminController
{
    private const GRID = [
        'payment_id' => 'r.payment_id',
        'amount' => 'r.amount',
        'paid_at' => 'r.paid_at',
        'cancelled_at' => 'r.cancelled_at',
        'transaction_code' => 'r.transaction_code',
    ];

    public function index(Request $request): Response
    {
        $grid = new AdminGrid(self::GRID, 'payment_id', 'desc');
        $total = Payment::pendingRefundCount();
        $context = $this->grid($request, $grid, '/admin/refunds', $total, [], 'r.payment_id DESC');

        return $this->adminView('admin/refunds/index', $context + [
            'pageTitle' => 'Hoàn tiền chờ duyệt',
            'items' => Payment::pendingRefunds($context['orderBy'], $context['perPage'], $context['offset']),
            'total' => $total,
            'sum' => Payment::pendingRefundSum(),
        ]);
    }

    /** POST /admin/refunds/{paymentId}/refund */
    public function refund(Request $request): Response
    {
        $paymentId = $request->int('paymentId');
        Payment::refund($paymentId, $this->adminId());

        return $this->redirectWithFlash('/admin/refunds', 'success', 'Đã hoàn khoản thanh toán #' . $paymentId . '. Khoản này không còn trong hàng đợi.');
    }
}
