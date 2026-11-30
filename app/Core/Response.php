<?php

namespace App\Core;

/**
 * Phản hồi HTTP: HTML, JSON, redirect (kèm flash message).
 */
final class Response
{
    /**
     * Mã trạng thái ngoài chuẩn IANA: Apache chuyển mọi mã không có trong bảng của nó
     * thành 500 khi dùng http_response_code(), nên phải tự gửi dòng trạng thái HTTP.
     */
    private const RAW_STATUS_LINES = [419 => 'Page Expired'];

    /** Nonce CSP, sinh một lần cho mỗi request và dùng lại cho mọi <script> nội tuyến của view. */
    private static ?string $cspNonce = null;

    private int $status = 200;

    /** @var array<string, string> */
    private array $headers = [];

    private string $content = '';

    /** @param array<string, string> $headers */
    public static function make(string $content, int $status = 200, array $headers = []): self
    {
        $response = new self();
        $response->content = $content;
        $response->status = $status;
        $response->headers = $headers + self::securityHeaders() + ['Content-Type' => 'text/html; charset=utf-8'];

        return $response;
    }

    public static function cspNonce(): string
    {
        return self::$cspNonce ??= bin2hex(random_bytes(16));
    }

    /**
     * Nhóm header bảo mật mặc định cho mọi phản hồi.
     *
     * Host của Leaflet và máy chủ tile đọc từ config('map') để khi đổi CDN trong .env thì CSP
     * vẫn đúng. style-src vẫn cần 'unsafe-inline' vì Leaflet ghi style nội tuyến vào popup,
     * còn script nội tuyến chỉ được chạy khi mang đúng nonce của request.
     *
     * @return array<string, string>
     */
    private static function securityHeaders(): array
    {
        $cdnHost = self::host((string) config('map.js', ''));
        $tileHost = self::host((string) config('map.tile_url', ''));
        $cdn = $cdnHost === '' ? '' : ' https://' . $cdnHost;
        $tiles = $tileHost === '' ? '' : ' https://' . $tileHost;

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self'" . $cdn . " 'nonce-" . self::cspNonce() . "'",
            "style-src 'self'" . $cdn . " 'unsafe-inline'",
            "img-src 'self' blob: data:" . $tiles,
            "font-src 'self'",
            "connect-src 'self'",
            "object-src 'none'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ]);

        return [
            'Content-Security-Policy' => $csp,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            // Mọi phản hồi đều gắn theo phiên hoặc dữ liệu riêng tư nên không được lưu ở cache chung.
            'Cache-Control' => 'no-store',
        ];
    }

    private static function host(string $url): string
    {
        $host = $url === '' ? null : parse_url($url, PHP_URL_HOST);

        return is_string($host) ? $host : '';
    }

    public static function html(string $content, int $status = 200): self
    {
        return self::make($content, $status);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($encoded === false) {
            $encoded = '{"ok":false,"message":"Không thể mã hóa JSON"}';
            $status = 500;
        }

        return self::make($encoded, $status, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    /** @param array<string, mixed> $query */
    public static function redirect(string $path, array $query = []): self
    {
        $target = preg_match('#^https?://#i', $path) === 1 ? $path : url($path);

        if ($query !== []) {
            $target .= (str_contains($target, '?') ? '&' : '?') . http_build_query($query);
        }

        return self::make('', 302, ['Location' => $target]);
    }

    /** Chuyển hướng về URL trước đó (đọc từ Referer), fallback về trang chủ. */
    public static function back(): self
    {
        $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');

        if ($referer !== '') {
            $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
            $isLocal = $host !== '' && (str_starts_with($referer, 'http://' . $host) || str_starts_with($referer, 'https://' . $host));

            if ($isLocal) {
                return self::make('', 302, ['Location' => $referer]);
            }
        }

        return self::redirect('');
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function status(int $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    /** @return array<string, string> */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            // Không cho PHP/Apache tự quảng cáo phiên bản trong phản hồi
            header_remove('X-Powered-By');
            self::setStatus($this->status);

            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }

        if ($this->status !== 302 && $this->status !== 301) {
            echo $this->content;
        }
    }

    private static function setStatus(int $status): void
    {
        $reason = self::RAW_STATUS_LINES[$status] ?? null;

        if ($reason === null) {
            http_response_code($status);

            return;
        }

        // Lý do (reason phrase) bắt buộc là ASCII nên không dùng message tiếng Việt ở đây.
        $protocol = in_array($_SERVER['SERVER_PROTOCOL'] ?? '', ['HTTP/1.0', 'HTTP/1.1', 'HTTP/2.0'], true)
            ? $_SERVER['SERVER_PROTOCOL']
            : 'HTTP/1.1';

        header($protocol . ' ' . $status . ' ' . $reason);
    }
}
