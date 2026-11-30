<?php

use App\Core\View;
use App\Models\ProductImage;

/**
 * Form sửa bài đăng (Giai đoạn 2) và quản lý ảnh của bài.
 *
 * @var array<string, mixed>             $product
 * @var array<int, array<string, mixed>> $images
 * @var array<int, array<string, mixed>> $parents
 * @var array<int, array<string, mixed>> $children
 * @var array<string, string>            $conditions
 * @var array<string, string>            $errors
 * @var array<string, mixed>             $oldInput
 * @var array{parent_id: int, child_id: int} $oldCategory
 * @var string                           $statusLabel
 * @var int                              $maxImages
 * @var int                              $imageSlots
 * @var int                              $activeTransactions
 */
$productId = (int) $product['product_id'];
$lockMain = $activeTransactions > 0;

// Giá trị trường nhập: ưu tiên dữ liệu nhập lại sau khi validate thất bại, ngược lại lấy từ DB
$values = [];

foreach (['title', 'description', 'price', 'item_condition', 'is_negotiable', 'location_text', 'latitude', 'longitude'] as $field) {
    $values[$field] = $oldInput[$field] ?? (string) ($product[$field] ?? '');
}

$badges = [
    'SELLING' => 'badge-success',
    'RESERVED' => 'badge-warning',
    'SOLD' => 'badge-info',
    'HIDDEN' => 'badge-muted',
    'EXPIRED' => 'badge-danger',
];
$badgeClass = $badges[(string) $product['status']] ?? 'badge-muted';
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Sửa bài đăng</h1>
        <p class="page-head-sub">
            <span class="badge <?php echo e($badgeClass); ?>"><?php echo e($statusLabel); ?></span>
            · Hết hạn hiển thị <?php echo e(format_datetime((string) ($product['expires_at'] ?? ''))); ?>
            · <?php echo (int) $product['view_count']; ?> lượt xem, <?php echo (int) $product['favorite_count']; ?> yêu thích
        </p>
    </div>
    <div class="btn-group">
        <a class="btn btn-secondary" href="<?php echo e(url('my/products')); ?>">Bài đăng của tôi</a>
    </div>
</div>

<?php if ($lockMain): ?>
    <div class="alert alert-warning">
        <span>
            Bài đăng đang có <?php echo (int) $activeTransactions; ?> giao dịch chờ xác nhận hoặc đang thực hiện.
            Giá, tiêu đề và mô tả bị khóa cho tới khi giao dịch được hủy hoặc hoàn thành; các thông tin khác vẫn sửa được.
        </span>
    </div>
<?php endif; ?>

<?php if ((int) ($product['hidden_by_admin'] ?? 0) === 1): ?>
    <div class="alert alert-danger">
        <span>
            Bài đăng đang bị quản trị viên ẩn<?php echo trim((string) ($product['admin_hidden_reason'] ?? '')) === '' ? '' : ': ' . e((string) $product['admin_hidden_reason']); ?>.
            Bạn không thể tự mở lại, hãy liên hệ quản trị viên.
        </span>
    </div>
<?php endif; ?>

<section class="card">
    <div class="card-header"><h2 class="card-title">Thông tin bài đăng</h2></div>
    <div class="card-body">
        <form method="post" action="<?php echo e(url('products/' . $productId . '/edit')); ?>"
              class="product-form" data-product-form>
            <?php echo csrf_field(); ?>

            <?php echo View::partial('products/_fields', [
                'values' => $values,
                'errors' => $errors,
                'parents' => $parents,
                'children' => $children,
                'selectedParent' => (int) ($oldCategory['parent_id'] ?? 0),
                'selectedChild' => (int) ($oldCategory['child_id'] ?? 0),
                'conditions' => $conditions,
                'lockMain' => $lockMain,
                'lockReason' => '',
            ]); ?>

            <div class="btn-group">
                <button class="btn btn-primary" type="submit">Lưu thay đổi</button>
                <a class="btn btn-ghost" href="<?php echo e(url('my/products')); ?>">Hủy</a>
            </div>
        </form>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h2 class="card-title">Ảnh của bài đăng (<?php echo count($images); ?>/<?php echo (int) $maxImages; ?>)</h2>
    </div>
    <div class="card-body">
        <?php if ($images === []): ?>
            <p class="text-muted">Bài đăng chưa có ảnh nào. Hãy thêm ít nhất một ảnh bên dưới.</p>
        <?php else: ?>
            <div class="image-grid is-static">
                <?php foreach ($images as $image): ?>
                    <div class="image-tile<?php echo (int) $image['is_primary'] === 1 ? ' is-primary' : ''; ?>">
                        <div class="image-tile-media">
                            <img src="<?php echo e(url(ProductImage::thumbnailOf((string) $image['image_url']))); ?>"
                                 alt="Ảnh <?php echo (int) $image['image_id']; ?> của bài đăng" loading="lazy">
                            <?php if ((int) $image['is_primary'] === 1): ?>
                                <span class="badge badge-info image-tile-flag">Ảnh đại diện</span>
                            <?php endif; ?>
                        </div>
                        <div class="image-tile-actions">
                            <?php if ((int) $image['is_primary'] === 0): ?>
                                <form method="post" action="<?php echo e(url('products/' . $productId . '/images/' . (int) $image['image_id'] . '/primary')); ?>">
                                    <?php echo csrf_field(); ?>
                                    <button class="btn btn-sm btn-secondary" type="submit">Đặt làm ảnh đại diện</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" class="confirm-form" data-confirm-title="Xóa ảnh này?"
                                  data-confirm-text="Ảnh và file trên đĩa sẽ bị xóa. Nếu đây là ảnh đại diện, ảnh kế tiếp sẽ tự trở thành ảnh đại diện."
                                  action="<?php echo e(url('products/' . $productId . '/images/' . (int) $image['image_id'] . '/delete')); ?>">
                                <?php echo csrf_field(); ?>
                                <button class="btn btn-sm btn-danger" type="submit">Xóa ảnh</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($imageSlots > 0): ?>
            <div class="divider"></div>
            <form method="post" action="<?php echo e(url('products/' . $productId . '/images')); ?>"
                  class="product-form" data-product-form data-require-images enctype="multipart/form-data">
                <?php echo csrf_field(); ?>

                <?php echo View::partial('products/_images', [
                    'maxImages' => $maxImages,
                    'alreadyHas' => (int) $maxImages - $imageSlots,
                    'errors' => [],
                ]); ?>

                <button class="btn btn-secondary" type="submit">Thêm ảnh</button>
            </form>
        <?php else: ?>
            <p class="hint text-muted">Bài đã đạt giới hạn <?php echo (int) $maxImages; ?> ảnh. Xóa bớt ảnh để thêm ảnh mới.</p>
        <?php endif; ?>
    </div>
</section>

<?php echo View::partial('products/_confirm_modal'); ?>
