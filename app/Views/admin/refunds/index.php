<?php

use App\Core\View;
use App\Models\Transaction;
use App\Services\AdminGrid;

/**
 * Hàng đợi hoàn tiền /admin/refunds — các khoản sandbox đã thu nhưng giao dịch bị hủy.
 *
 * Danh sách đọc thẳng v_pending_refunds (payments.status = 'PAID' AND transactions.status = 'CANCELLED')
 * nên khoản vừa hoàn tự rời khỏi trang: sp_refund_payment đổi status sang REFUNDED, không cần lọc ở app.
 * Nút Hoàn tiền là POST duy nhất, id nằm trong đường dẫn, app không tự UPDATE bảng payments.
 *
 * @var array<int, array<string, mixed>> $items
 * @var int $total
 * @var string $sum
 * @var AdminGrid $grid
 * @var string $sortKey
 * @var string $sortDir
 * @var array<string, mixed> $gridQuery
 * @var array<string, mixed> $paginator
 */
$path = '/admin/refunds';
$n = static fn (mixed $value): string => number_format((int) $value, 0, ',', '.');
$th = static fn (string $key, string $label): string => View::partial('admin/partials/sort', [
    'grid' => $grid, 'path' => $path, 'query' => $gridQuery, 'key' => $key, 'label' => $label,
    'sort' => $sortKey, 'dir' => $sortDir,
]);
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Hoàn tiền chờ duyệt</h1>
        <p class="page-head-sub">
            <?php echo e($n($total)); ?> khoản đã thu tiền nhưng giao dịch đã hủy · tổng
            <?php echo e(money($sum)); ?>.
        </p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e(url('/admin/transactions')); ?>">Danh sách giao dịch</a>
</div>

<?php if ($items === []): ?>
    <?php echo View::partial('partials/empty_state', [
        'emptyTitle' => 'Không còn khoản nào chờ hoàn',
        'emptyText' => 'Hàng đợi chỉ chứa khoản thanh toán sandbox đã PAID của giao dịch CANCELLED.',
        'emptyIcon' => 'wallet',
    ]); ?>
<?php else: ?>
    <div class="table-wrap">
        <table class="table admin-table">
            <thead>
                <tr>
                    <th><?php echo $th('payment_id', 'Khoản'); ?></th>
                    <th><?php echo $th('transaction_code', 'Giao dịch'); ?></th>
                    <th>Người mua</th>
                    <th>Người bán</th>
                    <th><?php echo $th('amount', 'Số tiền'); ?></th>
                    <th><?php echo $th('paid_at', 'Thu lúc'); ?></th>
                    <th><?php echo $th('cancelled_at', 'Hủy lúc'); ?></th>
                    <th>Hành động</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $row): ?>
                    <?php $paymentId = (int) $row['payment_id']; ?>
                    <tr>
                        <td data-label="Khoản">#<?php echo $paymentId; ?></td>
                        <td data-label="Giao dịch">
                            <a href="<?php echo e(url('/admin/transactions/' . (int) $row['transaction_id'])); ?>">
                                <?php echo e((string) $row['transaction_code']); ?>
                            </a>
                            <?php if (trim((string) ($row['cancel_reason'] ?? '')) !== ''): ?>
                                <span class="cell-sub"><?php echo e((string) $row['cancel_reason']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Người mua">
                            <a href="<?php echo e(url('/admin/users/' . (int) $row['buyer_id'])); ?>">
                                <?php echo e($row['buyer_name'] === null ? 'Tài khoản #' . (int) $row['buyer_id'] : (string) $row['buyer_name']); ?>
                            </a>
                        </td>
                        <td data-label="Người bán">
                            <a href="<?php echo e(url('/admin/users/' . (int) $row['seller_id'])); ?>">
                                <?php echo e($row['seller_name'] === null ? 'Tài khoản #' . (int) $row['seller_id'] : (string) $row['seller_name']); ?>
                            </a>
                        </td>
                        <td data-label="Số tiền" class="text-strong"><?php echo e(money((string) $row['amount'])); ?></td>
                        <td data-label="Thu lúc"><?php echo $row['paid_at'] === null ? '—' : e(format_datetime((string) $row['paid_at'])); ?></td>
                        <td data-label="Hủy lúc"><?php echo $row['cancelled_at'] === null ? '—' : e(format_datetime((string) $row['cancelled_at'])); ?></td>
                        <td data-label="Hành động">
                            <form method="post" action="<?php echo e(url('/admin/refunds/' . $paymentId . '/refund')); ?>">
                                <?php echo csrf_field(); ?>
                                <button class="btn btn-danger btn-sm" type="submit"
                                        data-confirm="Hoàn <?php echo e(money((string) $row['amount'])); ?> cho khoản #<?php echo $paymentId; ?>? sp_refund_payment sẽ đổi khoản sang ĐÃ HOÀN TIỀN và không hoàn tác được.">
                                    Hoàn tiền
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <p class="text-small mt-4 mb-0">
        Hoàn tiền chỉ áp dụng cho khoản sandbox đã thu; <?php echo e(Transaction::METHOD_LABELS['CASH']); ?>
        không có dòng nào trong bảng payments.
    </p>
    <?php echo View::partial('partials/pagination', ['paginator' => $paginator, 'label' => 'khoản chờ hoàn']); ?>
<?php endif; ?>
