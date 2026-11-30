<?php

namespace App\Core;

/**
 * Flash message dùng một lần, hiển thị bằng partial toast/flash sau redirect.
 */
final class Flash
{
    private const KEY = '_flash';

    public static function add(string $type, string $message): void
    {
        $messages = Session::get(self::KEY, []);
        $messages[] = ['type' => $type, 'message' => $message];

        Session::set(self::KEY, $messages);
    }

    public static function success(string $message): void
    {
        self::add('success', $message);
    }

    public static function error(string $message): void
    {
        self::add('error', $message);
    }

    public static function warning(string $message): void
    {
        self::add('warning', $message);
    }

    public static function info(string $message): void
    {
        self::add('info', $message);
    }

    /**
     * Lấy toàn bộ flash và xóa khỏi session (chỉ hiển thị một lần).
     *
     * @return array<int, array{type: string, message: string}>
     */
    public static function pull(): array
    {
        $messages = Session::get(self::KEY, []);
        Session::forget(self::KEY);

        return is_array($messages) ? $messages : [];
    }
}
