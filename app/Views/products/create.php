<?php

use App\Core\View;

/**
 * Form đăng bán (Giai đoạn 2).
 *
 * @var array<int, array<string, mixed>> $parents
 * @var array<int, array<string, mixed>> $children
 * @var array<string, string>            $conditions
 * @var array<string, string>            $errors
 * @var array<string, mixed>             $oldInput
 * @var array{parent_id: int, child_id: int} $oldCategory
 * @var int                              $maxImages
 * @var int                              $ttlDays
 */
$values = array_merge(
    ['is_negotiable' => '1', 'item_condition' => 'GOOD'],
    array_intersect_key($oldInput ?? [], array_flip(['title', 'description', 'price', 'item_condition', 'is_negotiable', 'location_text', 'latitude', 'longitude']))
);
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Đăng bán sản phẩm</h1>
        <p class="page-head-sub">
            Bài đăng hiển thị công khai <?php echo (int) $ttlDays; ?> ngày (system_settings.product_ttl_days),
            gần hết hạn bạn gia hạn lại từ trang "Bài đăng của tôi".
        </p>
    </div>
    <a class="btn btn-ghost" href="<?php echo e(url('my/products')); ?>">Bài đăng của tôi</a>
</div>

<section class="card">
    <div class="card-header"><h2 class="card-title">Thông tin bài đăng</h2></div>
    <div class="card-body">
        <form method="post" action="<?php echo e(url('products/create')); ?>" enctype="multipart/form-data"
              class="product-form" data-product-form data-require-images
              data-max-images="<?php echo (int) $maxImages; ?>">
            <?php echo csrf_field(); ?>

            <?php echo View::partial('products/_fields', [
                'values' => $values,
                'errors' => $errors,
                'parents' => $parents,
                'children' => $children,
                'selectedParent' => (int) ($oldCategory['parent_id'] ?? 0),
                'selectedChild' => (int) ($oldCategory['child_id'] ?? 0),
                'conditions' => $conditions,
                'lockMain' => false,
                'lockReason' => '',
            ]); ?>

            <hr class="rule">

            <?php echo View::partial('products/_images', [
                'maxImages' => $maxImages,
                'alreadyHas' => 0,
                'errors' => $errors,
            ]); ?>

            <div class="btn-group">
                <button class="btn btn-primary btn-lg" type="submit">Đăng bán</button>
                <a class="btn btn-ghost btn-lg" href="<?php echo e(url('my/products')); ?>">Hủy</a>
            </div>
        </form>
    </div>
    <div class="card-footer text-small text-muted">
        Ảnh lưu tại <code>public/uploads/products/{năm}/{tháng}/</code> kèm thumbnail do GD tạo;
        trạng thái, giới hạn ảnh và hạn hiển thị do database kiểm tra lại khi ghi.
    </div>
</section>
