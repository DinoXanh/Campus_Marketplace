<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Ghi nhật ký quản trị.
 *
 * admin_logs có trigger chặn UPDATE/DELETE và chặn INSERT bởi người không phải admin, còn
 * sp_admin_log chỉ INSERT thuần nên bắt buộc phải gọi khi phiên DB đang là admin (Auth::boot
 * đã CALL sp_as_user ở đầu request).
 *
 * Các thủ tục sp_admin_* (khóa/ẩn/xử lý báo cáo) đã tự ghi log bên trong, vì vậy lớp này chỉ
 * dùng cho những bảng chưa có thủ tục admin: categories, university_domains, meeting_points,
 * system_settings.
 */
final class AdminAudit
{
    /**
     * @param array<string, mixed>|null $detail lưu thành JSON vào cột detail
     */
    public static function log(
        int $adminId,
        string $action,
        string $targetType,
        ?int $targetId,
        ?array $detail = null,
        ?int $reportId = null,
        ?string $ip = null
    ): void {
        Database::call('sp_admin_log', [
            $adminId,
            $action,
            $targetType,
            $targetId,
            $detail === null ? null : json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $reportId,
            $ip,
        ]);
    }
}
