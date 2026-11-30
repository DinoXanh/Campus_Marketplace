<?php

use App\Core\View;

/**
 * Trang /notifications: chuông trên header dẫn về đây.
 *
 * Danh sách chỉ đọc bảng notifications (DB ghi thông báo qua sp_notify và các trigger
 * trg_transactions_au / trg_reports_au / trg_products_ai). Đánh dấu đã đọc đi qua hai đường:
 * tin nhắn dùng sp_mark_conversation_read để messages.status đổi theo, các loại khác UPDATE đúng
 * dòng của chính mình. Bấm vào tiêu đề thông báo sẽ bắn POST /notifications/{id}/read rồi mở trang
 * nghiệp vụ tương ứng (bảng $urlByRefType dưới); tắt JavaScript thì vẫn còn nút "Đánh dấu đã đọc".
 *
 * @var array<int, array<string, mixed>> $items
 * @var int                              $total
 * @var int                              $unread
 * @var array<string, int>               $unreadByType
 * @var string                           $currentType
 * @var string                           $currentRead
 * @var array<string, string>            $types
 * @var array<string, mixed>             $pagination
 */
$items = is_array($items ?? null) ? $items : [];
$total = (int) ($total ?? 0);
$unread = (int) ($unread ?? 0);
$unreadByType = is_array($unreadByType ?? null) ? $unreadByType : [];
$currentType = trim((string) ($currentType ?? ''));
$currentRead = in_array((string) ($currentRead ?? ''), ['0', '1'], true) ? (string) $currentRead : '';
$types = is_array($types ?? null) ? $types : [];

$iconsByType = [
    'NEW_MESSAGE' => 'chat',
    'TRANSACTION_REQUEST' => 'exchange',
    'TRANSACTION_UPDATE' => 'wallet',
    'REVIEW_RECEIVED' => 'star',
    'REPORT_RESULT' => 'alert',
    'PRODUCT_UPDATE' => 'tag',
    'ACCOUNT' => 'user',
    'SYSTEM' => 'bell',
];

/**
 * ref_type -> trang đích, khớp đúng các giá trị chk_notif_ref cho phép trong DB.
 * Báo cáo không có trang chi tiết riêng nên nhảy về danh sách kèm neo #report-{id}.
 */
$urlByRefType = [
    'CONVERSATION' => 'chat/',
    'PRODUCT' => 'products/',
    'TRANSACTION' => 'transactions/',
    'USER' => 'users/',
    'REPORT' => 'my/reports#report-',
];

/** URL bộ lọc giữ nguyên cả kiểu lẫn trạng thái đọc đang chọn. */
$filterUrl = static function (string $type, string $read): string {
    $query = array_filter(['type' => $type, 'read' => $read], static fn (string $v): bool => $v !== '');

    return url('notifications') . ($query === [] ? '' : '?' . http_build_query($query));
};
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Thông báo</h1>
        <p class="page-head-sub">
            <span data-notification-unread><?php echo $unread; ?></span> thông báo chưa đọc
            trong <?php echo $total; ?> thông báo.
        </p>
    </div>
    <?php if ($unread > 0): ?>
        <form method="post" action="<?php echo e(url('notifications/read')); ?>">
            <?php echo csrf_field(); ?>
            <button type="submit" class="btn btn-secondary">Đánh dấu tất cả đã đọc</button>
        </form>
    <?php endif; ?>
</div>

<div class="chip-row mb-3">
    <span class="chip-group-label">Trạng thái</span>
    <a class="chip <?php echo $currentRead === '' ? 'is-active' : ''; ?>"
       href="<?php echo e($filterUrl($currentType, '')); ?>">Toàn bộ (<?php echo $total; ?>)</a>
    <a class="chip <?php echo $currentRead === '0' ? 'is-active' : ''; ?>"
       href="<?php echo e($filterUrl($currentType, '0')); ?>">Chưa đọc (<?php echo $unread; ?>)</a>
    <a class="chip <?php echo $currentRead === '1' ? 'is-active' : ''; ?>"
       href="<?php echo e($filterUrl($currentType, '1')); ?>">Đã đọc (<?php echo max(0, $total - $unread); ?>)</a>
</div>

<div class="chip-row mb-4">
    <span class="chip-group-label">Loại</span>
    <a class="chip <?php echo $currentType === '' ? 'is-active' : ''; ?>"
       href="<?php echo e($filterUrl('', $currentRead)); ?>">Tất cả</a>
    <?php foreach ($types as $code => $label): ?>
        <?php $typeUnread = (int) ($unreadByType[$code] ?? 0); ?>
        <a class="chip <?php echo $currentType === $code ? 'is-active' : ''; ?>"
           href="<?php echo e($filterUrl((string) $code, $currentRead)); ?>">
            <?php echo e((string) $label); ?><?php echo $typeUnread > 0 ? ' (' . $typeUnread . ')' : ''; ?>
        </a>
    <?php endforeach; ?>
</div>

<?php if ($items === []): ?>
    <?php echo View::partial('partials/empty_state', [
        'emptyIcon' => 'bell',
        'emptyTitle' => $currentType === '' && $currentRead === '' ? 'Chưa có thông báo nào' : 'Không có thông báo nào khớp bộ lọc',
        'emptyText' => 'Khi có người nhắn tin, giao dịch đổi trạng thái, có đánh giá mới hoặc phản hồi báo cáo, tin sẽ xuất hiện tại đây.',
        'emptyActionLabel' => 'Xem sản phẩm',
        'emptyActionUrl' => 'products',
    ]); ?>
<?php else: ?>
    <div class="notif-list">
        <?php foreach ($items as $item): ?>
            <?php
            $notificationId = (int) ($item['notification_id'] ?? 0);
            $type = (string) ($item['type'] ?? 'SYSTEM');
            $refType = (string) ($item['ref_type'] ?? '');
            $refId = (int) ($item['ref_id'] ?? 0);
            $isUnread = (int) ($item['is_read'] ?? 0) === 0;
            $href = isset($urlByRefType[$refType]) && $refId > 0 ? url($urlByRefType[$refType] . $refId) : '';
            $note = trim((string) ($item['content'] ?? ''));
            ?>
            <article class="notif-item <?php echo $isUnread ? 'is-unread' : ''; ?>" data-notification-id="<?php echo $notificationId; ?>">
                <span class="notif-icon" aria-hidden="true">
                    <?php echo View::partial('partials/icon', ['name' => $iconsByType[$type] ?? 'dot', 'size' => 18]); ?>
                </span>

                <div class="notif-body">
                    <p class="notif-head">
                        <span class="badge badge-muted"><?php echo e($types[$type] ?? $type); ?></span>
                        <span class="notif-time text-small text-muted"><?php echo e(time_ago((string) ($item['created_at'] ?? ''))); ?></span>
                        <?php if ($isUnread): ?>
                            <span class="notif-dot" aria-label="Chưa đọc"></span>
                        <?php endif; ?>
                    </p>

                    <?php if ($href !== ''): ?>
                        <a class="notif-title text-strong"
                           href="<?php echo e($href); ?>"
                           <?php echo $isUnread ? 'data-notification-open="' . $notificationId . '"' : ''; ?>><?php echo e((string) ($item['title'] ?? '')); ?></a>
                    <?php else: ?>
                        <p class="notif-title text-strong mb-0"><?php echo e((string) ($item['title'] ?? '')); ?></p>
                    <?php endif; ?>

                    <?php if ($note !== ''): ?>
                        <p class="notif-text text-small"><?php echo e(mb_strimwidth($note, 0, 200, '…')); ?></p>
                    <?php endif; ?>
                </div>

                <?php if ($isUnread): ?>
                    <?php /* Bật JavaScript thì js/notifications.js chặn cú bấm vào tiêu đề để đánh dấu hộ;
                            tắt JavaScript vẫn còn nút này, gửi POST kèm CSRF rồi quay lại trang thông báo. */ ?>
                    <form class="notif-form" method="post"
                          action="<?php echo e(url('notifications/' . $notificationId . '/read')); ?>" data-disable-on-submit>
                        <?php echo csrf_field(); ?>
                        <button type="submit" class="btn btn-ghost btn-sm">Đánh dấu đã đọc</button>
                    </form>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>

    <?php echo View::partial('partials/pagination', ['paginator' => $pagination ?? [], 'label' => 'thông báo']); ?>
<?php endif; ?>
