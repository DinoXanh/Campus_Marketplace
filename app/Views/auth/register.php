<?php

use App\Core\View;

/**
 * Đăng ký tài khoản sinh viên: chỉ chấp nhận email thuộc tên miền trường đang hoạt động.
 *
 * @var array<int, array<string, mixed>> $domains
 * @var array<string, string>            $errors
 * @var array<string, mixed>             $oldInput
 */
View::share('flashInline', true);

$domainHint = implode(', ', array_map(
    static fn (array $domain): string => '@' . (string) $domain['email_domain'],
    $domains ?? []
));
?>
<section class="auth-shell">
    <div class="auth-card auth-card-wide">
        <h1 class="auth-title">Đăng ký tài khoản</h1>
        <p class="auth-sub">
            Chỉ dùng email trường<?php echo $domainHint === '' ? '' : ' (' . e($domainHint) . ')'; ?>.
            Sau khi đăng ký bạn cần bấm liên kết xác thực gửi tới email đó.
        </p>

        <?php echo View::partial('partials/flash_inline', ['flashes' => $flashes ?? []]); ?>

        <form method="post" action="<?php echo e(url('register')); ?>">
            <?php echo csrf_field(); ?>

            <div class="field">
                <label class="label" for="full_name">Họ và tên</label>
                <input class="input<?php echo e(is_invalid($errors, 'full_name')); ?>" id="full_name" name="full_name"
                       type="text" value="<?php echo e((string) ($oldInput['full_name'] ?? '')); ?>"
                       maxlength="100" required autocomplete="name">
                <?php echo View::partial('partials/field_error', ['field' => 'full_name', 'errors' => $errors]); ?>
            </div>

            <div class="field">
                <label class="label" for="email">Email trường</label>
                <input class="input<?php echo e(is_invalid($errors, 'email')); ?>" id="email" name="email"
                       type="email" value="<?php echo e((string) ($oldInput['email'] ?? '')); ?>"
                       maxlength="190" required autocomplete="email">
                <?php echo View::partial('partials/field_error', ['field' => 'email', 'errors' => $errors]); ?>
            </div>

            <div class="grid grid-2">
                <div class="field">
                    <label class="label" for="password">Mật khẩu</label>
                    <input class="input<?php echo e(is_invalid($errors, 'password')); ?>" id="password" name="password"
                           type="password" maxlength="72" required autocomplete="new-password">
                    <p class="hint">Ít nhất 8 ký tự, có cả chữ và số.</p>
                    <?php echo View::partial('partials/field_error', ['field' => 'password', 'errors' => $errors]); ?>
                </div>

                <div class="field">
                    <label class="label" for="password_confirmation">Nhập lại mật khẩu</label>
                    <input class="input<?php echo e(is_invalid($errors, 'password_confirmation')); ?>"
                           id="password_confirmation" name="password_confirmation" type="password"
                           maxlength="72" required autocomplete="new-password">
                    <?php echo View::partial('partials/field_error', ['field' => 'password_confirmation', 'errors' => $errors]); ?>
                </div>
            </div>

            <div class="grid grid-2">
                <div class="field">
                    <label class="label" for="student_code">Mã sinh viên <span class="text-muted">(không bắt buộc)</span></label>
                    <input class="input<?php echo e(is_invalid($errors, 'student_code')); ?>" id="student_code"
                           name="student_code" type="text" value="<?php echo e((string) ($oldInput['student_code'] ?? '')); ?>"
                           maxlength="20">
                    <?php echo View::partial('partials/field_error', ['field' => 'student_code', 'errors' => $errors]); ?>
                </div>

                <div class="field">
                    <label class="label" for="faculty">Khoa <span class="text-muted">(không bắt buộc)</span></label>
                    <input class="input<?php echo e(is_invalid($errors, 'faculty')); ?>" id="faculty" name="faculty"
                           type="text" value="<?php echo e((string) ($oldInput['faculty'] ?? '')); ?>" maxlength="100">
                    <?php echo View::partial('partials/field_error', ['field' => 'faculty', 'errors' => $errors]); ?>
                </div>
            </div>

            <div class="field">
                <label class="label" for="phone">Số điện thoại <span class="text-muted">(không bắt buộc)</span></label>
                <input class="input<?php echo e(is_invalid($errors, 'phone')); ?>" id="phone" name="phone"
                       type="tel" value="<?php echo e((string) ($oldInput['phone'] ?? '')); ?>" maxlength="20">
                <p class="hint">Định dạng 9-15 chữ số, có thể bắt đầu bằng +84.</p>
                <?php echo View::partial('partials/field_error', ['field' => 'phone', 'errors' => $errors]); ?>
            </div>

            <button class="btn btn-primary btn-block" type="submit">Đăng ký</button>
        </form>

        <div class="auth-links">
            <span>Đã có tài khoản?</span>
            <a href="<?php echo e(url('login')); ?>">Đăng nhập</a>
        </div>
    </div>
</section>
