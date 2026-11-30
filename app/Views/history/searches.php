<?php

use App\Core\View;

/**
 * Trang "Tìm kiếm gần đây" (/my/searches, Giai đoạn 6 - phần mở rộng).
 *
 * Từ khóa đọc từ search_history do sp_log_search ghi mỗi lần trang /products chạy bộ lọc; các từ
 * trùng nhau được gộp lại kèm số lần tìm. Hai khối dưới là gợi ý đơn giản dựa trên chính dữ liệu đó:
 * danh mục hay xem (đếm từ view_history) và bài đang bán trong danh mục ấy mà bạn chưa xem.
 *
 * @var array<int, array<string, mixed>> $keywords
 * @var array<int, array<string, mixed>> $topCategories
 * @var array<int, array<string, mixed>> $suggestions
 * @var array<int, int>                  $favorited
 */
$keywords = is_array($keywords ?? null) ? $keywords : [];
$topCategories = is_array($topCategories ?? null) ? $topCategories : [];
$suggestions = is_array($suggestions ?? null) ? $suggestions : [];
$favorited = is_array($favorited ?? null) ? $favorited : [];
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Tìm kiếm gần đây</h1>
        <p class="page-head-sub">
            <?php echo count($keywords); ?> từ khóa bạn đã tìm. Bấm một từ khóa để chạy lại đúng phép
            tìm đó; hệ thống chỉ ghi lịch sử cho tài khoản của chính bạn.
        </p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e(url('products')); ?>">Tìm mới</a>
</div>

<?php if ($keywords === []): ?>
    <?php echo View::partial('partials/empty_state', [
        'emptyIcon' => 'search',
        'emptyTitle' => 'Chưa tìm gì',
        'emptyText' => 'Mỗi lần bạn tìm ở trang Sản phẩm, từ khóa sẽ xuất hiện ở đây.',
        'emptyActionLabel' => 'Xem sản phẩm',
        'emptyActionUrl' => 'products',
    ]); ?>
<?php else: ?>
    <div class="keyword-list">
        <?php foreach ($keywords as $row): ?>
            <?php
            $keyword = (string) $row['keyword'];
            $times = (int) ($row['times'] ?? 1);
            ?>
            <a class="chip" href="<?php echo e(url('products?q=' . urlencode($keyword))); ?>">
                <?php echo e(mb_strimwidth($keyword, 0, 40, '…')); ?>
                <?php echo $times > 1 ? '<span class="tab-count">' . $times . '</span>' : ''; ?>
            </a>
        <?php endforeach; ?>
    </div>

    <p class="hint mt-3 mb-0">
        Sắp theo lần tìm gần nhất · <?php echo e(format_datetime((string) ($keywords[0]['last_searched_at'] ?? ''), false)); ?>
        là lượt tìm mới nhất của bạn.
    </p>
<?php endif; ?>

<?php if ($topCategories !== []): ?>
    <section class="mt-5">
        <div class="page-head">
            <div>
                <h2 class="page-head-title">Danh mục bạn hay xem</h2>
                <p class="page-head-sub">Đếm từ lịch sử xem bài (view_history), tối đa ba danh mục gần đây nhất.</p>
            </div>
        </div>

        <div class="keyword-list">
            <?php foreach ($topCategories as $category): ?>
                <a class="chip" href="<?php echo e(url('products?cat=' . (int) $category['category_id'])); ?>">
                    <?php echo e((string) $category['name']); ?>
                    <span class="tab-count"><?php echo (int) $category['hits']; ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<section class="mt-5">
    <div class="page-head">
        <div>
            <h2 class="page-head-title">Gợi ý cho bạn</h2>
            <p class="page-head-sub">
                Bài đang bán trong danh mục bạn hay xem, đã loại bài của bạn và bài bạn từng mở.
            </p>
        </div>
    </div>

    <?php if ($suggestions === []): ?>
        <?php echo View::partial('partials/empty_state', [
            'emptyIcon' => 'tag',
            'emptyTitle' => 'Chưa có gì để gợi ý',
            'emptyText' => 'Gợi ý cần bạn xem hoặc tìm vài bài trước đã - hãy mở vài bài đăng trong danh mục bạn quan tâm.',
            'emptyActionLabel' => 'Xem sản phẩm',
            'emptyActionUrl' => 'products',
        ]); ?>
    <?php else: ?>
        <div class="grid grid-auto product-grid">
            <?php foreach ($suggestions as $item): ?>
                <?php echo View::partial('partials/product_card', ['item' => $item, 'favorited' => $favorited]); ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
