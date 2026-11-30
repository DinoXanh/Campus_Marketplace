<?php

use App\Core\Auth;
use App\Core\View;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Transaction;

/**
 * Trang chi tiết bài đăng /products/{id} (Giai đoạn 3).
 *
 * Controller đã chặn bài ẩn/không tồn tại bằng 404, nên ở đây chỉ cần hiển thị thêm nhãn trạng
 * thái khi chủ bài hoặc admin xem bài đang ẩn/đã bán/hết hạn. Mọi chuỗi đều qua e(); mô tả xuống
 * trang bằng nl2br(e(...)) để ký tự đặc biệt không trở thành HTML.
 *
 * @var array<string, mixed> $product
 * @var array<int, array<string, mixed>> $images
 * @var array<int, array<string, mixed>> $related
 * @var array<int, int> $favorited
 * @var bool $isFavorite
 * @var bool $isOwner
 * @var array<string, mixed>|null $activeTransaction
 */
$product = is_array($product ?? null) ? $product : [];
$activeTransaction = is_array($activeTransaction ?? null) ? $activeTransaction : null;
$images = is_array($images ?? null) ? $images : [];
$related = is_array($related ?? null) ? $related : [];
$favorited = is_array($favorited ?? null) ? $favorited : [];
$isOwner = (bool) ($isOwner ?? false);
$isFavorite = (bool) ($isFavorite ?? false);
$productId = (int) ($product['product_id'] ?? 0);
$status = (string) ($product['status'] ?? 'SELLING');
$notSelling = $status !== 'SELLING'
    || (int) ($product['hidden_by_admin'] ?? 0) === 1
    || ($product['expires_at'] !== null && strtotime((string) $product['expires_at']) <= time());

$gallery = array_map(static fn (array $img): string => ProductImage::thumbnailOf((string) $img['image_url']), $images);
$mainImage = $gallery === []
    ? ProductImage::thumbnailOf((string) ($product['thumbnail_url'] ?? ''))
    : $gallery[0];

$breadcrumbs = array_values(array_filter(array_map(
    'trim',
    explode('›', (string) ($product['category_path'] ?? ''))
), static fn (string $part): bool => $part !== ''));

$attributes = json_decode((string) ($product['attributes'] ?? '{}'), true);
$attributes = is_array($attributes) ? $attributes : [];
$conditionLabel = Product::CONDITION_LABELS[(string) ($product['item_condition'] ?? '')]
    ?? (string) ($product['item_condition'] ?? '');
?>
<nav class="breadcrumb" aria-label="Đường dẫn danh mục">
    <a href="<?php echo e(url('/')); ?>">Trang chủ</a>
    <span class="breadcrumb-sep" aria-hidden="true">/</span>
    <a href="<?php echo e(url('products')); ?>">Sản phẩm</a>
    <?php foreach ($breadcrumbs as $crumb): ?>
        <span class="breadcrumb-sep" aria-hidden="true">/</span>
        <a href="<?php echo e(url('products?cat=' . (int) $product['category_id'])); ?>"><?php echo e($crumb); ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($notSelling): ?>
    <div class="alert alert-warning mb-4">
        <?php echo e(Product::STATUS_LABELS[$status] ?? $status); ?>
        <?php if ((int) $product['hidden_by_admin'] === 1): ?>- bài đang bị quản trị ẩn<?php endif; ?>.
        <?php echo $isOwner ? 'Chỉ mình bạn và quản trị viên nhìn thấy bài này.' : 'Bài không còn mở bán.'; ?>
    </div>
<?php endif; ?>

<div class="detail-grid">
    <section class="gallery" data-gallery>
        <div class="gallery-main">
            <?php if ($mainImage !== ''): ?>
                <button type="button" class="gallery-zoom" data-lightbox-open
                        aria-label="Phóng to ảnh" id="gallery-zoom">
                    <img src="<?php echo e(url($mainImage)); ?>" alt="<?php echo e((string) $product['title']); ?>"
                         data-gallery-main>
                </button>
            <?php else: ?>
                <div class="gallery-empty"><span class="thumb-label">CHƯA CÓ ẢNH</span></div>
            <?php endif; ?>
        </div>

        <?php if (count($gallery) > 1): ?>
            <div class="gallery-thumbs">
                <?php foreach ($gallery as $index => $image): ?>
                    <button type="button" class="gallery-thumb <?php echo $index === 0 ? 'is-active' : ''; ?>"
                            data-gallery-thumb="<?php echo e(url($image)); ?>"
                            aria-label="Xem ảnh <?php echo $index + 1; ?>">
                        <img src="<?php echo e(url($image)); ?>" alt="" loading="lazy">
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card detail-info">
        <div class="card-body">
            <h1 class="page-head-title"><?php echo e((string) $product['title']); ?></h1>

            <p class="detail-price">
                <?php echo (int) $product['price'] > 0 ? e(money($product['price'])) : 'Liên hệ / Cho không'; ?>
                <?php if ((int) $product['is_negotiable'] === 1): ?>
                    <span class="badge badge-muted">Giá thương lượng</span>
                <?php endif; ?>
            </p>

            <div class="badge-row">
                <span class="badge badge-info"><?php echo e($conditionLabel); ?></span>
                <span class="badge badge-muted"><?php echo e((string) ($product['category_path'] ?? '')); ?></span>
                <?php if (!$notSelling): ?>
                    <span class="badge badge-success">Đang bán</span>
                <?php endif; ?>
            </div>

            <dl class="detail-list">
                <dt>Nơi giao dịch</dt>
                <dd><?php echo e(trim((string) ($product['location_text'] ?? '')) === '' ? 'Không nêu nơi giao dịch' : (string) $product['location_text']); ?></dd>

                <dt>Ngày đăng</dt>
                <dd><?php echo e(format_datetime((string) $product['created_at'])); ?></dd>

                <dt>Hết hạn</dt>
                <dd><?php echo e(format_datetime((string) ($product['expires_at'] ?? ''), false)); ?></dd>

                <dt>Lượt xem</dt>
                <dd><span data-view-count><?php echo (int) $product['view_count']; ?></span></dd>

                <dt>Yêu thích</dt>
                <dd><span data-favorite-count><?php echo (int) $product['favorite_count']; ?></span> lượt</dd>

                <?php if ($attributes !== []): ?>
                    <?php foreach ($attributes as $key => $value): ?>
                        <dt><?php echo e(is_string($key) ? $key : (string) $key); ?></dt>
                        <dd><?php echo e(is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE)); ?></dd>
                    <?php endforeach; ?>
                <?php endif; ?>
            </dl>

            <?php if ($isOwner): ?>
                <div class="btn-group detail-actions">
                    <a class="btn btn-primary" href="<?php echo e(url('products/' . $productId . '/edit')); ?>">Sửa bài đăng</a>
                    <a class="btn btn-secondary" href="<?php echo e(url('my/products')); ?>">Bài đăng của tôi</a>
                </div>
            <?php else: ?>
                <div class="btn-group detail-actions">
                    <?php if (Auth::check()): ?>
                        <form class="fav-form" method="post" action="<?php echo e(url('products/' . $productId . '/favorite')); ?>" data-favorite-form>
                            <?php echo csrf_field(); ?>
                            <button type="submit" class="btn <?php echo $isFavorite ? 'btn-primary' : 'btn-secondary'; ?>"
                                    data-favorite-main data-favorite-toggle
                                    aria-pressed="<?php echo $isFavorite ? 'true' : 'false'; ?>">
                                <?php echo View::partial('partials/icon', ['name' => 'heart', 'size' => 16]); ?>
                                <span data-favorite-label><?php echo $isFavorite ? 'Đã lưu' : 'Yêu thích'; ?></span>
                            </button>
                        </form>
                    <?php else: ?>
                        <a class="btn btn-secondary" href="<?php echo e(url('login') . '?next=' . urlencode(current_url())); ?>">
                            <?php echo View::partial('partials/icon', ['name' => 'heart', 'size' => 16]); ?>
                            <span>Yêu thích</span>
                        </a>
                    <?php endif; ?>

                    <?php if (Auth::check()): ?>
                        <form method="post" action="<?php echo e(url('products/' . $productId . '/chat')); ?>">
                            <?php echo csrf_field(); ?>
                            <button type="submit" class="btn btn-secondary">
                                <?php echo View::partial('partials/icon', ['name' => 'chat', 'size' => 16]); ?>
                                <span>Nhắn tin cho người bán</span>
                            </button>
                        </form>
                    <?php else: ?>
                        <a class="btn btn-secondary"
                           href="<?php echo e(url('login') . '?next=' . urlencode(current_url())); ?>">
                            <?php echo View::partial('partials/icon', ['name' => 'chat', 'size' => 16]); ?>
                            <span>Nhắn tin cho người bán</span>
                        </a>
                    <?php endif; ?>

                    <?php if ($activeTransaction !== null): ?>
                        <?php /* Người xem đã có đơn trên bài này: đưa thẳng tới đơn thay vì mở modal trùng yêu cầu. */ ?>
                        <a class="btn btn-primary" href="<?php echo e(url('transactions/' . (int) $activeTransaction['transaction_id'])); ?>">
                            <?php echo e(Transaction::STATUS_LABELS[(string) $activeTransaction['status']] ?? (string) $activeTransaction['status']); ?>: <?php echo e((string) $activeTransaction['transaction_code']); ?>
                        </a>
                    <?php elseif (!$notSelling): ?>
                        <?php if (Auth::check()): ?>
                            <a class="btn btn-primary" href="#purchase-modal" data-modal-open="purchase-modal">Mua ngay</a>
                        <?php else: ?>
                            <a class="btn btn-primary" href="<?php echo e(url('login') . '?next=' . urlencode(current_url())); ?>">Mua ngay</a>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if (Auth::check()): ?>
                        <button type="button" class="btn btn-ghost" data-modal-open="report-product">
                            <?php echo View::partial('partials/icon', ['name' => 'alert', 'size' => 16]); ?>
                            <span>Báo cáo vi phạm</span>
                        </button>
                    <?php else: ?>
                        <a class="btn btn-ghost" href="<?php echo e(url('login') . '?next=' . urlencode(current_url())); ?>">
                            <?php echo View::partial('partials/icon', ['name' => 'alert', 'size' => 16]); ?>
                            <span>Báo cáo vi phạm</span>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card-header"><h2 class="card-title">Mô tả</h2></div>
        <div class="card-body">
            <?php if (trim((string) ($product['description'] ?? '')) === ''): ?>
                <p class="text-muted mb-0">Người bán chưa viết mô tả.</p>
            <?php else: ?>
                <p class="mb-0"><?php echo nl2br(e((string) $product['description'])); ?></p>
            <?php endif; ?>
        </div>
    </section>
</div>

<section class="card seller-card mt-5">
    <div class="card-header"><h2 class="card-title">Người bán</h2></div>
    <div class="card-body avatar-row">
        <?php echo View::partial('partials/avatar', [
            'avatarPath' => (string) ($product['seller_avatar'] ?? ''),
            'name' => (string) ($product['seller_name'] ?? ''),
            'size' => 'avatar-lg',
        ]); ?>
        <div class="avatar-row-body">
            <h3 class="card-title"><?php echo e((string) ($product['seller_name'] ?? '')); ?></h3>
            <p class="text-small text-muted mb-0">
                <?php echo e(number_format((float) ($product['seller_rating'] ?? 0), 1, ',', '.')); ?>/5
                · <?php echo (int) ($product['seller_rating_count'] ?? 0); ?> đánh giá
            </p>
            <div class="btn-group mt-3">
                <a class="btn btn-secondary btn-sm" href="<?php echo e(url('users/' . (int) $product['seller_id'])); ?>">Xem hồ sơ</a>
                <a class="btn btn-ghost btn-sm" href="<?php echo e(url('products?seller=' . (int) $product['seller_id'])); ?>">Bài đang bán</a>
            </div>
        </div>
    </div>
</section>

<?php if ($related !== []): ?>
    <section class="mt-5">
        <div class="page-head">
            <div>
                <h2 class="page-head-title">Cùng danh mục</h2>
                <p class="page-head-sub">Bài đang bán trong danh mục <?php echo e((string) ($product['category_path'] ?? '')); ?>.</p>
            </div>
            <a class="btn btn-secondary" href="<?php echo e(url('products?cat=' . (int) $product['category_id'])); ?>">Xem cả danh mục</a>
        </div>

        <div class="grid grid-auto product-grid">
            <?php foreach ($related as $item): ?>
                <?php echo View::partial('partials/product_card', ['item' => $item, 'favorited' => $favorited]); ?>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<div class="lightbox" data-lightbox hidden>
    <button type="button" class="lightbox-close icon-btn" data-lightbox-close aria-label="Đóng ảnh">&times;</button>
    <img src="" alt="<?php echo e((string) $product['title']); ?>" data-lightbox-image>
</div>

<?php if (!$isOwner && !$notSelling && $activeTransaction === null && Auth::check()): ?>
    <?php echo View::partial('transactions/_purchase_modal', ['product' => $product]); ?>
<?php endif; ?>

<?php /* Bài của người khác mới có nút báo cáo; DB cũng chặn báo cáo bài của chính mình. */ ?>
<?php if (!$isOwner && Auth::check()): ?>
    <?php echo View::partial('partials/report_modal', [
        'targetType' => 'PRODUCT',
        'targetId' => $productId,
        'targetLabel' => (string) ($product['title'] ?? ''),
        'modalId' => 'report-product',
    ]); ?>
<?php endif; ?>
