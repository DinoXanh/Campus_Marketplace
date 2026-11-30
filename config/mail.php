<?php

use App\Core\Env;

/**
 * Cấu hình mail. MAIL_MAILER=log => ghi nội dung ra storage/logs để xem khi chạy local.
 */
return [
    'mailer'       => Env::get('MAIL_MAILER', 'log'),
    'host'         => Env::get('MAIL_HOST', 'localhost'),
    'port'         => (int) Env::get('MAIL_PORT', '587'),
    'username'     => Env::get('MAIL_USERNAME', ''),
    'password'     => (string) Env::get('MAIL_PASSWORD', ''),
    'encryption'   => Env::get('MAIL_ENCRYPTION', 'tls'),
    'from_address' => Env::get('MAIL_FROM_ADDRESS', 'no-reply@campus-marketplace.local'),
    'from_name'    => Env::get('MAIL_FROM_NAME', 'Campus Marketplace'),
];
