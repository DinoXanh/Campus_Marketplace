<?php

namespace App\Core;

/**
 * Lỗi nghiệp vụ: do stored procedure/trigger raisel (SQLSTATE 45000) hoặc do kiểm tra
 * phân quyền trong Model. Thông báo luôn bằng tiếng Việt và hiển thị trực tiếp cho người dùng.
 */
class BusinessException extends \RuntimeException
{
    public function __construct(string $message = 'Yêu cầu không hợp lệ.')
    {
        parent::__construct($message, 422);
    }
}
