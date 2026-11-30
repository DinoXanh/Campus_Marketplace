<?php

use App\Core\View;

/**
 * Trang sau khi mở liên kết xác thực không có token: hướng dẫn kiểm tra email và gửi lại.
 *
 * @var array<string, string> $errors
 * @var string                $pendingEmail Email vừa đăng ký (nếu có)
 * @var string                $demoLink     Chỉ khác '' khi APP_ENV=local
 */
View::share('flashInline', true);

$mailer = App\Services\MailService::mailer();
?>
<section class="auth-shell">
    <div class="auth-card">
        <h1 class="auth-title">Kích hoạt tài khoản</h1>
        <p class="auth-sub">
            Chúng tôi đã gửi một liên kết xác thực tới email trường của bạn.
            Mở email, bấm “Xác thực email”, sau đó đăng nhập để dùng đầy đủ chức năng.
        </p>

        <?php echo View::partial('partials/flash_inline', ['flashes' => $flashes ?? []]); ?>

        <?php if ($demoLink !== ''): ?>
            <div class="demo-box">
                <p class="demo-box-title">Liên kết trong email (chỉ hiện khi APP_ENV=local)</p>
                <p class="mono"><a href="<?php echo e($demoLink); ?>"><?php echo e($demoLink); ?></a></p>
                <p class="hint">Nội dung email cũng được ghi ra <code>storage/mails/<?php echo e(date('Y-m-d')); ?></code>
                    (mailer: <?php echo e($mailer); ?>).</p>
            </div>
        <?php endif; ?>

        <form method="post" action="<?php echo e(url('verify-email/resend')); ?>" class="mt-4">
            <?php echo csrf_field(); ?>
            <div class="field">
                <label class="label" for="email">Email cần gửi lại liên kết</label>
                <input class="input<?php echo e(is_invalid($errors, 'email')); ?>" id="email" name="email" type="email"
                       value="<?php echo e((string) ($oldInput['email'] ?? $pendingEmail)); ?>"
                       maxlength="190" required autocomplete="email">
                <?php echo View::partial('partials/field_error', ['field' => 'email', 'errors' => $errors]); ?>
            </div>
            <button class="btn btn-secondary btn-block" type="submit">Gửi lại email xác thực</button>
        </form>

        <div class="auth-links">
            <a href="<?php echo e(url('login')); ?>">Đã xác thực? Đăng nhập</a>
            <span aria-hidden="true">·</span>
            <a href="<?php echo e(url('register')); ?>">Đăng ký tài khoản khác</a>
        </div>
    </div>
</section>
