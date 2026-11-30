<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Chuyển tên tiếng Việt thành slug không dấu, phục vụ cột categories.slug.
 *
 * Cột này có CHECK '^[a-z0-9]+(-[a-z0-9]+)*$' và UNIQUE nên phải bỏ dấu, viết thường,
 * thay ký tự lạ bằng gạch nối. Bảng ký tự liệt kê tay thay vì iconv()/intl: XAMPP trên Windows
 * không chắc có extension intl và iconv('ASCII//TRANSLIT') cho kết quả khác nhau giữa các máy.
 */
final class Slug
{
    /** @var array<string, string> Ký tự NFC (đã tổ hợp) -> ký tự La-tinh không dấu. */
    private const MAP = [
        'à' => 'a', 'ả' => 'a', 'ã' => 'a', 'á' => 'a', 'ạ' => 'a',
        'ă' => 'a', 'ằ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ắ' => 'a', 'ặ' => 'a',
        'â' => 'a', 'ầ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ấ' => 'a', 'ậ' => 'a',
        'è' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'é' => 'e', 'ẹ' => 'e',
        'ê' => 'e', 'ề' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ế' => 'e', 'ệ' => 'e',
        'ì' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'í' => 'i', 'ị' => 'i',
        'ò' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ó' => 'o', 'ọ' => 'o',
        'ô' => 'o', 'ồ' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ố' => 'o', 'ộ' => 'o',
        'ơ' => 'o', 'ờ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ớ' => 'o', 'ợ' => 'o',
        'ù' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ú' => 'u', 'ụ' => 'u',
        'ư' => 'u', 'ừ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ứ' => 'u', 'ự' => 'u',
        'ỳ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ý' => 'y', 'ỵ' => 'y',
        'đ' => 'd',
    ];

    /** Slug rỗng khi tên chỉ gồm ký tự không chuyển được - Controller phải báo nhập lại. */
    public static function make(string $text): string
    {
        $pairs = self::MAP;

        foreach (self::MAP as $character => $replacement) {
            $pairs[mb_strtoupper($character, 'UTF-8')] = $replacement;
        }

        $text = strtr($text, $pairs);
        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';

        return trim($text, '-');
    }

    /**
     * Nối hậu số -2, -3... tới khi chưa trùng.
     *
     * @param callable(string): bool $isTaken
     */
    public static function unique(string $text, callable $isTaken): string
    {
        $base = self::make($text);

        if ($base === '') {
            return '';
        }

        $candidate = $base;
        $suffix = 2;

        while ($isTaken($candidate)) {
            $candidate = $base . '-' . $suffix;
            $suffix++;
        }

        return $candidate;
    }
}
