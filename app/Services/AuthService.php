<?php

namespace App\Services;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Database;
use App\Models\User;

/**
 * Đăng nhập theo đúng nghiệp vụ đề tài:
 * - Kiểm tra khóa tạm vì nhập sai nhiều lần (system_settings login_max_attempts / login_lock_minutes).
 * - Phân biệt trạng thái UNVERIFIED (nhắc xác thực email) và LOCKED (do admin khóa).
 * - Sai mật khẩu -> CALL sp_login_failed; đúng -> CALL sp_login_success rồi mới dựng phiên.
 * - Thông báo không tiết lộ email có tồn tại trong hệ thống hay không.
 */
final class AuthService
{
    /** @return array<string, mixed> Bản ghi user đã đăng nhập thành công (không kèm password_hash) */
    public static function attempt(string $email, string $password): array
    {
        $user = User::findByEmail($email);

        if ($user === null) {
            throw new BusinessException('Email hoặc mật khẩu không đúng.');
        }

        $lockExpiresAt = $user['login_locked_until'] === null ? null : strtotime((string) $user['login_locked_until']);

        if (is_int($lockExpiresAt) && $lockExpiresAt > time()) {
            throw new BusinessException(
                'Tài khoản đang tạm khóa vì nhập sai nhiều lần. Vui lòng thử lại sau '
                . format_datetime((string) $user['login_locked_until']) . '.'
            );
        }

        if ((string) $user['status'] === 'LOCKED') {
            $reason = trim((string) ($user['locked_reason'] ?? ''));

            throw new BusinessException(
                'Tài khoản của bạn đang bị khóa' . ($reason === '' ? '' : ': ' . $reason)
                . '. Vui lòng liên hệ quản trị viên.'
            );
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            self::registerFailedLogin((int) $user['user_id']);

            throw new BusinessException('Email hoặc mật khẩu không đúng.');
        }

        if ((string) $user['status'] === 'UNVERIFIED') {
            // Mật khẩu đúng nhưng email chưa xác thực: chưa cho dùng các chức năng mua bán
            throw new BusinessException('Email của bạn chưa được xác thực. Vui lòng mở liên kết trong email gửi tới ' . $user['email'] . '.');
        }

        Database::call('sp_login_success', [(int) $user['user_id']]);
        unset($user['password_hash']);
        Auth::login($user);

        return $user;
    }

    /**
     * Ghi nhận một lần nhập sai; thủ tục tự tăng bộ đếm và trả về thời điểm mở khóa
     * khi vượt ngưỡng login_max_attempts.
     */
    private static function registerFailedLogin(int $userId): void
    {
        $lockedUntil = Database::callWithOut('sp_login_failed', [$userId, Database::OUT]);

        if ($lockedUntil !== null) {
            throw new BusinessException(
                'Bạn đã nhập sai quá nhiều lần. Tài khoản bị tạm khóa đến '
                . format_datetime((string) $lockedUntil) . '.'
            );
        }
    }
}
