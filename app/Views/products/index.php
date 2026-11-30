<?php

use App\Core\View;
use App\Services\PaginationService;
use App\Services\SearchFilters;

/**
 * Trang tìm kiếm / lọc bài đăng (Giai đoạn 3).
 *
 * Toàn bộ kết quả do sp_search_products trả về qua Product::search(), nên danh sách, tổng số
 * bản ghi và phân trang luôn dùng chung một bộ lọc. Bộ lọc nằm trên URL (form GET) nên bấm
 * sang trang khác, chia sẻ link hay quay lại đều giữ nguyên kết quả.
 *
 * @var string                       $title
 * @var SearchFilters                $filters
 * @var array<int, array<string, mixed>> $products
 * @var int                          $total
 * @var array<int, array<string, mixed>> $chips
 * @var array<int, int>              $favorited
 * @var array<int, array<string, mixed>> $categoryTree
 * @var array<int, array<string, mixed>> $meetPoints
 * @var array<string, mixed>         $pagination
 */
$filters = $filters instanceof SearchFilters ? $filters : null;
$products = is_array($products ?? null) ? $products : [];
$total = (int) ($total ?? 0);
$chips = is_array($chips ?? null) ? $chips : [];
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title"><?php echo e((string) ($title ?? 'Sản phẩm đang bán')); ?></h1>
        <p class="page-head-sub">
            <?php if ($total === 0): ?>
                Chưa có bài đăng khớp với bộ lọc hiện tại.
            <?php else: ?>
                Có <?php echo (int) $total; ?> bài đang bán<?php echo $filters !== null && $filters->page() > 1 ? ', trang hiện tại là trang ' . (int) $filters->page() : ''; ?>.
            <?php endif; ?>
        </p>
    </div>
    <a class="btn btn-primary" href="<?php echo e(url('products/create')); ?>">Đăng bán sản phẩm</a>
</div>

<div class="layout-sidebar search-layout" data-search-layout>
    <aside class="filter-side" data-filter-panel id="filter-panel">
        <div class="filter-side-head">
            <h2 class="filter-side-heading">Bộ lọc</h2>
            <button type="button" class="icon-btn" data-filter-close aria-label="Đóng bộ lọc">
                <?php echo View::partial('partials/icon', ['name' => 'close', 'size' => 18]); ?>
            </button>
        </div>

        <?php echo View::partial('partials/filters', [
            'filters' => $filters,
            'categoryTree' => $categoryTree ?? [],
            'meetPoints' => $meetPoints ?? [],
        ]); ?>
    </aside>

    <div class="search-results">
        <div class="results-bar">
            <button type="button" class="btn btn-secondary btn-sm" data-filter-open
                    aria-controls="filter-panel" aria-expanded="false">
                <?php echo View::partial('partials/icon', ['name' => 'menu', 'size' => 16]); ?>
                <span>Bộ lọc</span>
            </button>

            <?php if ($chips !== []): ?>
                <div class="chip-row">
                    <?php foreach ($chips as $chip): ?>
                        <a class="chip" href="<?php echo e(PaginationService::pageUrl('/products', 1, (array) $chip['query'])); ?>">
                            <span><?php echo e((string) $chip['label']); ?></span>
                            <span class="chip-x" aria-hidden="true">&times;</span>
                        </a>
                    <?php endforeach; ?>
                    <a class="chip chip-clear" href="<?php echo e(url('products')); ?>">Xóa lọc</a>
                </div>
            <?php else: ?>
                <p class="text-small text-muted results-hint">
                    Mặc định chỉ hiện bài Đang bán còn hạn. Thử từ khóa không dấu, ví dụ "giao trinh".
                </p>
            <?php endif; ?>
        </div>

        <?php if ($products === []): ?>
            <?php echo View::partial('partials/empty_state', [
                'emptyIcon' => 'search',
                'emptyTitle' => 'Không tìm thấy bài đăng nào',
                'emptyText' => 'Thử bỏ bớt bộ lọc, mở rộng khoảng giá hoặc tìm bằng từ khóa ngắn hơn (không cần gõ dấu).',
                'emptyActionLabel' => 'Xóa toàn bộ lọc',
                'emptyActionUrl' => 'products',
            ]); ?>
        <?php else: ?>
            <div class="grid grid-auto product-grid">
                <?php foreach ($products as $item): ?>
                    <?php echo View::partial('partials/product_card', ['item' => $item, 'favorited' => $favorited ?? []]); ?>
                <?php endforeach; ?>
            </div>

            <?php echo View::partial('partials/pagination', ['paginator' => $pagination ?? [], 'label' => 'sản phẩm']); ?>
        <?php endif; ?>
    </div>
</div>
