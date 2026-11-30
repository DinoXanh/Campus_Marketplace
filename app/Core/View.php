<?php

namespace App\Core;

/**
 * Render view PHP thuần theo mô hình layout + content + partial.
 */
final class View
{
    /** @var array<string, mixed> Dữ liệu dùng chung cho mọi view */
    private static array $shared = [];

    public static function share(string $key, mixed $value): void
    {
        self::$shared[$key] = $value;
    }

    /**
     * @param array<string, mixed> $data
     * @param string|null          $layout Tên file trong app/Views/layouts, null = render độc lập
     */
    public static function render(string $view, array $data = [], ?string $layout = 'main'): string
    {
        $data = array_merge(self::$shared, $data);
        $content = self::capture(self::file($view), $data);

        if ($layout === null) {
            return $content;
        }

        return self::capture(base_path('/app/Views/layouts/' . $layout . '.php'), array_merge($data, ['content' => $content]));
    }

    /** @param array<string, mixed> $data */
    public static function partial(string $name, array $data = []): string
    {
        return self::capture(self::file($name), array_merge(self::$shared, $data));
    }

    private static function file(string $view): string
    {
        $view = trim(str_replace('\\', '/', $view), '/');

        if (!str_ends_with($view, '.php')) {
            $view .= '.php';
        }

        $path = base_path('/app/Views/' . $view);

        if (!str_starts_with(realpath($path) ?: '', realpath(base_path('/app/Views')) ?: "\0")) {
            throw new HttpException(500, 'View không hợp lệ: ' . $view);
        }

        if (!is_file($path)) {
            throw new HttpException(500, 'Không tìm thấy view: ' . $view);
        }

        return $path;
    }

    /** @param array<string, mixed> $data */
    private static function capture(string $__file__, array $__data__): string
    {
        extract($__data__, EXTR_SKIP);

        ob_start();

        try {
            include $__file__;
        } catch (\Throwable $e) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }

            throw $e;
        }

        return (string) ob_get_clean();
    }
}
