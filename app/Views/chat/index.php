<?php

use App\Core\View;
use App\Models\ProductImage;

/**
 * Trang chat /chat và /chat/{id}: hai cột vuông, trái là hộp thư, phải là khung tin nhắn.
 *
 * Cột trái đọc thẳng v_conversation_summary (view đã tính sẵn số tin chưa đọc theo từng bên) nên
 * không cần truy vấn phụ cho từng dòng. Mobile không đủ chỗ hai cột: CSS dùng data-chat-open để
 * hiện một cột, JS chỉ lật thuộc tính này khi bấm dòng hội thoại hoặc nút quay lại.
 *
 * @var array<int, array<string, mixed>> $conversations
 * @var int                              $activeConversation
 * @var int                              $total
 * @var int                              $unreadTotal
 * @var array<string, mixed>             $pagination
 * @var array<string, mixed>|null        $inbox
 */
$conversations = is_array($conversations ?? null) ? $conversations : [];
$activeConversation = (int) ($activeConversation ?? 0);
$total = (int) ($total ?? 0);
$unreadTotal = (int) ($unreadTotal ?? 0);
$hasRoom = $activeConversation > 0 && isset($inbox) && is_array($inbox);

$typeLabels = [
    'PRICE_OFFER' => 'Đề nghị giá',
    'LOCATION' => 'Điểm hẹn',
    'SYSTEM' => 'Hệ thống',
];
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Tin nhắn</h1>
        <p class="page-head-sub">
            Mỗi hội thoại gắn với một bài đăng.
            <?php if ($total > 0): ?>
                Có <span data-message-unread><?php echo $unreadTotal; ?></span> tin chưa đọc.
            <?php else: ?>
                Mở trang sản phẩm và bấm "Nhắn tin cho người bán" để bắt đầu.
            <?php endif; ?>
        </p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e(url('products')); ?>">Tìm sản phẩm để hỏi</a>
</div>

<div class="chat-shell" data-chat-shell data-chat-open="<?php echo $hasRoom ? '1' : '0'; ?>">
    <aside class="chat-list" data-chat-list aria-label="Danh sách hội thoại">
        <?php if ($conversations === []): ?>
            <?php echo View::partial('partials/empty_state', [
                'emptyIcon' => 'chat',
                'emptyTitle' => 'Chưa có hội thoại nào',
                'emptyText' => 'Hội thoại xuất hiện khi bạn nhắn tin cho người bán của một bài đăng.',
                'emptyActionLabel' => 'Xem sản phẩm đang bán',
                'emptyActionUrl' => 'products',
            ]); ?>
        <?php else: ?>
            <?php foreach ($conversations as $row): ?>
                <?php
                $conversationId = (int) ($row['conversation_id'] ?? 0);
                $unread = (int) ($row['unread'] ?? 0);
                $type = (string) ($row['last_message_type'] ?? '');
                $preview = trim((string) ($row['last_message_preview'] ?? ''));
                $thumbnail = ProductImage::thumbnailOf((string) ($row['thumbnail_url'] ?? ''));
                $lastAt = $row['last_message_at'] === null ? '' : time_ago((string) $row['last_message_at']);
                ?>
                <a class="chat-item <?php echo $conversationId === $activeConversation ? 'is-active' : ''; ?>"
                   href="<?php echo e(url('chat/' . $conversationId)); ?>"
                   data-chat-item="<?php echo $conversationId; ?>">
                    <span class="chat-item-media">
                        <?php if ($thumbnail !== ''): ?>
                            <img src="<?php echo e(url($thumbnail)); ?>" alt="" loading="lazy">
                        <?php else: ?>
                            <span class="thumb-label">CM</span>
                        <?php endif; ?>
                    </span>

                    <span class="chat-item-body">
                        <span class="chat-item-top">
                            <strong class="chat-item-name"><?php echo e((string) ($row['other_name'] ?? 'Người dùng')); ?></strong>
                            <span class="chat-item-time"><?php echo e($lastAt); ?></span>
                        </span>

                        <span class="chat-item-product"><?php echo e((string) ($row['product_title'] ?? '')); ?></span>

                        <span class="chat-item-last <?php echo $preview === '' ? 'is-quiet' : ''; ?>">
                            <?php if ($preview === ''): ?>
                                Chưa có tin nhắn
                            <?php else: ?>
                                <?php if (isset($typeLabels[$type])): ?>
                                    <span class="chat-item-kind"><?php echo e($typeLabels[$type]); ?></span>
                                <?php endif; ?>
                                <?php echo e(mb_strimwidth($preview, 0, 70, '…')); ?>
                            <?php endif; ?>
                        </span>
                    </span>

                    <span class="chat-item-unread" data-unread-for="<?php echo $conversationId; ?>"
                          <?php echo $unread > 0 ? '' : 'hidden'; ?>><?php echo $unread; ?></span>
                </a>
            <?php endforeach; ?>

            <?php echo View::partial('partials/pagination', ['paginator' => $pagination ?? [], 'label' => 'hội thoại']); ?>
        <?php endif; ?>
    </aside>

    <section class="chat-panel">
        <?php if ($hasRoom): ?>
            <?php echo View::partial('chat/room', [
                'inbox' => $inbox,
                'messages' => $messages ?? [],
                'points' => $points ?? [],
                'olderCount' => $olderCount ?? 0,
                'olderCursor' => $olderCursor ?? 0,
                'lastMessageId' => $lastMessageId ?? 0,
                'transaction' => $transaction ?? null,
            ]); ?>
        <?php else: ?>
            <div class="chat-placeholder">
                <?php echo View::partial('partials/icon', ['name' => 'chat', 'size' => 32]); ?>
                <p class="text-strong">Chọn một hội thoại để xem tin nhắn</p>
                <p class="text-small text-muted mb-0">
                    Hoặc mở trang sản phẩm và bấm "Nhắn tin cho người bán" để hỏi giá, chốt điểm hẹn.
                </p>
            </div>
        <?php endif; ?>
    </section>
</div>
