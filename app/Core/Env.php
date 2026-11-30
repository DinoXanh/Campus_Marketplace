<?php

namespace App\Core;

/**
 * Đọc và cache file .env (dạng KEY=VALUE, hỗ trợ khoảng trắng, dấu nháy đơn/kép).
 * Biến môi trường thật (getenv) được ưu tiên hơn giá trị trong .env.
 */
final class Env
{
    /** @var array<string, string> */
    private static array $entries = [];

    private static bool $loaded = false;

    public static function load(string $path): void
    {
        self::$loaded = true;

        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (preg_match('/^(?:export\s+)?([A-Z0-9_.]+)\s*=\s*(.*)$/i', $line, $m) !== 1) {
                continue;
            }

            $key = strtoupper($m[1]);
            $value = trim($m[2]);

            // Bỏ dấu nháy bao quanh giá trị
            if (strlen($value) > 1 && ($value[0] === '"' || $value[0] === "'") && str_ends_with($value, $value[0])) {
                $value = substr($value, 1, -1);
            } else {
                // Bỏ chú thích ở cuối dòng khi không có dấu nháy
                $hash = strpos($value, ' #');

                if ($hash !== false) {
                    $value = rtrim(substr($value, 0, $hash));
                }
            }

            self::$entries[$key] = $value;
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (!self::$loaded) {
            self::load(BASE_PATH . '/.env');
        }

        $fromSystem = getenv($key);

        if ($fromSystem !== false && $fromSystem !== '') {
            return $fromSystem;
        }

        if (array_key_exists($key, self::$entries)) {
            return self::$entries[$key] === '' ? $default : self::$entries[$key];
        }

        return $default;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = self::get($key);

        if ($value === null || $value === '') {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOL);
    }

    /** @return array<string, string> */
    public static function all(): array
    {
        return self::$entries;
    }
}
