<?php

namespace App\Core;

/**
 * Sinh và băm mã xác thực dùng cho email (xác thực tài khoản, đặt lại mật khẩu).
 *
 * Quy tắc: chỉ bản băm SHA-256 đi vào database, bản rõ chỉ xuất hiện trong liên kết gửi
 * qua email và không bao giờ ghi log.
 */
final class Token
{
    /** @return array{plain: string, hash: string} */
    public static function generate(): array
    {
        $plain = bin2hex(random_bytes(32));

        return ['plain' => $plain, 'hash' => self::hash($plain)];
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /** Lấy bản rõ từ query string, chỉ chấp nhận chuỗi hex 64 ký tự của token do app sinh ra. */
    public static function fromRequest(string $value): string
    {
        $value = trim($value);

        return preg_match('/^[a-f0-9]{64}$/', $value) === 1 ? $value : '';
    }
}
