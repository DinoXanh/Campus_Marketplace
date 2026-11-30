<?php

namespace App\Core;

use Throwable;

/**
 * Logger ghi ra storage/logs/app-YYYY-MM-DD.log (một file theo ngày).
 */
final class Logger
{
    /** Khóa context và từ trong thông báo log bị coi là nhạy cảm. */
    private const SECRET_KEY = '/password|passwd|secret|token|otp|cookie|authorization|card/i';

    public static function logDir(): string
    {
        $dir = storage_path('logs');

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    public static function write(string $level, string $message, array $context = []): void
    {
        $dir = self::logDir();
        $file = $dir . '/app-' . date('Y-m-d') . '.log';
        $context = self::mask($context);

        $line = sprintf(
            "[%s] %s: %s%s\n",
            date('Y-m-d H:i:s'),
            strtoupper($level),
            self::scrub($message),
            $context === [] ? '' : ' | ' . json_encode($context, JSON_UNESCAPED_UNICODE)
        );

        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * Thay giá trị của các khóa nhạy cảm trong context bằng "***".
     *
     * Hiện chưa có nơi nào ghi body request vào log, nhưng quy tắc này giữ cho mật khẩu,
     * token và số thẻ không bao giờ lọt được xuống storage/logs kể cả khi sau này lập trình viên
     * truyền cả mảng input vào Logger.
     *
     * @param array<array-key, mixed> $context
     * @return array<array-key, mixed>
     */
    public static function mask(array $context): array
    {
        $clean = [];

        foreach ($context as $key => $value) {
            if (is_array($value)) {
                $clean[$key] = self::mask($value);
                continue;
            }

            $clean[$key] = preg_match(self::SECRET_KEY, (string) $key) === 1 ? '***' : $value;
        }

        return $clean;
    }

    /** Bịt giá trị dạng "password=...", "token: ..." nếu chuỗi lọt vào thông báo log. */
    private static function scrub(string $message): string
    {
        return preg_replace('/((?:password|passwd|secret|token|otp|card)\s*[=:]\s*)[^\s,;|]+/i', '$1***', $message) ?? $message;
    }

    public static function info(string $message, array $context = []): void
    {
        self::write('info', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::write('warning', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::write('error', $message, $context);
    }

    public static function exception(Throwable $e, array $context = []): void
    {
        self::write('error', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine(), $context);

        $traceFile = self::logDir() . '/trace-' . date('Y-m-d') . '.log';
        @file_put_contents($traceFile, sprintf("[%s] %s\n%s\n\n", date('Y-m-d H:i:s'), $e->getMessage(), $e->getTraceAsString()), FILE_APPEND | LOCK_EX);
    }
}
