<?php

use App\Core\View;
use App\Models\Payment;
use App\Models\Transaction;

/**
 * Trang "Giao dịch của tôi" (Giai đoạn 5): tab "Tôi mua" / "Tôi bán" + lọc theo trạng thái.
 *
 * Mỗi dòng là một bản ghi v_transaction_detail nên mã đơn, sản phẩm, đối tác, giá, điểm hẹn và
 * trạng thái thanh toán đều có sẵn; badge dùng đúng lớp màu của design system (vuông, không bo góc).
 *
 * @var array<int, array<string, mixed>> $transactions
 * @var array<string, int>               $statusCounts
 * @var string                           $side
 * @var string                           $currentStatus
 * @var array<string, mixed>             $pagination
 * @var int                              $ttlHours
 */
$sides = ['buy' => 'Tôi mua', 'sell' => 'Tôi bán'];
$tabs = ['' => 'Tất cả'] + Transaction::STATUS_LABELS;

/** Giữ đủ hai bộ lọc (vai trò + trạng thái) khi người dùng chuyển tab hoặc chip. */
$listingUrl = static fn (string $newSide, string $newStatus): string => url('my/transactions?' . http_build_query(
    $newStatus === '' ? ['side' => $newSide] : ['side' => $newSide, 'status' => $newStatus]
));
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Giao dịch của tôi</h1>
        <p class="page-head-sub">
            Yêu cầu mua chờ xác nhận quá <?php echo (int) ($ttlHours ?? 72); ?> giờ sẽ tự hủy.
            Bấm vào một giao dịch để xem timeline và các nút hành động.
        </p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e(url('products')); ?>">Tìm sản phẩm để mua</a>
</div>

<nav class="tabs" aria-label="Lọc theo vai trò">
    <?php foreach ($sides as $sideValue => $sideLabel): ?>
        <a class="tab<?php echo $side === $sideValue ? ' is-active' : ''; ?>"
           href="<?php echo e($listingUrl($sideValue, $currentStatus)); ?>"><?php echo e($sideLabel); ?></a>
    <?php endforeach; ?>
</nav>

<nav class="chip-row mb-4" aria-label="Lọc theo trạng thái">
    <?php foreach ($tabs as $tabValue => $tabLabel): ?>
        <?php $count = (int) ($statusCounts[$tabValue === '' ? 'ALL' : $tabValue] ?? 0); ?>
        <a class="chip<?php echo $currentStatus === $tabValue ? ' chip-clear' : ''; ?>"
           href="<?php echo e($listingUrl($side, $tabValue)); ?>">
            <?php echo e($tabLabel); ?> <span class="tab-count"><?php echo $count; ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<?php if ($transactions === []): ?>
    <?php echo View::partial('partials/empty_state', [
        'emptyIcon' => 'exchange',
        'emptyTitle' => 'Chưa có giao dịch nào ở đây',
        'emptyText' => $currentStatus === ''
            ? ($side === 'buy'
                ? 'Bạn chưa gửi yêu cầu mua nào. Mở một bài đang bán rồi bấm "Mua ngay".'
                : 'Chưa ai gửi yêu cầu mua bài của bạn. Hãy nhắn gọn thời gian bạn có thể giao hàng trong chat.')
            : 'Không có giao dịch ở trạng thái "' . (string) ($tabs[$currentStatus] ?? $currentStatus) . '".',
        'emptyActionLabel' => 'Xem sản phẩm',
        'emptyActionUrl' => 'products',
    ]); ?>
<?php endif; ?>

<div class="my-product-list">
    <?php foreach ($transactions as $item): ?>
        <?php
        $transactionId = (int) $item['transaction_id'];
        $status = (string) $item['status'];
        $partner = $side === 'buy' ? (string) $item['seller_name'] : (string) $item['buyer_name'];
        $partnerId = $side === 'buy' ? (int) $item['seller_id'] : (int) $item['buyer_id'];
        $paymentStatus = (string) ($item['payment_status'] ?? '');
        $meetAt = $item['meet_time'] === null ? '' : format_datetime((string) $item['meet_time']);
        ?>
        <article class="my-product tx-row">
            <div class="my-product-media">
                <?php if (trim((string) ($item['thumbnail_url'] ?? '')) !== ''): ?>
                    <img src="<?php echo e(url((string) $item['thumbnail_url'])); ?>"
                         alt="Ảnh sản phẩm <?php echo e((string) $item['product_title']); ?>" loading="lazy">
                <?php else: ?>
                    <span class="thumb-label">Chưa có ảnh</span>
                <?php endif; ?>
            </div>

            <div class="my-product-body">
                <h2 class="my-product-title">
                    <a href="<?php echo e(url('transactions/' . $transactionId)); ?>"><?php echo e((string) $item['product_title']); ?></a>
                </h2>

                <p class="my-product-meta">
                    <span class="badge <?php echo e(Transaction::STATUS_BADGES[$status] ?? 'badge-muted'); ?>">
                        <?php echo e(Transaction::STATUS_LABELS[$status] ?? $status); ?>
                    </span>
                    <span class="product-price"><?php echo e(money($item['agreed_price'])); ?></span>
                    <span class="text-muted">Mã <?php echo e((string) $item['transaction_code']); ?></span>
                    <span class="text-muted">
                        <?php echo $side === 'buy' ? 'Người bán' : 'Người mua'; ?>:
                        <a href="<?php echo e(url('users/' . $partnerId)); ?>"><?php echo e($partner); ?></a>
                    </span>
                    <span class="text-muted"><?php echo e(Transaction::METHOD_SHORT[(string) $item['payment_method']] ?? (string) $item['payment_method']); ?></span>
                    <?php if ($paymentStatus !== ''): ?>
                        <span class="badge <?php echo e(Payment::STATUS_BADGES[$paymentStatus] ?? 'badge-muted'); ?>">
                            <?php echo e(Payment::STATUS_LABELS[$paymentStatus] ?? $paymentStatus); ?>
                        </span>
                    <?php endif; ?>
                </p>

                <p class="my-product-dates text-small text-muted">
                    Gửi <?php echo e(format_datetime((string) $item['requested_at'], false)); ?>
                    <?php if ($item['meeting_point_name'] !== null): ?>
                        · Điểm hẹn: <?php echo e((string) $item['meeting_point_name']); ?>
                    <?php endif; ?>
                    <?php if ($meetAt !== ''): ?>
                        · Hẹn <?php echo e($meetAt); ?>
                    <?php endif; ?>
                    <?php if ($status === 'IN_PROGRESS'): ?>
                        · <?php echo e((int) $item['buyer_confirmed_handover'] === 1 ? 'Bên mua đã xác nhận' : 'Bên mua chưa xác nhận'); ?>,
                        <?php echo e((int) $item['seller_confirmed_handover'] === 1 ? 'bên bán đã xác nhận' : 'bên bán chưa xác nhận'); ?>
                    <?php endif; ?>
                </p>
            </div>

            <div class="my-product-actions">
                <a class="btn btn-sm btn-secondary" href="<?php echo e(url('transactions/' . $transactionId)); ?>">Chi tiết</a>
                <?php if ($status === 'IN_PROGRESS' && (int) $item[$side === 'buy' ? 'buyer_confirmed_handover' : 'seller_confirmed_handover'] === 0): ?>
                    <a class="btn btn-sm btn-primary" href="<?php echo e(url('transactions/' . $transactionId)); ?>#tx-handover">
                        Xác nhận <?php echo $side === 'buy' ? 'đã nhận hàng' : 'đã giao hàng'; ?>
                    </a>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
</div>

<?php echo View::partial('partials/pagination', ['paginator' => $pagination, 'label' => 'giao dịch']); ?>
