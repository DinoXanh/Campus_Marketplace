<?php

/**
 * Trang danh mục công khai: cây hai cấp, mỗi dòng dẫn tới bộ lọc /products?cat=...
 *
 * @var array<int, array<string, mixed>> $categories
 */
$categories = is_array($categories ?? null) ? $categories : [];
$total = 0;

foreach ($categories as $parent) {
    $total += (int) $parent['branch_count'];
}
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Danh mục</h1>
        <p class="page-head-sub">
            <?php echo count($categories); ?> ngành hàng chính, <?php echo e((string) $total); ?> bài đang bán còn hạn.
            Bấm một danh mục để mở đúng bộ lọc.
        </p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e(url('products')); ?>">Xem tất cả bài đăng</a>
</div>

<?php if ($categories === []): ?>
    <?php echo App\Core\View::partial('partials/empty_state', [
        'emptyIcon' => 'search',
        'emptyTitle' => 'Chưa có danh mục',
        'emptyText' => 'Danh mục do quản trị viên cấu hình; hãy thử lại sau khi dữ liệu được nhập.',
    ]); ?>
<?php else: ?>
    <div class="grid grid-auto">
        <?php foreach ($categories as $parent): ?>
            <article class="card">
                <div class="card-header">
                    <h2 class="card-title">
                        <a href="<?php echo e(url('products?cat=' . (int) $parent['category_id'])); ?>">
                            <?php echo e((string) $parent['name']); ?>
                        </a>
                    </h2>
                    <span class="badge badge-info"><?php echo (int) $parent['branch_count']; ?> bài</span>
                </div>
                <div class="card-body">
                    <?php if ((array) $parent['children'] !== []): ?>
                        <ul class="category-card-list mb-0">
                            <?php foreach ((array) $parent['children'] as $child): ?>
                                <li>
                                    <a href="<?php echo e(url('products?cat=' . (int) $child['category_id'])); ?>">
                                        <?php echo e((string) $child['name']); ?>
                                    </a>
                                    <span class="text-small text-muted"><?php echo (int) $child['selling_count']; ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="text-small text-muted mb-0">
                            Danh mục này không chia nhỏ; bấm vào tên ngành để xem toàn bộ bài trong ngành.
                        </p>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<section class="card mt-5">
    <div class="card-header">
        <h2 class="card-title">Chưa tìm thấy món bạn cần?</h2>
    </div>
    <div class="card-body">
        <p>
            Gõ từ khóa ở ô tìm kiếm trên đầu trang, thử bỏ dấu (ví dụ "xe dap" vẫn tìm ra "Xe đạp") rồi lọc thêm
            theo khoảng giá và tình trạng. Không thấy món phù hợp?
        </p>
        <div class="btn-group mb-0">
            <a class="btn btn-primary" href="<?php echo e(url('products/create')); ?>">Đăng bán món của bạn</a>
            <a class="btn btn-secondary" href="<?php echo e(url('help/faq')); ?>">Xem câu hỏi thường gặp</a>
        </div>
    </div>
</section>
