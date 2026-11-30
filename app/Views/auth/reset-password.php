<?php

use App\Core\View;

/**
 * Đặt lại mật khẩu từ liên kết trong email.
 *
 * @var string                $token Token bản rõ lấy từ liên kết, gửi lại khi submit
 * @var array<string, string> $errors
 */
View::share('flashInline', true);
?>
<section class="auth-shell">
    <div class="auth-card">
        <h1 class="auth-title">Đặt lại mật khẩu</h1>
        <p class="auth-sub">Tạo mật khẩu mới cho tài khoản của bạn. Liên kết này chỉ dùng được một lần.</p>

        <?php echo View::partial('partials/flash_inline', ['flashes' => $flashes ?? []]); ?>

        <form method="post" action="<?php echo e(url('reset-password')); ?>">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="token" value="<?php echo e((string) ($token ?? '')); ?>">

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

            <button class="btn btn-primary btn-block" type="submit">Đổi mật khẩu</button>
        </form>

        <div class="auth-links">
            <a href="<?php echo e(url('login')); ?>">Quay lại đăng nhập</a>
        </div>
    </div>
</section>
