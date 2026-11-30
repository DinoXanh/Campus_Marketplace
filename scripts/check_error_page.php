<?php

declare(strict_types=1);

/**
 * In trang lỗi mà Handler sinh ra cho một exception hệ thống, để so sánh nội dung khi
 * APP_DEBUG=true và APP_DEBUG=false. Env::get() ưu tiên biến môi trường thật nên chạy:
 *
 *   php scripts/check_error_page.php            -> dùng .env
 *   APP_DEBUG=0 php scripts/check_error_page.php -> giả lập production
 *
 * Không ghi gì vào database.
 */

define('BASE_PATH', dirname(__DIR__));
define('PUBLIC_PATH', BASE_PATH . '/public');

require BASE_PATH . '/app/Core/autoloader.php';
require BASE_PATH . '/app/Core/helpers.php';

use App\Core\Env;
use App\Core\Handler;
use App\Core\Request;
use App\Core\Session;

Env::load(BASE_PATH . '/.env');
date_default_timezone_set((string) config('app.timezone', 'Asia/Ho_Chi_Minh'));

$_GET = [];
$_POST = [];
$_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/products', 'QUERY_STRING' => '', 'HTTP_ACCEPT' => 'text/html', 'SERVER_NAME' => 'localhost', 'HTTPS' => '0'];
$_COOKIE = [];

$request = Request::capture();
Session::start(false);

$exception = new RuntimeException('Lỗi mô phỏng: truy vấn thất bại ở file bí mật của server');
$response = Handler::render($exception, $request);
$html = $response->getContent();

$leaks = [
    'duong dan file' => str_contains($html, BASE_PATH),
    'ten file nguon' => str_contains($html, 'Handler.php') || str_contains($html, 'app/Core'),
    'thong bao goc' => str_contains($html, 'Lỗi mô phỏng'),
];

echo 'APP_ENV=' . config('app.env') . ' APP_DEBUG=' . (config('app.debug') ? 'true' : 'false') . "\n";
echo 'status=' . $response->getStatus() . "\n";
echo 'do_dai_noi_dung=' . strlen($html) . "\n";

foreach ($leaks as $label => $hit) {
    echo 'lo_' . $label . '=' . ($hit ? 'CO' : 'KHONG') . "\n";
}

foreach (['Content-Security-Policy', 'X-Frame-Options', 'X-Content-Type-Options', 'Referrer-Policy', 'Cache-Control'] as $header) {
    $value = $response->getHeaders()[$header] ?? '(thiếu)';
    echo $header . ': ' . (strlen($value) > 90 ? substr($value, 0, 90) . '…' : $value) . "\n";
}
