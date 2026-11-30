<?php

use App\Core\View;

/**
 * Trang "Người bán đang theo dõi" (/my/following, Giai đoạn 6 - phần mở rộng).
 *
 * Danh sách đọc thẳng bảng seller_follows (Follow::followingList) nên mỗi người kèm số bài đang bán
 * và số bài mới trong 7 ngày; lưới bên dưới lấy từ v_product_listing vì thế bài đã ẩn/đã bán/hết hạn
 * tự biến mất. Bấm "Bỏ theo dõi" gửi POST /users/{id}/follow, DB không có thủ tục riêng cho bảng này
 * nhưng trg_follows_bi vẫn chặn tự theo dõi và tài khoản ngoài ACTIVE.
 *
 * @var array<int, array<string, mixed>> $sellers
 * @var int                              $total
 * @var array<int, array<string, mixed>> $products
 * @var array<int, int>                  $favorited
 * @var array<string, mixed>             $pagination
 */
$sellers = is_array($sellers ?? null) ? $sellers : [];
$products = is_array($products ?? null) ? $products : [];
$favorited = is_array($favorited ?? null) ? $favorited : [];
$total = (int) ($total ?? 0);
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Người bán đang theo dõi</h1>
        <p class="page-head-sub">
            <?php echo $total; ?> người bán. Mỗi khi một người trong danh sách đăng bài mới, bạn nhận
            một thông báo "Bài đăng" và bài đó cũng xuất hiện ngay dưới đây.
        </p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e(url('products')); ?>">Khám phá sản phẩm</a>
</div>

<?php if ($sellers === []): ?>
    <?php echo View::partial('partials/empty_state', [
        'emptyIcon' => 'user',
        'emptyTitle' => 'Chưa theo dõi ai',
        'emptyText' => 'Mở hồ sơ của một người bán rồi bấm "Theo dõi" để nhận tin khi họ có đồ mới.',
        'emptyActionLabel' => 'Xem sản phẩm',
        'emptyActionUrl' => 'products',
    ]); ?>
<?php else: ?>
    <div class="follow-list mb-5">
        <?php foreach ($sellers as $seller): ?>
            <?php
            $sellerId = (int) $seller['seller_id'];
            $newWeek = (int) ($seller['new_week_count'] ?? 0);
            ?>
            <article class="follow-item">
                <?php echo View::partial('partials/avatar', [
                    'avatarPath' => (string) ($seller['avatar_url'] ?? ''),
                    'name' => (string) ($seller['full_name'] ?? ''),
                    'size' => '',
                ]); ?>

                <div class="follow-item-body">
                    <h2 class="card-title">
                        <a href="<?php echo e(url('users/' . $sellerId)); ?>"><?php echo e((string) $seller['full_name']); ?></a>
                    </h2>
                    <p class="follow-item-stats mb-0">
                        <?php echo (int) ($seller['selling_count'] ?? 0); ?> bài đang bán
                        · <?php echo $newWeek > 0 ? '<strong>' . $newWeek . ' bài mới 7 ngày</strong>' : 'không có bài mới 7 ngày'; ?>
                        · <?php echo (int) ($seller['follower_count'] ?? 0); ?> người theo dõi
                    </p>
                    <p class="text-small text-muted mb-0">
                        Theo dõi từ <?php echo e(format_datetime((string) ($seller['followed_at'] ?? ''), false)); ?>
                    </p>
                </div>

                <form method="post" action="<?php echo e(url('users/' . $sellerId . '/follow')); ?>" data-disable-on-submit>
                    <?php echo csrf_field(); ?>
                    <button type="submit" class="btn btn-ghost btn-sm">Bỏ theo dõi</button>
                </form>
            </article>
        <?php endforeach; ?>
    </div>

    <?php echo View::partial('partials/pagination', ['paginator' => $pagination ?? [], 'label' => 'người bán']); ?>

    <section class="mt-5">
        <div class="page-head">
            <div>
                <h2 class="page-head-title">Bài mới từ những người đang theo dõi</h2>
                <p class="page-head-sub">Chỉ bài còn Đang bán và chưa hết hạn.</p>
            </div>
        </div>

        <?php if ($products === []): ?>
            <?php echo View::partial('partials/empty_state', [
                'emptyIcon' => 'box',
                'emptyTitle' => 'Chưa có bài mới',
                'emptyText' => 'Những người bạn theo dõi chưa đăng thêm sản phẩm nào đang mở bán.',
            ]); ?>
        <?php else: ?>
            <div class="grid grid-auto product-grid">
                <?php foreach ($products as $item): ?>
                    <?php echo View::partial('partials/product_card', ['item' => $item, 'favorited' => $favorited]); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
