<?php

use App\Core\View;
use App\Models\Payment;
use App\Models\Transaction;

/**
 * Cổng thanh toán giả lập (Giai đoạn 5).
 *
 * Chỉ là màn mô phỏng kết quả: hai nút "Thành công" / "Thất bại" gọi sp_pay_sandbox. Không có bất
 * kỳ trường số thẻ, CVV, mật khẩu hay OTP nào, vì DB chỉ lưu số tiền, mã tham chiếu giả lập và
 * trạng thái.
 *
 * @var array<string, mixed>      $transaction
 * @var array<string, mixed>|null $payment
 */
$status = (string) $transaction['status'];
$method = (string) $transaction['payment_method'];
$payStatus = (string) ($payment['status'] ?? 'UNPAID');
$isPaid = $payStatus === 'PAID';
$canPay = $method === 'SANDBOX' && in_array($status, ['CONFIRMED', 'IN_PROGRESS'], true) && !$isPaid;
$actionUrl = url('transactions/' . (int) $transaction['transaction_id'] . '/payment');
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Cổng thanh toán giả lập</h1>
        <p class="page-head-sub">
            Môi trường SANDBOX/DEMO: chỉ mô phỏng kết quả thanh toán, không chuyển tiền thật và không thu thập thông tin thẻ.
        </p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e(url('transactions/' . (int) $transaction['transaction_id'])); ?>">Về chi tiết giao dịch</a>
</div>

<div class="sandbox-banner" role="note">
    <span class="sandbox-banner-tag">SANDBOX</span>
    <span class="sandbox-banner-tag">DEMO</span>
    <p class="sandbox-banner-text mb-0">
        Màn hình này không phải cổng ngân hàng. Không nhập số thẻ, CVV, mật khẩu hoặc mã OTP ở bất kỳ đâu.
    </p>
</div>

<div class="tx-grid">
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Nội dung thanh toán</h2>
            <span class="badge <?php echo e(Payment::STATUS_BADGES[$payStatus] ?? 'badge-muted'); ?>">
                <?php echo e(Payment::STATUS_LABELS[$payStatus] ?? $payStatus); ?>
            </span>
        </div>
        <div class="card-body">
            <dl class="kv">
                <dt>Mã giao dịch</dt>
                <dd><?php echo e((string) $transaction['transaction_code']); ?></dd>

                <dt>Sản phẩm</dt>
                <dd>
                    <a href="<?php echo e(url('products/' . (int) $transaction['product_id'])); ?>">
                        <?php echo e((string) $transaction['product_title']); ?>
                    </a>
                </dd>

                <dt>Người bán</dt>
                <dd><?php echo e((string) $transaction['seller_name']); ?></dd>

                <dt>Giá thỏa thuận</dt>
                <dd class="tx-price"><?php echo e(money($transaction['agreed_price'] ?? $transaction['listed_price'])); ?></dd>

                <dt>Trạng thái giao dịch</dt>
                <dd>
                    <span class="badge <?php echo e(Transaction::STATUS_BADGES[$status] ?? 'badge-muted'); ?>">
                        <?php echo e(Transaction::STATUS_LABELS[$status] ?? $status); ?>
                    </span>
                </dd>

                <?php if ($payment !== null): ?>
                    <dt>Mã tham chiếu</dt>
                    <dd><?php echo e((string) ($payment['gateway_txn_ref'] ?? '—')); ?></dd>

                    <?php if (trim((string) ($payment['failure_reason'] ?? '')) !== ''): ?>
                        <dt>Lý do thất bại</dt>
                        <dd><?php echo e((string) $payment['failure_reason']); ?></dd>
                    <?php endif; ?>

                    <?php if (($payment['paid_at'] ?? null) !== null): ?>
                        <dt>Thời điểm</dt>
                        <dd><?php echo e(format_datetime((string) $payment['paid_at'], false)); ?></dd>
                    <?php endif; ?>
                <?php endif; ?>
            </dl>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Mô phỏng kết quả</h2>
        </div>
        <div class="card-body">
            <?php if ($method !== 'SANDBOX'): ?>
                <p class="text-muted mb-0">
                    Giao dịch này dùng phương thức <?php echo e(Transaction::METHOD_LABELS[$method] ?? $method); ?> nên không có cổng giả lập.
                </p>
            <?php elseif (!$canPay): ?>
                <p class="text-muted mb-0">
                    <?php echo $isPaid
                        ? 'Khoản thanh toán đã được ghi nhận là Đã thanh toán; cổng không cho thanh toán lại.'
                        : 'Cổng chỉ hoạt động khi giao dịch ở trạng thái Đã xác nhận hoặc Đang giao dịch.'; ?>
                </p>
            <?php else: ?>
                <p class="hint mb-4">
                    Kết quả chỉ đổi trạng thái khoản thanh toán (PAID/FAILED) và ghi thông báo cho hai bên. Hoàn tiền do quản trị viên thực hiện ở Giai đoạn 7.
                </p>

                <form method="post" action="<?php echo e($actionUrl); ?>" class="sandbox-form" data-disable-on-submit>
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="success" value="1">
                    <button class="btn btn-primary btn-block" type="submit">Thanh toán thành công</button>
                </form>

                <form method="post" action="<?php echo e($actionUrl); ?>" class="sandbox-form" data-disable-on-submit>
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="success" value="0">
                    <label class="label" for="failure_reason">Lý do thất bại (tùy chọn)</label>
                    <input class="input" id="failure_reason" type="text" name="failure_reason" maxlength="255"
                           placeholder="Ví dụ: Cổng giả lập từ chối giao dịch">
                    <button class="btn btn-danger btn-block" type="submit">Thanh toán thất bại</button>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>
