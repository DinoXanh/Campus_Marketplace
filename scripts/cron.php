<?php

declare(strict_types=1);

/**
 * Tác vụ định kỳ (Giai đoạn 5) - chạy bằng Windows Task Scheduler hoặc cron.
 *
 * Ba công việc đều delegate cho thủ tục trong database/03_procedures.sql, script chỉ đọc số dòng
 * bị ảnh hưởng:
 *   sp_expire_products           bài SELLING quá expires_at -> EXPIRED + thông báo người bán
 *   sp_cancel_stale_transactions yêu cầu mua PENDING quá pending_tx_ttl_hours -> CANCELLED
 *   sp_purge_expired_tokens      dọn verification_tokens + refresh_tokens hết hạn
 *
 * Không bọc ADD TRANSACTION ở đây: mỗi thủ tục tự START TRANSACTION/COMMIT, và PDO đã bật
 * EMULATE_PREPARES=false nên nested transaction sẽ phá vỡ đếm SAVEPOINT.
 *
 * Cách chạy thủ công:
 *   C:/xampp/php/php.exe scripts/cron.php
 *
 * Log: storage/logs/app-YYYY-MM-DD.log (mức info cho mỗi tác vụ, error khi thủ tục raise 45000).
 */

use App\Core\Database;
use App\Core\Env;
use App\Core\Logger;

define('BASE_PATH', dirname(__DIR__));
define('PUBLIC_PATH', BASE_PATH . '/public');

require BASE_PATH . '/app/Core/autoloader.php';
require_once BASE_PATH . '/app/Core/helpers.php';

Env::load(BASE_PATH . '/.env');
date_default_timezone_set((string) config('app.timezone', 'Asia/Ho_Chi_Minh'));

/** @var array<int, array{procedure: string, label: string}> $jobs */
$jobs = [
    ['procedure' => 'sp_expire_products', 'label' => 'Bài đăng hết hạn'],
    ['procedure' => 'sp_cancel_stale_transactions', 'label' => 'Yêu cầu mua quá hạn phản hồi'],
    ['procedure' => 'sp_purge_expired_tokens', 'label' => 'Token hết hạn'],
];

$failed = false;

foreach ($jobs as $job) {
    $procedure = $job['procedure'];

    try {
        $count = (int) Database::callWithOut($procedure, [Database::OUT]);

        Logger::info('cron: ' . $procedure . ' -> ' . $count);
        echo $job['label'] . ': ' . $count . "\n";
    } catch (Throwable $e) {
        $failed = true;

        Logger::exception($e, ['job' => $procedure]);
        fwrite(STDERR, $job['label'] . ': LỖI - ' . $e->getMessage() . "\n");
    }
}

exit($failed ? 1 : 0);
