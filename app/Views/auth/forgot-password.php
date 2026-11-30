<?php

use App\Core\View;

/**
 * Quên mật khẩu: nhập email trường, hệ thống gửi liên kết đặt lại mật khẩu.
 *
 * @var array<string, string> $errors
 * @var string                $demoLink Chỉ khác '' khi APP_ENV=local
 */
View::share('flashInline', true);
?>
<section class="auth-shell">
    <div class="auth-card">
        <h1 class="auth-title">Quên mật khẩu</h1>
        <p class="auth-sub">Nhập email trường của bạn, chúng tôi sẽ gửi liên kết tạo mật khẩu mới.</p>

        <?php echo View::partial('partials/flash_inline', ['flashes' => $flashes ?? []]); ?>

        <form method="post" action="<?php echo e(url('forgot-password')); ?>">
            <?php echo csrf_field(); ?>
            <div class="field">
                <label class="label" for="email">Email trường</label>
                <input class="input<?php echo e(is_invalid($errors, 'email')); ?>" id="email" name="email" type="email"
                       value="<?php echo e((string) ($oldInput['email'] ?? '')); ?>" maxlength="190" required autocomplete="email">
                <?php echo View::partial('partials/field_error', ['field' => 'email', 'errors' => $errors]); ?>
            </div>
            <button class="btn btn-primary btn-block" type="submit">Gửi liên kết đặt lại mật khẩu</button>
        </form>

        <?php if ($demoLink !== ''): ?>
            <div class="demo-box">
                <p class="demo-box-title">Liên kết trong email (chỉ hiện khi APP_ENV=local)</p>
                <p class="mono"><a href="<?php echo e($demoLink); ?>"><?php echo e($demoLink); ?></a></p>
            </div>
        <?php endif; ?>

        <div class="auth-links">
            <a href="<?php echo e(url('login')); ?>">Về trang đăng nhập</a>
        </div>
    </div>
</section>
