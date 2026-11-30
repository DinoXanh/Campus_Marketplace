<?php

use App\Core\View;

/**
 * Trang "Sản phẩm đã lưu" /my/favorites.
 *
 * Danh sách lấy từ bảng favorites nên bài đã bán, đang ẩn hoặc hết hạn vẫn hiện, kèm nhãn trạng
 * thái trên thẻ để người dùng hiểu vì sao không mua được nữa.
 *
 * @var array<int, array<string, mixed>> $products
 * @var int                              $total
 * @var array<int, int>                  $favorited
 * @var array<string, mixed>             $pagination
 */
$products = is_array($products ?? null) ? $products : [];
$total = (int) ($total ?? 0);
$favorited = is_array($favorited ?? null) ? $favorited : [];
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Sản phẩm đã lưu</h1>
        <p class="page-head-sub">Bạn đang lưu <?php echo (int) $total; ?> bài. Bấm lại nút tim trên bất kỳ thẻ nào để bỏ lưu.</p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e(url('products')); ?>">Tìm thêm sản phẩm</a>
</div>

<?php if ($products === []): ?>
    <?php echo View::partial('partials/empty_state', [
        'emptyIcon' => 'heart',
        'emptyTitle' => 'Chưa lưu bài nào',
        'emptyText' => 'Bấm nút tim trên thẻ sản phẩm để giữ lại đây, trang này sẽ liệt kê chúng.',
        'emptyActionLabel' => 'Xem sản phẩm đang bán',
        'emptyActionUrl' => 'products',
    ]); ?>
<?php else: ?>
    <div class="grid grid-auto product-grid">
        <?php foreach ($products as $item): ?>
            <?php echo View::partial('partials/product_card', [
                'item' => $item,
                'favorited' => $favorited,
                'showStatusLabel' => true,
            ]); ?>
        <?php endforeach; ?>
    </div>

    <?php echo View::partial('partials/pagination', ['paginator' => $pagination ?? [], 'label' => 'bài đã lưu']); ?>
<?php endif; ?>
