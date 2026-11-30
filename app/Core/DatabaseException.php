<?php

namespace App\Core;

/**
 * Lỗi hệ thống tầng dữ liệu (mất kết nối, câu sai cú pháp...). Không cho người dùng
 * thấy chi tiết kỹ thuật, chỉ ghi log và trả trang lỗi chung.
 */
class DatabaseException extends \RuntimeException
{
}
