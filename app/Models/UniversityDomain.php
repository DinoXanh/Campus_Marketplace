<?php

namespace App\Models;

use App\Core\BusinessException;
use App\Core\Database;
use App\Services\AdminAudit;

/**
 * Tên miền email trường được phép đăng ký. Trigger trg_users_bi vẫn kiểm tra lại ở tầng DB,
 * model này chỉ dùng để báo lỗi thân thiện trước khi ghi.
 */
final class UniversityDomain
{
    /** @return array<int, array<string, mixed>> */
    public static function active(): array
    {
        return Database::fetchAll(
            'SELECT domain_id, university_name, short_name, email_domain
               FROM university_domains
              WHERE is_active = 1
              ORDER BY university_name'
        );
    }

    /** @return array<string, mixed>|null */
    public static function findByEmail(string $email): ?array
    {
        $domain = self::extractDomain($email);

        if ($domain === '') {
            return null;
        }

        return Database::fetch(
            'SELECT domain_id, university_name, short_name, email_domain, is_active
               FROM university_domains
              WHERE LOWER(email_domain) = LOWER(?) AND is_active = 1',
            [$domain]
        );
    }

    /** Phần sau dấu @ của email, đã bỏ khoảng trắng thừa. */
    public static function extractDomain(string $email): string
    {
        $at = strrpos($email, '@');

        return $at === false ? '' : strtolower(trim(substr($email, $at + 1)));
    }

    /**
     * Tâm bản đồ và mức zoom mặc định của trường, dùng làm điểm giữa khi mở trang chọn điểm hẹn.
     * Trường chưa nhập tọa độ (NULL) thì trả null để view bỏ qua bản đồ, chỉ còn danh sách gợi ý.
     *
     * @return array<string, mixed>|null
     */
    public static function campus(?int $domainId): ?array
    {
        if ($domainId === null || $domainId <= 0) {
            return null;
        }

        $row = Database::fetch(
            'SELECT domain_id, university_name, short_name, campus_latitude, campus_longitude, default_map_zoom
               FROM university_domains
              WHERE domain_id = ?',
            [$domainId]
        );

        return $row === null || $row['campus_latitude'] === null || $row['campus_longitude'] === null ? null : $row;
    }

    // -----------------------------------------------------------------
    // Khu vực quản trị (Giai đoạn 7)
    // -----------------------------------------------------------------

    /** @return array<int, array<string, mixed>> kèm số tài khoản và số điểm hẹn thuộc trường */
    public static function adminList(): array
    {
        return Database::fetchAll(
            'SELECT d.domain_id, d.university_name, d.short_name, d.email_domain, d.campus_latitude,
                    d.campus_longitude, d.default_map_zoom, d.is_active, d.created_at,
                    (SELECT COUNT(*) FROM users u WHERE u.domain_id = d.domain_id) AS user_count,
                    (SELECT COUNT(*) FROM meeting_points m WHERE m.domain_id = d.domain_id) AS point_count
               FROM university_domains d
              ORDER BY d.university_name'
        );
    }

    /** @return array<string, mixed>|null */
    public static function find(int $domainId): ?array
    {
        return Database::fetch('SELECT * FROM university_domains WHERE domain_id = ?', [$domainId]);
    }

    public static function create(int $adminId, array $data, ?string $ip = null): int
    {
        Database::execute(
            'INSERT INTO university_domains (university_name, short_name, email_domain, campus_latitude,
                                            campus_longitude, default_map_zoom, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            self::values($data)
        );

        $domainId = Database::lastInsertId();

        AdminAudit::log($adminId, 'DOMAIN_CREATE', 'DOMAIN', $domainId, [
            'email_domain' => (string) $data['email_domain'],
        ], null, $ip);

        return $domainId;
    }

    public static function update(int $adminId, int $domainId, array $data, ?string $ip = null): void
    {
        Database::execute(
            'UPDATE university_domains
                SET university_name = ?, short_name = ?, email_domain = ?, campus_latitude = ?,
                    campus_longitude = ?, default_map_zoom = ?, is_active = ?
              WHERE domain_id = ?',
            array_merge(self::values($data), [$domainId])
        );

        AdminAudit::log($adminId, 'DOMAIN_UPDATE', 'DOMAIN', $domainId, [
            'email_domain' => (string) $data['email_domain'],
            'is_active' => !empty($data['is_active']) ? 1 : 0,
        ], null, $ip);
    }

    /**
     * Xóa trường. fk_mp_domain là ON DELETE CASCADE nên điểm hẹn sẽ mất theo: bắt buộc admin
     * chuyển hoặc xóa điểm hẹn trước, tránh mất dữ liệu chỉ vì gõ nhầm id.
     */
    public static function delete(int $adminId, int $domainId, ?string $ip = null): void
    {
        $row = self::find($domainId);

        if ($row === null) {
            throw new BusinessException('Trường không tồn tại.');
        }

        $userCount = (int) Database::scalar('SELECT COUNT(*) FROM users WHERE domain_id = ?', [$domainId]);

        if ($userCount > 0) {
            throw new BusinessException('Còn ' . $userCount . ' tài khoản thuộc trường này (FK RESTRICT), không thể xóa. Hãy tắt trường thay vì xóa.');
        }

        $pointCount = (int) Database::scalar('SELECT COUNT(*) FROM meeting_points WHERE domain_id = ?', [$domainId]);

        if ($pointCount > 0) {
            throw new BusinessException('Còn ' . $pointCount . ' điểm hẹn gắn với trường; xóa trường sẽ xóa luôn điểm hẹn. Hãy xóa điểm hẹn trước.');
        }

        Database::execute('DELETE FROM university_domains WHERE domain_id = ?', [$domainId]);

        AdminAudit::log($adminId, 'DOMAIN_DELETE', 'DOMAIN', $domainId, [
            'email_domain' => (string) $row['email_domain'],
        ], null, $ip);
    }

    /**
     * Thứ tự cột trùng với lệnh INSERT/UPDATE ở trên; tọa độ phải vào cả cặp hoặc không (chk_domain_coords).
     *
     * @return array<int, mixed>
     */
    private static function values(array $data): array
    {
        $latitude = ($data['campus_latitude'] ?? '') === '' ? null : round((float) $data['campus_latitude'], 6);
        $longitude = ($data['campus_longitude'] ?? '') === '' ? null : round((float) $data['campus_longitude'], 6);

        if (($latitude === null) !== ($longitude === null)) {
            throw new BusinessException('Phải nhập đủ cả vĩ độ và kinh độ, hoặc để trống cả hai.');
        }

        return [
            (string) $data['university_name'],
            ($data['short_name'] ?? '') === '' ? null : (string) $data['short_name'],
            strtolower(trim((string) $data['email_domain'])),
            $latitude,
            $longitude,
            max(1, min(21, (int) ($data['default_map_zoom'] ?? 16))),
            !empty($data['is_active']) ? 1 : 0,
        ];
    }
}
