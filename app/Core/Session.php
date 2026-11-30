<?php

namespace App\Core;

/**
 * Session an toàn: cookie HttpOnly + SameSite=Lax, bắt buộc regenerate khi đăng nhập.
 */
final class Session
{
    private static bool $started = false;

    public static function start(bool $secure = false): void
    {
        if (self::$started || session_status() === PHP_SESSION_ACTIVE) {
            self::$started = true;

            return;
        }

        session_name('campus_market');

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
        self::$started = true;

        // Chống fixation: lần chạy đầu tiên gắn dấu vết để các lớp khác dùng
        $_SESSION['_started_at'] ??= time();
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::startIfNeed();

        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        self::startIfNeed();
        $_SESSION[$key] = $value;
    }

    public static function has(string $key): bool
    {
        self::startIfNeed();

        return array_key_exists($key, $_SESSION);
    }

    public static function forget(string $key): void
    {
        self::startIfNeed();
        unset($_SESSION[$key]);
    }

    public static function flush(): void
    {
        self::startIfNeed();
        $_SESSION = [];
    }

    /** Đổi session id (giữ dữ liệu) - gọi ngay sau khi đăng nhập thành công. */
    public static function regenerate(): bool
    {
        self::startIfNeed();

        return session_regenerate_id(true);
    }

    public static function destroy(): bool
    {
        self::startIfNeed();

        $_SESSION = [];

        foreach (array_keys($_COOKIE) as $name) {
            if ($name === session_name()) {
                unset($_COOKIE[$name]);
                setcookie($name, '', [
                    'expires' => time() - 3600,
                    'path' => '/',
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
        }

        $destroyed = session_destroy();
        self::$started = false;

        return $destroyed;
    }

    public static function id(): string
    {
        self::startIfNeed();

        return (string) session_id();
    }

    private static function startIfNeed(): void
    {
        if (!self::$started) {
            self::start((int) ($_SERVER['HTTPS'] ?? 0) === 1);
        }
    }
}
