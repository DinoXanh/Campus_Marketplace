<?php

use App\Core\View;

/**
 * Trang chủ Giai đoạn 3: banner tìm kiếm, lưới danh mục, "Mới đăng" và "Được xem nhiều".
 *
 * Hai khối sản phẩm đọc từ v_product_listing nên bài ẩn, đã bán, hết hạn và bài xóa mềm đã bị
 * loại ngay trong DB. Lưới danh mục dùng Category::tree() với số bài của cả nhánh (danh mục cha
 * cộng luôn danh mục con).
 *
 * @var bool                             $dbConnected
 * @var string|null                      $dbError
 * @var int                              $sellingCount
 * @var array<int, array<string, mixed>> $categories
 * @var array<int, array<string, mixed>> $newest
 * @var array<int, array<string, mixed>> $popular
 * @var array<int, array<string, mixed>> $suggested    gợi ý theo danh mục đã xem (rỗng khi chưa đăng nhập)
 * @var array<int, array<string, mixed>> $fromFollows  bài mới của người bán đang theo dõi
 * @var array<int, int>                  $favorited
 */
$dbConnected = (bool) ($dbConnected ?? false);
$dbError = $dbError ?? null;
$categories = is_array($categories ?? null) ? $categories : [];
$newest = is_array($newest ?? null) ? $newest : [];
$popular = is_array($popular ?? null) ? $popular : [];
$suggested = is_array($suggested ?? null) ? $suggested : [];
$fromFollows = is_array($fromFollows ?? null) ? $fromFollows : [];
$favorited = is_array($favorited ?? null) ? $favorited : [];
?>
<section class="hero">
    <div class="hero-inner">
        <p class="hero-kicker">Sàn đồ cũ trong trường</p>
        <h1>Campus Marketplace</h1>
        <p class="hero-lead">
            Mua bán sách, xe đạp, laptop và đồ dùng sinh viên với người cùng trường.
            Tìm nhanh bằng từ khóa không dấu, lọc theo giá và tình trạng, lưu bài yêu thích.
        </p>

        <form class="search-banner" method="get" action="<?php echo e(url('products')); ?>" role="search">
            <label class="sr-only" for="home-search">Tìm sản phẩm</label>
            <input class="input search-banner-input" id="home-search" type="search" name="q" maxlength="200"
                   placeholder="giao trinh, xe dap, balo..." required>
            <button class="btn btn-primary" type="submit">
                <?php echo View::partial('partials/icon', ['name' => 'search', 'size' => 18]); ?>
                <span>Tìm kiếm</span>
            </button>
        </form>

        <div class="btn-group hero-links">
            <a class="btn btn-ghost" href="<?php echo e(url('products?sort=popular')); ?>">Được yêu thích nhiều</a>
            <a class="btn btn-ghost" href="<?php echo e(url('products?sort=price_asc')); ?>">Giá rẻ nhất</a>
            <a class="btn btn-ghost" href="<?php echo e(url('products/create')); ?>">Đăng bán miễn phí</a>
        </div>
    </div>
</section>

<?php if (!$dbConnected || $dbError !== null): ?>
    <section class="mt-5">
        <div class="status-strip">
            <span class="status-dot" aria-hidden="true"></span>
            <span>Chưa đọc được dữ liệu từ database.</span>
            <span class="badge badge-danger">DB lỗi</span>
            <?php if ($dbError !== null): ?>
                <span class="text-small text-danger"><?php echo e((string) $dbError); ?></span>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($categories !== []): ?>
    <section class="mt-5">
        <div class="page-head">
            <div>
                <h2 class="page-head-title">Danh mục</h2>
                <p class="page-head-sub">
                    Toàn bộ bài đăng trong trường, chia theo ngành hàng. Bấm vào một ngành để xem
                    các món đồ đang bán.
                </p>
            </div>
            <a class="btn btn-secondary" href="<?php echo e(url('categories')); ?>">Xem tất cả danh mục</a>
        </div>

        <div class="category-grid">
            <?php foreach ($categories as $parent): ?>
                <article class="category-card">
                    <h3 class="category-card-title">
                        <a href="<?php echo e(url('products?cat=' . (int) $parent['category_id'])); ?>">
                            <?php echo e((string) $parent['name']); ?>
                        </a>
                        <span class="badge badge-info"><?php echo (int) $parent['branch_count']; ?></span>
                    </h3>

                    <?php if ($parent['children'] !== []): ?>
                        <ul class="category-card-list">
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
                        <p class="text-small text-muted mb-0">Danh mục này không có danh mục con.</p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($fromFollows !== []): ?>
    <section class="mt-5">
        <div class="page-head">
            <div>
                <h2 class="page-head-title">Từ người bán bạn theo dõi</h2>
                <p class="page-head-sub">
                    Bài còn Đang bán của những tài khoản bạn bấm "Theo dõi" ở trang hồ sơ.
                </p>
            </div>
            <a class="btn btn-secondary" href="<?php echo e(url('my/following')); ?>">Quản lý theo dõi</a>
        </div>

        <div class="grid grid-auto product-grid">
            <?php foreach ($fromFollows as $item): ?>
                <?php echo View::partial('partials/product_card', ['item' => $item, 'favorited' => $favorited]); ?>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($suggested !== []): ?>
    <section class="mt-5">
        <div class="page-head">
            <div>
                <h2 class="page-head-title">Gợi ý cho bạn</h2>
                <p class="page-head-sub">
                    Bài đang bán trong danh mục bạn hay xem, đã loại bài của bạn và bài bạn từng mở.
                </p>
            </div>
            <a class="btn btn-secondary" href="<?php echo e(url('my/searches')); ?>">Xem lịch sử tìm kiếm</a>
        </div>

        <div class="grid grid-auto product-grid">
            <?php foreach ($suggested as $item): ?>
                <?php echo View::partial('partials/product_card', ['item' => $item, 'favorited' => $favorited]); ?>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<section class="mt-5">
    <div class="page-head">
        <div>
            <h2 class="page-head-title">Mới đăng</h2>
            <p class="page-head-sub">
                <?php echo (int) ($sellingCount ?? 0); ?> bài đang bán còn hạn trong trường.
            </p>
        </div>
        <a class="btn btn-secondary" href="<?php echo e(url('products')); ?>">Xem thêm</a>
    </div>

    <?php if ($newest === []): ?>
        <?php echo View::partial('partials/empty_state', [
            'emptyIcon' => 'box',
            'emptyTitle' => 'Chưa có sản phẩm đang bán',
            'emptyText' => 'Chạy script seed trong storage/seed hoặc đăng bài đầu tiên của bạn.',
            'emptyActionLabel' => 'Đăng bán sản phẩm',
            'emptyActionUrl' => 'products/create',
        ]); ?>
    <?php else: ?>
        <div class="grid grid-auto product-grid">
            <?php foreach ($newest as $item): ?>
                <?php echo View::partial('partials/product_card', ['item' => $item, 'favorited' => $favorited]); ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php if ($popular !== []): ?>
    <section class="mt-5">
        <div class="page-head">
            <div>
                <h2 class="page-head-title">Được xem nhiều</h2>
                <p class="page-head-sub">Xếp theo lượt xem được hệ thống ghi nhận.</p>
            </div>
            <a class="btn btn-secondary" href="<?php echo e(url('products?sort=popular')); ?>">Xem bài được yêu thích</a>
        </div>

        <div class="grid grid-auto product-grid">
            <?php foreach ($popular as $item): ?>
                <?php echo View::partial('partials/product_card', ['item' => $item, 'favorited' => $favorited]); ?>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php if (show_dev_ui()): ?>
    <section class="mt-5 card">
        <div class="card-header"><h3 class="card-title">Kiểm tra nhanh (chỉ có ở APP_ENV=local)</h3></div>
        <div class="card-body">
            <ul>
                <li><a href="<?php echo e(url('_styleguide')); ?>">/&#8203;_styleguide</a> — mọi thành phần giao diện, để soi góc vuông và màu xanh.</li>
                <li><a href="<?php echo e(url('_styleguide/db')); ?>">/&#8203;_styleguide/db</a> — kiểm tra PDO, view, stored procedure và lỗi nghiệp vụ 45000.</li>
                <li><a href="<?php echo e(url('khong-ton-tai')); ?>">/&#8203;khong-ton-tai</a> — trang 404 theo style của site.</li>
            </ul>
        </div>
    </section>
<?php endif; ?>
