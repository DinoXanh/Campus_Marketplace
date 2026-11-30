<?php

use App\Core\View;
use App\Models\Product;

/**
 * Một bong bóng tin nhắn. Partial này vừa dùng render lần đầu trên server, vừa được
 * ChatAccess::toPayload gọi khi polling trả tin mới, nên hai đường luôn cho ra cùng một markup.
 * Nội dung luôn qua e() — JS chỉ chèn mảnh HTML đã escape.
 *
 * @var array<string, mixed> $message
 * @var bool                 $isMine
 */
$message = is_array($message ?? null) ? $message : [];
$isMine = (bool) ($isMine ?? false);
$type = (string) ($message['message_type'] ?? 'TEXT');
$content = trim((string) ($message['content'] ?? ''));
$sentAt = strtotime((string) ($message['sent_at'] ?? ''));
$price = $message['offered_price'] === null ? null : (string) $message['offered_price'];
$pointId = $message['meeting_point_id'] === null ? null : (int) $message['meeting_point_id'];
?>
<article class="msg <?php echo $isMine ? 'msg-out' : 'msg-in'; ?>" data-message-id="<?php echo (int) ($message['message_id'] ?? 0); ?>">
    <div class="msg-bubble">
        <?php if (!$isMine): ?>
            <p class="msg-sender"><?php echo e((string) ($message['sender_name'] ?? 'Người dùng')); ?></p>
        <?php endif; ?>

        <?php if ($type === 'PRICE_OFFER'): ?>
            <div class="msg-offer">
                <span class="msg-offer-label">Đề nghị giá</span>
                <strong class="msg-offer-price"><?php echo $price === null ? '—' : e(money($price)); ?></strong>
                <?php if ($content !== ''): ?>
                    <span class="msg-offer-note"><?php echo e($content); ?></span>
                <?php endif; ?>
            </div>
        <?php elseif ($type === 'LOCATION'): ?>
            <div class="msg-place">
                <span class="msg-place-name"><?php echo e((string) ($message['point_name'] ?? 'Điểm hẹn')); ?></span>
                <span class="msg-place-address"><?php echo e((string) ($message['point_address'] ?? '')); ?></span>
                <?php if ($pointId !== null): ?>
                    <a class="msg-place-link"
                       href="<?php echo e(url('products') . '?point=' . $pointId . '&sort=near'); ?>"
                       title="Bản đồ chi tiết sẽ có ở Giai đoạn 5">Xem trên bản đồ</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="msg-text"><?php echo e($content); ?></p>
        <?php endif; ?>

        <p class="msg-meta">
            <span class="msg-time"><?php echo $sentAt === false ? '' : e(date('H:i d/m', $sentAt)); ?></span>
            <?php if ($isMine): ?>
                <span class="msg-state <?php echo (string) ($message['status'] ?? '') === 'READ' ? 'is-read' : ''; ?>" data-msg-state>
                    <?php echo (string) ($message['status'] ?? '') === 'READ' ? 'Đã đọc' : 'Đã gửi'; ?>
                </span>
            <?php endif; ?>
        </p>
    </div>
</article>
