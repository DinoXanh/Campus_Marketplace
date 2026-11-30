<?php

namespace App\Core;

/**
 * Bao gói request HTTP: dữ liệu vào đã được làm sạch (trim chuỗi), file upload, AJAX.
 */
final class Request
{
    /** @var array<string, mixed> */
    private array $query;

    /** @var array<string, mixed> */
    private array $body;

    /** @var array<string, mixed> */
    private array $params = [];

    /** @var array<string, mixed> */
    private array $files;

    /** @var array<string, mixed> */
    private array $server;

    /** @var array<string, mixed> */
    private array $cookies;

    private ?array $jsonCache = null;

    private function __construct(array $query, array $body, array $files, array $server, array $cookies)
    {
        $this->query = self::clean($query);
        $this->body = self::clean($body);
        $this->files = $files;
        $this->server = $server;
        $this->cookies = $cookies;
    }

    public static function capture(): self
    {
        return new self($_GET, $_POST, self::normalizeFiles($_FILES), $_SERVER, $_COOKIE);
    }

    /** Trim chuỗi, không cắt xén giá trị (magic quotes không tồn tại ở PHP 8). */
    private static function clean(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $clean[$key] = self::clean($value);
            } elseif (is_string($value)) {
                $clean[$key] = trim($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /** Đưa cấu trúc $_FILES về dạng mảng nhiều file (input dạng mảng). */
    private static function normalizeFiles(array $files): array
    {
        $normalized = [];

        foreach ($files as $key => $file) {
            if (!is_array($file['name'] ?? null)) {
                $normalized[$key] = $file;
                continue;
            }

            foreach ($file['name'] as $index => $name) {
                $normalized[$key]['files'][$index] = [
                    'name' => $name,
                    'type' => $file['type'][$index] ?? '',
                    'tmp_name' => $file['tmp_name'][$index] ?? '',
                    'error' => $file['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                    'size' => $file['size'][$index] ?? 0,
                ];
            }

            $normalized[$key]['multiple'] = true;
        }

        return $normalized;
    }

    public function method(): string
    {
        return strtoupper((string) ($this->server['REQUEST_METHOD'] ?? 'GET'));
    }

    public function isPost(): bool
    {
        return $this->method() === 'POST';
    }

    /** Đường dẫn URL không tham số và không có đường dẫn gốc. */
    public function path(): string
    {
        $uri = (string) ($this->server['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $base = base_url();

        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }

        $path = '/' . trim((string) $path, '/');

        return $path === '/' ? '/' : rtrim($path, '/');
    }

    public function fullPath(): string
    {
        $query = (string) ($this->server['QUERY_STRING'] ?? '');

        return $this->path() . ($query === '' ? '' : '?' . $query);
    }

    /** @param array<string, string> $params */
    public function setRouteParams(array $params): void
    {
        $this->params = $params;
    }

    /** @return array<string, string> */
    public function routeParams(): array
    {
        return $this->params;
    }

    public function param(string $key, mixed $default = null): mixed
    {
        return $this->params[$key] ?? $default;
    }

    /** Lấy dữ liệu theo thứ tự: route param -> POST -> GET. */
    public function input(string $key, mixed $default = null): mixed
    {
        return $this->params[$key] ?? $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->input($key);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function str(string $key, string $default = ''): string
    {
        $value = $this->input($key);

        return is_scalar($value) ? (string) $value : $default;
    }

    public function has(string $key): bool
    {
        return $this->input($key) !== null && $this->input($key) !== '';
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->params + $this->body + $this->query;
    }

    /** @return array<string, mixed> */
    public function body(): array
    {
        return $this->body;
    }

    /** @return array<string, mixed> */
    public function queryAll(): array
    {
        return $this->query;
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        if ($this->jsonCache === null) {
            $raw = (string) file_get_contents('php://input');
            $decoded = json_decode($raw, true);
            $this->jsonCache = is_array($decoded) ? $decoded : [];
        }

        return $this->jsonCache;
    }

    /** @return array<string, mixed>|null */
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;

        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return $file;
    }

    /** @return array<int, array<string, mixed>> Danh sách file cho input dạng mảng. */
    public function filesList(string $key): array
    {
        $group = $this->files[$key] ?? null;

        if (!is_array($group) || empty($group['files'])) {
            $single = $this->file($key);

            return $single === null ? [] : [$single];
        }

        return array_values($group['files']);
    }

    public function cookie(string $key, mixed $default = null): mixed
    {
        return $this->cookies[$key] ?? $default;
    }

    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function userAgent(): string
    {
        return mb_substr((string) ($this->server['HTTP_USER_AGENT'] ?? ''), 0, 300);
    }

    public function header(string $name, string $default = ''): string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));

        return (string) ($this->server[$key] ?? $default);
    }

    public function isAjax(): bool
    {
        return strtolower($this->header('X-Requested-With')) === 'xmlhttprequest';
    }

    /** JSON hay HTML? Endpoint poller/chat trả về JSON thì client gắn header này. */
    public function wantsJson(): bool
    {
        if ($this->isAjax()) {
            return true;
        }

        return str_contains(strtolower($this->header('Accept')), 'application/json');
    }

    public function isSecure(): bool
    {
        return (int) ($this->server['HTTPS'] ?? 0) === 1
            || strtolower($this->header('X-Forwarded-Proto')) === 'https';
    }
}
