<?php

use App\Core\View;

/**
 * Hồ sơ của tôi: sửa họ tên, số điện thoại, ảnh đại diện và đổi mật khẩu.
 *
 * @var array<string, mixed>  $profile
 * @var array<string, string> $errors
 */
View::share('flashInline', true);

$status = (string) ($profile['status'] ?? '');
$badges = [
    'UNVERIFIED' => ['badge-warning', 'Chưa xác thực email'],
    'ACTIVE' => ['badge-success', 'Đang hoạt động'],
    'LOCKED' => ['badge-danger', 'Bị khóa'],
];
[$badgeClass, $badgeLabel] = $badges[$status] ?? ['badge-muted', $status];
$rating = number_format((float) ($profile['rating_avg'] ?? 0), 1, ',', '.');
?>
<div class="page-head">
    <div>
        <h1 class="page-head-title">Hồ sơ của tôi</h1>
        <p class="page-head-sub">Thông tin này hiển thị với người mua, người bán khác trong trường.</p>
    </div>
    <a class="btn btn-secondary" href="<?php echo e(url('users/' . (int) ($profile['user_id'] ?? 0))); ?>">Xem trang công khai</a>
</div>

<?php echo View::partial('partials/flash_inline', ['flashes' => $flashes ?? []]); ?>

<?php if ($status === 'UNVERIFIED'): ?>
    <div class="alert alert-warning">
        <span aria-hidden="true"><?php echo View::partial('partials/icon', ['name' => 'alert', 'size' => 18]); ?></span>
        <span>
            Email <strong><?php echo e((string) ($profile['email'] ?? '')); ?></strong> chưa xác thực, nên bạn chưa thể đăng bán,
            nhắn tin hay tạo giao dịch. Mở <a href="<?php echo e(url('verify-email')); ?>">trang xác thực email</a> để gửi lại liên kết.
        </span>
    </div>
<?php endif; ?>

<div class="grid grid-2 profile-grid">
    <section class="card">
        <div class="card-header"><h2 class="card-title">Thông tin chung</h2></div>
        <div class="card-body">
            <dl class="detail-list">
                <dt>Email trường</dt>
                <dd class="mono"><?php echo e((string) ($profile['email'] ?? '')); ?> <span class="badge <?php echo e($badgeClass); ?>"><?php echo e($badgeLabel); ?></span></dd>

                <dt>Trường</dt>
                <dd><?php echo e((string) ($profile['university_name'] ?? '—')); ?></dd>

                <dt>Mã sinh viên</dt>
                <dd><?php echo e((string) ($profile['student_code'] ?? '')) ?: '—'; ?></dd>

                <dt>Khoa</dt>
                <dd><?php echo e((string) ($profile['faculty'] ?? '')) ?: '—'; ?></dd>

                <dt>Điểm uy tín</dt>
                <dd><?php echo e($rating); ?>/5 (<?php echo (int) ($profile['rating_count'] ?? 0); ?> lượt đánh giá)</dd>

                <dt>Tham gia từ</dt>
                <dd><?php echo e(format_datetime((string) ($profile['created_at'] ?? ''), false)); ?></dd>

                <dt>Đăng nhập gần nhất</dt>
                <dd><?php echo e(format_datetime((string) ($profile['last_login_at'] ?? ''))); ?></dd>
            </dl>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2 class="card-title">Sửa thông tin liên hệ</h2></div>
        <div class="card-body">
            <form method="post" action="<?php echo e(url('profile')); ?>" enctype="multipart/form-data">
                <?php echo csrf_field(); ?>

                <div class="avatar-row">
                    <?php echo View::partial('partials/avatar', [
                        'avatarPath' => (string) ($profile['avatar_url'] ?? ''),
                        'name' => (string) ($profile['full_name'] ?? ''),
                        'size' => 'avatar-lg',
                    ]); ?>
                    <div class="avatar-row-body">
                        <label class="label" for="avatar">Ảnh đại diện</label>
                        <input class="input" id="avatar" name="avatar" type="file" accept="image/jpeg,image/png,image/webp">
                        <p class="hint">JPG, PNG hoặc WebP, tối đa 2MB.</p>
                        <?php echo View::partial('partials/field_error', ['field' => 'avatar', 'errors' => $errors]); ?>
                    </div>
                </div>

                <div class="field">
                    <label class="label" for="full_name">Họ và tên</label>
                    <input class="input<?php echo e(is_invalid($errors, 'full_name')); ?>" id="full_name" name="full_name"
                           type="text" value="<?php echo e((string) ($oldInput['full_name'] ?? $profile['full_name'] ?? '')); ?>"
                           maxlength="100" required autocomplete="name">
                    <?php echo View::partial('partials/field_error', ['field' => 'full_name', 'errors' => $errors]); ?>
                </div>

                <div class="field">
                    <label class="label" for="phone">Số điện thoại</label>
                    <input class="input<?php echo e(is_invalid($errors, 'phone')); ?>" id="phone" name="phone" type="tel"
                           value="<?php echo e((string) ($oldInput['phone'] ?? $profile['phone'] ?? '')); ?>" maxlength="20">
                    <p class="hint">Chỉ người đã giao dịch với bạn xem được số này.</p>
                    <?php echo View::partial('partials/field_error', ['field' => 'phone', 'errors' => $errors]); ?>
                </div>

                <button class="btn btn-primary" type="submit">Lưu thay đổi</button>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h2 class="card-title">Đổi mật khẩu</h2></div>
        <div class="card-body">
            <form method="post" action="<?php echo e(url('profile/password')); ?>">
                <?php echo csrf_field(); ?>

                <div class="field">
                    <label class="label" for="current_password">Mật khẩu hiện tại</label>
                    <input class="input<?php echo e(is_invalid($errors, 'current_password')); ?>" id="current_password"
                           name="current_password" type="password" maxlength="72" required autocomplete="current-password">
                    <?php echo View::partial('partials/field_error', ['field' => 'current_password', 'errors' => $errors]); ?>
                </div>

                <div class="field">
                    <label class="label" for="password">Mật khẩu mới</label>
                    <input class="input<?php echo e(is_invalid($errors, 'password')); ?>" id="password" name="password"
                           type="password" maxlength="72" required autocomplete="new-password">
                    <p class="hint">Ít nhất 8 ký tự, có cả chữ và số.</p>
                    <?php echo View::partial('partials/field_error', ['field' => 'password', 'errors' => $errors]); ?>
                </div>

                <div class="field">
                    <label class="label" for="password_confirmation">Nhập lại mật khẩu mới</label>
                    <input class="input<?php echo e(is_invalid($errors, 'password_confirmation')); ?>"
                           id="password_confirmation" name="password_confirmation" type="password"
                           maxlength="72" required autocomplete="new-password">
                    <?php echo View::partial('partials/field_error', ['field' => 'password_confirmation', 'errors' => $errors]); ?>
                </div>

                <button class="btn btn-secondary" type="submit">Đổi mật khẩu</button>
            </form>
        </div>
    </section>
</div>
