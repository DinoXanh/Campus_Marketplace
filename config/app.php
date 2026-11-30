<?php

use App\Core\Env;

/**
 * Cấu hình ứng dụng, đọc từ biến môi trường / file .env.
 */
return [
    'name'     => Env::get('APP_NAME', 'Campus Marketplace'),
    'env'      => Env::get('APP_ENV', 'production'),
    'debug'    => Env::bool('APP_DEBUG', false),
    // Bảng/trang kiểm tra chỉ dành cho người phát triển. Tắt mặc định để site trông như bản
    // phát hành thật, dù APP_ENV vẫn là local.
    'dev_ui'   => Env::bool('APP_DEV_UI', false),
    // Để trống => ứng dụng tự suy ra đường dẫn gốc theo vị trí thực tế trong htdocs.
    'url'      => (string) Env::get('APP_URL', ''),
    'timezone' => Env::get('APP_TIMEZONE', 'Asia/Ho_Chi_Minh'),
    'per_page' => (int) Env::get('APP_PER_PAGE', '12'),
];
