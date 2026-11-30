<?php

namespace App\Models;

use App\Core\BusinessException;
use App\Core\Database;
use App\Services\AdminAudit;

/**
 * Đọc cấu hình hệ thống trong bảng system_settings qua hàm fn_setting_int của DB
 * để PHP và thủ tục/nghiệp vụ luôn dùng chung một nguồn cấu hình.
 */
final class Setting
{
    /**
     * Tám khóa đang dùng, kèm ràng buộc khoảng giá trị cho form admin. Cột setting_value là JSON
     * (chk json_valid) nên mọi chỗ ghi phải dùng Setting::write, không ghi chuỗi số trần.
     *
     * @var array<string, array{label: string, min: int, max: int, unit: string}>
     */
    public const DEFINITIONS = [
        'login_lock_minutes' => ['label' => 'Số phút khóa tạm khi đăng nhập sai', 'min' => 1, 'max' => 1440, 'unit' => 'phút'],
        'login_max_attempts' => ['label' => 'Số lần đăng nhập sai liên tiếp', 'min' => 3, 'max' => 20, 'unit' => 'lần'],
        'max_active_products_per_user' => ['label' => 'Số bài đang hoạt động tối đa mỗi người', 'min' => 1, 'max' => 1000, 'unit' => 'bài'],
        'max_images_per_product' => ['label' => 'Số ảnh tối đa mỗi bài đăng', 'min' => 1, 'max' => 20, 'unit' => 'ảnh'],
        'pending_tx_ttl_hours' => ['label' => 'Thời gian chờ người bán xác nhận', 'min' => 1, 'max' => 720, 'unit' => 'giờ'],
        'product_ttl_days' => ['label' => 'Số ngày hiển thị của bài đăng', 'min' => 1, 'max' => 365, 'unit' => 'ngày'],
        'review_window_days' => ['label' => 'Số ngày được phép đánh giá sau giao dịch', 'min' => 1, 'max' => 180, 'unit' => 'ngày'],
        'verification_ttl_hours' => ['label' => 'Thời hạn mã xác minh / đặt lại mật khẩu', 'min' => 1, 'max' => 168, 'unit' => 'giờ'],
    ];

    public static function int(string $key, int $default = 0): int
    {
        return (int) Database::scalar('SELECT fn_setting_int(?, ?)', [$key, $default]);
    }

    /**
     * Toàn bộ cấu hình kèm mô tả đang lưu trong DB, xếp theo khóa.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        return Database::fetchAll(
            'SELECT setting_key, setting_value, description, updated_at
               FROM system_settings
              ORDER BY setting_key'
        );
    }

    /**
     * Ghi một cấu hình. Chỉ nhận số nguyên dương trong khoảng đã định nghĩa để không phá nghiệp vụ
     * (ví dụ đặt pending_tx_ttl_hours = 0 sẽ khiến cron hủy mọi đơn chờ).
     */
    public static function write(int $adminId, string $key, int $value, ?string $ip = null): void
    {
        $definition = self::DEFINITIONS[$key] ?? null;

        if ($definition === null) {
            throw new BusinessException('Khóa cấu hình không tồn tại: ' . $key);
        }

        if ($value < $definition['min'] || $value > $definition['max']) {
            throw new BusinessException(
                $definition['label'] . ' phải từ ' . $definition['min'] . ' đến ' . $definition['max'] . ' ' . $definition['unit'] . '.'
            );
        }

        $before = Database::fetch('SELECT setting_value FROM system_settings WHERE setting_key = ?', [$key]);

        if ($before === null) {
            Database::execute(
                'INSERT INTO system_settings (setting_key, setting_value, description) VALUES (?, ?, ?)',
                [$key, (string) json_encode($value), $definition['label']]
            );
        } else {
            Database::execute('UPDATE system_settings SET setting_value = ? WHERE setting_key = ?', [
                (string) json_encode($value),
                $key,
            ]);
        }

        AdminAudit::log($adminId, 'SETTING_UPDATE', 'SETTING', null, [
            'key' => $key,
            'before' => $before['setting_value'] ?? null,
            'after' => (string) json_encode($value),
        ], null, $ip);
    }
}
