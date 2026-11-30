<?php

use App\Core\View;
use App\Models\Review;

/**
 * Năm ô vuông biểu thị điểm đánh giá (1..5), bản chỉ để đọc: nhận xét trong giao dịch, danh sách
 * nhận xét trên hồ sơ và khối điểm uy tín.
 *
 * Ô sáng có nền đặc theo biến màu của design system, không bo góc. Cả khối mang role="img" kèm
 * aria-label nên người dùng công nghệ hỗ trợ chỉ nghe "4/5 sao" thay vì năm ký tự rời rạc.
 *
 * @var int    $rating
 * @var string $starsClass lớp bổ sung (tùy chọn)
 */
$rating = max(0, min(Review::MAX_RATING, (int) ($rating ?? 0)));
$starsClass = trim((string) ($starsClass ?? ''));
?>
<span class="stars <?php echo e($starsClass); ?>" role="img" aria-label="<?php echo $rating; ?>/5 sao">
    <?php foreach (Review::levels() as $level): ?>
        <span class="star-box <?php echo $level <= $rating ? 'is-on' : ''; ?>" aria-hidden="true">
            <?php echo View::partial('partials/icon', ['name' => 'star', 'size' => 14]); ?>
        </span>
    <?php endforeach; ?>
</span>
