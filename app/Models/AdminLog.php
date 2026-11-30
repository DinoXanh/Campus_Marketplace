<?php

namespace App\Models;

use App\Core\Database;

/**
 * Nhật ký quản trị (bảng admin_logs).
 *
 * Bảng này chỉ cho ghi thêm: trg_admin_logs_bu / trg_admin_logs_bd báo lỗi
 * "Nhật ký quản trị chỉ cho phép ghi thêm, không được sửa/xóa", nên model chỉ có đọc.
 * Việc ghi do chính các sp_admin_* thực hiện; riêng danh mục / tên miền / điểm hẹn / cấu hình
 * không có thủ tục riêng nên tầng Model gọi sp_admin_log sau khi ghi thành công.
 */
final class AdminLog
{
    /** @var array<string, string> Nhãn tiếng Việt cho ENUM action của admin_logs. */
    public const ACTION_LABELS = [
        'LOCK_USER' => 'Khóa tài khoản',
        'UNLOCK_USER' => 'Mở khóa tài khoản',
        'HIDE_PRODUCT' => 'Ẩn bài đăng',
        'UNHIDE_PRODUCT' => 'Hiện lại bài đăng',
        'DELETE_PRODUCT' => 'Xóa bài đăng',
        'REPORT_REVIEW' => 'Bắt đầu xem xét báo cáo',
        'REPORT_RESOLVE' => 'Kết luận báo cáo',
        'REPORT_REJECT' => 'Từ chối báo cáo',
        'CATEGORY_CREATE' => 'Thêm danh mục',
        'CATEGORY_UPDATE' => 'Sửa danh mục',
        'CATEGORY_DELETE' => 'Xóa danh mục',
        'DOMAIN_CREATE' => 'Thêm tên miền trường',
        'DOMAIN_UPDATE' => 'Sửa tên miền trường',
        'DOMAIN_DELETE' => 'Xóa tên miền trường',
        'MEETING_POINT_CREATE' => 'Thêm điểm hẹn',
        'MEETING_POINT_UPDATE' => 'Sửa điểm hẹn',
        'MEETING_POINT_DELETE' => 'Xóa điểm hẹn',
        'SETTING_UPDATE' => 'Đổi cấu hình hệ thống',
    ];

    /**
     * @param array<string, mixed> $filters admin_id, action, from, to
     * @return array<int, array<string, mixed>>
     */
    public static function page(array $filters, string $orderBy, int $limit, int $offset): array
    {
        [$where, $bindings] = self::where($filters);

        return Database::fetchAll(
            'SELECT l.log_id, l.admin_id, ua.full_name AS admin_name, l.action, l.target_type, l.target_id,
                    l.report_id, l.detail, l.ip_address, l.created_at
               FROM admin_logs l
               LEFT JOIN users ua ON ua.user_id = l.admin_id
               ' . $where . '
              ORDER BY ' . $orderBy . '
              LIMIT ? OFFSET ?',
            [...$bindings, $limit, $offset]
        );
    }

    /** @param array<string, mixed> $filters */
    public static function count(array $filters): int
    {
        [$where, $bindings] = self::where($filters);

        return (int) Database::scalar('SELECT COUNT(*) AS c FROM admin_logs l LEFT JOIN users ua ON ua.user_id = l.admin_id ' . $where, $bindings);
    }

    /**
     * Diễn giải cột detail JSON thành chuỗi ngắn để nhét vào bảng; không hiển thị ô JSON thô.
     *
     * @param array<string, mixed> $row
     */
    public static function detailText(array $row): string
    {
        $decoded = json_decode((string) ($row['detail'] ?? '{}'), true);

        if (!is_array($decoded) || $decoded === []) {
            return '';
        }

        $parts = [];

        foreach ($decoded as $key => $value) {
            if (!is_scalar($value) || $value === null || $value === '') {
                continue;
            }

            $parts[] = $key . '=' . mb_substr((string) $value, 0, 120);
        }

        return implode(', ', $parts);
    }

    /** Danh sách admin từng ghi nhật ký, dùng cho bộ lọc. @return array<int, array<string, mixed>> */
    public static function actors(): array
    {
        return Database::fetchAll(
            'SELECT l.admin_id, u.full_name AS admin_name
               FROM admin_logs l
               LEFT JOIN users u ON u.user_id = l.admin_id
              WHERE l.admin_id IS NOT NULL
              GROUP BY l.admin_id, u.full_name
              ORDER BY MAX(l.created_at) DESC'
        );
    }

    /** @return array<int, array<string, mixed>> mọi dòng nhật ký trỏ về một báo cáo */
    public static function forReport(int $reportId): array
    {
        return Database::fetchAll(
            'SELECT l.log_id, l.admin_id, ua.full_name AS admin_name, l.action, l.target_type, l.target_id,
                    l.detail, l.ip_address, l.created_at
               FROM admin_logs l
               LEFT JOIN users ua ON ua.user_id = l.admin_id
              WHERE l.report_id = ?
              ORDER BY l.log_id DESC
              LIMIT 200',
            [$reportId]
        );
    }

    /** @return array<int, array<string, mixed>> nhật ký tác động lên một đối tượng cụ thể */
    public static function forTarget(string $targetType, int $targetId, int $limit = 20): array
    {
        return Database::fetchAll(
            'SELECT l.log_id, l.admin_id, ua.full_name AS admin_name, l.action, l.target_type, l.target_id,
                    l.report_id, l.detail, l.ip_address, l.created_at
               FROM admin_logs l
               LEFT JOIN users ua ON ua.user_id = l.admin_id
              WHERE l.target_type = ? AND l.target_id = ?
              ORDER BY l.log_id DESC
              LIMIT ?',
            [$targetType, $targetId, $limit]
        );
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: array<int, mixed>}
     */
    private static function where(array $filters): array    {
        $conditions = [];
        $bindings = [];

        if (($filters['admin'] ?? '') !== '' && isset($filters['admin'])) {
            $conditions[] = 'l.admin_id = ?';
            $bindings[] = (int) $filters['admin'];
        }

        if (isset(self::ACTION_LABELS[$filters['action'] ?? ''])) {
            $conditions[] = 'l.action = ?';
            $bindings[] = (string) $filters['action'];
        }

        if (trim((string) ($filters['from'] ?? '')) !== '') {
            $conditions[] = 'l.created_at >= ?';
            $bindings[] = trim((string) $filters['from']) . ' 00:00:00';
        }

        if (trim((string) ($filters['to'] ?? '')) !== '') {
            $conditions[] = 'l.created_at <= ?';
            $bindings[] = trim((string) $filters['to']) . ' 23:59:59';
        }

        return [$conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions), $bindings];
    }
}
