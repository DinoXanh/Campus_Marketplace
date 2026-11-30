<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Env;
use App\Core\Handler;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;

define('BASE_PATH', dirname(__DIR__));
define('PUBLIC_PATH', __DIR__);

$composerAutoload = BASE_PATH . '/vendor/autoload.php';

if (is_file($composerAutoload)) {
    require_once $composerAutoload;
} else {
    require BASE_PATH . '/app/Core/autoloader.php';
}

require_once BASE_PATH . '/app/Core/helpers.php';

Env::load(BASE_PATH . '/.env');
date_default_timezone_set((string) config('app.timezone', 'Asia/Ho_Chi_Minh'));

error_reporting(E_ALL);
// Chi tiết lỗi chỉ ra màn hình khi APP_DEBUG=true; log luôn ghi đầy đủ
ini_set('display_errors', config('app.debug') ? '1' : '0');

$request = Request::capture();

Session::start($request->isSecure());
// Lấy user từ session và CALL sp_as_user để trigger/procedure biết người đang thao tác
Auth::boot();

$router = new Router();
require BASE_PATH . '/routes/web.php';

try {
    $response = $router->dispatch($request);
} catch (Throwable $e) {
    $response = Handler::render($e, $request);
}

$response->send();
