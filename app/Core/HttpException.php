<?php

namespace App\Core;

/**
 * Lỗi HTTP có mã trạng thái (403, 404, 405, 419, 500...) để Handler render trang lỗi.
 */
class HttpException extends \RuntimeException
{
    private int $status;

    public function __construct(int $status, string $message = '')
    {
        $this->status = $status;

        parent::__construct($message === '' ? self::defaultMessage($status) : $message, $status);
    }

    public function status(): int
    {
        return $this->status;
    }

    public static function defaultMessage(int $status): string
    {
        return match ($status) {
            400 => 'Yêu cầu không hợp lệ.',
            403 => 'Bạn không có quyền truy cập nội dung này.',
            404 => 'Không tìm thấy trang bạn yêu cầu.',
            405 => 'Phương thức không được hỗ trợ cho đường dẫn này.',
            419 => 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang và thử lại.',
            429 => 'Bạn thao tác quá nhanh, vui lòng thử lại sau.',
            default => 'Hệ thống đang gặp sự cố.',
        };
    }
}
