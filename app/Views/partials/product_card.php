<?php

use App\Core\Auth;
use App\Core\View;
use App\Models\Product;
use App\Models\ProductImage;

/**
 * Thẻ sản phẩm dùng chung cho mọi danh sách: trang chủ, kết quả tìm kiếm, mục đã lưu,
 * hồ sơ người bán. Ảnh vuông 1:1, giá, badge tình trạng, vị trí, thời gian đăng và nút tim.
 *
 * @var array<string, mixed> $item
 * @var array<int, int>      $favorited        Danh sách id bài người dùng hiện tại đã lưu
 * @var bool                 $showStatusLabel  Hiện badge trạng thái khi bài không còn đang bán
 */
$item = is_array($item ?? null) ? $item : [];
$favorited = array_map('intval', (array) ($favorited ?? []));
$showStatusLabel = (bool) ($showStatusLabel ?? false);

$productId = (int) ($item['product_id'] ?? 0);
$status = (string) ($item['status'] ?? 'SELLING');
$isFavorite = in_array($productId, $favorited, true);
$detailUrl = url('products/' . $productId);
$thumbnail = ProductImage::thumbnailOf((string) ($item['thumbnail_url'] ?? ''));
?>
<article class="product-card" data-product-card="<?php echo $productId; ?>">
    <div class="product-media">
        <a class="product-thumb" href="<?php echo e($detailUrl); ?>" aria-label="<?php echo e((string) ($item['title'] ?? '')); ?>">
            <?php if ($thumbnail !== ''): ?>
                <img src="<?php echo e(url($thumbnail)); ?>" alt="<?php echo e((string) ($item['title'] ?? '')); ?>" loading="lazy">
            <?php else: ?>
                <span class="thumb-label">CHƯA CÓ ẢNH</span>
            <?php endif; ?>
        </a>

        <?php if ($showStatusLabel && $status !== 'SELLING'): ?>
            <span class="product-state badge badge-<?php echo $status === 'SOLD' ? 'success' : 'warning'; ?>">
                <?php echo e(Product::STATUS_LABELS[$status] ?? $status); ?>
            </span>
        <?php endif; ?>

        <?php if (Auth::check()): ?>
            <form class="fav-form" method="post" action="<?php echo e(url('products/' . $productId . '/favorite')); ?>" data-favorite-form>
                <?php echo csrf_field(); ?>
                <button type="submit"
                        class="fav-btn <?php echo $isFavorite ? 'is-on' : ''; ?>"
                        data-favorite-toggle
                        aria-pressed="<?php echo $isFavorite ? 'true' : 'false'; ?>"
                        aria-label="<?php echo $isFavorite ? 'Bỏ bài khỏi danh sách đã lưu' : 'Lưu bài vào danh sách đã lưu'; ?>"
                        title="<?php echo $isFavorite ? 'Bỏ yêu thích' : 'Yêu thích'; ?>">
                    <?php echo View::partial('partials/icon', ['name' => 'heart', 'size' => 16]); ?>
                    <span class="fav-count" data-favorite-count><?php echo (int) ($item['favorite_count'] ?? 0); ?></span>
                </button>
            </form>
        <?php else: ?>
            <a class="fav-btn fav-btn-guest"
               href="<?php echo e(url('login') . '?next=' . urlencode(current_url())); ?>"
               aria-label="Đăng nhập để lưu bài vào danh sách đã lưu"
               title="Yêu thích">
                <?php echo View::partial('partials/icon', ['name' => 'heart', 'size' => 16]); ?>
                <span class="fav-count"><?php echo (int) ($item['favorite_count'] ?? 0); ?></span>
            </a>
        <?php endif; ?>
    </div>

    <div class="product-body">
        <h3 class="product-title">
            <a href="<?php echo e($detailUrl); ?>"><?php echo e((string) ($item['title'] ?? '')); ?></a>
        </h3>

        <p class="product-price">
            <?php echo (int) ($item['price'] ?? 0) > 0 ? e(money($item['price'])) : 'Liên hệ / Cho không'; ?>
            <?php if ((int) ($item['is_negotiable'] ?? 0) === 1): ?>
                <span class="badge badge-muted">Bi thương lượng</span>
            <?php endif; ?>
        </p>

        <p class="product-meta">
            <span class="badge badge-info"><?php echo e(Product::CONDITION_LABELS[(string) ($item['item_condition'] ?? '')] ?? (string) ($item['item_condition'] ?? '')); ?></span>
            <span class="product-place"><?php echo e(trim((string) ($item['location_text'] ?? '')) === '' ? 'Không nêu nơi giao dịch' : (string) $item['location_text']); ?></span>
        </p>

        <p class="product-meta text-small text-muted">
            <span><?php echo e(time_ago((string) ($item['created_at'] ?? ''))); ?></span>
            <span data-favorite-meta><?php echo (int) ($item['favorite_count'] ?? 0); ?> yêu thích</span>
        </p>
    </div>
</article>
