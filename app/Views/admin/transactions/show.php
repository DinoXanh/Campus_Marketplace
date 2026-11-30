<?php

use App\Core\View;
use App\Models\Payment;
use App\Models\Transaction;

/**
 * Hồ sơ một giao dịch trong /admin - CHỈ ĐỌC.
 *
 * Không có form sửa ở bất kỳ đâu: đề bài cấm admin sửa tùy ý giao dịch đã hoàn thành và DB cũng không
 * có thủ tục nào cho việc đó (transaction_status_history do trigger ghi, không đường sửa từ app).
 * Hành động duy nhất còn lại là hoàn tiền khoản PAID của giao dịch CANCELLED, nên nó là POST duy nhất
 * trong trang và chỉ hiện khi hội đủ hai điều kiện đó.
 *
 * @var array<string, mixed> $transaction
 * @var array<int, array<string, mixed>> $history
 * @var array<int, array<string, mixed>> $reviews
 * @var array<string, mixed>|null $payment
 */
$transactionId = (int) $transaction['transaction_id'];
$status = (string) $transaction['status'];
$paymentStatus = (string) ($transaction['payment_status'] ?? '');
$isRefundable = $payment !== null
    && (string) $payment['status'] === 'PAID'
    && $status === 'CANCELLED';
$n = static fn (mixed $value): string => number_format((int) $value, 0, ',', '.');
$dash = static fn (mixed $value): string => trim((string) ($value ?? '')) === '' ? '—' : e((string) $value);
$when = static fn (mixed $value): string => $value === null ? '—' : e(format_datetime((string) $value));
$latestStatus = $history === [] ? $status : (string) $history[count($history) - 1]['new_status'];
$pointLat = $transaction['meeting_latitude'] === null ? null : (float) $transaction['meeting_latitude'];
$pointLng = $transaction['meeting_longitude'] === null ? null : (float) $transaction['meeting_longitude'];
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">
            <?php echo e((string) $transaction['transaction_code']); ?>
            <span class="badge <?php echo e(Transaction::STATUS_BADGES[$status] ?? 'badge-muted'); ?>">
                <?php echo e(Transaction::STATUS_LABELS[$status] ?? $status); ?>
            </span>
        </h1>
        <p class="page-head-sub">
            Giao dịch #<?php echo $transactionId; ?> · yêu cầu <?php echo $when($transaction['requested_at']); ?>
            · chỉ đọc, không có nút sửa
        </p>
    </div>
    <div class="admin-actions">
        <a class="btn btn-secondary" href="<?php echo e(url('/admin/transactions')); ?>">Danh sách giao dịch</a>
        <a class="btn btn-ghost" href="<?php echo e(url('/products/' . (int) $transaction['product_id'])); ?>"
           target="_blank" rel="noopener noreferrer">Xem bài đăng</a>
    </div>
</div>

<div class="grid-2 mb-5">
    <div class="admin-panel">
        <div class="admin-panel-head"><h2 class="admin-panel-title">Hai bên và sản phẩm</h2></div>
        <div class="admin-panel-body">
            <dl class="admin-detail">
                <dt>Sản phẩm</dt>
                <dd>
                    <a href="<?php echo e(url('/admin/products/' . (int) $transaction['product_id'])); ?>">
                        <?php echo e((string) $transaction['product_title']); ?>
                    </a>
                    <span class="cell-sub">
                        #<?php echo (int) $transaction['product_id']; ?> ·
                        trạng thái bài: <?php echo e($transaction['product_status'] === null ? '—' : (string) $transaction['product_status']); ?>
                        <?php if ((int) ($transaction['is_negotiable'] ?? 0) === 1) { echo ' · có thương lượng'; } ?>
                    </span>
                </dd>
                <dt>Người mua</dt>
                <dd>
                    <a href="<?php echo e(url('/admin/users/' . (int) $transaction['buyer_id'])); ?>">
                        <?php echo e((string) $transaction['buyer_name']); ?>
                    </a>
                    <span class="cell-sub">
                        tài khoản #<?php echo (int) $transaction['buyer_id']; ?>
                        <?php if ((int) ($transaction['buyer_confirmed_handover'] ?? 0) === 1) { echo ' · đã xác nhận nhận hàng'; } ?>
                        <?php if ((int) ($transaction['buyer_reviewed'] ?? 0) === 1) { echo ' · đã đánh giá'; } ?>
                    </span>
                </dd>
                <dt>Người bán</dt>
                <dd>
                    <a href="<?php echo e(url('/admin/users/' . (int) $transaction['seller_id'])); ?>">
                        <?php echo e((string) $transaction['seller_name']); ?>
                    </a>
                    <span class="cell-sub">
                        tài khoản #<?php echo (int) $transaction['seller_id']; ?>
                        <?php if ((int) ($transaction['seller_confirmed_handover'] ?? 0) === 1) { echo ' · đã xác nhận giao hàng'; } ?>
                        <?php if ((int) ($transaction['seller_reviewed'] ?? 0) === 1) { echo ' · đã đánh giá'; } ?>
                    </span>
                </dd>
                <dt>Giá niêm yết</dt>
                <dd><?php echo e(money((string) $transaction['listed_price'])); ?></dd>
                <dt>Giá chốt</dt>
                <dd class="text-strong">
                    <?php echo e(money((string) $transaction['agreed_price'])); ?>
                    <?php if ((string) $transaction['listed_price'] !== (string) $transaction['agreed_price']): ?>
                        <span class="cell-sub">khác giá niêm yết <?php echo e($n((int) $transaction['listed_price'] - (int) $transaction['agreed_price'])); ?> đ</span>
                    <?php endif; ?>
                </dd>
                <dt>Phương thức</dt>
                <dd><?php echo e(Transaction::METHOD_LABELS[$method = (string) $transaction['payment_method']] ?? $method); ?></dd>
                <dt>Ghi chú của người mua</dt>
                <dd class="admin-prose"><?php echo $dash($transaction['buyer_note'] ?? null); ?></dd>
                <dt>Hội thoại</dt>
                <dd>
                    <?php if ((int) ($transaction['conversation_id'] ?? 0) > 0): ?>
                        #<?php echo (int) $transaction['conversation_id']; ?>
                        <span class="cell-sub">admin không mở hội thoại riêng tư của người dùng</span>
                    <?php else: ?>
                        Không liên kết hội thoại
                    <?php endif; ?>
                </dd>
            </dl>
        </div>
    </div>

    <div class="admin-panel">
        <div class="admin-panel-head"><h2 class="admin-panel-title">Điểm hẹn và mốc thời gian</h2></div>
        <div class="admin-panel-body">
            <dl class="admin-detail">
                <dt>Điểm hẹn</dt>
                <dd>
                    <?php echo $dash($transaction['meeting_point_name'] ?? null); ?>
                    <?php if ((int) ($transaction['meeting_point_id'] ?? 0) > 0): ?>
                        <span class="cell-sub">
                            điểm #<?php echo (int) $transaction['meeting_point_id']; ?>
                            · <a href="<?php echo e(url('/admin/meet-points')); ?>">danh sách điểm hẹn</a>
                            <?php if (isset($transaction['meeting_point_type']) && $transaction['meeting_point_type'] !== null): ?>
                                · loại <?php echo e((string) $transaction['meeting_point_type']); ?>
                            <?php endif; ?>
                        </span>
                    <?php endif; ?>
                </dd>
                <dt>Địa chỉ</dt>
                <dd class="admin-prose"><?php echo $dash($transaction['meeting_address'] ?? null); ?></dd>
                <dt>Tọa độ</dt>
                <dd>
                    <?php echo $pointLat === null ? '—' : e(number_format($pointLat, 6, '.', ',') . ', ' . number_format($pointLng ?? 0, 6, '.', ',')); ?>
                    <?php if ($pointLat !== null): ?>
                        <span class="cell-sub">
                            <a href="https://www.openstreetmap.org/?mlat=<?php echo rawurlencode((string) $pointLat); ?>&amp;mlon=<?php echo rawurlencode((string) $pointLng); ?>#map=17/<?php echo rawurlencode((string) $pointLat); ?>/<?php echo rawurlencode((string) $pointLng); ?>"
                               target="_blank" rel="noopener noreferrer">mở trên bản đồ</a>
                        </span>
                    <?php endif; ?>
                </dd>
                <dt>Thời gian hẹn</dt><dd><?php echo $when($transaction['meet_time'] ?? null); ?></dd>
                <dt>Yêu cầu</dt><dd><?php echo $when($transaction['requested_at']); ?></dd>
                <dt>Xác nhận</dt><dd><?php echo $when($transaction['confirmed_at'] ?? null); ?></dd>
                <dt>Bắt đầu</dt><dd><?php echo $when($transaction['started_at'] ?? null); ?></dd>
                <dt>Hoàn thành</dt><dd><?php echo $when($transaction['completed_at'] ?? null); ?></dd>
                <dt>Hủy</dt>
                <dd>
                    <?php echo $when($transaction['cancelled_at'] ?? null); ?>
                    <?php if ((int) ($transaction['cancelled_by'] ?? 0) > 0): ?>
                        <span class="cell-sub">người hủy: tài khoản #<?php echo (int) $transaction['cancelled_by']; ?></span>
                    <?php endif; ?>
                </dd>
                <dt>Lý do hủy</dt>
                <dd class="admin-prose"><?php echo $dash($transaction['cancel_reason'] ?? null); ?></dd>
                <dt>Sau khi hủy</dt>
                <dd><?php echo (int) ($transaction['relist_on_cancel'] ?? 0) === 1 ? 'Đưa bài về Đang bán' : 'Giấu bài'; ?></dd>
            </dl>
        </div>
    </div>
</div>

<div class="grid-2 mb-5">
    <div class="admin-panel">
        <div class="admin-panel-head">
            <h2 class="admin-panel-title">Dòng thời gian trạng thái</h2>
            <span class="text-small text-muted">transaction_status_history do trigger ghi, bảng append-only</span>
        </div>
        <div class="admin-panel-body">
            <?php if ($history === []): ?>
                <?php echo View::partial('partials/empty_state', [
                    'emptyTitle' => 'Chưa có lịch sử trạng thái',
                    'emptyText' => 'Trigger chưa ghi dòng nào cho giao dịch này.',
                    'emptyIcon' => 'clock',
                ]); ?>
            <?php else: ?>
                <ol class="tx-timeline">
                    <?php foreach ($history as $entry): ?>
                        <?php
                        $to = (string) $entry['new_status'];
                        $from = (string) $entry['old_status'];
                        $actorName = trim((string) ($entry['changed_by_name'] ?? ''));
                        $actor = $actorName === ''
                            ? (($entry['changed_by'] === null || (int) $entry['changed_by'] === 0) ? 'Hệ thống' : 'Tài khoản #' . (int) $entry['changed_by'])
                            : $actorName;
                        ?>
                        <li class="tx-timeline-item <?php echo $to === $latestStatus ? 'is-current' : ''; ?>">
                            <span class="tx-timeline-dot" aria-hidden="true"></span>
                            <div class="tx-timeline-body">
                                <strong class="tx-timeline-status">
                                    <?php
                                    echo e(($from === '' ? 'Tạo' : (Transaction::STATUS_LABELS[$from] ?? $from))
                                        . ' → ' . (Transaction::STATUS_LABELS[$to] ?? $to));
                                    ?>
                                </strong>
                                <span class="tx-timeline-time"><?php echo e(format_datetime((string) $entry['changed_at'])); ?></span>
                                <span class="tx-timeline-actor"><?php echo e($actor); ?></span>
                                <?php if (trim((string) ($entry['note'] ?? '')) !== ''): ?>
                                    <p class="tx-timeline-note"><?php echo e((string) $entry['note']); ?></p>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </div>
    </div>

    <div class="admin-panel">
        <div class="admin-panel-head">
            <h2 class="admin-panel-title">Thanh toán</h2>
            <span class="text-small text-muted">bảng payments, chỉ đọc ngoài nút hoàn tiền</span>
        </div>
        <div class="admin-panel-body">
            <?php if ($payment === null): ?>
                <?php echo View::partial('partials/empty_state', [
                    'emptyTitle' => 'Giao dịch chưa có khoản thanh toán',
                    'emptyText' => 'Chỉ giao dịch chọn phương thức sandbox mới có dòng trong payments.',
                    'emptyIcon' => 'wallet',
                ]); ?>
            <?php else: ?>
                <dl class="admin-detail">
                    <dt>Khoản</dt><dd>#<?php echo (int) $payment['payment_id']; ?></dd>
                    <dt>Trạng thái</dt>
                    <dd>
                        <span class="badge <?php echo e(Payment::STATUS_BADGES[$payment['status']] ?? 'badge-muted'); ?>">
                            <?php echo e(Payment::STATUS_LABELS[$payment['status']] ?? (string) $payment['status']); ?>
                        </span>
                    </dd>
                    <dt>Số tiền</dt><dd class="text-strong"><?php echo e(money((string) $payment['amount'])); ?></dd>
                    <dt>Cổng</dt>
                    <dd>
                        <?php echo $dash($payment['gateway_name'] ?? null); ?>
                        <?php if (trim((string) ($payment['gateway_txn_ref'] ?? '')) !== ''): ?>
                            <span class="cell-sub">mã tham chiếu <?php echo e((string) $payment['gateway_txn_ref']); ?></span>
                        <?php endif; ?>
                    </dd>
                    <dt>Thanh toán lúc</dt><dd><?php echo $when($payment['paid_at'] ?? null); ?></dd>
                    <dt>Tạo lúc</dt><dd><?php echo $when($payment['created_at']); ?></dd>
                    <?php if (trim((string) ($payment['failure_reason'] ?? '')) !== ''): ?>
                        <dt>Lý do lỗi</dt>
                        <dd class="admin-prose"><?php echo e((string) $payment['failure_reason']); ?></dd>
                    <?php endif; ?>
                </dl>

                <?php if ($isRefundable): ?>
                    <form class="admin-inline-form" method="post"
                          action="<?php echo e(url('/admin/refunds/' . (int) $payment['payment_id'] . '/refund')); ?>">
                        <?php echo csrf_field(); ?>
                        <p class="text-small mb-0">
                            Khoản này đã thu tiền nhưng giao dịch đã hủy. Bấm hoàn tiền sẽ gọi
                            <code>sp_refund_payment</code> đổi khoản sang ĐÃ HOÀN TIỀN; thao tác này không có
                            giá trị REFUND trong ENUM của admin_logs nên không để lại dòng nhật ký riêng.
                        </p>
                        <button class="btn btn-danger" type="submit"
                                data-confirm="Hoàn <?php echo e(money((string) $payment['amount'])); ?> cho khoản #<?php echo (int) $payment['payment_id']; ?>? Hành động này không hoàn tác được.">
                            Hoàn tiền
                        </button>
                    </form>
                <?php elseif ($paymentStatus === 'PAID' && $status === 'COMPLETED'): ?>
                    <p class="text-small text-muted mb-0">Khoản đã thu và giao dịch hoàn thành nên không có gì để hoàn.</p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="admin-panel">
    <div class="admin-panel-head">
        <h2 class="admin-panel-title">Đánh giá của hai bên</h2>
        <span class="text-small text-muted"><?php echo e($n(count($reviews))); ?> nhận xét</span>
    </div>
    <div class="admin-panel-body">
        <?php if ($reviews === []): ?>
            <p class="text-small text-muted mb-0">
                Hai bên chưa đánh giá giao dịch này<?php echo $status === 'COMPLETED' ? ' dù đã hoàn thành.' : '.'; ?>
            </p>
        <?php else: ?>
            <div class="table-wrap admin-table">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Người đánh giá</th>
                            <th scope="col">Vai trò</th>
                            <th scope="col">Điểm</th>
                            <th scope="col">Nhận xét</th>
                            <th scope="col">Thời gian</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reviews as $review): ?>
                            <tr>
                                <td data-label="Người đánh giá">
                                    <a href="<?php echo e(url('/admin/users/' . (int) $review['reviewer_id'])); ?>">
                                        <?php echo e((string) $review['reviewer_name']); ?>
                                    </a>
                                    <span class="cell-sub">#<?php echo (int) $review['reviewer_id']; ?></span>
                                </td>
                                <td data-label="Vai trò">
                                    <?php echo e((string) $review['reviewee_role'] === 'BUYER' ? 'đánh giá người mua' : 'đánh giá người bán'); ?>
                                </td>
                                <td data-label="Điểm">
                                    <?php echo View::partial('partials/stars', ['rating' => (int) $review['rating']]); ?>
                                    <span class="cell-sub"><?php echo (int) $review['rating']; ?>/5</span>
                                </td>
                                <td data-label="Nhận xét" class="admin-prose">
                                    <?php echo trim((string) ($review['comment'] ?? '')) === '' ? '—' : e((string) $review['comment']); ?>
                                </td>
                                <td data-label="Thời gian"><?php echo e(format_datetime((string) $review['created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
