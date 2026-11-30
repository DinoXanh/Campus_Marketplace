<?php

namespace App\Services;

use App\Core\BusinessException;
use App\Models\Transaction;

/**
 * Chuẩn hóa dữ liệu người dùng nhập vào các form của Giai đoạn 5 (giá đề nghị, giờ hẹn,
 * phương thức thanh toán, điểm hẹn) trước khi đưa vào sp_*.
 *
 * Nguyên tắc: chỉ định dạng hình thức mới kiểm ở app; quyền và máy trạng thái để DB quyết,
 * nên đây không phải lớp bảo mật.
 */
final class TransactionForm
{
    /**
     * "1.500.000", "1,500,000" hoặc "1500000" -> 1500000; để trống -> null (nghĩa là giữ giá hiện tại
     * hoặc mua đúng giá niêm yết). Chuỗi sai định dạng hoặc vượt khung DECIMAL(12,0) bị từ chối.
     */
    public static function price(?string $raw, string $label = 'giá'): ?int
    {
        $text = str_replace(' ', '', trim((string) $raw));

        if ($text === '') {
            return null;
        }

        if (preg_match('/^\d{1,3}([.,]\d{3})*$/', $text) !== 1 && preg_match('/^\d{1,12}$/', $text) !== 1) {
            throw new BusinessException('Định dạng ' . $label . ' không hợp lệ, hãy nhập kiểu 1.500.000.');
        }

        $value = (int) preg_replace('/[^0-9]/', '', $text);

        if ($value <= 0 || $value > 999999999999) {
            throw new BusinessException('Giá không hợp lệ, phải lớn hơn 0 và dưới 999.999.999.999 ₫.');
        }

        return $value;
    }

    /**
     * Input type="datetime-local" ("2026-11-25T18:00") hoặc chuỗi "2026-11-25 18:00" -> DATETIME
     * chuẩn "2026-11-25 18:00:00". Để trống trả null để thủ tục giữ nguyên giờ hẹn cũ.
     */
    public static function meetTime(?string $raw): ?string
    {
        $text = trim((string) $raw);

        if ($text === '') {
            return null;
        }

        $timestamp = strtotime(str_replace('T', ' ', $text));

        if ($timestamp === false) {
            throw new BusinessException('Giờ hẹn không hợp lệ, hãy chọn ngày và giờ trên form.');
        }

        return date('Y-m-d H:i:00', $timestamp);
    }

    /** ENUM payment_method; giá trị lạ bị từ chối thay vì âm thầm chuyển về CASH. */
    public static function method(?string $raw, bool $keepWhenEmpty = false): ?string
    {
        $text = strtoupper(trim((string) $raw));

        if ($text === '') {
            if ($keepWhenEmpty) {
                return null;
            }

            return 'CASH';
        }

        if (!in_array($text, Transaction::METHODS, true)) {
            throw new BusinessException('Phương thức thanh toán không tồn tại.');
        }

        return $text;
    }

    /** point_id từ select/hidden input; số 0 hoặc rỗng nghĩa là chưa chọn (giữ điểm hẹn hiện có). */
    public static function pointId(mixed $raw): ?int
    {
        $value = is_numeric($raw) ? (int) $raw : 0;

        return $value > 0 ? $value : null;
    }

    /** Cờ "bán lại" của modal hủy: chỉ nhận đúng giá trị 1, mọi giá trị khác (kể cả thiếu) là không bán lại. */
    public static function relist(mixed $raw): bool
    {
        return (string) $raw === '1';
    }
}
