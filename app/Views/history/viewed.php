<?php

use App\Core\View;

/**
 * Trang "Sản phẩm đã xem gần đây" (/my/viewed, Giai đoạn 6 - phần mở rộng).
 *
 * Nguồn là bảng view_history do sp_record_view ghi mỗi lần mở trang chi tiết bài đăng (cùng lệnh
 * tăng products.view_count trong một transaction). Danh sách lấy từ v_product_detail nên bài đã bán
 * hoặc hết hạn vẫn hiện, kèm badge trạng thái; bài quản trị viên ẩn chỉ hiện khi chính tôi là người bán.
 *
 * @var array<int, array<string, mixed>> $products
 * @var int                              $total
 * @var array<int, int>                  $favorited
 * @var array<string, mixed>             $pagination
 */
$products = is_array($products ?? null) ? $products : [];
$favorited = is_array($favorited ?? null) ? $favorited : [];
$total = (int) ($total ?? 0);
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Sản phẩm đã xem gần đây</h1>
        <p class="page-head-sub">
            <?php echo $total; ?> bài bạn đã mở. Hệ thống ghi lại mỗi lượt xem nên lần sau vào tìm
            tiếp dễ hơn - bài đã bán hoặc hết hạn vẫn hiện, kèm badge trạng thái.
        </p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e(url('my/favorites')); ?>">Bài đã lưu</a>
</div>

<?php if ($products === []): ?>
    <?php echo View::partial('partials/empty_state', [
        'emptyIcon' => 'box',
        'emptyTitle' => 'Chưa xem bài nào',
        'emptyText' => 'Danh sách này tự đầy dần mỗi khi bạn mở một bài đăng ở trang chi tiết.',
        'emptyActionLabel' => 'Xem sản phẩm',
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

    <?php echo View::partial('partials/pagination', ['paginator' => $pagination ?? [], 'label' => 'bài đã xem']); ?>
<?php endif; ?>
