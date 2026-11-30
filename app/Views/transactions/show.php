<?php

use App\Core\Auth;
use App\Core\View;
use App\Models\MeetPoint;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Review;
use App\Models\Transaction;
use App\Services\TransactionAccess;

/**
 * Trang chi tiết giao dịch /transactions/{id} (Giai đoạn 5).
 *
 * Ba khối: thông tin chốt lại từ v_transaction_detail, timeline đọc thẳng
 * transaction_status_history (bảng append-only do trigger ghi, app không tự thêm dòng), và khối
 * thao tác theo vai trò + trạng thái.
 *
 * Nút chỉ hiện khi hợp lệ, nhưng đó là chuyện của giao diện: mọi form POST vẫn đi qua sp_* và
 * trg_transactions_bu, nên bấm tay một hành động bị cấm (sai vai trò, sai trạng thái, chưa có
 * điểm hẹn, chưa thanh toán sandbox) luôn trả về thông báo tiếng Việt của DB mà không sửa được dữ liệu.
 *
 * @var array<string, mixed>             $transaction
 * @var string                           $role
 * @var array<int, string>               $actions
 * @var array<int, array<string, mixed>> $history
 * @var array<string, mixed>|null        $payment
 * @var array<int, array<string, mixed>> $points
 * @var array<string, mixed>|null        $campus
 * @var array<int, array<string, mixed>> $reviews      hai đánh giá của đơn (nếu đã có)
 * @var array<string, mixed>             $reviewState  đánh giá được không + lý do tiếng Việt
 */
$transaction = is_array($transaction ?? null) ? $transaction : [];
$actions = is_array($actions ?? null) ? $actions : [];
$history = is_array($history ?? null) ? $history : [];
$points = is_array($points ?? null) ? $points : [];
$campus = is_array($campus ?? null) ? $campus : null;
$payment = is_array($payment ?? null) ? $payment : null;
$reviews = is_array($reviews ?? null) ? $reviews : [];
$reviewState = is_array($reviewState ?? null) ? $reviewState : ['allowed' => false, 'reason' => '', 'reviewee_id' => 0, 'window_days' => 30];

$transactionId = (int) $transaction['transaction_id'];
$code = (string) $transaction['transaction_code'];
$status = (string) $transaction['status'];
$method = (string) $transaction['payment_method'];
$isBuyer = $role === TransactionAccess::ROLE_BUYER;
$isSeller = $role === TransactionAccess::ROLE_SELLER;
$otherName = $isBuyer ? (string) $transaction['seller_name'] : (string) $transaction['buyer_name'];
$otherId = $isBuyer ? (int) $transaction['seller_id'] : (int) $transaction['buyer_id'];
$productStatus = (string) ($transaction['product_status'] ?? '');
$thumbnail = ProductImage::thumbnailOf((string) ($transaction['thumbnail_url'] ?? ''));
$meetTime = $transaction['meet_time'] === null ? '' : format_datetime((string) $transaction['meet_time']);
$conversationId = (int) ($transaction['conversation_id'] ?? 0);
$actionUrl = static fn (string $action): string => url('transactions/' . $transactionId . '/' . $action);
$can = static fn (string $action): bool => in_array($action, $actions, true);

// Giờ hẹn gợi ý trên form: datetime-local cần đúng định dạng "Y-m-d\TH:i".
$meetTimeValue = $transaction['meet_time'] === null
    ? ''
    : date('Y-m-d\TH:i', (int) strtotime((string) $transaction['meet_time']));
?>
<nav class="breadcrumb" aria-label="Đường dẫn giao dịch">
    <a href="<?php echo e(url('/')); ?>">Trang chủ</a>
    <span class="breadcrumb-sep" aria-hidden="true">/</span>
    <a href="<?php echo e(url('my/transactions')); ?>">Giao dịch của tôi</a>
    <span class="breadcrumb-sep" aria-hidden="true">/</span>
    <span><?php echo e($code); ?></span>
</nav>

<div class="page-head">
    <div>
        <h1 class="page-head-title">
            Giao dịch <?php echo e($code); ?>
            <span class="badge <?php echo e(Transaction::STATUS_BADGES[$status] ?? 'badge-muted'); ?>">
                <?php echo e(Transaction::STATUS_LABELS[$status] ?? $status); ?>
            </span>
        </h1>
        <p class="page-head-sub">
            <?php if ($role !== ''): ?>
                <?php echo e(TransactionAccess::roleLabel($role)); ?>
                <?php if ($isBuyer || $isSeller): ?> · đang làm việc với <?php echo e($otherName); ?><?php endif; ?>
            <?php else: ?>
                Bạn xem giao dịch này với tư cách quản trị viên.
            <?php endif; ?>
        </p>
    </div>

    <div class="btn-group">
        <?php if ($conversationId > 0 && ($isBuyer || $isSeller)): ?>
            <a class="btn btn-secondary" href="<?php echo e(url('chat/' . $conversationId)); ?>">
                <?php echo View::partial('partials/icon', ['name' => 'chat', 'size' => 16]); ?>
                <span>Xem hội thoại</span>
            </a>
        <?php endif; ?>
        <a class="btn btn-ghost" href="<?php echo e(url('my/transactions' . ($isSeller ? '?side=sell' : ($isBuyer ? '?side=buy' : '')))); ?>">Danh sách giao dịch</a>
    </div>
</div>

<?php if ($status === 'CANCELLED'): ?>
    <div class="alert alert-warning mb-4">
        Giao dịch đã hủy<?php echo $transaction['cancel_reason'] === null ? '' : ': ' . e((string) $transaction['cancel_reason']); ?>.
        <?php echo (int) ($transaction['relist_on_cancel'] ?? 0) === 1
            ? 'Lựa chọn bán lại được ghi nhận; trạng thái bài đăng hiện tại xem ở khối thông tin dưới.'
            : 'Người hủy không chọn bán lại nên bài đăng không tự quay về danh sách công khai.'; ?>
    </div>
<?php elseif ($status === 'COMPLETED'): ?>
    <div class="alert alert-success mb-4">
        Hai bên đã xác nhận giao nhận ngày <?php echo e(format_datetime((string) $transaction['completed_at'])); ?>.
        Bài đăng đã chuyển sang "Đã bán". Hai bên đánh giá nhau ở khối "Đánh giá sau giao dịch" bên dưới.
    </div>
<?php endif; ?>

<div class="tx-grid">
    <section class="card">
        <div class="card-header"><h2 class="card-title">Thông tin giao dịch</h2></div>
        <div class="card-body">
            <div class="tx-product">
                <div class="my-product-media">
                    <?php if ($thumbnail !== ''): ?>
                        <img src="<?php echo e(url($thumbnail)); ?>" alt="<?php echo e((string) $transaction['product_title']); ?>" loading="lazy">
                    <?php else: ?>
                        <span class="thumb-label">Chưa có ảnh</span>
                    <?php endif; ?>
                </div>
                <div class="tx-product-body">
                    <h3 class="card-title">
                        <a href="<?php echo e(url('products/' . (int) $transaction['product_id'])); ?>">
                            <?php echo e((string) $transaction['product_title']); ?>
                        </a>
                    </h3>
                    <p class="text-small text-muted mb-0">
                        Bài đăng đang ở trạng thái
                        <span class="badge badge-muted"><?php echo e(Product::STATUS_LABELS[$productStatus] ?? $productStatus); ?></span>
                        <?php if ((int) ($transaction['is_negotiable'] ?? 1) === 0): ?>
                            · không cho trả giá
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <dl class="kv mt-4">
                <dt>Sản phẩm của</dt>
                <dd><a href="<?php echo e(url('users/' . (int) $transaction['seller_id'])); ?>"><?php echo e((string) $transaction['seller_name']); ?></a></dd>

                <dt>Người mua</dt>
                <dd><a href="<?php echo e(url('users/' . (int) $transaction['buyer_id'])); ?>"><?php echo e((string) $transaction['buyer_name']); ?></a></dd>

                <dt>Giá niêm yết</dt>
                <dd><?php echo e(money($transaction['listed_price'])); ?></dd>

                <dt>Giá thỏa thuận</dt>
                <dd class="tx-price"><?php echo e(money($transaction['agreed_price'])); ?></dd>

                <dt>Thanh toán</dt>
                <dd>
                    <?php echo e(Transaction::METHOD_LABELS[$method] ?? $method); ?>
                    <?php if ($transaction['payment_status'] !== null): ?>
                        <span class="badge <?php echo e(Payment::STATUS_BADGES[(string) $transaction['payment_status']] ?? 'badge-muted'); ?>">
                            <?php echo e(Payment::STATUS_LABELS[(string) $transaction['payment_status']] ?? (string) $transaction['payment_status']); ?>
                        </span>
                    <?php endif; ?>
                </dd>

                <?php if ($payment !== null): ?>
                    <dt>Số tiền cổng ghi nhận</dt>
                    <dd>
                        <?php echo e(money($payment['amount'])); ?>
                        <?php if ($payment['gateway_txn_ref'] !== null): ?>
                            · mã tham chiếu <?php echo e((string) $payment['gateway_txn_ref']); ?>
                        <?php endif; ?>
                        <?php if ($payment['failure_reason'] !== null): ?>
                            · <?php echo e((string) $payment['failure_reason']); ?>
                        <?php endif; ?>
                    </dd>
                <?php endif; ?>

                <dt>Điểm hẹn</dt>
                <dd>
                    <?php if ($transaction['meeting_point_id'] === null): ?>
                        <span class="text-muted">Chưa chốt điểm hẹn</span>
                    <?php else: ?>
                        <strong><?php echo e((string) $transaction['meeting_point_name']); ?></strong>
                        <?php $pointType = (string) ($transaction['meeting_point_type'] ?? ''); ?>
                        <span class="badge badge-muted"><?php echo e(MeetPoint::TYPE_LABELS[$pointType] ?? $pointType); ?></span>
                        <?php if ($transaction['meeting_address'] !== null): ?>
                            <div class="text-small text-muted"><?php echo e((string) $transaction['meeting_address']); ?></div>
                        <?php endif; ?>
                        <?php if ($transaction['meeting_latitude'] !== null): ?>
                            <div class="text-small text-muted">
                                Tọa độ <?php echo e((string) $transaction['meeting_latitude']); ?>, <?php echo e((string) $transaction['meeting_longitude']); ?>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </dd>

                <dt>Giờ hẹn</dt>
                <dd><?php echo $meetTime === '' ? '<span class="text-muted">Chưa hẹn giờ cụ thể</span>' : e($meetTime); ?></dd>

                <?php if (trim((string) ($transaction['buyer_note'] ?? '')) !== ''): ?>
                    <dt>Ghi chú của người mua</dt>
                    <dd><?php echo nl2br(e((string) $transaction['buyer_note'])); ?></dd>
                <?php endif; ?>

                <dt>Gửi lúc</dt>
                <dd><?php echo e(format_datetime((string) $transaction['requested_at'])); ?></dd>
            </dl>

            <?php if (($isBuyer || $isSeller) && $status === 'IN_PROGRESS'): ?>
                <ul class="tx-handover">
                    <li class="<?php echo (int) $transaction['buyer_confirmed_handover'] === 1 ? 'is-done' : ''; ?>">
                        Bên mua xác nhận đã nhận hàng:
                        <?php echo (int) $transaction['buyer_confirmed_handover'] === 1 ? 'đã xác nhận' : 'chưa'; ?>
                    </li>
                    <li class="<?php echo (int) $transaction['seller_confirmed_handover'] === 1 ? 'is-done' : ''; ?>">
                        Bên bán xác nhận đã giao hàng:
                        <?php echo (int) $transaction['seller_confirmed_handover'] === 1 ? 'đã xác nhận' : 'chưa'; ?>
                    </li>
                </ul>
            <?php endif; ?>
        </div>
    </section>

    <section class="card tx-timeline-card">
        <div class="card-header"><h2 class="card-title">Các mốc trạng thái</h2></div>
        <div class="card-body">
            <?php if ($history === []): ?>
                <p class="text-muted mb-0">Chưa có mốc nào được ghi.</p>
            <?php else: ?>
                <ol class="tx-timeline">
                    <?php foreach ($history as $entry): ?>
                        <?php
                        $from = $entry['old_status'] === null ? null : (string) $entry['old_status'];
                        $to = (string) $entry['new_status'];
                        $actor = $entry['changed_by_name'] === null
                            ? ($entry['changed_by'] === null ? 'Hệ thống' : 'Tài khoản đã bị xóa')
                            : (string) $entry['changed_by_name'];
                        ?>
                        <li class="tx-timeline-item <?php echo $to === $status ? 'is-current' : ''; ?>">
                            <span class="tx-timeline-dot" aria-hidden="true"></span>
                            <div class="tx-timeline-body">
                                <strong class="tx-timeline-status">
                                    <?php echo $from === null
                                        ? 'Tạo yêu cầu'
                                        : e($from === '' ? '' : (Transaction::STATUS_LABELS[$from] ?? $from)) . ' &rarr; '; ?>
                                    <?php echo e(Transaction::STATUS_LABELS[$to] ?? $to); ?>
                                </strong>
                                <span class="tx-timeline-time"><?php echo e(format_datetime((string) $entry['changed_at'])); ?></span>
                                <span class="tx-timeline-actor"><?php echo e($actor); ?></span>
                                <?php if ($entry['note'] !== null): ?>
                                    <p class="tx-timeline-note"><?php echo e((string) $entry['note']); ?></p>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php if ($isBuyer || $isSeller): ?>
    <section class="card tx-actions mt-5" id="tx-handover">
        <div class="card-header"><h2 class="card-title">Thao tác của bạn</h2></div>
        <div class="card-body">
            <p class="hint mb-4">
                Hệ thống chỉ hiện nút phù hợp với vai trò và trạng thái hiện tại. Nếu một bước chưa tới hạn,
                DB sẽ trả lời bằng thông báo tiếng Việt và dữ liệu giữ nguyên.
            </p>

            <div class="btn-group tx-action-row">
                <?php if ($isSeller && $status === 'PENDING'): ?>
                    <button type="button" class="btn btn-primary" data-modal-open="tx-confirm">Xác nhận yêu cầu mua</button>
                    <button type="button" class="btn btn-danger" data-modal-open="tx-reject">Từ chối</button>
                <?php endif; ?>

                <?php if ($can('terms')): ?>
                    <button type="button" class="btn btn-secondary" data-modal-open="tx-terms">Thỏa thuận điều khoản</button>
                <?php endif; ?>

                <?php if ($can('start')): ?>
                    <form method="post" action="<?php echo e($actionUrl('start')); ?>" data-disable-on-submit>
                        <?php echo csrf_field(); ?>
                        <button type="submit" class="btn btn-primary">Bắt đầu giao dịch</button>
                    </form>
                <?php endif; ?>

                <?php if ($can('handover')): ?>
                    <form method="post" action="<?php echo e($actionUrl('handover')); ?>" data-disable-on-submit>
                        <?php echo csrf_field(); ?>
                        <button type="submit" class="btn btn-primary">
                            <?php echo $isBuyer ? 'Tôi đã nhận hàng' : 'Tôi đã giao hàng'; ?>
                        </button>
                    </form>
                <?php endif; ?>

                <?php if ($can('pay')): ?>
                    <a class="btn btn-secondary" href="<?php echo e(url('transactions/' . $transactionId . '/payment')); ?>">
                        Thanh toán sandbox
                    </a>
                <?php elseif ($method === 'SANDBOX' && $payment === null): ?>
                    <span class="badge badge-muted">Cổng sandbox chỉ mở sau khi giao dịch được xác nhận</span>
                <?php endif; ?>

                <?php if ($can('cancel')): ?>
                    <button type="button" class="btn btn-ghost" data-modal-open="tx-cancel">Hủy giao dịch</button>
                <?php endif; ?>

                <?php if ($actions === [] && $role !== ''): ?>
                    <span class="text-muted">Hiện tại chưa có thao tác nào cho bạn ở bước này.</span>
                <?php endif; ?>
            </div>
        </div>
    </section>
<?php endif; ?>

<?php if ($isBuyer || $isSeller): ?>
    <section class="card tx-review mt-5">
        <div class="card-header">
            <h2 class="card-title">Đánh giá sau giao dịch</h2>
        </div>
        <div class="card-body">
            <?php if ($reviews === []): ?>
                <p class="text-muted mb-4">Chưa có đánh giá nào cho giao dịch này.</p>
            <?php else: ?>
                <div class="review-list mb-4">
                    <?php foreach ($reviews as $review): ?>
                        <article class="review-item">
                            <div class="review-head">
                                <div class="review-head-text">
                                    <strong><?php echo e((string) ($review['reviewer_name'] ?? 'Người dùng')); ?></strong>
                                    <span class="text-small text-muted">
                                        đánh giá
                                        <?php echo (string) $review['reviewee_role'] === 'SELLER' ? 'người bán' : 'người mua'; ?>
                                        · <?php echo e(time_ago((string) $review['created_at'])); ?>
                                    </span>
                                </div>
                                <?php echo View::partial('partials/stars', ['rating' => (int) $review['rating']]); ?>
                            </div>
                            <?php if (trim((string) ($review['comment'] ?? '')) !== ''): ?>
                                <p class="review-comment"><?php echo nl2br(e((string) $review['comment'])); ?></p>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($reviewState['allowed']): ?>
                <form class="review-form" method="post"
                      action="<?php echo e($actionUrl('review')); ?>" data-disable-on-submit>
                    <?php echo csrf_field(); ?>

                    <fieldset class="field">
                        <legend class="label">
                            Bạn đánh giá <?php echo $isBuyer ? 'người bán' : 'người mua'; ?> này mấy sao?
                        </legend>
                        <div class="rating-boxes">
                            <?php foreach (Review::levels() as $level): ?>
                                <label class="rating-box">
                                    <input type="radio" name="rating" value="<?php echo $level; ?>" required
                                           aria-label="<?php echo e(Review::LEVEL_LABELS[$level]); ?>">
                                    <span class="rating-box-face" aria-hidden="true">
                                        <?php echo View::partial('partials/icon', ['name' => 'star', 'size' => 16]); ?>
                                        <span class="rating-box-digit"><?php echo $level; ?></span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <p class="hint">Chọn một ô từ 1 (rất tệ) tới 5 (rất tốt).</p>
                    </fieldset>

                    <div class="field">
                        <label class="label" for="tx-review-comment">Nhận xét (tùy chọn)</label>
                        <textarea class="textarea" id="tx-review-comment" name="comment" rows="4"
                                  maxlength="<?php echo Review::MAX_COMMENT; ?>"
                                  placeholder="Ví dụ: giao đúng hẹn, đồ còn đẹp như ảnh, nói chuyện rõ ràng."></textarea>
                        <p class="hint">
                            Tối đa <?php echo Review::MAX_COMMENT; ?> ký tự. Mỗi bên chỉ đánh giá được một lần và
                            chỉ trong <?php echo (int) $reviewState['window_days']; ?> ngày sau khi đơn hoàn thành.
                        </p>
                    </div>

                    <div class="btn-group">
                        <button type="submit" class="btn btn-primary">Gửi đánh giá</button>
                    </div>
                </form>
            <?php elseif (trim((string) $reviewState['reason']) !== ''): ?>
                <p class="hint mb-0"><?php echo e((string) $reviewState['reason']); ?></p>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($isBuyer || $isSeller): ?>
    <?php /* Modal xác nhận: người bán vừa đổi trạng thái vừa chốt điểm hẹn + giờ hẹn trong một bước. */ ?>
    <div class="modal-backdrop" id="tx-confirm" hidden>
        <div class="modal modal-wide" role="dialog" aria-modal="true" aria-labelledby="tx-confirm-title">
            <div class="modal-header">
                <h3 class="modal-title" id="tx-confirm-title">Xác nhận yêu cầu mua và chốt điểm hẹn</h3>
                <button type="button" class="toast-close" data-modal-close aria-label="Đóng">&times;</button>
            </div>
            <form method="post" action="<?php echo e($actionUrl('confirm')); ?>" data-disable-on-submit>
                <?php echo csrf_field(); ?>
                <div class="modal-body">
                    <p class="hint">
                        Xác nhận sẽ giữ bài đăng ở trạng thái "Đang giữ chỗ" và hủy các yêu cầu mua đang chờ
                        còn lại của bài này.
                    </p>
                    <div class="field">
                        <label class="label" for="tx-confirm-time">Giờ hẹn gặp (tùy chọn)</label>
                        <input class="input" id="tx-confirm-time" type="datetime-local" name="meet_time"
                               value="<?php echo e($meetTimeValue); ?>">
                    </div>
                    <?php echo View::partial('transactions/_map', [
                        'points' => $points,
                        'campus' => $campus,
                        'selectedPointId' => $transaction['meeting_point_id'] === null ? 0 : (int) $transaction['meeting_point_id'],
                        'selectedLatitude' => (string) ($transaction['meeting_latitude'] ?? ''),
                        'selectedLongitude' => (string) ($transaction['meeting_longitude'] ?? ''),
                    ]); ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-ghost" data-modal-close>Chưa chốt</button>
                    <button type="submit" class="btn btn-primary">Xác nhận và giữ chỗ</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal-backdrop" id="tx-reject" hidden>
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="tx-reject-title">
            <div class="modal-header">
                <h3 class="modal-title" id="tx-reject-title">Từ chối yêu cầu mua</h3>
                <button type="button" class="toast-close" data-modal-close aria-label="Đóng">&times;</button>
            </div>
            <form method="post" action="<?php echo e($actionUrl('reject')); ?>" data-disable-on-submit>
                <?php echo csrf_field(); ?>
                <div class="modal-body">
                    <div class="field">
                        <label class="label" for="tx-reject-reason">Lý do (tùy chọn)</label>
                        <textarea class="textarea" id="tx-reject-reason" name="reason" rows="3" maxlength="255"
                                  placeholder="Ví dụ: bạn ở quá xa, không tiện giao buổi chiều."></textarea>
                        <p class="hint">Để trống, hệ thống ghi lý do mặc định "Người bán từ chối yêu cầu mua" và bài vẫn đang bán.</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-ghost" data-modal-close>Quay lại</button>
                    <button type="submit" class="btn btn-danger">Từ chối yêu cầu</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal-backdrop" id="tx-terms" hidden>
        <div class="modal modal-wide" role="dialog" aria-modal="true" aria-labelledby="tx-terms-title">
            <div class="modal-header">
                <h3 class="modal-title" id="tx-terms-title">Thỏa thuận lại điều khoản</h3>
                <button type="button" class="toast-close" data-modal-close aria-label="Đóng">&times;</button>
            </div>
            <form method="post" action="<?php echo e($actionUrl('terms')); ?>" data-disable-on-submit>
                <?php echo csrf_field(); ?>
                <div class="modal-body">
                    <p class="hint">
                        Trường nào bỏ trống sẽ giữ nguyên giá trị hiện tại. Sau khi hai bên bấm "Bắt đầu giao dịch",
                        DB không cho đổi điều khoản nữa.
                    </p>

                    <div class="form-grid">
                        <div class="field">
                            <label class="label" for="tx-terms-price">Giá thỏa thuận (₫)</label>
                            <input class="input" id="tx-terms-price" name="price" type="text" inputmode="numeric"
                                   value="<?php echo e(number_format((float) $transaction['agreed_price'], 0, ',', '.')); ?>"
                                <?php echo (int) ($transaction['is_negotiable'] ?? 1) === 0 ? 'readonly' : ''; ?>>
                            <p class="hint">
                                <?php echo (int) ($transaction['is_negotiable'] ?? 1) === 0
                                    ? 'Bài không cho trả giá nên giữ đúng giá niêm yết.'
                                    : 'Đổi được tới khi bài còn "Đang giữ chỗ" và chưa có thanh toán.'; ?>
                            </p>
                        </div>

                        <div class="field">
                            <label class="label" for="tx-terms-method">Phương thức thanh toán</label>
                            <select class="select" id="tx-terms-method" name="payment_method">
                                <?php foreach (Transaction::METHODS as $methodValue): ?>
                                    <option value="<?php echo e($methodValue); ?>"
                                        <?php echo $methodValue === $method ? 'selected' : ''; ?>>
                                        <?php echo e(Transaction::METHOD_LABELS[$methodValue]); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field field-full">
                            <label class="label" for="tx-terms-time">Giờ hẹn gặp</label>
                            <input class="input" id="tx-terms-time" type="datetime-local" name="meet_time"
                                   value="<?php echo e($meetTimeValue); ?>">
                        </div>

                        <div class="field field-full">
                            <span class="label">Điểm hẹn</span>
                            <?php echo View::partial('transactions/_map', [
                                'points' => $points,
                                'campus' => $campus,
                                'selectedPointId' => $transaction['meeting_point_id'] === null ? 0 : (int) $transaction['meeting_point_id'],
                                'selectedLatitude' => (string) ($transaction['meeting_latitude'] ?? ''),
                                'selectedLongitude' => (string) ($transaction['meeting_longitude'] ?? ''),
                            ]); ?>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-ghost" data-modal-close>Hủy bỏ</button>
                    <button type="submit" class="btn btn-primary">Ghi nhận điều khoản</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal-backdrop" id="tx-cancel" hidden>
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="tx-cancel-title">
            <div class="modal-header">
                <h3 class="modal-title" id="tx-cancel-title">Hủy giao dịch <?php echo e($code); ?></h3>
                <button type="button" class="toast-close" data-modal-close aria-label="Đóng">&times;</button>
            </div>
            <form method="post" action="<?php echo e($actionUrl('cancel')); ?>" data-disable-on-submit>
                <?php echo csrf_field(); ?>
                <div class="modal-body">
                    <div class="field">
                        <label class="label" for="tx-cancel-reason">Lý do hủy (bắt buộc)</label>
                        <textarea class="textarea" id="tx-cancel-reason" name="reason" rows="3" maxlength="255" required
                                  placeholder="Ví dụ: bạn báo hủy vì đã mua được chỗ khác."></textarea>
                    </div>

                    <?php if (in_array($status, ['CONFIRMED', 'IN_PROGRESS'], true)): ?>
                        <fieldset class="field">
                            <legend class="label">Sau khi hủy, bài đăng sẽ thế nào?</legend>
                            <label class="check">
                                <input type="radio" name="relist" value="1" checked>
                                <span>Mở bán lại (đưa bài về "Đang bán")</span>
                            </label>
                            <label class="check">
                                <input type="radio" name="relist" value="0">
                                <span>Giữ bài ở trạng thái ẩn vì chưa muốn bán nữa</span>
                            </label>
                        </fieldset>
                    <?php else: ?>
                        <p class="hint">Yêu cầu còn đang chờ xác nhận nên bài đăng vẫn "Đang bán", không cần chọn bán lại.</p>
                        <input type="hidden" name="relist" value="1">
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-ghost" data-modal-close>Không hủy nữa</button>
                    <button type="submit" class="btn btn-danger">Hủy giao dịch</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>
