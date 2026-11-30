<?php

namespace App\Core;

/**
 * CSRF token cho mọi form POST. Token gắn với session, so sánh bằng hash_equals.
 */
final class Csrf
{
    private const KEY = '_csrf_token';

    public static function token(): string
    {
        $token = Session::get(self::KEY);

        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            Session::set(self::KEY, $token);
        }

        return $token;
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(self::token()) . '">';
    }

    /** Token mới sau khi đăng nhập/nâng quyền (chống session fixation cấp ứng dụng). */
    public static function rotate(): void
    {
        Session::set(self::KEY, bin2hex(random_bytes(32)));
    }

    public static function matches(?string $token): bool
    {
        return is_string($token)
            && $token !== ''
            && hash_equals(self::token(), $token);
    }

    /**
     * Kiểm tra request POST; lỗi trả về HTTP 419 (Page Expired).
     *
     * @throws HttpException
     */
    public static function verify(Request $request): void
    {
        $token = $request->input('_token');

        if (!is_string($token)) {
            $token = $request->header('X-CSRF-Token');
        }

        if (!self::matches(is_string($token) ? $token : null)) {
            Logger::warning('CSRF không hợp lệ: ' . $request->method() . ' ' . $request->path() . ' ip=' . $request->ip());

            throw new HttpException(419, 'Phiên làm việc đã hết hạn hoặc token không hợp lệ. Vui lòng tải lại trang và thử lại.');
        }
    }
}
