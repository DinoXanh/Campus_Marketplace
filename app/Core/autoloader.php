<?php

/**
 * Bộ PSR-4 tự tạo (App\ => app/), dùng khi chưa chạy "composer install".
 * Khi đã có vendor/autoload.php thì index.php dùng của Composer, không chạy file này.
 */

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = BASE_PATH . '/app/' . $relative . '.php';

    if (is_file($file)) {
        require $file;
    }
});
