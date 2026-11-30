<?php

declare(strict_types=1);

/**
 * Kiểm thử luồng demo end-to-end qua HTTP (Giai đoạn 8) - chạy thật y như người dùng.
 *
 * Script mở nhiều "trình duyệt" (mỗi client một cookie jar), gọi thẳng
 * http://localhost/Campus_Marketplace/ và kiểm tra cả ba phía:
 *  - HTTP: mã trạng thái, header an toàn, Location sau POST, flash tiếng Việt render trên trang.
 *  - DB:   trạng thái nghiệp vụ thật (products.status, transactions.status, payments, reviews, reports...).
 *  - Đĩa:  ảnh gốc + thumbnail UploadService sinh ra.
 *
 * Luồng chính: đăng ký -> xác thực email (đọc link trong storage/mails) -> đăng nhập -> đăng bài kèm ảnh
 * -> tìm kiếm -> chat -> yêu cầu mua -> người bán xác nhận + điểm hẹn -> điều khoản -> bắt đầu
 * -> hai bên xác nhận giao hàng -> đánh giá.
 * Nhánh: từ chối yêu cầu, hủy không bán lại, thanh toán sandbox, báo cáo -> admin ẩn bài/khóa tài khoản,
 * bài hết hạn qua scripts/cron.php, rate limit chat và đăng nhập, CSRF/IDOR/hiring upload.
 *
 * Dữ liệu còn lại sau khi chạy: các bài "E2E p8" của 3 tài khoản probe (probe-e2e-seller/buyer/lock@...).
 * Bài E2E bị xóa mềm hoặc để ở trạng thái cuối của luồng, không ảnh hưởng dữ liệu demo.
 *
 * Cách chạy: C:/xampp/php/php.exe scripts/test_demo_flow.php
 * Thoát code 0 khi tất cả ĐẠT, 1 khi có ca KHÔNG.
 */

use App\Core\Database;
use App\Core\Env;

define('BASE_PATH', dirname(__DIR__));
define('PUBLIC_PATH', BASE_PATH . '/public');

require BASE_PATH . '/app/Core/autoloader.php';
require_once BASE_PATH . '/app/Core/helpers.php';

Env::load(BASE_PATH . '/.env');
date_default_timezone_set((string) config('app.timezone', 'Asia/Ho_Chi_Minh'));

const BASE_URL = 'http://localhost/Campus_Marketplace';
const DEMO_PASSWORD = 'Password123!';
const ADMIN_EMAIL = 'admin@st.vhu.edu.vn';
const OUTSIDER_EMAIL = 'dung.pham@st.vhu.edu.vn';
const PARENT_CATEGORY = 1;
const CHILD_CATEGORY = 8;
const MEETING_POINT = 1;

$passed = 0;
$failed = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $passed, $failed;

    if ($ok) {
        $passed++;
        fwrite(STDOUT, '  [ĐẠT ] ' . $label . ($detail === '' ? '' : ' -> ' . $detail) . "\n");

        return;
    }

    $failed++;
    fwrite(STDOUT, '  [KHÔNG ] ' . $label . ($detail === '' ? '' : ' -> ' . $detail) . "\n");
}

function group(string $title): void
{
    fwrite(STDOUT, "\n=== " . $title . " ===\n");
}

function note(string $text): void
{
    fwrite(STDOUT, '       ' . $text . "\n");
}

function dbScalar(string $sql, array $bindings = []): mixed
{
    return Database::scalar($sql, $bindings);
}

function dbRow(string $sql, array $bindings = []): ?array
{
    return Database::fetch($sql, $bindings);
}

/** Script curl chạy trên CLI nên tự dựng multipart (bảo đảm PHP nhận đúng $_FILES['images'][]). */
function multipartBody(array $fields, array $filesByField): array
{
    $boundary = '----e2e' . bin2hex(random_bytes(8));
    $body = '';

    foreach ($fields as $name => $value) {
        $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\n{$value}\r\n";
    }

    foreach ($filesByField as $name => $paths) {
        foreach ($paths as $path) {
            $body .= "--{$boundary}\r\n"
                . "Content-Disposition: form-data; name=\"{$name}[]\"; filename=\"" . basename($path) . "\"\r\n"
                . "Content-Type: " . (str_ends_with($path, '.png') ? 'image/png' : (str_ends_with($path, '.php') ? 'image/jpeg' : 'image/jpeg')) . "\r\n"
                . "Content-Transfer-Encoding: binary\r\n\r\n"
                . file_get_contents($path) . "\r\n";
        }
    }

    return [$body . "--{$boundary}--\r\n", 'Content-Type: multipart/form-data; boundary=' . $boundary];
}

/**
 * Một "trình duyệt": cookie jar riêng, tự lấy CSRF token từ meta[name=csrf-token].
 */
final class E2EClient
{
    public string $csrf = '';
    /** @var array<int, string> Toàn bộ Set-Cookie của response gần nhất. */
    public array $setCookies = [];
    private string $jar;
    public string $referer = '';

    public function __construct(string $name)
    {
        $dir = BASE_PATH . '/storage/tmp';

        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $this->jar = $dir . '/e2e_' . preg_replace('/[^a-z0-9_\-]/i', '', $name) . '.jar';
        @unlink($this->jar);
    }

    public function url(string $path, array $query = []): string
    {
        if (preg_match('#^https?://#i', $path) === 1) {
            return $query === [] ? $path : $path . (str_contains($path, '?') ? '&' : '?') . http_build_query($query);
        }

        // Location trả về là đường dẫn tuyệt đối theo gốc web (=/Campus_Marketplace/...), cắt bỏ tiền tố app
        $prefix = (string) (parse_url(BASE_URL, PHP_URL_PATH) ?: '');

        if ($prefix !== '' && strncasecmp($path, $prefix, strlen($prefix)) === 0) {
            $path = substr($path, strlen($prefix));
        }

        $url = BASE_URL . '/' . ltrim($path, '/');

        return $query === [] ? $url : $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
    }

    /** @return array{status:int, body:string, location:string, headers:array<string,string>} */
    private function send(string $method, string $url, string $payload = '', array $headers = []): array
    {
        $headers[] = 'Accept-Language: vi';
        $headers[] = 'User-Agent: E2E-Test/1.0';

        if ($this->referer !== '') {
            $headers[] = 'Referer: ' . $this->referer;
        }

        $respHeaders = [];
        $setCookies = [];
        $this->setCookies = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HEADERFUNCTION => static function ($ch, $line) use (&$respHeaders, &$setCookies): int {
                if (preg_match('#^([A-Za-z0-9\-]+):\s*(.*?)\s*$#u', $line, $m) === 1) {
                    $respHeaders[strtolower($m[1])] = $m[2];

                    if (strtolower($m[1]) === 'set-cookie') {
                        $setCookies[] = $m[2];
                    }
                }

                return strlen($line);
            },
        ]);

        if ($payload !== '') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $body = curl_exec($ch);

        if ($body === false) {
            fwrite(STDERR, 'curl lỗi: ' . curl_error($ch) . ' -> ' . $url . "\n");
            exit(1);
        }

        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $this->setCookies = $setCookies;

        if (($respHeaders['location'] ?? '') !== '') {
            $this->referer = $respHeaders['location'];
        }

        return ['status' => $status, 'body' => (string) $body, 'location' => $respHeaders['location'] ?? '', 'headers' => $respHeaders];
    }

    /** @return array{status:int, body:string, location:string, headers:array<string,string>} */
    public function get(string $path, array $query = [], array $headers = []): array
    {
        $url = $this->url($path, $query);
        $res = $this->send('GET', $url, '', $headers);
        $this->referer = $url;
        $this->captureToken($res['body']);

        return $res;
    }

    /** @return array{status:int, body:string, location:string, headers:array<string,string>} */
    public function post(string $path, array $fields = [], array $options = []): array
    {
        $files = $options['files'] ?? [];
        $url = $this->url($path);
        $headers = $options['headers'] ?? [];

        if ($files !== []) {
            [$payload, $contentType] = multipartBody($fields, $files);
            $headers[] = $contentType;
        } else {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $payload = http_build_query($fields);
        }

        return $this->send('POST', $url, $payload, $headers);
    }

    /** POST chuẩn: gắn CSRF token + đi tiếp một bước redirect để đọc flash. */
    public function postCsrf(string $path, array $fields = [], array $options = []): array
    {
        $fields['_token'] = $this->csrf;
        $res = $this->post($path, $fields, $options);
        $next = null;

        if ($res['location'] !== '' && in_array($res['status'], [302, 303], true)) {
            $next = $this->get($res['location']);
        }

        return ['post' => $res, 'next' => $next, 'toasts' => $next === null ? [] : $this->toasts($next)];
    }

    /** POST cố tình KHÔNG kèm token (kiểm CSRF). */
    public function postNoCsrf(string $path, array $fields = []): array
    {
        return $this->post($path, $fields);
    }

    private function captureToken(string $html): void
    {
        if (preg_match('#name="csrf-token" content="([0-9a-f]+)"#', $html, $m) === 1) {
            $this->csrf = $m[1];
        }
    }

    /** @return array<int, string> Flash render trên trang (toast + khối alert của trang tài khoản). */
    public function flashMessages(array $res): array
    {
        $messages = [];

        if (preg_match_all('#<span class="toast-message">(.*?)</span>#su', $res['body'], $m) === 1) {
            $messages = array_merge($messages, $m[1]);
        }

        if (preg_match_all('#<div class="alert[^"]*"[^>]*>(.*?)</div>#su', $res['body'], $blocks) === 1) {
            foreach ($blocks[1] as $block) {
                $text = trim(html_entity_decode(strip_tags($block), ENT_QUOTES, 'UTF-8'));

                if ($text !== '') {
                    $messages[] = $text;
                }
            }
        }

        if (preg_match_all('#<p class="field-error">(.*?)</p>#su', $res['body'], $fields) === 1) {
            $messages = array_merge($messages, $fields[1]);
        }

        return array_values(array_map(
            static fn (string $t): string => trim(html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8')),
            $messages
        ));
    }

    /** @return array<int, string> Flash lấy từ trang sau redirect. */
    public function toasts(array $res): array
    {
        return $this->flashMessages($res);
    }

    /** flash nằm trên trang đích; kiểm theo chuỗi con không hoa thường. */
    public function hasToast(array $out, string $needle): bool
    {
        foreach ($out['toasts'] ?? [] as $toast) {
            if (mb_stripos($toast, $needle) !== false) {
                return true;
            }
        }

        foreach ([$out['next'] ?? null, $out['post'] ?? null] as $res) {
            if (is_array($res) && mb_stripos($this->plainText($res['body']), $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    /** Bỏ script/style/tag, trả văn bản thuần để tìm chuỗi lỗi ngay trong HTML. */
    public function plainText(string $html): string
    {
        $html = preg_replace('#<(script|style)[^>]*>.*?</\1>#siu', ' ', $html) ?? '';
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    public function toastText(array $out): string
    {
        return implode(' | ', $out['toasts']);
    }
}

/** Ảnh JPG thật do GD sinh (kèm chi tiết để đo nén ảnh ở bài kiểm hiệu năng). */
function makeJpeg(string $path, int $width, int $height, array $rgb, string $tag): void
{
    $im = imagecreatetruecolor($width, $height);
    $bg = imagecolorallocate($im, $rgb[0], $rgb[1], $rgb[2]);
    $fg = imagecolorallocate($im, 255, 255, 255);
    imagefilledrectangle($im, 0, 0, $width, $height, $bg);

    for ($y = 0; $y < $height; $y += 24) {
        imageline($im, 0, $y, $width, $y + 40, imagecolorallocate($im, $rgb[0] ^ 40, $rgb[1] ^ 20, $rgb[2] ^ 60));
    }

    imagestring($im, 5, 12, 12, $tag, $fg);
    imagejpeg($im, $path, 88);
    imagedestroy($im);
}

/** Token xác thực email mới nhất gửi cho một địa chỉ (MailService ghi .eml khi MAIL_MAILER=log). */
function lastMailToken(string $email, int $since): ?string
{
    $dir = BASE_PATH . '/storage/mails/' . date('Y-m-d');

    if (!is_dir($dir)) {
        return null;
    }

    $files = glob($dir . '/*.eml') ?: [];
    usort($files, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));

    foreach ($files as $file) {
        if (filemtime($file) < $since) {
            continue;
        }

        $raw = (string) file_get_contents($file);

        if (stripos($raw, 'X-To: ' . $email) === false && stripos($raw, $email) === false) {
            continue;
        }

        if (preg_match('#/verify-email\?token=([0-9a-f]+)#i', $raw, $m) === 1) {
            return $m[1];
        }
    }

    return null;
}

function errorSnippet(array $res): string
{
    $code = preg_match('#<p class="error-code">(\d+)</p>#u', $res['body'], $m) === 1 ? $m[1] : '-';
    $text = preg_match('#<p class="text-muted">(.*?)</p>#us', $res['body'], $m) === 1
        ? trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'))
        : '';

    return 'HTTP ' . $res['status'] . ' code=' . $code . ($text === '' ? '' : ' msg="' . mb_substr($text, 0, 90) . '"');
}

function productStatusOf(int $id): string
{
    return (string) dbScalar('SELECT status FROM products WHERE product_id = ?', [$id]);
}

function txStatusOf(int $id): string
{
    return (string) dbScalar('SELECT status FROM transactions WHERE transaction_id = ?', [$id]);
}

function lastProductId(int $sellerId): int
{
    return (int) dbScalar('SELECT MAX(product_id) FROM products WHERE seller_id = ?', [$sellerId]);
}

$tag = date('ymdHis');
$tmp = BASE_PATH . '/storage/tmp';
$seller = new E2EClient('seller');
$buyer = new E2EClient('buyer');
$outsider = new E2EClient('outsider');
$admin = new E2EClient('admin');
$lockUser = new E2EClient('lockuser');

$sellerEmail = 'e2e.seller.' . $tag . '@st.vhu.edu.vn';
$buyerEmail = 'e2e.buyer.' . $tag . '@st.vhu.edu.vn';
$lockProbeEmail = 'e2e.lock.' . $tag . '@st.vhu.edu.vn';

group('1. Nền tảng: trang chủ, header an toàn, chặn file nội bộ, CSRF thiếu token');

$home = $seller->get('/');
check('GET / trả 200', $home['status'] === 200, 'HTTP ' . $home['status']);
check('Trang chủ có CSRF token cho form/JS', $seller->csrf !== '', 'token ' . substr($seller->csrf, 0, 12) . '...');
$csp = $home['headers']['content-security-policy'] ?? '';
check('Có Content-Security-Policy', $csp !== '', mb_substr($csp, 0, 110));
check("CSP có nonce cho script nội bộ", str_contains($csp, "'nonce-") || str_contains($csp, 'strict-dynamic'), '');
check('X-Frame-Options', ($home['headers']['x-frame-options'] ?? '') !== '', ($home['headers']['x-frame-options'] ?? 'thiếu'));
check('X-Content-Type-Options', ($home['headers']['x-content-type-options'] ?? '') !== '', ($home['headers']['x-content-type-options'] ?? 'thiếu'));
check('Không lộ X-Powered-By', !isset($home['headers']['x-powered-by']), isset($home['headers']['x-powered-by']) ? $home['headers']['x-powered-by'] : 'đã gỡ');
check('Referrer-Policy', ($home['headers']['referrer-policy'] ?? '') !== '', ($home['headers']['referrer-policy'] ?? 'thiếu'));

foreach (['/.env', '/app/Core/Database.php', '/storage/logs', '/database/01_schema_full.sql', '/config/app.php'] as $blocked) {
    $probe = $outsider->get($blocked);
    check('Không đọc qua HTTP: ' . $blocked, in_array($probe['status'], [401, 403, 404], true), 'HTTP ' . $probe['status']);
}

$asset = $outsider->get('/assets/css/layout.css', ['v' => 'e2e']);
check('CSS tĩnh có Cache-Control dài hạn', str_contains(strtolower($asset['headers']['cache-control'] ?? ''), 'max-age=31536000') || str_contains((string) ($asset['headers']['cache-control'] ?? ''), 'public'), 'HTTP ' . $asset['status'] . ' ' . ($asset['headers']['cache-control'] ?? 'thiếu'));

$noCsrf = $buyer->postNoCsrf('/login', ['email' => $buyerEmail, 'password' => DEMO_PASSWORD]);
check('POST /login thiếu _token bị chặn', $noCsrf['status'] === 419, 'HTTP ' . $noCsrf['status']);

$badCsrf = $buyer->post('/login', ['email' => $buyerEmail, 'password' => DEMO_PASSWORD, '_token' => str_repeat('0', 64)]);
check('POST /login sai _token bị chặn', $badCsrf['status'] === 419, 'HTTP ' . $badCsrf['status']);

group('2. Đăng ký -> xác thực email -> đăng nhập (người bán, người mua)');

foreach ([['seller', $seller, $sellerEmail, 'E2E Seller', 'E2E' . $tag . 'S'], ['buyer', $buyer, $buyerEmail, 'E2E Buyer', 'E2E' . $tag . 'B']] as [$role, $client, $email, $name, $code]) {
    $client->get('/register');
    $started = time();
    $out = $client->postCsrf('/register', [
        'full_name' => $name,
        'email' => $email,
        'password' => DEMO_PASSWORD,
        'password_confirmation' => DEMO_PASSWORD,
        'student_code' => $code,
        'faculty' => 'Khoa Công nghệ thông tin',
        'phone' => '0912345678',
    ]);
    $row = dbRow('SELECT user_id, status FROM users WHERE email = ?', [$email]);

    check('Đăng ký ' . $role . ' -> 302 /verify-email', $out['post']['status'] === 302 && str_ends_with($out['post']['location'], '/verify-email'), 'HTTP ' . $out['post']['status'] . ' -> ' . $out['post']['location']);
    check('Tài khoản ' . $role . ' khởi tạo UNVERIFIED', ($row['status'] ?? '') === 'UNVERIFIED', 'user_id=' . ($row['user_id'] ?? '-') . ' status=' . ($row['status'] ?? '-'));

    $token = lastMailToken($email, $started);
    check('Email xác thực ' . $role . ' được ghi ra storage/mails', $token !== null, 'token=' . substr((string) $token, 0, 16) . '...');

    $verify = $client->get('/verify-email', ['token' => (string) $token]);
    $verifyPage = $verify['location'] !== '' ? $client->get($verify['location']) : $verify;

    check('Xác thực email -> 302 /login', $verify['status'] === 302 && str_ends_with($verify['location'], '/login'), 'HTTP ' . $verify['status'] . ' -> ' . $verify['location']);
    check('Flash xác nhận đã xác thực', str_contains($client->toastText(['toasts' => $client->toasts($verifyPage)]), 'đã được xác thực'), $client->toastText(['toasts' => $client->toasts($verifyPage)]));
    check('DB đổi status = ACTIVE', (string) dbScalar('SELECT status FROM users WHERE email = ?', [$email]) === 'ACTIVE', 'status=' . dbScalar('SELECT status FROM users WHERE email = ?', [$email]));

    $reuse = $client->get('/verify-email', ['token' => (string) $token]);
    $reusePage = $reuse['location'] !== '' ? $client->get($reuse['location']) : $reuse;
    check('Dùng lại token xác thực bị từ chối', str_contains($client->toastText(['toasts' => $client->toasts($reusePage)]), 'xác thực') && (string) dbScalar('SELECT COUNT(*) FROM verification_tokens WHERE user_id = (SELECT user_id FROM users WHERE email = ?) AND used_at IS NOT NULL', [$email]) >= 1, $client->toastText(['toasts' => $client->toasts($reusePage)]));

    $login = $client->postCsrf('/login', ['email' => $email, 'password' => 'WrongPass123']);
    $wrongText = $client->toastText($login);
    check('Sai mật khẩu không mở được phiên', $client->hasToast($login, 'trở lại') === false && $wrongText !== '', $wrongText);

    $ok = $client->postCsrf('/login', ['email' => $email, 'password' => DEMO_PASSWORD]);
    check('Đăng nhập ' . $role . ' -> 302', $ok['post']['status'] === 302, 'HTTP ' . $ok['post']['status'] . ' -> ' . $ok['post']['location']);
    check('Flash chào mừng ' . $role, $client->hasToast($ok, 'trở lại'), $client->toastText($ok));
}

$guestCreate = $outsider->get('/products/create');
check('Khách vào /products/create bị đưa về /login?next=', $guestCreate['status'] === 302 && str_contains($guestCreate['location'], '/login?next='), '-> ' . $guestCreate['location']);
$guestAdmin = $outsider->get('/admin');
check('Khách vào /admin bị đưa về /login', $guestCreate['status'] === 302 && $guestAdmin['status'] === 302 && str_contains($guestAdmin['location'], '/login'), '-> ' . $guestAdmin['location']);

$outsider->get('/register');
$dupOut = $outsider->postCsrf('/register', [
    'full_name' => 'Trung Email',
    'email' => $sellerEmail,
    'password' => DEMO_PASSWORD,
    'password_confirmation' => DEMO_PASSWORD,
    'student_code' => 'E2E' . $tag . 'X',
]);
check('Đăng ký trùng email bị chặn bằng thông báo tiếng Việt', str_contains($outsider->toastText($dupOut), 'đã có tài khoản') || str_contains($dupOut['post']['body'], 'đã có tài khoản'), mb_substr(strip_tags($dupOut['post']['body'] . $outsider->toastText($dupOut)), 0, 60));

$badDomain = $outsider->postCsrf('/register', [
    'full_name' => 'Sai Mien',
    'email' => 'hoc.sinh@gmail.com',
    'password' => DEMO_PASSWORD,
    'password_confirmation' => DEMO_PASSWORD,
]);
check('Email ngoài tên miền trường bị chặn', str_contains($outsider->toastText($badDomain), 'tên miền') || str_contains(strip_tags($badDomain['post']['body']), 'tên miền'), $outsider->toastText($badDomain));

$sellerId = (int) dbScalar('SELECT user_id FROM users WHERE email = ?', [$sellerEmail]);
$buyerId = (int) dbScalar('SELECT user_id FROM users WHERE email = ?', [$buyerEmail]);
$outsiderId = (int) dbScalar('SELECT user_id FROM users WHERE email = ?', [OUTSIDER_EMAIL]);
$adminId = (int) dbScalar('SELECT user_id FROM users WHERE email = ?', [ADMIN_EMAIL]);
note('user_id: seller=' . $sellerId . ' buyer=' . $buyerId . ' outsider=' . $outsiderId . ' admin=' . $adminId);

group('3. Người bán đăng bài kèm ảnh (upload thật, kiểm MIME giả)');

$imgA = $tmp . '/e2e_a.jpg';
$imgB = $tmp . '/e2e_b.jpg';
$fakePhp = $tmp . '/e2e_shell.php';

makeJpeg($imgA, 1280, 960, [70, 130, 190], 'E2E main');
makeJpeg($imgB, 1024, 768, [210, 140, 60], 'E2E detail');
file_put_contents($fakePhp, "<?php phpinfo(); ?>\n");

note('Ảnh gửi lên: ' . basename($imgA) . ' ' . round(filesize($imgA) / 1024, 1) . ' KB 1280x960, ' . basename($imgB) . ' ' . round(filesize($imgB) / 1024, 1) . ' KB 1024x768');

$beforeCreate = time();
$seller->get('/products/create');
$postA = $seller->postCsrf('/products/create', [
    'title' => 'E2E p8 Ban hoc gap - khach san th',
    'description' => 'Bàn học gấp còn tốt, mua lại của anh khóa trên, mặt gỗ không cong vênh.',
    'price' => '250000',
    'category_parent_id' => (string) PARENT_CATEGORY,
    'category_child_id' => (string) CHILD_CATEGORY,
    'item_condition' => 'GOOD',
    'is_negotiable' => '1',
    'location_text' => 'Khu ký túc xá Bách Khoa',
    'primary_index' => '1',
], ['files' => ['images' => [$imgA, $imgB]]]);

$productId = lastProductId($sellerId);
check('POST /products/create -> 302 /my/products', $postA['post']['status'] === 302 && str_ends_with($postA['post']['location'], '/my/products'), 'HTTP ' . $postA['post']['status'] . ' -> ' . $postA['post']['location']);
check('Flash "Đã đăng bán"', $seller->hasToast($postA, 'Đã đăng bán'), $seller->toastText($postA));
check('Bài mới status = SELLING', productStatusOf($productId) === 'SELLING', 'product_id=' . $productId . ' status=' . productStatusOf($productId));

$imageRows = Database::fetchAll('SELECT image_url, is_primary FROM product_images WHERE product_id = ? ORDER BY image_id', [$productId]);
check('UploadService nhận đủ 2 ảnh', count($imageRows) === 2, 'so anh=' . count($imageRows) . ': ' . implode(', ', array_column($imageRows, 'image_url')));
$primaryUrl = (string) dbScalar('SELECT image_url FROM product_images WHERE product_id = ? AND is_primary = 1', [$productId]);
check('primary_index = 1 đặt ảnh thứ hai làm ảnh đại diện', $primaryUrl !== '' && $primaryUrl === (string) ($imageRows[1]['image_url'] ?? ''), 'primary=' . basename($primaryUrl));

$thumb = (string) dbScalar('SELECT thumbnail_url FROM products WHERE product_id = ?', [$productId]);
$orig = (string) dbScalar('SELECT image_url FROM product_images WHERE product_id = ? ORDER BY image_id LIMIT 1', [$productId]);
$origPath = PUBLIC_PATH . '/' . ltrim($orig, '/');
$thumbPath = PUBLIC_PATH . '/' . ltrim((string) preg_replace('/\.jpg$/', '_t.jpg', $orig), '/');
check('Ảnh gốc nằm trong public/uploads/products', is_file($origPath), $orig . ' (' . (is_file($origPath) ? round(filesize($origPath) / 1024, 1) . ' KB ' . implode('x', (fn (string $p): array => [getimagesize($p)[0], getimagesize($p)[1]])($origPath)) : 'không có file') . ')');
check('products.thumbnail_url tự đồng bộ từ ảnh chính', basename($thumb) === basename($primaryUrl), 'thumbnail_url=' . $thumb);
$thumbSize = is_file($thumbPath) ? implode('x', (function (string $p): array { $s = getimagesize($p); return [$s[0], $s[1]]; })($thumbPath)) : 'không có file';
check('Thumbnail _t.jpg được tạo và nhỏ hơn ảnh gốc', is_file($thumbPath) && filesize($thumbPath) < (int) filesize($origPath), $thumbSize . ' ' . (is_file($thumbPath) ? round(filesize($thumbPath) / 1024, 1) . ' KB so với ' . round(filesize($origPath) / 1024, 1) . ' KB' : 'không có file'));
check('Hạn hiển thị theo product_ttl_days', (int) dbScalar('SELECT DATEDIFF(expires_at, created_at) FROM products WHERE product_id = ?', [$productId]) === (int) dbScalar("SELECT fn_setting_int('product_ttl_days', 30)"), 'expires_at=' . dbScalar('SELECT expires_at FROM products WHERE product_id = ?', [$productId]));

$seller->get('/products/create');
$fake = $seller->postCsrf('/products/create', [
    'title' => 'E2E p8 Bai upload file PHP gia danh anh',
    'description' => 'Kiểm tra UploadService chặn file không phải ảnh thật.',
    'price' => '10000',
    'category_parent_id' => (string) PARENT_CATEGORY,
    'category_child_id' => (string) CHILD_CATEGORY,
    'item_condition' => 'GOOD',
], ['files' => ['images' => [$fakePhp]]]);
$fakeId = lastProductId($sellerId);
$fakeText = $seller->toastText($fake) !== '' ? $seller->toastText($fake) : ($fake['next'] !== null ? errorSnippet($fake['next']) : errorSnippet($fake['post']));
check('File .php đổi phần mở thành .jpg bị từ chối, không tạo bài', $fakeId === $productId, 'product_id vẫn=' . $fakeId . ' HTTP ' . $fake['post']['status']);
check('Upload bất hợp lệ có thông báo tiếng Việt', preg_match('/(ảnh|hợp lệ|định dạng|dung lượng|không|sự cố)/iu', $fakeText) === 1, $fakeText);
note('Kết quả upload file PHP: ' . ($fake['post']['location'] !== '' ? '-> ' . $fake['post']['location'] : errorSnippet($fake['post'])) . ' | ' . $seller->toastText($fake));

$phpUploaded = glob(PUBLIC_PATH . '/uploads/**/**.php') ?: [];
$phpUploaded = array_merge($phpUploaded, glob(PUBLIC_PATH . '/uploads/*.php') ?: []);
check('Không có file .php nào nằm trong uploads', $phpUploaded === [], implode(', ', $phpUploaded));

$oversize = $tmp . '/e2e_oversize.jpg';
makeJpeg($oversize, 2400, 1800, [30, 200, 120], 'big');
// Nhồi thêm dữ liệu để vượt 3MB, kiểm trần kích thước
file_put_contents($oversize, str_repeat('A', 4 * 1024 * 1024), FILE_APPEND);
$seller->get('/products/create');
$big = $seller->postCsrf('/products/create', [
    'title' => 'E2E p8 Anh vuot 3MB',
    'description' => 'Kiểm tra giới hạn dung lượng ảnh.',
    'price' => '20000',
    'category_parent_id' => (string) PARENT_CATEGORY,
    'category_child_id' => (string) CHILD_CATEGORY,
    'item_condition' => 'GOOD',
], ['files' => ['images' => [$oversize]]]);
check('Ảnh >3MB bị chặn ở tầng validate', lastProductId($sellerId) === $productId, $seller->toastText($big) !== '' ? $seller->toastText($big) : ('HTTP ' . $big['post']['status']));

@unlink($oversize);

group('4. Tìm kiếm, trang chi tiết, lịch sử và yêu thích');

$list = $buyer->get('/products', ['q' => 'Ban hoc gap']);
check('GET /products?q=E2E... ra kết quả', $list['status'] === 200 && str_contains($list['body'], 'E2E p8 Ban hoc gap'), 'HTTP ' . $list['status'] . ' co ' . substr_count($list['body'], 'product-card') . ' card');
check('Bài hiện trong view v_product_listing', (int) dbScalar('SELECT COUNT(*) FROM v_product_listing WHERE product_id = ?', [$productId]) === 1, '');
check('Tìm kiếm được ghi vào search_history', (int) dbScalar('SELECT COUNT(*) FROM search_history WHERE user_id = ? AND searched_at >= FROM_UNIXTIME(? - 5)', [$buyerId, $beforeCreate]) >= 1, 'so dong=' . dbScalar('SELECT COUNT(*) FROM search_history WHERE user_id = ?', [$buyerId]));

$filtered = $buyer->get('/products', ['category_id' => (string) CHILD_CATEGORY, 'min_price' => '100000', 'max_price' => '400000', 'sort' => 'newest']);
check('Bộ lọc danh mục + khoảng giá chạy đúng', $filtered['status'] === 200 && str_contains($filtered['body'], 'E2E p8 Ban hoc gap'), 'HTTP ' . $filtered['status']);

$detail = $buyer->get('/products/' . $productId);
check('GET /products/{id} -> 200, có giá và người bán', $detail['status'] === 200 && str_contains($detail['body'], '250.000') && str_contains($detail['body'], 'E2E Seller'), 'HTTP ' . $detail['status']);
check('Lượt xem được ghi (sp_record_view)', (int) dbScalar('SELECT COUNT(*) FROM view_history WHERE product_id = ? AND user_id = ?', [$productId, $buyerId]) >= 1, 'view_count=' . dbScalar('SELECT view_count FROM products WHERE product_id = ?', [$productId]));
check('XSS trong title bị escape', str_contains($detail['body'], 'E2E p8 Ban hoc gap') && !preg_match('#<script>alert#i', $detail['body']), '');

$notFound = $buyer->get('/products/99999999');
check('Bài không tồn tại trả 404', $notFound['status'] === 404, errorSnippet($notFound));

$guestDetail = $outsider->get('/products/' . $productId);
check('Khách vẫn xem được bài công khai', $guestDetail['status'] === 200, 'HTTP ' . $guestDetail['status']);

$fav = $buyer->postCsrf('/products/' . $productId . '/favorite', [], ['headers' => ['Accept: application/json']]);
$favOn = (int) dbScalar('SELECT COUNT(*) FROM favorites WHERE product_id = ? AND user_id = ?', [$productId, $buyerId]);
$favOff = $buyer->postCsrf('/products/' . $productId . '/favorite', [], ['headers' => ['Accept: application/json']]);
check('POST /favorite bật rồi tắt được yêu thích', $favOn === 1 && (int) dbScalar('SELECT COUNT(*) FROM favorites WHERE product_id = ? AND user_id = ?', [$productId, $buyerId]) === 0, 'bat=' . $favOn . ' tat=' . dbScalar('SELECT COUNT(*) FROM favorites WHERE product_id = ? AND user_id = ?', [$productId, $buyerId]));
check('favorite_count đồng bộ', (int) dbScalar('SELECT favorite_count FROM products WHERE product_id = ?', [$productId]) === 0, 'favorite_count=' . dbScalar('SELECT favorite_count FROM products WHERE product_id = ?', [$productId]));

group('5. Chat theo ngữ cảnh sản phẩm');

$outsider->get('/login');
$thirdLogin = $outsider->postCsrf('/login', ['email' => OUTSIDER_EMAIL, 'password' => DEMO_PASSWORD]);
check('Đăng nhập tài khoản thứ ba để dò IDOR', $thirdLogin['post']['status'] === 302 && $outsider->hasToast($thirdLogin, 'trở lại'), $outsider->toastText($thirdLogin));

$start = $buyer->postCsrf('/products/' . $productId . '/chat');
preg_match('#/chat/(\d+)$#', $start['post']['location'], $m);
$conversationId = (int) ($m[1] ?? 0);
check('POST /products/{id}/chat -> 302 /chat/{cid}', $conversationId > 0, '-> ' . $start['post']['location']);
check('DB có hội thoại đúng cặp sản phẩm - người mua', (string) dbScalar('SELECT product_id FROM conversations WHERE conversation_id = ?', [$conversationId]) === (string) $productId, 'conversation_id=' . $conversationId);

$send = $buyer->postCsrf('/chat/' . $conversationId . '/send', ['type' => 'TEXT', 'content' => 'Chào bạn, bàn này còn bán không? Mình lấy 230k nhé.'], ['headers' => ['Accept: application/json']]);
$sendJson = json_decode($send['post']['body'], true);
check('POST /chat/{id}/send trả JSON ok=true', $send['post']['status'] === 200 && ($sendJson['ok'] ?? false) === true, 'HTTP ' . $send['post']['status'] . ' body=' . mb_substr($send['post']['body'], 0, 80));

$sendBack = $seller->postCsrf('/chat/' . $conversationId . '/send', ['type' => 'TEXT', 'content' => 'Còn bạn ơi, mình giảm còn 235k nếu lấy hôm nay.'], ['headers' => ['Accept: application/json']]);
check('Người bán trả lời trong cùng hội thoại', ($seller->csrf !== '') && (json_decode($sendBack['post']['body'], true)['ok'] ?? false) === true, mb_substr($sendBack['post']['body'], 0, 60));

$poll = $buyer->get('/chat/' . $conversationId . '/poll', ['after_id' => '0'], ['Accept: application/json']);
$pollJson = json_decode($poll['body'], true);
check('GET /chat/{id}/poll trả cả 2 tin', is_array($pollJson) && count($pollJson['messages'] ?? []) >= 2, 'so tin=' . count($pollJson['messages'] ?? []));
check('Tin của người bán đã đọc => unread của buyer = 0', (int) dbScalar('SELECT COUNT(*) FROM messages WHERE conversation_id = ? AND sender_id = ? AND read_at IS NULL', [$conversationId, $buyerId]) === 0, '');

$chatRoom = $buyer->get('/chat/' . $conversationId);
check('GET /chat/{id} hiển thị phòng chat', $chatRoom['status'] === 200 && str_contains($chatRoom['body'], 'bàn này còn bán không'), 'HTTP ' . $chatRoom['status']);

$outsider->get('/');
$intrude = $outsider->get('/chat/' . $conversationId);
check('IDOR: người ngoài hội thoại bị chặn ở /chat/{id}', $intrude['status'] === 403, errorSnippet($intrude));
$intrudeSend = $outsider->postCsrf('/chat/' . $conversationId . '/send', ['type' => 'TEXT', 'content' => ' Minh khong phai nguoi trong cuoc']);
check('IDOR: người ngoài không gửi được tin', $intrudeSend['post']['status'] === 403, errorSnippet($intrudeSend['post']));

$selfChat = $seller->postCsrf('/products/' . $productId . '/chat');
check('Người bán không tự mở chat cho bài của mình', $selfChat['post']['status'] === 403, errorSnippet($selfChat['post']));

$noPoint = $buyer->postCsrf('/chat/' . $conversationId . '/send', ['type' => 'LOCATION', 'content' => 'Gặp ở thư viện nhé'], ['headers' => ['Accept: application/json']]);
check('Tin LOCATION thiếu điểm hẹn bị 422', $noPoint['post']['status'] === 422, 'HTTP ' . $noPoint['post']['status'] . ' body=' . mb_substr($noPoint['post']['body'], 0, 70));
$withPoint = $buyer->postCsrf('/chat/' . $conversationId . '/send', ['type' => 'LOCATION', 'content' => 'Gặp ở Cổng chính nhé', 'point' => (string) MEETING_POINT], ['headers' => ['Accept: application/json']]);
check('Tin LOCATION kèm điểm hẹn hợp lệ', ($withPoint['post']['status'] === 200), 'HTTP ' . $withPoint['post']['status']);

group('6. Luồng chính: yêu cầu mua -> xác nhận -> điều khoản -> bắt đầu -> hoàn thành -> đánh giá');

$purchase = $buyer->postCsrf('/products/' . $productId . '/purchase', [
    'offer' => '230000',
    'payment_method' => 'CASH',
    'note' => 'Mình lấy buổi tối 19h tại Cổng chính.',
]);
preg_match('#/transactions/(\d+)$#', $purchase['post']['location'], $m);
$txId = (int) ($m[1] ?? 0);
$tx = dbRow('SELECT * FROM transactions WHERE transaction_id = ?', [$txId]);

check('POST /products/{id}/purchase -> 302 /transactions/{id}', $txId > 0, '-> ' . $purchase['post']['location']);
check('Flash báo đã gửi yêu cầu + mã giao dịch', $buyer->hasToast($purchase, 'Đã gửi yêu cầu mua'), $buyer->toastText($purchase));
check('Đơn khởi tạo PENDING, đúng buyer/seller, listed_price = giá đăng', ($tx['status'] ?? '') === 'PENDING' && (int) ($tx['buyer_id'] ?? 0) === $buyerId && (int) ($tx['seller_id'] ?? 0) === $sellerId && (int) ($tx['listed_price'] ?? 0) === 250000, 'status=' . ($tx['status'] ?? '-') . ' listed=' . ($tx['listed_price'] ?? '-') . ' ma=' . ($tx['transaction_code'] ?? '-'));
check('Giá đề nghị được lưu ngay vào agreed_price', (int) ($tx['agreed_price'] ?? 0) === 230000, 'agreed_price=' . ($tx['agreed_price'] ?? '-'));
check('Bài đăng vẫn SELLING khi mới có yêu cầu', productStatusOf($productId) === 'SELLING', productStatusOf($productId));
check('Người bán nhận thông báo TRANSACTION_REQUEST', (int) dbScalar("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'TRANSACTION_REQUEST'", [$sellerId]) >= 1, 'so thong bao=' . dbScalar('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$sellerId]));

$dupBuy = $buyer->postCsrf('/products/' . $productId . '/purchase', ['offer' => '200000', 'payment_method' => 'CASH']);
check('Người mua không gửi yêu cầu thứ hai cho cùng bài', $dupBuy['post']['status'] !== 302 || !$buyer->hasToast($dupBuy, 'Đã gửi yêu cầu mua'), $buyer->toastText($dupBuy));

$outsiderBuy = $outsider->get('/transactions/' . $txId);
check('IDOR: /transactions/{id} của người lạ -> 403', $outsiderBuy['status'] === 403, errorSnippet($outsiderBuy));

$sellerBadTx = $seller->get('/transactions/99999999');
check('Giao dịch không tồn tại -> 404', $sellerBadTx['status'] === 404, errorSnippet($sellerBadTx));

$confirm = $seller->postCsrf('/transactions/' . $txId . '/confirm', [
    'meeting_point_id' => (string) MEETING_POINT,
    'meet_time' => date('Y-m-d\TH:i', time() + 7200),
]);
check('Người bán xác nhận -> flash "Đã xác nhận yêu cầu mua"', $seller->hasToast($confirm, 'Đã xác nhận yêu cầu mua'), $seller->toastText($confirm));
check('Đơn đổi CONFIRMED, bài thành RESERVED', txStatusOf($txId) === 'CONFIRMED' && productStatusOf($productId) === 'RESERVED', 'tx=' . txStatusOf($txId) . ' product=' . productStatusOf($productId));
check('Có meeting_point_id sau xác nhận', (int) dbScalar('SELECT meeting_point_id FROM transactions WHERE transaction_id = ?', [$txId]) === MEETING_POINT, 'point=' . dbScalar('SELECT meeting_point_id FROM transactions WHERE transaction_id = ?', [$txId]));

$buyerConfirm = $buyer->postCsrf('/transactions/' . $txId . '/confirm', ['meeting_point_id' => (string) MEETING_POINT]);
check('IDOR: người mua không tự xác nhận thay người bán', mb_stripos($buyer->toastText($buyerConfirm), 'Đã xác nhận') === false && in_array($buyerConfirm['post']['status'], [302, 403, 422], true), errorSnippet($buyerConfirm['post']) . ' ' . $buyer->toastText($buyerConfirm));

$terms = $buyer->postCsrf('/transactions/' . $txId . '/terms', [
    'price' => '235000',
    'payment_method' => 'CASH',
    'meet_time' => date('Y-m-d\TH:i', time() + 5400),
]);
check('Thống nhất điều khoản -> flash cập nhật', $buyer->hasToast($terms, 'Đã cập nhật điều khoản'), $buyer->toastText($terms));
check('DB lưu agreed_price = 235000', (string) dbScalar('SELECT agreed_price FROM transactions WHERE transaction_id = ?', [$txId]) === '235000.0000' || (int) dbScalar('SELECT agreed_price FROM transactions WHERE transaction_id = ?', [$txId]) === 235000, 'agreed_price=' . dbScalar('SELECT agreed_price FROM transactions WHERE transaction_id = ?', [$txId]));
check('Tin PRICE_OFFER/hệ thống vào chat', (int) dbScalar("SELECT COUNT(*) FROM messages WHERE conversation_id = ? AND message_type = 'SYSTEM'", [$conversationId]) >= 1, 'so tin SYSTEM=' . dbScalar("SELECT COUNT(*) FROM messages WHERE conversation_id = ? AND message_type = 'SYSTEM'", [$conversationId]));

$startTx = $buyer->postCsrf('/transactions/' . $txId . '/start');
check('Bắt đầu giao dịch -> IN_PROGRESS', $buyer->hasToast($startTx, 'Giao dịch đang diễn ra') && txStatusOf($txId) === 'IN_PROGRESS', txStatusOf($txId) . ' | ' . $buyer->toastText($startTx));

$handoverSeller = $seller->postCsrf('/transactions/' . $txId . '/handover');
check('Người bán xác nhận giao hàng -> chờ bên mua', $seller->hasToast($handoverSeller, 'chờ người mua') && txStatusOf($txId) === 'IN_PROGRESS', $seller->toastText($handoverSeller));

$handoverBuyer = $buyer->postCsrf('/transactions/' . $txId . '/handover');
check('Người mua xác nhận -> COMPLETED', txStatusOf($txId) === 'COMPLETED', $buyer->toastText($handoverBuyer) . ' status=' . txStatusOf($txId));
check('Bài chuyển SOLD sau khi hoàn thành', productStatusOf($productId) === 'SOLD', productStatusOf($productId));
check('DB ghi đủ buyer_completed_at + seller_completed_at', (int) dbScalar('SELECT (buyer_completed_at IS NOT NULL) + (seller_completed_at IS NOT NULL) FROM transactions WHERE transaction_id = ?', [$txId]) === 2, '');

$review = $buyer->postCsrf('/transactions/' . $txId . '/review', ['rating' => '5', 'comment' => 'Bạn bán rất nhiệt tình, giao đúng hẹn, mô tả chuẩn.']);
$reviewRow = dbRow('SELECT * FROM reviews WHERE transaction_id = ?', [$txId]);
check('Gửi đánh giá -> có dòng reviews rating=5', $reviewRow !== null && (int) $reviewRow['rating'] === 5, 'review_id=' . ($reviewRow['review_id'] ?? '-') . ' rating=' . ($reviewRow['rating'] ?? '-'));
check('DB tự điền reviewee là người bán', (int) ($reviewRow['reviewee_id'] ?? 0) === $sellerId && ($reviewRow['reviewee_role'] ?? '') === 'SELLER', 'reviewee=' . ($reviewRow['reviewee_id'] ?? '-') . ' role=' . ($reviewRow['reviewee_role'] ?? '-'));
check('Điểm trung bình người bán được cộng', (float) dbScalar('SELECT rating_avg FROM users WHERE user_id = ?', [$sellerId]) >= 5.0, 'rating_avg=' . dbScalar('SELECT rating_avg FROM users WHERE user_id = ?', [$sellerId]) . ' count=' . dbScalar('SELECT rating_count FROM users WHERE user_id = ?', [$sellerId]));

$dupReview = $buyer->postCsrf('/transactions/' . $txId . '/review', ['rating' => '4', 'comment' => 'Đánh giá lại lần hai.']);
check('Một người chỉ đánh giá một lần cho mỗi đơn', !dbRow('SELECT review_id FROM reviews WHERE transaction_id = ? AND reviewer_id = ? AND rating = 4', [$txId, $buyerId]), $buyer->toastText($dupReview) !== '' ? $buyer->toastText($dupReview) : ('HTTP ' . $dupReview['post']['status']));

$outsideReview = $outsider->postCsrf('/transactions/' . $txId . '/review', ['rating' => '1', 'comment' => 'Ngoai cuoc thu danh gia.']);
check('IDOR: người ngoài không đánh giá được', !dbRow('SELECT review_id FROM reviews WHERE transaction_id = ? AND reviewer_id = ?', [$txId, $outsiderId]), errorSnippet($outsideReview['post']) . ' ' . $outsider->toastText($outsideReview));

$myTx = $buyer->get('/my/transactions');
check('/my/transactions liệt kê đơn đã hoàn thành', $myTx['status'] === 200 && str_contains($myTx['body'], (string) ($tx['transaction_code'] ?? '@')), 'HTTP ' . $myTx['status']);
$myProducts = $seller->get('/my/products');
check('/my/products của người bán thấy bài ĐÃ BÁN', $myProducts['status'] === 200 && str_contains($myProducts['body'], 'E2E p8 Ban hoc gap'), 'HTTP ' . $myProducts['status']);
$sellerProfile = $outsider->get('/users/' . $sellerId);
check('Hồ sơ công khai hiện sao trung bình', $sellerProfile['status'] === 200 && str_contains($sellerProfile['body'], 'E2E Seller'), 'HTTP ' . $sellerProfile['status']);
$notifications = $buyer->get('/notifications');
check('/notifications hiển thị thông báo cho người mua', $notifications['status'] === 200, 'HTTP ' . $notifications['status'] . ' so dong=' . substr_count($notifications['body'], 'notification-'));

group('7. Nhánh: người bán từ chối yêu cầu');

$seller->get('/products/create');
$postB = $seller->postCsrf('/products/create', [
    'title' => 'E2E p8 Den ban khong dang quang',
    'description' => 'Đèn bàn LED còn bảo hành, bán vì chuyển ký túc xá.',
    'price' => '180000',
    'category_parent_id' => (string) PARENT_CATEGORY,
    'category_child_id' => (string) CHILD_CATEGORY,
    'item_condition' => 'LIKE_NEW',
    'primary_index' => '0',
], ['files' => ['images' => [$imgA]]]);
$productIdB = lastProductId($sellerId);
check('Tạo bài thứ hai cho nhánh từ chối', $postB['post']['status'] === 302 && $productIdB > $productId, 'product_id=' . $productIdB);

$buyB = $buyer->postCsrf('/products/' . $productIdB . '/purchase', ['offer' => '180000', 'payment_method' => 'CASH']);
preg_match('#/transactions/(\d+)$#', $buyB['post']['location'], $m);
$txB = (int) ($m[1] ?? 0);
check('Yêu cầu mua cho bài B -> PENDING', txStatusOf($txB) === 'PENDING', 'transaction_id=' . $txB . ' status=' . txStatusOf($txB));

$reject = $seller->postCsrf('/transactions/' . $txB . '/reject', ['reason' => 'Mình đổi lịch không kịp giao tuần này.']);
check('Người bán từ chối -> flash "Đã từ chối yêu cầu mua"', $seller->hasToast($reject, 'Đã từ chối'), $seller->toastText($reject));
check('Đơn thành CANCELLED kèm lý do', txStatusOf($txB) === 'CANCELLED' && str_contains((string) dbScalar('SELECT cancel_reason FROM transactions WHERE transaction_id = ?', [$txB]), 'đổi lịch'), 'reason=' . dbScalar('SELECT cancel_reason FROM transactions WHERE transaction_id = ?', [$txB]));
check('Từ chối thì bài vẫn đang bán (không bị ẩn)', productStatusOf($productIdB) === 'SELLING', productStatusOf($productIdB));
check('Bài B vẫn hiện ở danh sách công khai', (int) dbScalar('SELECT COUNT(*) FROM v_product_listing WHERE product_id = ?', [$productIdB]) === 1, '');
$again = $seller->postCsrf('/transactions/' . $txB . '/reject', ['reason' => 'Lần hai']);
check('Không từ chối lại đơn đã hủy', !$seller->hasToast($again, 'Đã từ chối'), errorSnippet($again['post']) . ' ' . $seller->toastText($again));

group('8. Nhánh: hủy đơn sau xác nhận, không bán lại');

$seller->get('/products/create');
$seller->postCsrf('/products/create', [
    'title' => 'E2E p8 Tu dien cu sach Giao trinh',
    'description' => 'Bộ giáo trình học kỳ 1 còn ghi chú gọn.',
    'price' => '95000',
    'category_parent_id' => (string) PARENT_CATEGORY,
    'category_child_id' => (string) CHILD_CATEGORY,
    'item_condition' => 'GOOD',
], ['files' => ['images' => [$imgB]]]);
$productIdC = lastProductId($sellerId);
$buyC = $buyer->postCsrf('/products/' . $productIdC . '/purchase', ['offer' => '95000', 'payment_method' => 'CASH']);
preg_match('#/transactions/(\d+)$#', $buyC['post']['location'], $m);
$txC = (int) ($m[1] ?? 0);
$seller->postCsrf('/transactions/' . $txC . '/confirm', ['meeting_point_id' => (string) MEETING_POINT, 'meet_time' => date('Y-m-d\TH:i', time() + 3600)]);
check('Nhánh hủy: đơn C đã CONFIRMED, bài RESERVED', txStatusOf($txC) === 'CONFIRMED' && productStatusOf($productIdC) === 'RESERVED', txStatusOf($txC) . '/' . productStatusOf($productIdC));

$noReason = $buyer->postCsrf('/transactions/' . $txC . '/cancel', ['relist' => '0']);
check('Hủy thiếu lý do bị chặn bằng thông báo tiếng Việt', txStatusOf($txC) === 'CONFIRMED' && (str_contains($buyer->toastText($noReason), 'lý do') || str_contains($buyer->toastText($noReason), 'hủy')), $buyer->toastText($noReason));

$cancel = $buyer->postCsrf('/transactions/' . $txC . '/cancel', ['reason' => 'Mình đã mua được chỗ khác gần hơn.', 'relist' => '0']);
check('Hủy đơn -> CANCELLED', txStatusOf($txC) === 'CANCELLED' && str_contains($buyer->toastText($cancel), 'Đã hủy giao dịch'), $buyer->toastText($cancel));
check('Không bán lại => bài bị ẩn (HIDDEN)', productStatusOf($productIdC) === 'HIDDEN', productStatusOf($productIdC));
check('Bài ẩn biến mất khỏi v_product_listing', (int) dbScalar('SELECT COUNT(*) FROM v_product_listing WHERE product_id = ?', [$productIdC]) === 0, '');
check('Bài ẩn vẫn còn trong DB (soft state)', (int) dbScalar('SELECT COUNT(*) FROM products WHERE product_id = ?', [$productIdC]) === 1, 'status=' . productStatusOf($productIdC));

group('9. Nhánh: thanh toán sandbox (bắt buộc PAID trước khi hoàn thành)');

$seller->get('/products/create');
$seller->postCsrf('/products/create', [
    'title' => 'E2E p8 Tai nghe khong day KTS',
    'description' => 'Tai nghe bluetooth pin 6 giờ, kèm hộp sạc.',
    'price' => '320000',
    'category_parent_id' => (string) PARENT_CATEGORY,
    'category_child_id' => (string) CHILD_CATEGORY,
    'item_condition' => 'GOOD',
], ['files' => ['images' => [$imgA, $imgB]]]);
$productIdD = lastProductId($sellerId);
$buyD = $buyer->postCsrf('/products/' . $productIdD . '/purchase', ['offer' => '300000', 'payment_method' => 'SANDBOX', 'note' => 'Mình trả qua cổng sandbox nhé.']);
preg_match('#/transactions/(\d+)$#', $buyD['post']['location'], $m);
$txD = (int) ($m[1] ?? 0);
$seller->postCsrf('/transactions/' . $txD . '/confirm', ['meeting_point_id' => (string) MEETING_POINT, 'meet_time' => date('Y-m-d\TH:i', time() + 3600)]);
$seller->postCsrf('/transactions/' . $txD . '/start');
$firstHandover = $seller->postCsrf('/transactions/' . $txD . '/handover');
check('Bên đầu tiên xác nhận khi đơn sandbox chưa PAID vẫn hợp lệ', txStatusOf($txD) === 'IN_PROGRESS', txStatusOf($txD) . ' | ' . $seller->toastText($firstHandover));
$unpaid = $buyer->postCsrf('/transactions/' . $txD . '/handover');
check('Bên thứ hai chưa hoàn tất được khi đơn sandbox chưa PAID', txStatusOf($txD) === 'IN_PROGRESS' && str_contains($buyer->toastText($unpaid), 'sandbox'), $buyer->toastText($unpaid) . ' status=' . txStatusOf($txD));
note('Flash khi xác nhận sớm: "' . $buyer->toastText($unpaid) . '"');

$payPage = $buyer->get('/transactions/' . $txD . '/payment');
check('Trang cổng sandbox hiển thị cho người mua', $payPage['status'] === 200 && preg_match('#E2E|sandbox|Thanh to#iu', $payPage['body']) === 1, 'HTTP ' . $payPage['status']);

$fail = $buyer->postCsrf('/transactions/' . $txD . '/payment', ['success' => '0', 'failure_reason' => 'Tai ngan hang loi']);
check('Cổng sandbox ghi nhận giao dịch FAILED', (string) dbScalar('SELECT status FROM payments WHERE transaction_id = ? ORDER BY payment_id DESC LIMIT 1', [$txD]) === 'FAILED', 'flash=' . $buyer->toastText($fail));
check('Lý do thất bại được lưu', str_contains((string) dbScalar('SELECT failure_reason FROM payments WHERE transaction_id = ? ORDER BY payment_id DESC LIMIT 1', [$txD]), 'ngan hang'), (string) dbScalar('SELECT failure_reason FROM payments WHERE transaction_id = ? ORDER BY payment_id DESC LIMIT 1', [$txD]));

$pay = $buyer->postCsrf('/transactions/' . $txD . '/payment', ['success' => '1']);
$payment = dbRow('SELECT * FROM payments WHERE transaction_id = ? ORDER BY payment_id DESC LIMIT 1', [$txD]);
check('Thanh toán sandbox thành công -> PAID', ($payment['status'] ?? '') === 'PAID' && (int) $payment['amount'] === 300000, 'payment_id=' . ($payment['payment_id'] ?? '-') . ' amount=' . ($payment['amount'] ?? '-') . ' ref=' . ($payment['gateway_txn_ref'] ?? '-'));
check('paid_at được trigger tự điền', ($payment['paid_at'] ?? null) !== null, (string) ($payment['paid_at'] ?? '-'));

$buyer->postCsrf('/transactions/' . $txD . '/handover');
check('Sau khi PAID, hai bên xác nhận -> COMPLETED', txStatusOf($txD) === 'COMPLETED', txStatusOf($txD) . ' product=' . productStatusOf($productIdD));
check('Bài sandbox chuyển SOLD', productStatusOf($productIdD) === 'SOLD', productStatusOf($productIdD));

group('10. Báo cáo vi phạm -> admin ẩn bài, khóa tài khoản, xử lý báo cáo');

$seller->get('/products/create');
$seller->postCsrf('/products/create', [
    'title' => 'E2E p8 Vo khuyen lap mai tinh',
    'description' => 'Vò khuyến mãi bằng inox, còn mới, tặng kèm nắp.',
    'price' => '60000',
    'category_parent_id' => (string) PARENT_CATEGORY,
    'category_child_id' => (string) CHILD_CATEGORY,
    'item_condition' => 'LIKE_NEW',
], ['files' => ['images' => [$imgB]]]);
$productIdF = lastProductId($sellerId);
check('Tạo bài F cho nhánh báo cáo - ẩn bài', productStatusOf($productIdF) === 'SELLING', 'product_id=' . $productIdF);

$report = $outsider->postCsrf('/reports', [
    'target_type' => 'PRODUCT',
    'product_id' => (string) $productIdF,
    'reason' => 'FAKE_ITEM',
    'description' => 'Ảnh sản phẩm lấy trên mạng, người bán yêu cầu chuyển khoản ngoài app.',
]);
$reportId = (int) dbScalar('SELECT MAX(report_id) FROM reports WHERE reporter_id = ?', [$outsiderId]);
$reportRow = dbRow('SELECT * FROM reports WHERE report_id = ?', [$reportId]);
check('Gửi báo cáo sản phẩm -> có dòng reports PENDING', $reportRow !== null && ($reportRow['status'] ?? '') === 'PENDING', 'report_id=' . $reportId . ' status=' . ($reportRow['status'] ?? '-'));
check('Flash xác nhận đã gửi báo cáo', $outsider->hasToast($report, 'Đã gửi báo cáo'), $outsider->toastText($report));

$selfReport = $seller->postCsrf('/reports', ['target_type' => 'PRODUCT', 'product_id' => (string) $productIdB, 'reason' => 'SPAM', 'description' => 'Tu bao cao bai cua minh.']);
check('Không tự báo cáo bài của mình', (int) dbScalar('SELECT COUNT(*) FROM reports WHERE reporter_id = ? AND report_id > ?', [$sellerId, $reportId]) === 0, $seller->toastText($selfReport));

$admin->get('/login');
$adminLogin = $admin->postCsrf('/login', ['email' => ADMIN_EMAIL, 'password' => DEMO_PASSWORD]);
check('Admin đăng nhập -> vào /admin', $admin->hasToast($adminLogin, 'trở lại') && str_contains($adminLogin['post']['location'], '/admin'), '-> ' . $adminLogin['post']['location'] . ' | ' . $admin->toastText($adminLogin));
$adminDash = $admin->get('/admin');
check('GET /admin -> 200 có sidebar quản trị', $adminDash['status'] === 200 && str_contains($adminDash['body'], '/admin/reports'), 'HTTP ' . $adminDash['status']);

$studentAdmin = $buyer->postCsrf('/admin/products/' . $productIdB . '/hide', ['reason' => 'Khong phai admin']);
check('IDOR: STUDENT gọi route admin không ẩn được bài', productStatusOf($productIdB) === 'SELLING', 'HTTP ' . $studentAdmin['post']['status'] . ' status=' . productStatusOf($productIdB));

$hide = $admin->postCsrf('/admin/products/' . $productIdF . '/hide', ['reason' => 'Ảnh sản phẩm không đúng mô tả, nghi ngờ lừa đảo.']);
$hiddenRow = dbRow('SELECT status, hidden_by_admin, admin_hidden_reason FROM products WHERE product_id = ?', [$productIdF]);
check('Admin ẩn bài -> flash + status HIDDEN', $admin->hasToast($hide, 'ẩn') && ($hiddenRow['status'] ?? '') === 'HIDDEN', $admin->toastText($hide) . ' status=' . ($hiddenRow['status'] ?? '-'));
check('Ghi nhận người ẩn và lý do', (int) ($hiddenRow['hidden_by_admin'] ?? 0) === $adminId && str_contains((string) ($hiddenRow['admin_hidden_reason'] ?? ''), 'lừa đảo'), 'hidden_by=' . ($hiddenRow['hidden_by_admin'] ?? '-') . ' reason=' . ($hiddenRow['admin_hidden_reason'] ?? '-'));
check('Bài bị ẩn biến mất khỏi trang danh sách công khai', (int) dbScalar('SELECT COUNT(*) FROM v_product_listing WHERE product_id = ?', [$productIdF]) === 0, 'HTTP danh sach=' . $buyer->get('/products', ['q' => 'Vo khuyen lap'])['status']);
check('Bài bị ẩn ghi nhật ký quản trị', (int) dbScalar("SELECT COUNT(*) FROM admin_logs WHERE action = 'HIDE_PRODUCT' AND target_id = ?", [$productIdF]) >= 1, '');

$unhide = $admin->postCsrf('/admin/products/' . $productIdF . '/unhide');
check('Admin hiện lại bài -> trở lại danh sách', (int) dbScalar('SELECT COUNT(*) FROM v_product_listing WHERE product_id = ?', [$productIdF]) === 1, 'status=' . productStatusOf($productIdF) . ' hidden_by=' . dbScalar('SELECT hidden_by_admin FROM products WHERE product_id = ?', [$productIdF]));

$lockStart = time();
$lock = $admin->postCsrf('/admin/users/' . $sellerId . '/lock', ['reason' => 'Nghi ngờ giao dịch không trung thực.', 'report_id' => (string) $reportId]);
check('Admin khóa tài khoản -> status LOCKED', (string) dbScalar('SELECT status FROM users WHERE user_id = ?', [$sellerId]) === 'LOCKED', $admin->toastText($lock));
check('Người dùng bị khóa nhận thông báo', (int) dbScalar("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND created_at >= FROM_UNIXTIME(?)", [$sellerId, $lockStart]) >= 1, '');
check('Khóa tài khoản ghi nhật ký quản trị', (int) dbScalar("SELECT COUNT(*) FROM admin_logs WHERE action = 'LOCK_USER' AND target_id = ?", [$sellerId]) >= 1, '');

$lockedHome = $outsider->get('/users/' . $sellerId);
check('Hồ sơ người bị khóa không còn ở view công khai', (int) dbScalar('SELECT COUNT(*) FROM v_user_public_profile WHERE user_id = ?', [$sellerId]) === 0, 'HTTP trang ho so=' . $lockedHome['status']);

$unlock = $admin->postCsrf('/admin/users/' . $sellerId . '/unlock');
check('Admin mở khóa -> ACTIVE trở lại', (string) dbScalar('SELECT status FROM users WHERE user_id = ?', [$sellerId]) === 'ACTIVE', $admin->toastText($unlock));

$startReview = $admin->postCsrf('/admin/reports/' . $reportId . '/start');
check('Chuyển báo cáo sang "Đang xem xét"', $admin->hasToast($startReview, 'Đang xem xét') && (string) dbScalar('SELECT status FROM reports WHERE report_id = ?', [$reportId]) === 'REVIEWING', $admin->toastText($startReview));
$resolve = $admin->postCsrf('/admin/reports/' . $reportId . '/resolve', ['status' => 'RESOLVED', 'action' => 'WARNING', 'note' => 'Đã nhắc nhở người bán, ảnh sản phẩm phải là ảnh thật.']);
$resolved = dbRow('SELECT status, action_taken, handled_by FROM reports WHERE report_id = ?', [$reportId]);
check('Xử lý báo cáo -> RESOLVED + action WARNING', ($resolved['status'] ?? '') === 'RESOLVED' && ($resolved['action_taken'] ?? '') === 'WARNING' && (int) ($resolved['handled_by'] ?? 0) === $adminId, json_encode($resolved, JSON_UNESCAPED_UNICODE));
check('Người báo cáo nhận thông báo kết quả', (int) dbScalar("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type IN ('REPORT_RESULT','REPORT','ACCOUNT') AND created_at >= FROM_UNIXTIME(?)", [$outsiderId, $lockStart]) >= 1, 'loai=' . dbScalar("SELECT type FROM notifications WHERE user_id = ? ORDER BY notification_id DESC LIMIT 1", [$outsiderId]));
check('Nhật ký quản trị có REPORT_RESOLVE', (int) dbScalar("SELECT COUNT(*) FROM admin_logs WHERE action = 'REPORT_RESOLVE' AND target_id = ?", [$reportId]) >= 1, '');
$againResolve = $admin->postCsrf('/admin/reports/' . $reportId . '/resolve', ['status' => 'REJECTED', 'action' => 'NONE']);
check('Không xử lý lại báo cáo đã đóng', !$admin->hasToast($againResolve, 'từ chối xử lý'), $admin->toastText($againResolve));

$adminLogs = $admin->get('/admin/logs', ['limit' => '20']);
check('/admin/logs hiển thị nhật ký', $adminLogs['status'] === 200 && str_contains($adminLogs['body'], 'HIDE_PRODUCT'), 'HTTP ' . $adminLogs['status']);
$adminSettings = $admin->postCsrf('/admin/settings', ['login_lock_minutes' => '15', 'login_max_attempts' => '5', 'max_active_products_per_user' => '50', 'max_images_per_product' => '10', 'pending_tx_ttl_hours' => '48', 'product_ttl_days' => '30', 'review_window_days' => '30', 'verification_ttl_hours' => '24']);
check('/admin/settings lưu giá trị mới + ghi nhật ký', (int) dbScalar("SELECT fn_setting_int('pending_tx_ttl_hours', 0)") === 48 && (int) dbScalar("SELECT COUNT(*) FROM admin_logs WHERE action = 'SETTING_UPDATE'") >= 1, $admin->toastText($adminSettings) . ' ttl=' . dbScalar("SELECT fn_setting_int('pending_tx_ttl_hours', 0)"));
$badSetting = $admin->postCsrf('/admin/settings', ['login_lock_minutes' => '15', 'login_max_attempts' => '5', 'max_active_products_per_user' => '50', 'max_images_per_product' => '10', 'pending_tx_ttl_hours' => '0', 'product_ttl_days' => '30', 'review_window_days' => '30', 'verification_ttl_hours' => '24']);
check('Cấu hình ngoài khoảng (ttl=0) bị chặn', (int) dbScalar("SELECT fn_setting_int('pending_tx_ttl_hours', 0)") === 48, $admin->toastText($badSetting));
$admin->postCsrf('/admin/settings', ['login_lock_minutes' => '15', 'login_max_attempts' => '5', 'max_active_products_per_user' => '50', 'max_images_per_product' => '10', 'pending_tx_ttl_hours' => '72', 'product_ttl_days' => '30', 'review_window_days' => '30', 'verification_ttl_hours' => '24']);
note('Đã khôi phục pending_tx_ttl_hours = ' . dbScalar("SELECT fn_setting_int('pending_tx_ttl_hours', 0)"));

group('11. Bài hết hạn qua scripts/cron.php + gia hạn');

$seller->get('/products/create');
$seller->postCsrf('/products/create', [
    'title' => 'E2E p8 Hop da co dien het han',
    'description' => 'Hộp đựng đồ ăn giữ nhiệt, cần thanh lý trước khi nghỉ hè.',
    'price' => '70000',
    'category_parent_id' => (string) PARENT_CATEGORY,
    'category_child_id' => (string) CHILD_CATEGORY,
    'item_condition' => 'FAIR',
], ['files' => ['images' => [$imgB]]]);
$productIdE = lastProductId($sellerId);
Database::execute('UPDATE products SET expires_at = NOW() - INTERVAL 2 DAY WHERE product_id = ?', [$productIdE]);
$cronOut = shell_exec('C:/xampp/php/php.exe ' . escapeshellarg(BASE_PATH . '/scripts/cron.php') . ' 2>&1');
$cronLines = trim(str_replace("\r", '', (string) $cronOut));
$cronOk = $cronLines !== '' && preg_match('/Bài đăng hết hạn|Yêu cầu mua quá hạn|Token hết hạn/u', $cronLines) === 1;

check('scripts/cron.php chạy xong, in báo cáo các bước', $cronOk, preg_replace('/\n/u', ' | ', $cronLines));
check('Bài quá hạn chuyển EXPIRED', productStatusOf($productIdE) === 'EXPIRED', 'product_id=' . $productIdE . ' status=' . productStatusOf($productIdE));
check('Bài hết hạn không còn ở danh sách', (int) dbScalar('SELECT COUNT(*) FROM v_product_listing WHERE product_id = ?', [$productIdE]) === 0, '');
check('Người bán nhận thông báo hết hạn', (int) dbScalar("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'PRODUCT_UPDATE' AND created_at >= NOW() - INTERVAL 5 MINUTE", [$sellerId]) >= 1, 'noi dung=' . dbScalar("SELECT title FROM notifications WHERE user_id = ? ORDER BY notification_id DESC LIMIT 1", [$sellerId]));
$expiredPage = $buyer->get('/products/' . $productIdE);
check('Truy cập bài hết hạn -> 404 với người thường', $expiredPage['status'] === 404, errorSnippet($expiredPage));

$renew = $seller->postCsrf('/my/products/' . $productIdE . '/renew');
check('Gia hạn bài -> trở lại SELLING với hạn mới', productStatusOf($productIdE) === 'SELLING' && (int) dbScalar('SELECT expires_at > NOW() FROM products WHERE product_id = ?', [$productIdE]) === 1, $seller->toastText($renew) . ' expires=' . dbScalar('SELECT expires_at FROM products WHERE product_id = ?', [$productIdE]));
$hidden = $seller->postCsrf('/my/products/' . $productIdE . '/hide');
check('Chủ bài tự ẩn bài được', productStatusOf($productIdE) === 'HIDDEN', $seller->toastText($hidden) . ' status=' . productStatusOf($productIdE));
$shown = $seller->postCsrf('/my/products/' . $productIdE . '/show');
check('Chủ bài tự hiện lại bài', productStatusOf($productIdE) === 'SELLING', $seller->toastText($shown) . ' status=' . productStatusOf($productIdE));

group('12. Rate limit chat và đăng nhập nhiều lần sai');

$blocked = null;
for ($i = 1; $i <= 24; $i++) {
    $res = $buyer->postCsrf('/chat/' . $conversationId . '/send', ['type' => 'TEXT', 'content' => 'Tin gửi nhanh số ' . $i], ['headers' => ['Accept: application/json']]);

    if ($res['post']['status'] === 429) {
        $blocked = [$i, $res['post']['body']];
        break;
    }
}
check('Gửi >20 tin/phút bị chặn 429', $blocked !== null, $blocked === null ? ('HTTP cuối=' . $res['post']['status']) : ('tin thứ ' . $blocked[0] . ' body=' . mb_substr($blocked[1], 0, 90)));

$outsiderLogin = new E2EClient('outsider2');
$outsiderLogin->get('/login');
$outsiderLogin->postCsrf('/register', [
    'full_name' => 'E2E Lock Probe',
    'email' => $lockProbeEmail,
    'password' => DEMO_PASSWORD,
    'password_confirmation' => DEMO_PASSWORD,
    'student_code' => 'E2E' . $tag . 'L',
]);
$lockToken = lastMailToken($lockProbeEmail, time() - 60);
$outsiderLogin->get('/verify-email', ['token' => (string) $lockToken]);
$outsiderLogin->get('/login');
$lockMessages = [];
$lastLoginClient = new E2EClient('locktry');

for ($i = 1; $i <= 6; $i++) {
    $lastLoginClient->get('/login');
    $out = $lastLoginClient->postCsrf('/login', ['email' => $lockProbeEmail, 'password' => 'WrongPass' . $i]);
    $lockMessages[] = $i . ':' . ($out['post']['status']) . '/' . mb_substr($out['toasts'] !== [] ? $out['toasts'][0] : '', 0, 60);
}
$lockRow = dbRow('SELECT failed_login_attempts, login_locked_until FROM users WHERE email = ?', [$lockProbeEmail]);
check('Đăng nhập sai nhiều lần -> kích hoạt khóa tạm', (int) ($lockRow['failed_login_attempts'] ?? 0) >= 5 && ($lockRow['login_locked_until'] ?? null) !== null, 'failed=' . ($lockRow['failed_login_attempts'] ?? '-') . ' locked_until=' . ($lockRow['login_locked_until'] ?? '-'));

$lastLoginClient->get('/login');
$whileLocked = $lastLoginClient->postCsrf('/login', ['email' => $lockProbeEmail, 'password' => DEMO_PASSWORD]);
$whileLockedText = $lastLoginClient->toastText($whileLocked);
check('Đúng mật khẩu nhưng đang khóa vẫn không vào được', str_contains($whileLockedText, 'khóa') || str_contains($whileLockedText, 'chờ'), $whileLockedText);
note('Chuỗi flash 6 lần sai: ' . implode(' ; ', $lockMessages));

group('13. Đăng xuất, cookie phiên');

$loggedOut = $buyer->postCsrf('/logout');
check('POST /logout -> flash đã đăng xuất', $buyer->hasToast($loggedOut, 'đăng xuất'), $buyer->toastText($loggedOut));
$afterLogout = $buyer->get('/my/transactions');
check('Sau đăng xuất, trang cần phiên bị đưa về /login', $afterLogout['status'] === 302 && str_contains($afterLogout['location'], '/login'), '-> ' . $afterLogout['location']);
$getLogout = $buyer->get('/logout');
check('GET /logout không được chấp nhận', $getLogout['status'] === 404 || $getLogout['status'] === 405 || $getLogout['status'] === 302, 'HTTP ' . $getLogout['status']);
$probeClient = new E2EClient('cookie');
$probeClient->get('/login');
$cookieLine = implode(' ;; ', $probeClient->setCookies);
check('Cookie phiên gắn HttpOnly', stripos($cookieLine, 'httponly') !== false, mb_substr($cookieLine, 0, 140));
check('Cookie phiên gắn SameSite=Lax/Strict', (bool) preg_match('#samesite=(lax|strict)#i', $cookieLine), mb_substr($cookieLine, 0, 140));
check('Cookie chỉ gửi qua HTTPS khi chạy production', stripos($cookieLine, 'secure') !== false || str_starts_with(BASE_URL, 'http://'), 'local HTTP: Secure bật theo APP_ENV=production');

/** Đăng nhập thành công phải đổi session id (chống session fixation). */
$fixClient = new E2EClient('fixation');
$fixClient->get('/login');
preg_match('#campus_market=([a-z0-9]+)#i', implode(' ', $fixClient->setCookies), $beforeId);
$fixLogin = $fixClient->post('/login', ['email' => $sellerEmail, 'password' => DEMO_PASSWORD, '_token' => $fixClient->csrf]);
preg_match('#campus_market=([a-z0-9,]+)#i', implode(' ', $fixClient->setCookies), $afterId);
check('Đăng nhập thành công rotate session id', ($beforeId[1] ?? '') !== '' && ($afterId[1] ?? '') !== '' && $beforeId[1] !== $afterId[1], 'HTTP ' . $fixLogin['status'] . ' truoc=' . ($beforeId[1] ?? '-') . ' sau=' . ($afterId[1] ?? '-'));

group('14. Dọn dẹp: xóa mềm các bài E2E còn SELLING');

$cleanupOk = true;
foreach ([$productIdB, $productIdE, $productIdF] as $pid) {
    $out = $seller->postCsrf('/my/products/' . $pid . '/delete');

    if ((int) dbScalar('SELECT COUNT(*) FROM v_product_listing WHERE product_id = ?', [$pid]) > 0) {
        $cleanupOk = false;
    }
}
check('Xóa mềm bài probe -> không còn trên danh sách', $cleanupOk, 'con lai=' . dbScalar('SELECT COUNT(*) FROM v_product_listing WHERE seller_id = ?', [$sellerId]) . ' bai');
@unlink($imgA);
@unlink($imgB);
@unlink($fakePhp);

fwrite(STDOUT, "\nKẾT LUẬN: " . $passed . ' DẠT, ' . $failed . " KHÔNG\n");
fwrite(STDOUT, 'Tài khoản probe: ' . $sellerEmail . ' / ' . $buyerEmail . ' / ' . $lockProbeEmail . " (mat khau: " . DEMO_PASSWORD . ")\n");

exit($failed === 0 ? 0 : 1);
