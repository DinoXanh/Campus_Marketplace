<?php

namespace App\Core;

/**
 * Xác thực phiên làm việc.
 *
 * Quy tắc quan trọng: mỗi request đã đăng nhập phải CALL sp_as_user(user_id) ngay sau khi
 * kết nối DB để trigger/procedure biết ai đang thao tác (@app_user_id).
 */
final class Auth
{
    private const SESSION_KEY = '_auth_user';

    /** @var array<string, mixed>|null */
    private static ?array $user = null;

    private static bool $booted = false;

    /** Đầu mỗi request: nạp user từ session và báo DB biết người thao tác. */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }

        self::$booted = true;

        $stored = Session::get(self::SESSION_KEY);

        if (!is_array($stored) || !isset($stored['user_id'])) {
            return;
        }

        self::$user = $stored;

        try {
            Database::call('sp_as_user', [(int) $stored['user_id']]);
        } catch (\Throwable $e) {
            // DB lỗi thì không cho giữ phiên: tránh trigger coi như chưa có người thao tác
            Logger::exception($e, ['scene' => 'sp_as_user', 'user_id' => (int) $stored['user_id']]);
            self::logout();
        }
    }

    /** @return array<string, mixed>|null */
    public static function user(): ?array
    {
        return self::$user;
    }

    public static function id(): ?int
    {
        return self::$user === null ? null : (int) self::$user['user_id'];
    }

    public static function check(): bool
    {
        return self::$user !== null;
    }

    public static function guest(): bool
    {
        return !self::check();
    }

    public static function isAdmin(): bool
    {
        return self::check() && ((self::$user['role'] ?? '') === 'ADMIN');
    }

    /**
     * Đăng nhập: lưu thông tin tối thiểu, đổi session id, xoay CSRF token rồi gán @app_user_id.
     *
     * @param array<string, mixed> $user Bản ghi users (user_id, email, full_name, role, status, avatar_url, domain_id)
     */
    public static function login(array $user, bool $rememberAgent = false): void
    {
        $snapshot = [
            'user_id' => (int) $user['user_id'],
            'email' => (string) ($user['email'] ?? ''),
            'full_name' => (string) ($user['full_name'] ?? ''),
            'role' => (string) ($user['role'] ?? 'STUDENT'),
            'status' => (string) ($user['status'] ?? 'ACTIVE'),
            'avatar_url' => (string) ($user['avatar_url'] ?? ''),
            'domain_id' => (int) ($user['domain_id'] ?? 0),
        ];

        Session::start();
        Session::regenerate();
        Session::set(self::SESSION_KEY, $snapshot);

        Csrf::rotate();

        self::$user = $snapshot;
        self::$booted = true;

        Database::call('sp_as_user', [$snapshot['user_id']]);

        if ($rememberAgent) {
            Logger::info('Đăng nhập', ['user_id' => $snapshot['user_id']]);
        }
    }

    public static function logout(): void
    {
        self::$user = null;
        self::$booted = true;

        Session::forget(self::SESSION_KEY);
        Session::regenerate();
        Csrf::rotate();
    }

    /** Cấm dùng khi chưa đăng nhập (Middleware nên dùng AuthMiddleware thay vì gọi trực tiếp). */
    public static function requireLogin(): void
    {
        if (!self::check()) {
            throw new HttpException(401, 'Vui lòng đăng nhập để tiếp tục.');
        }
    }
}
