<?php

use App\Core\View;

/**
 * Đăng nhập.
 *
 * @var array<string, string> $errors
 * @var array<string, mixed>  $oldInput
 * @var string                $next Đường dẫn nội bộ cần quay lại sau khi đăng nhập
 */
View::share('flashInline', true);

$email = (string) ($oldInput['email'] ?? '');
?>
<section class="auth-shell">
    <div class="auth-card">
        <h1 class="auth-title">Đăng nhập</h1>
        <p class="auth-sub">Dành cho tài khoản đã xác thực email trường.</p>

        <?php echo View::partial('partials/flash_inline', ['flashes' => $flashes ?? []]); ?>

        <form method="post" action="<?php echo e(url('login')); ?>">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="next" value="<?php echo e((string) ($next ?? '')); ?>">

            <div class="field">
                <label class="label" for="email">Email trường</label>
                <input class="input<?php echo e(is_invalid($errors, 'email')); ?>" id="email" name="email"
                       type="email" value="<?php echo e($email); ?>" maxlength="190" required autocomplete="username">
                <?php echo View::partial('partials/field_error', ['field' => 'email', 'errors' => $errors]); ?>
            </div>

            <div class="field">
                <label class="label" for="password">Mật khẩu</label>
                <input class="input<?php echo e(is_invalid($errors, 'password')); ?>" id="password" name="password"
                       type="password" maxlength="72" required autocomplete="current-password">
                <?php echo View::partial('partials/field_error', ['field' => 'password', 'errors' => $errors]); ?>
            </div>

            <button class="btn btn-primary btn-block" type="submit">Đăng nhập</button>
        </form>

        <div class="auth-links">
            <a href="<?php echo e(url('forgot-password')); ?>">Quên mật khẩu?</a>
            <span aria-hidden="true">·</span>
            <a href="<?php echo e(url('register')); ?>">Chưa có tài khoản? Đăng ký</a>
        </div>
    </div>
</section>
