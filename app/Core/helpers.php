<?php

/**
 * Các hàm helper toàn cục, dùng được trong View và Controller.
 */

use App\Core\Csrf;
use App\Core\Response;
use App\Core\Session;

if (!function_exists('e')) {
    /** Escape mọi dữ liệu trước khi in ra HTML. */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('config')) {
    /** Đọc cấu hình theo kiểu "app.env", "database.host". */
    function config(string $key, mixed $default = null): mixed
    {
        static $cache = [];

        [$file, $rest] = array_pad(explode('.', $key, 2), 2, null);

        if (!array_key_exists($file, $cache)) {
            $path = BASE_PATH . '/config/' . $file . '.php';
            $cache[$file] = is_file($path) ? require $path : [];
        }

        $value = $cache[$file];

        if ($rest === null) {
            return is_array($value) ? $value : $default;
        }

        foreach (explode('.', $rest) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }

            $value = $value[$segment];
        }

        return $value;
    }
}

if (!function_exists('base_path')) {
    function base_path(string $append = ''): string
    {
        return BASE_PATH . ($append === '' ? '' : '/' . ltrim($append, '/'));
    }
}

if (!function_exists('storage_path')) {
    function storage_path(string $append = ''): string
    {
        return base_path('storage' . ($append === '' ? '' : '/' . ltrim($append, '/')));
    }
}

if (!function_exists('base_url')) {
    /**
     * Đường dẫn gốc của site, ví dụ "/campus-marketplace" hoặc "".
     * Ưu tiên APP_URL trong .env, không có thì tự suy ra từ vị trí public/index.php.
     */
    function base_url(): string
    {
        $configured = rtrim((string) config('app.url', ''), '/');

        if ($configured !== '') {
            return $configured;
        }

        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
        $dir = rtrim(dirname($script), '/');
        $dir = preg_replace('#/public$#i', '', $dir) ?? $dir;

        return $dir === '/' ? '' : $dir;
    }
}

if (!function_exists('url')) {
    /** URL tuyệt đối tương đối theo gốc site: url('products/12') -> /campus-marketplace/products/12 */
    function url(string $path = ''): string
    {
        if (preg_match('#^(https?:)?//#i', $path) === 1) {
            return $path;
        }

        return base_url() . '/' . ltrim($path, '/');
    }
}

if (!function_exists('asset')) {
    /**
     * URL tới tài nguyên tĩnh trong public/assets, kèm "?v=<mtime>".
     *
     * Nhờ chuỗi truy vấn đổi theo lần sửa file cuối cùng, Apache được phép đặt
     * Cache-Control dài hạn (xem public/.htaccess) mà trình duyệt không còn dùng CSS/JS cũ.
     */
    function asset(string $path): string
    {
        $relative = ltrim($path, '/');
        $file = PUBLIC_PATH . '/assets/' . $relative;
        $mtime = is_file($file) ? @filemtime($file) : false;

        return url('assets/' . $relative) . ($mtime === false ? '' : '?v=' . $mtime);
    }
}

if (!function_exists('csp_nonce')) {
    /**
     * Nonce cho thẻ <script> nội tuyến. CSP trong Response chỉ cho script nội tuyến mang đúng
     * nonce này chạy, nên view cần JS-inline phải gọi helper thay vì mở 'unsafe-inline'.
     */
    function csp_nonce(): string
    {
        return Response::cspNonce();
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Csrf::token();
    }
}

if (!function_exists('csrf_field')) {
    /** Input ẩn chứa CSRF token, bắt buộc có trong mọi form POST. */
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
    }
}

if (!function_exists('old')) {
    /** Lấy lại giá trị form sau khi validate thất bại. */
    function old(string $key, mixed $default = ''): mixed
    {
        $old = Session::get('_old', []);

        return $old[$key] ?? $default;
    }
}

if (!function_exists('is_invalid')) {
    /** Thêm class is-invalid cho input khi trường tương ứng có lỗi validate. */
    function is_invalid(array $errors, string $field): string
    {
        return isset($errors[$field]) ? ' is-invalid' : '';
    }
}

if (!function_exists('money')) {
    /** Giá là chuỗi DECIMAL từ DB: chỉ format để hiển thị, không tính toán bằng float. */
    function money(mixed $value, bool $withUnit = true): string
    {
        $formatted = number_format((float) $value, 0, ',', '.');

        return $withUnit ? $formatted . ' ₫' : $formatted;
    }
}

if (!function_exists('is_local_env')) {
    function is_local_env(): bool
    {
        return config('app.env') === 'local';
    }
}

if (!function_exists('show_dev_ui')) {
    /**
     * Có nên in các khối phục vụ kiểm thử (nút vào style guide, liên kết demo trong email,
     * stack trace trên trang lỗi) ra HTML hay không.
     *
     * Tách khỏi is_local_env() để khi trình cho hội đồng, site chạy local vẫn sạch như bản
     * thật; route /_styleguide và handler phía sau giữ nguyên, chỉ mất điểm vào.
     */
    function show_dev_ui(): bool
    {
        return is_local_env() && (bool) config('app.dev_ui');
    }
}

if (!function_exists('format_datetime')) {
    /** Ngày giờ từ DB (DATETIME chuỗi) định dạng dd/mm/YYYY HH:ii theo múi giờ app. */
    function format_datetime(?string $value, bool $withTime = true): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return '';
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? $value : date($withTime ? 'd/m/Y H:i' : 'd/m/Y', $timestamp);
    }
}

if (!function_exists('avatar_url')) {
    /** URL ảnh đại diện; cột avatar_url lưu đường dẫn tương đối trong public/. */
    function avatar_url(?string $path): string
    {
        $path = trim((string) $path);

        if ($path === '') {
            return '';
        }

        return preg_match('#^https?://#i', $path) === 1 ? $path : url($path);
    }
}

if (!function_exists('current_url')) {
    /** Đường dẫn hiện tại kèm query string, dùng làm tham số next khi bắt đăng nhập. */
    function current_url(): string
    {
        return isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
    }
}

if (!function_exists('time_ago')) {
    /**
     * Thời gian tương đối kiểu tiếng Việt cho thẻ sản phẩm: "5 phút trước", "2 giờ trước",
     * "Hôm qua", "3 ngày trước"; quá 30 ngày thì hiện ngày dd/mm/YYYY.
     */
    function time_ago(?string $value): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return '';
        }

        $timestamp = strtotime($value);

        if ($timestamp === false) {
            return $value;
        }

        $seconds = time() - $timestamp;

        if ($seconds < 60) {
            return 'Vừa xong';
        }

        if ($seconds < 3600) {
            return floor($seconds / 60) . ' phút trước';
        }

        if ($seconds < 86400) {
            return floor($seconds / 3600) . ' giờ trước';
        }

        if ($seconds < 172800) {
            return 'Hôm qua';
        }

        if ($seconds < 2592000) {
            return floor($seconds / 86400) . ' ngày trước';
        }

        return format_datetime($value, false);
    }
}
