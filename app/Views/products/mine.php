<?php

use App\Core\View;
use App\Models\Product;

/**
 * Trang "Bài đăng của tôi" (Giai đoạn 2): tab theo trạng thái, phân trang, hành động
 * Sửa / Ẩn / Hiện lại / Gia hạn / Xóa.
 *
 * @var array<int, array<string, mixed>> $products
 * @var array<string, int>               $statusCounts
 * @var string                           $currentStatus
 * @var array<string, mixed>             $pagination
 * @var int                              $ttlDays
 */
$tabs = ['' => 'Tất cả'] + Product::STATUS_LABELS;

$badges = [
    'SELLING' => 'badge-success',
    'RESERVED' => 'badge-warning',
    'SOLD' => 'badge-info',
    'HIDDEN' => 'badge-muted',
    'EXPIRED' => 'badge-danger',
];

$statusQuery = static fn (string $status): string => $status === '' ? '' : '?status=' . $status;
$now = time();
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Bài đăng của tôi</h1>
        <p class="page-head-sub">
            Bài đang bán hiển thị công khai <?php echo (int) $ttlDays; ?> ngày; hết hạn thì gia hạn để quay lại danh sách.
        </p>
    </div>
    <a class="btn btn-primary" href="<?php echo e(url('products/create')); ?>">Đăng bán sản phẩm</a>
</div>

<nav class="tabs" aria-label="Lọc theo trạng thái">
    <?php foreach ($tabs as $tabValue => $tabLabel): ?>
        <?php $count = (int) ($statusCounts[$tabValue === '' ? 'ALL' : $tabValue] ?? 0); ?>
        <a class="tab<?php echo $currentStatus === $tabValue ? ' is-active' : ''; ?>"
           href="<?php echo e(url('my/products' . $statusQuery($tabValue))); ?>">
            <?php echo e((string) $tabLabel); ?> <span class="tab-count"><?php echo $count; ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<?php if ($products === []): ?>
    <?php echo View::partial('partials/empty_state', [
        'emptyIcon' => 'box',
        'emptyTitle' => 'Chưa có bài đăng nào ở đây',
        'emptyText' => $currentStatus === ''
            ? 'Bạn chưa đăng bán món nào. Đăng món đầu tiên để người cùng trường tìm thấy.'
            : 'Không có bài đăng ở trạng thái "' . (string) ($tabs[$currentStatus] ?? $currentStatus) . '".',
        'emptyActionLabel' => 'Đăng bán sản phẩm',
        'emptyActionUrl' => 'products/create',
    ]); ?>
<?php endif; ?>

<div class="my-product-list">
    <?php foreach ($products as $item): ?>
        <?php
        $itemId = (int) $item['product_id'];
        $itemStatus = (string) $item['status'];
        $expiresAt = strtotime((string) ($item['expires_at'] ?? '')) ?: 0;
        $daysLeft = (int) ceil(($expiresAt - $now) / 86400);
        $isHiddenByAdmin = (int) ($item['hidden_by_admin'] ?? 0) === 1;
        ?>
        <article class="my-product">
            <div class="my-product-media">
                <?php if (trim((string) ($item['thumbnail_url'] ?? '')) !== ''): ?>
                    <img src="<?php echo e(url((string) $item['thumbnail_url'])); ?>"
                         alt="Ảnh đại diện của <?php echo e((string) $item['title']); ?>" loading="lazy">
                <?php else: ?>
                    <span class="thumb-label">Chưa có ảnh</span>
                <?php endif; ?>
            </div>

            <div class="my-product-body">
                <h2 class="my-product-title"><?php echo e((string) $item['title']); ?></h2>

                <p class="my-product-meta">
                    <span class="badge <?php echo e($badges[$itemStatus] ?? 'badge-muted'); ?>">
                        <?php echo e(Product::STATUS_LABELS[$itemStatus] ?? $itemStatus); ?>
                    </span>
                    <span class="product-price"><?php echo e(money($item['price'])); ?></span>
                    <span class="text-muted"><?php echo e((string) ($item['category_path'] ?? '')); ?></span>
                    <span class="text-muted"><?php echo (int) $item['image_count']; ?> ảnh</span>
                    <span class="text-muted"><?php echo (int) $item['view_count']; ?> lượt xem</span>
                    <span class="text-muted"><?php echo (int) $item['favorite_count']; ?> yêu thích</span>
                </p>

                <p class="my-product-dates text-small text-muted">
                    Đăng <?php echo e(format_datetime((string) $item['created_at'], false)); ?>
                    · Hết hạn hiển thị <?php echo e(format_datetime((string) ($item['expires_at'] ?? ''), false)); ?>
                    <?php if ($itemStatus === 'SELLING' && $daysLeft <= 5): ?>
                        <span class="badge badge-warning">Còn <?php echo max(0, $daysLeft); ?> ngày, nên gia hạn</span>
                    <?php endif; ?>
                    <?php if ($isHiddenByAdmin): ?>
                        <span class="badge badge-danger">Bị quản trị viên ẩn</span>
                    <?php endif; ?>
                </p>
            </div>

            <div class="my-product-actions">
                <a class="btn btn-sm btn-secondary" href="<?php echo e(url('products/' . $itemId . '/edit')); ?>">Sửa</a>

                <?php if ($itemStatus === 'SELLING' || $itemStatus === 'RESERVED'): ?>
                    <form method="post" action="<?php echo e(url('my/products/' . $itemId . '/hide' . $statusQuery($currentStatus))); ?>">
                        <?php echo csrf_field(); ?>
                        <button class="btn btn-sm btn-ghost" type="submit">Ẩn</button>
                    </form>
                <?php elseif ($itemStatus === 'HIDDEN'): ?>
                    <form method="post" action="<?php echo e(url('my/products/' . $itemId . '/show' . $statusQuery($currentStatus))); ?>">
                        <?php echo csrf_field(); ?>
                        <button class="btn btn-sm btn-ghost" type="submit">Hiện lại</button>
                    </form>
                <?php endif; ?>

                <?php if (in_array($itemStatus, ['SELLING', 'EXPIRED', 'HIDDEN'], true)): ?>
                    <form method="post" action="<?php echo e(url('my/products/' . $itemId . '/renew' . $statusQuery($currentStatus))); ?>">
                        <?php echo csrf_field(); ?>
                        <button class="btn btn-sm btn-ghost" type="submit">Gia hạn</button>
                    </form>
                <?php endif; ?>

                <form method="post" class="confirm-form" data-confirm-title="Xóa bài đăng này?"
                      data-confirm-text="Bài sẽ bị gỡ khỏi trang và toàn bộ ảnh của bài bị xóa khỏi thư mục uploads. Yêu cầu mua đang chờ sẽ tự hủy."
                      action="<?php echo e(url('my/products/' . $itemId . '/delete' . $statusQuery($currentStatus))); ?>">
                    <?php echo csrf_field(); ?>
                    <button class="btn btn-sm btn-danger" type="submit">Xóa</button>
                </form>
            </div>
        </article>
    <?php endforeach; ?>
</div>

<?php echo View::partial('partials/pagination', ['paginator' => $pagination, 'label' => 'bài đăng']); ?>

<?php echo View::partial('products/_confirm_modal'); ?>
