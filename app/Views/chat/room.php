<?php

use App\Core\Auth;
use App\Core\View;
use App\Models\Message;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Transaction;

/**
 * Khung tin nhắn của một hội thoại — cột phải trang /chat/{id} (Giai đoạn 4).
 *
 * Ba form gửi (văn bản, đề nghị giá, điểm hẹn) đều là POST thật nên trình duyệt tắt JS vẫn chat
 * được; chat-room.js chỉ chặn submit để gửi AJAX và cập nhật khung chat ngay. Mọi URL động
 * (send/poll/read) đặt trong data-* để JS không phải tự ghép id.
 *
 * @var array<string, mixed>       $inbox
 * @var array<int, array<string, mixed>> $messages
 * @var array<int, array<string, mixed>> $points
 * @var int                        $olderCount
 * @var int                        $olderCursor
 * @var int                        $lastMessageId
 */
$inbox = is_array($inbox ?? null) ? $inbox : [];
$messages = is_array($messages ?? null) ? $messages : [];
$points = is_array($points ?? null) ? $points : [];

$conversationId = (int) ($inbox['conversation_id'] ?? 0);
$productId = (int) ($inbox['product_id'] ?? 0);
$viewerId = (int) Auth::id();
$otherName = trim((string) ($inbox['other_name'] ?? '')) === '' ? 'Người dùng' : (string) $inbox['other_name'];
$thumbnail = ProductImage::thumbnailOf((string) ($inbox['thumbnail_url'] ?? ''));
$price = (int) ($inbox['price'] ?? 0);
$status = (string) ($inbox['product_status'] ?? '');
$sendUrl = url('chat/' . $conversationId . '/send');
?>
<div class="chat-room"
     data-chat-room="<?php echo $conversationId; ?>"
     data-send-url="<?php echo e($sendUrl); ?>"
     data-poll-url="<?php echo e(url('chat/' . $conversationId . '/poll')); ?>"
     data-read-url="<?php echo e(url('chat/' . $conversationId . '/read')); ?>"
     data-last-id="<?php echo (int) ($lastMessageId ?? 0); ?>">

    <header class="chat-room-head">
        <button type="button" class="icon-btn chat-back" data-chat-back aria-label="Quay lại danh sách hội thoại">
            <?php echo View::partial('partials/icon', ['name' => 'arrow-left', 'size' => 18]); ?>
        </button>

        <a class="chat-room-product" href="<?php echo e(url('products/' . $productId)); ?>">
            <span class="chat-room-media">
                <?php if ($thumbnail !== ''): ?>
                    <img src="<?php echo e(url($thumbnail)); ?>" alt="<?php echo e((string) ($inbox['product_title'] ?? '')); ?>">
                <?php else: ?>
                    <span class="thumb-label">CHƯA CÓ ẢNH</span>
                <?php endif; ?>
            </span>
            <span class="chat-room-info">
                <strong class="chat-room-title"><?php echo e((string) ($inbox['product_title'] ?? 'Sản phẩm')); ?></strong>
                <span class="chat-room-price"><?php echo $price > 0 ? e(money($price)) : 'Liên hệ / Cho không'; ?></span>
                <span class="badge <?php echo $status === 'SELLING' ? 'badge-success' : 'badge-muted'; ?>">
                    <?php echo e(Product::STATUS_LABELS[$status] ?? $status); ?>
                </span>
            </span>
        </a>

        <p class="chat-room-peer">
            Đang trò chuyện với <strong><?php echo e($otherName); ?></strong>
        </p>

        <?php if (isset($transaction) && is_array($transaction)): ?>
            <?php $txStatus = (string) $transaction['status']; ?>
            <a class="chat-room-transaction" href="<?php echo e(url('transactions/' . (int) $transaction['transaction_id'])); ?>">
                <span>Xem giao dịch</span>
                <span class="badge <?php echo e(Transaction::STATUS_BADGES[$txStatus] ?? 'badge-muted'); ?>">
                    <?php echo e(Transaction::STATUS_LABELS[$txStatus] ?? $txStatus); ?>
                </span>
            </a>
        <?php endif; ?>
    </header>

    <div class="chat-log" data-chat-log>
        <div class="chat-messages" data-chat-messages>
            <?php if ((int) ($olderCount ?? 0) > 0): ?>
                <a class="chat-older"
                   href="<?php echo e(url('chat/' . $conversationId . '?before=' . (int) $olderCursor)); ?>">
                    Xem <?php echo (int) $olderCount; ?> tin cũ hơn
                </a>
            <?php endif; ?>

            <?php if ($messages === []): ?>
                <p class="chat-log-empty">Chưa có tin nhắn nào. Hãy hỏi giá, thương lượng hoặc chốt điểm hẹn giao dịch.</p>
            <?php else: ?>
                <?php foreach ($messages as $message): ?>
                    <?php echo View::partial('chat/message', [
                        'message' => $message,
                        'isMine' => (int) ($message['sender_id'] ?? 0) === $viewerId,
                    ]); ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="chat-composer">
        <form class="chat-form" method="post" action="<?php echo e($sendUrl); ?>" data-chat-form>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="type" value="TEXT">
            <label class="sr-only" for="chat-content">Nội dung tin nhắn</label>
            <textarea class="input" id="chat-content" name="content" rows="2" maxlength="<?php echo Message::MAX_CONTENT; ?>"
                      data-chat-input placeholder="Nhắn cho <?php echo e($otherName); ?>… (Enter để gửi, Shift+Enter xuống dòng)"></textarea>
            <button type="submit" class="btn btn-primary" data-chat-send>Gửi</button>
        </form>

        <div class="chat-tools">
            <form class="chat-tool" method="post" action="<?php echo e($sendUrl); ?>" data-chat-offer>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="type" value="PRICE_OFFER">
                <span class="chat-tool-label">
                    <?php echo View::partial('partials/icon', ['name' => 'wallet', 'size' => 16]); ?>
                    <span>Đề nghị giá</span>
                </span>
                <input class="input" type="text" name="price" inputmode="numeric" placeholder="350.000"
                       data-chat-price>
                <button type="submit" class="btn btn-secondary btn-sm">Gửi đề nghị</button>
            </form>

            <form class="chat-tool" method="post" action="<?php echo e($sendUrl); ?>" data-chat-place>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="type" value="LOCATION">
                <span class="chat-tool-label">
                    <?php echo View::partial('partials/icon', ['name' => 'pin', 'size' => 16]); ?>
                    <span>Chia sẻ điểm hẹn</span>
                </span>
                <select class="select" name="point" data-chat-point>
                    <?php foreach ($points as $point): ?>
                        <option value="<?php echo (int) $point['point_id']; ?>">
                            <?php echo e((string) $point['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-secondary btn-sm">Chia sẻ</button>
            </form>
        </div>
    </div>
</div>
