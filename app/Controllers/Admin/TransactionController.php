<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Models\Payment;
use App\Models\Review;
use App\Models\Transaction;
use App\Services\AdminGrid;

/**
 * /admin/transactions - danh sách và dòng thời gian giao dịch, CHỈ ĐỌC.
 *
 * Đề bài cấm admin sửa tùy ý giao dịch đã hoàn thành và DB cũng không cấp thủ tục nào để làm việc
 * đó: không có nút sửa, không có route POST ở đây. Hành động duy nhất admin có với một giao dịch là
 * hoàn tiền khoản PAID đang chờ (RefundController). Nền dữ liệu là v_transaction_detail nên số liệu
 * trùng khớp trang "Giao dịch của tôi" của người dùng.
 */
final class TransactionController extends AdminController
{
    private const GRID = [
        'transaction_id' => 'transaction_id',
        'code' => 'transaction_code',
        'status' => 'status',
        'price' => 'agreed_price',
        'requested_at' => 'requested_at',
        'completed_at' => 'completed_at',
        'buyer' => 'buyer_name',
        'seller' => 'seller_name',
    ];

    public function index(Request $request): Response
    {
        $grid = new AdminGrid(self::GRID, 'requested_at');
        $filters = $this->filters($request);
        $total = Transaction::adminCount($filters);
        $context = $this->grid($request, $grid, '/admin/transactions', $total, $this->queryParams($filters), 'transaction_id DESC');

        return $this->adminView('admin/transactions/index', $context + [
            'pageTitle' => 'Giao dịch',
            'items' => Transaction::adminPage($filters, $context['orderBy'], $context['perPage'], $context['offset']),
            'total' => $total,
            'sum' => Transaction::adminSum($filters),
            'statusCounts' => Transaction::adminStatusCounts(),
            'filters' => $filters,
        ]);
    }

    /** Dòng thời gian: transaction_history do trigger tự ghi, không có đường sửa từ admin. */
    public function show(Request $request): Response
    {
        $transactionId = $request->int('id');
        $detail = Transaction::detail($transactionId);

        if ($detail === null) {
            $this->abort(404, 'Giao dịch không tồn tại.');
        }

        return $this->adminView('admin/transactions/show', [
            'pageTitle' => 'Giao dịch ' . (string) $detail['transaction_code'],
            'transaction' => $detail,
            'history' => Transaction::history($transactionId),
            'payment' => Payment::latest($transactionId),
            'reviews' => Review::forTransaction($transactionId),
        ]);
    }

    /** GET /admin/transactions/export */
    public function export(Request $request): Response
    {
        $grid = new AdminGrid(self::GRID, 'requested_at');
        $filters = $this->filters($request);
        $context = $this->grid($request, $grid, '/admin/transactions', 0, $this->queryParams($filters), 'transaction_id DESC');
        $rows = Transaction::adminPage($filters, $context['orderBy'], AdminGrid::EXPORT_LIMIT, 0);

        return AdminGrid::csvResponse('giao-dich.csv', [
            'ID', 'Mã đơn', 'Trạng thái', 'Bài đăng', 'Người mua', 'Người bán', 'Giá niêm yết', 'Giá chốt',
            'Phương thức', 'Điểm hẹn', 'Yêu cầu', 'Hoàn thành', 'Hủy', 'Lý do hủy', 'Thanh toán',
        ], array_map(static fn (array $row): array => [
            $row['transaction_id'],
            $row['transaction_code'],
            Transaction::STATUS_LABELS[$row['status']] ?? $row['status'],
            $row['product_title'],
            $row['buyer_name'],
            $row['seller_name'],
            $row['listed_price'],
            $row['agreed_price'],
            Transaction::METHOD_SHORT[$row['payment_method']] ?? $row['payment_method'],
            $row['meeting_point_name'],
            $row['requested_at'],
            $row['completed_at'],
            $row['cancelled_at'],
            $row['cancel_reason'],
            $row['payment_status'],
        ], $rows));
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        return [
            'q' => trim($request->str('q')),
            'status' => strtoupper($request->str('status')),
            'method' => strtoupper($request->str('method')),
            'from' => trim($request->str('from')),
            'to' => trim($request->str('to')),
        ];
    }
}
