<?php

use App\Core\Env;

/**
 * Cấu hình kết nối MySQL/MariaDB.
 * Database đã có sẵn: campus_marketplace (schema + trigger + stored procedure).
 */
return [
    'host'     => Env::get('DB_HOST', '127.0.0.1'),
    'port'     => (int) Env::get('DB_PORT', '3306'),
    'name'     => Env::get('DB_NAME', 'campus_marketplace'),
    'user'     => Env::get('DB_USER', 'root'),
    'pass'     => (string) Env::get('DB_PASS', ''),
    'charset'  => 'utf8mb4',
    // Mỗi kết nối đặt múi giờ +07:00 để NOW()/DATETIME trong trigger và procedure là đúng.
    'timezone' => '+07:00',
];
