<?php

use App\Core\Auth;
use App\Core\View;
use App\Models\Review;

/**
 * Hồ sơ công khai của người dùng (nguồn: view v_user_public_profile, chỉ tài khoản ACTIVE),
 * kèm nhận xét người đã giao dịch viết về người này và lưới bài đang bán dùng đúng component
 * thẻ sản phẩm của trang tìm kiếm.
 *
 * Điểm uy tín và số lượt đánh giá đọc nguyên từ users.rating_avg / rating_count - những cột do
 * sp_i_refresh_rating cập nhật trong trigger sau mỗi đánh giá, nên không có con số nào ở đây do
 * PHP tự suy ra.
 *
 * @var array<string, mixed>                 $profile
 * @var array<int, array<string, mixed>>     $products
 * @var array<int, int>                      $favorited
 * @var array<int, array<string, mixed>>     $reviews
 * @var int                                  $reviewCount
 * @var bool                                 $isSelf
 * @var bool                                 $isFollowing
 */
$rating = number_format((float) ($profile['rating_avg'] ?? 0), 1, ',', '.');
$products = is_array($products ?? null) ? $products : [];
$favorited = is_array($favorited ?? null) ? $favorited : [];
$reviews = is_array($reviews ?? null) ? $reviews : [];
$reviewCount = (int) ($reviewCount ?? 0);
$isSelf = (bool) ($isSelf ?? false);
$isFollowing = (bool) ($isFollowing ?? false);
$profileId = (int) ($profile['user_id'] ?? 0);
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title"><?php echo e((string) ($profile['full_name'] ?? 'Hồ sơ')); ?></h1>
        <p class="page-head-sub">
            <?php echo e((string) ($profile['university_name'] ?? '')); ?>
            <?php if (trim((string) ($profile['faculty'] ?? '')) !== ''): ?>
                · <?php echo e((string) $profile['faculty']); ?>
            <?php endif; ?>
        </p>
    </div>

    <div class="btn-group">
        <?php if ($isSelf): ?>
            <a class="btn btn-secondary" href="<?php echo e(url('profile')); ?>">Sửa hồ sơ của tôi</a>
        <?php elseif (Auth::check()): ?>
            <form method="post" action="<?php echo e(url('users/' . $profileId . '/follow')); ?>" data-disable-on-submit>
                <?php echo csrf_field(); ?>
                <button type="submit" class="btn <?php echo $isFollowing ? 'btn-secondary' : 'btn-primary'; ?>"
                        aria-pressed="<?php echo $isFollowing ? 'true' : 'false'; ?>">
                    <?php echo View::partial('partials/icon', ['name' => 'user', 'size' => 16]); ?>
                    <span><?php echo $isFollowing ? 'Bỏ theo dõi' : 'Theo dõi'; ?></span>
                </button>
            </form>
            <button type="button" class="btn btn-ghost" data-modal-open="report-user">
                <?php echo View::partial('partials/icon', ['name' => 'alert', 'size' => 16]); ?>
                <span>Báo cáo vi phạm</span>
            </button>
        <?php else: ?>
            <a class="btn btn-primary" href="<?php echo e(url('login') . '?next=' . urlencode(current_url())); ?>">Theo dõi</a>
        <?php endif; ?>
        <a class="btn btn-ghost" href="<?php echo e(url('products?seller=' . $profileId)); ?>">Xem sản phẩm đang bán</a>
    </div>
</div>

<section class="card profile-public">
    <div class="card-body profile-head">
        <?php echo View::partial('partials/avatar', [
            'avatarPath' => (string) ($profile['avatar_url'] ?? ''),
            'name' => (string) ($profile['full_name'] ?? ''),
            'size' => 'avatar-lg',
        ]); ?>

        <div class="profile-head-body">
            <h2 class="card-title"><?php echo e((string) ($profile['full_name'] ?? '')); ?></h2>
            <p class="text-muted">
                Thành viên từ <?php echo e(format_datetime((string) ($profile['member_since'] ?? ''), false)); ?>
            </p>
            <?php if (trim((string) ($profile['bio'] ?? '')) !== ''): ?>
                <p><?php echo nl2br(e((string) $profile['bio'])); ?></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="profile-stats">
        <div class="profile-stat">
            <span class="profile-stat-value"><?php echo e($rating); ?>/5</span>
            <span class="profile-stat-label">Điểm uy tín (<?php echo (int) ($profile['rating_count'] ?? 0); ?> đánh giá)</span>
        </div>
        <div class="profile-stat">
            <span class="profile-stat-value"><?php echo (int) ($profile['sold_count'] ?? 0); ?></span>
            <span class="profile-stat-label">Giao dịch đã bán</span>
        </div>
        <div class="profile-stat">
            <span class="profile-stat-value"><?php echo (int) ($profile['bought_count'] ?? 0); ?></span>
            <span class="profile-stat-label">Giao dịch đã mua</span>
        </div>
        <div class="profile-stat">
            <span class="profile-stat-value"><?php echo (int) ($profile['selling_count'] ?? 0); ?></span>
            <span class="profile-stat-label">Bài đang bán</span>
        </div>
        <div class="profile-stat">
            <span class="profile-stat-value"><?php echo (int) ($profile['follower_count'] ?? 0); ?></span>
            <span class="profile-stat-label">Người theo dõi</span>
        </div>
    </div>

    <div class="card-footer text-small text-muted">
        Số liệu trên lấy từ view v_user_public_profile; bài đăng bên dưới dùng cùng bộ lọc mặc định
        như trang tìm kiếm nên chỉ hiện bài Đang bán còn hạn.
    </div>
</section>

<section class="mt-5">
    <div class="page-head">
        <div>
            <h2 class="page-head-title">Nhận xét từ người đã giao dịch</h2>
            <p class="page-head-sub">
                <?php echo $reviewCount; ?> nhận xét · điểm trung bình <?php echo e($rating); ?>/5.
                Chỉ hai bên của một giao dịch Hoàn thành mới viết được, mỗi người một lần.
            </p>
        </div>
    </div>

    <?php if ($reviews === []): ?>
        <?php echo View::partial('partials/empty_state', [
            'emptyIcon' => 'star',
            'emptyTitle' => 'Chưa có nhận xét',
            'emptyText' => 'Người này chưa được đánh giá trong giao dịch nào đã hoàn thành.',
        ]); ?>
    <?php else: ?>
        <div class="review-list">
            <?php foreach ($reviews as $review): ?>
                <article class="review-item">
                    <div class="review-head">
                        <?php echo View::partial('partials/avatar', [
                            'avatarPath' => (string) ($review['reviewer_avatar'] ?? ''),
                            'name' => (string) ($review['reviewer_name'] ?? ''),
                            'size' => 'avatar-sm',
                        ]); ?>
                        <div class="review-head-text">
                            <strong><?php echo e((string) ($review['reviewer_name'] ?? 'Người dùng')); ?></strong>
                            <span class="text-small text-muted">
                                đánh giá với tư cách
                                <?php echo (string) $review['reviewee_role'] === 'SELLER' ? 'người bán' : 'người mua'; ?>
                                · <?php echo e(time_ago((string) $review['created_at'])); ?>
                            </span>
                        </div>
                        <?php echo View::partial('partials/stars', ['rating' => (int) $review['rating']]); ?>
                    </div>
                    <?php if (trim((string) ($review['comment'] ?? '')) !== ''): ?>
                        <p class="review-comment"><?php echo nl2br(e((string) $review['comment'])); ?></p>
                    <?php else: ?>
                        <p class="review-comment text-muted">Người đánh giá không viết thêm lời nào.</p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if ($reviewCount > count($reviews)): ?>
            <p class="hint mt-3">
                Hiện <?php echo count($reviews); ?> nhận xét mới nhất trên <?php echo $reviewCount; ?> nhận xét của hồ sơ này.
            </p>
        <?php endif; ?>
    <?php endif; ?>
</section>

<section class="mt-5">
    <div class="page-head">
        <div>
            <h2 class="page-head-title">Bài đang bán</h2>
            <p class="page-head-sub"><?php echo (int) ($profile['selling_count'] ?? 0); ?> bài còn mở bán của người này.</p>
        </div>
        <a class="btn btn-secondary" href="<?php echo e(url('products?seller=' . (int) ($profile['user_id'] ?? 0))); ?>">Xem tất cả</a>
    </div>

    <?php if ($products === []): ?>
        <?php echo View::partial('partials/empty_state', [
            'emptyIcon' => 'box',
            'emptyTitle' => 'Chưa có bài đang bán',
            'emptyText' => 'Người bán này hiện không có sản phẩm nào đang mở bán.',
        ]); ?>
    <?php else: ?>
        <div class="grid grid-auto product-grid">
            <?php foreach ($products as $item): ?>
                <?php echo View::partial('partials/product_card', ['item' => $item, 'favorited' => $favorited]); ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php /* Không tự báo cáo chính mình, nên modal chỉ dành cho người khác. */ ?>
<?php if (!$isSelf && Auth::check()): ?>
    <?php echo View::partial('partials/report_modal', [
        'targetType' => 'USER',
        'targetId' => $profileId,
        'targetLabel' => (string) ($profile['full_name'] ?? ''),
        'modalId' => 'report-user',
    ]); ?>
<?php endif; ?>
