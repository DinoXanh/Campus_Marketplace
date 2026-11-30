<?php

namespace App\Models;

use App\Core\BusinessException;
use App\Core\Database;
use App\Services\AdminAudit;

/**
 * Điểm hẹn trong trường, dùng làm tọa độ tham chiếu khi sắp xếp "gần nhất", lọc theo khoảng cách
 * và chốt nơi giao dịch của một đơn.
 *
 * Đây là bảng danh mục tra cứu (không phải nghiệp vụ mua bán) nên đọc trực tiếp bằng SELECT.
 * Chỉ có một chỗ ghi: tạo điểm hẹn tự do mà người dùng bấm trên bản đồ, vì database không có
 * sp_* nào làm việc này. trg_meeting_points_bi vẫn giữ vai trò cuối - nó ép point_type về CUSTOM
 * khi is_suggested = 0 và chặn người không phải admin tạo/đặt cờ điểm gợi ý.
 */
final class MeetPoint
{
    /** ENUM point_type của bảng meeting_points. */
    public const TYPES = ['GATE', 'LIBRARY', 'CANTEEN', 'STUDENT_AREA', 'DORMITORY', 'OTHER', 'CUSTOM'];

    /** @var array<string, string> Nhãn tiếng Việt cho popup trên bản đồ và thẻ điểm hẹn. */
    public const TYPE_LABELS = [
        'GATE' => 'Cổng trường',
        'LIBRARY' => 'Thư viện',
        'CANTEEN' => 'Căn tin',
        'STUDENT_AREA' => 'Khu sinh hoạt',
        'DORMITORY' => 'Ký túc xá',
        'OTHER' => 'Địa điểm khác',
        'CUSTOM' => 'Điểm tự chọn',
    ];

    /** Điểm hẹn đang bật, ưu tiên điểm nhà trường gợi ý lên trước. */
    public static function suggested(): array
    {
        return Database::fetchAll(
            'SELECT point_id, name, address, latitude, longitude, point_type
               FROM meeting_points
              WHERE is_active = 1
              ORDER BY is_suggested DESC, name'
        );
    }

    /**
     * Điểm do trường gợi ý (is_suggested = 1) của một miền email, đủ cột cho marker và popup:
     * tên, mô tả, địa chỉ, loại và tọa độ.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function suggestedForDomain(int $domainId): array
    {
        return Database::fetchAll(
            'SELECT point_id, name, description, address, latitude, longitude, point_type
               FROM meeting_points
              WHERE is_active = 1 AND is_suggested = 1 AND (domain_id = ? OR domain_id IS NULL)
              ORDER BY point_id',
            [$domainId]
        );
    }

    /** @return array<string, mixed>|null */
    public static function find(int $pointId): ?array
    {
        return Database::fetch(
            'SELECT point_id, name, address, latitude, longitude
               FROM meeting_points
              WHERE point_id = ? AND is_active = 1',
            [$pointId]
        );
    }

    /** Một điểm hẹn còn bật, kèm cả mô tả và loại để hiển thị trên bản đồ. */
    public static function findFull(int $pointId): ?array
    {
        return Database::fetch(
            'SELECT point_id, name, description, address, latitude, longitude, point_type, is_suggested
               FROM meeting_points
              WHERE point_id = ? AND is_active = 1',
            [$pointId]
        );
    }

    /**
     * Tạo điểm hẹn tự do người dùng bấm trên bản đồ. is_suggested luôn 0 nên không ai dùng đường
     * này để dựng điểm "được trường gợi ý" trái phép.
     */
    public static function createCustom(int $userId, int $domainId, float $latitude, float $longitude): int
    {
        Database::execute(
            'INSERT INTO meeting_points (domain_id, created_by, name, description, latitude, longitude, point_type, is_suggested)
              VALUES (?, ?, ?, ?, ?, ?, ?, 0)',
            [
                $domainId > 0 ? $domainId : null,
                $userId,
                'Điểm hẹn tự chọn',
                'Vị trí do người dùng chọn trên bản đồ khi chốt giao dịch.',
                round($latitude, 6),
                round($longitude, 6),
                'CUSTOM',
            ]
        );

        return Database::lastInsertId();
    }

    /** Khoảng cách trái đất (mét) theo công thức Haversine - dùng để kiểm tra điểm tự do trong bán kính. */
    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $earthRadius * atan2(sqrt($a), sqrt(1 - $a));
    }

    // -----------------------------------------------------------------
    // Khu vực quản trị (Giai đoạn 7)
    // -----------------------------------------------------------------

    /** @return array<int, array<string, mixed>> mọi điểm hẹn, kèm tên trường và người tạo */
    public static function adminList(?int $domainId = null): array
    {
        $sql = 'SELECT m.point_id, m.domain_id, m.created_by, m.name, m.description, m.address,
                       m.latitude, m.longitude, m.point_type, m.is_suggested, m.is_active, m.created_at,
                       d.university_name, u.full_name AS creator_name,
                       (SELECT COUNT(*) FROM transactions t WHERE t.meeting_point_id = m.point_id) AS usage_count
                  FROM meeting_points m
                  LEFT JOIN university_domains d ON d.domain_id = m.domain_id
                  LEFT JOIN users u ON u.user_id = m.created_by';
        $bindings = [];

        if ($domainId !== null && $domainId > 0) {
            $sql .= ' WHERE m.domain_id = ?';
            $bindings[] = $domainId;
        }

        $sql .= ' ORDER BY m.is_suggested DESC, d.university_name, m.name, m.point_id';

        return Database::fetchAll($sql, $bindings);
    }

    /** @return array<string, mixed>|null không lọc is_active vì admin cần thấy cả điểm đang tắt */
    public static function findAny(int $pointId): ?array
    {
        return Database::fetch('SELECT * FROM meeting_points WHERE point_id = ?', [$pointId]);
    }

    /**
     * Thêm điểm hẹn do admin tạo. Trigger ép point_type = CUSTOM khi is_suggested = 0 và bắt buộc
     * điểm gợi ý phải thuộc một trường, nên ở đây chỉ cần truyền đúng @current_user_id (đã là admin).
     */
    public static function adminCreate(int $adminId, array $data, ?string $ip = null): int
    {
        $fields = self::fields($data);

        Database::execute(
            'INSERT INTO meeting_points (domain_id, created_by, name, description, address, latitude, longitude,
                                        map_place_id, point_type, is_suggested, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $fields['domain_id'],
                $adminId,
                $fields['name'],
                $fields['description'],
                $fields['address'],
                $fields['latitude'],
                $fields['longitude'],
                $fields['map_place_id'],
                $fields['point_type'],
                $fields['is_suggested'],
                $fields['is_active'],
            ]
        );

        $pointId = Database::lastInsertId();

        AdminAudit::log($adminId, 'MEETING_POINT_CREATE', 'MEETING_POINT', $pointId, [
            'name' => $fields['name'],
            'is_suggested' => $fields['is_suggested'],
        ], null, $ip);

        return $pointId;
    }

    public static function adminUpdate(int $adminId, int $pointId, array $data, ?string $ip = null): void
    {
        $fields = self::fields($data);

        Database::execute(
            'UPDATE meeting_points
                SET domain_id = ?, name = ?, description = ?, address = ?, latitude = ?, longitude = ?,
                    map_place_id = ?, point_type = ?, is_suggested = ?, is_active = ?
              WHERE point_id = ?',
            [
                $fields['domain_id'],
                $fields['name'],
                $fields['description'],
                $fields['address'],
                $fields['latitude'],
                $fields['longitude'],
                $fields['map_place_id'],
                $fields['point_type'],
                $fields['is_suggested'],
                $fields['is_active'],
                $pointId,
            ]
        );

        AdminAudit::log($adminId, 'MEETING_POINT_UPDATE', 'MEETING_POINT', $pointId, [
            'name' => $fields['name'],
            'is_active' => $fields['is_active'],
        ], null, $ip);
    }

    /** Điểm đã dùng làm nơi giao dịch thì không xóa, chỉ tắt, để lịch sử giao dịch còn tra được. */
    public static function adminDelete(int $adminId, int $pointId, ?string $ip = null): void
    {
        $row = self::findAny($pointId);

        if ($row === null) {
            throw new BusinessException('Điểm hẹn không tồn tại.');
        }

        $usage = (int) Database::scalar('SELECT COUNT(*) FROM transactions WHERE meeting_point_id = ?', [$pointId]);

        if ($usage > 0) {
            throw new BusinessException('Điểm hẹn đã dùng trong ' . $usage . ' giao dịch. Hãy tắt điểm thay vì xóa.');
        }

        Database::execute('DELETE FROM meeting_points WHERE point_id = ?', [$pointId]);

        AdminAudit::log($adminId, 'MEETING_POINT_DELETE', 'MEETING_POINT', $pointId, [
            'name' => (string) $row['name'],
        ], null, $ip);
    }

    /**
     * Chuẩn hóa dữ liệu form và áp sẵn hai quy tắc mà trigger sẽ chặn: điểm gợi ý phải thuộc trường,
     * is_suggested = 0 thì point_type bắt buộc là CUSTOM.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private static function fields(array $data): array
    {
        $latitude = round((float) ($data['latitude'] ?? 0), 6);
        $longitude = round((float) ($data['longitude'] ?? 0), 6);

        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            throw new BusinessException('Tọa độ ngoài phạm vi cho phép (vĩ độ -90..90, kinh độ -180..180).');
        }

        $suggested = !empty($data['is_suggested']) ? 1 : 0;
        $domainId = (int) ($data['domain_id'] ?? 0);

        if ($suggested === 1 && $domainId <= 0) {
            throw new BusinessException('Điểm hẹn gợi ý phải thuộc một trường. Hãy chọn trường trước.');
        }

        $type = $suggested === 1 && in_array($data['point_type'] ?? '', self::TYPES, true)
            ? (string) $data['point_type']
            : 'CUSTOM';

        $name = trim((string) ($data['name'] ?? ''));

        if ($name === '') {
            throw new BusinessException('Cần nhập tên điểm hẹn.');
        }

        return [
            'domain_id' => $domainId > 0 ? $domainId : null,
            'name' => $name,
            'description' => trim((string) ($data['description'] ?? '')) === '' ? null : trim((string) $data['description']),
            'address' => trim((string) ($data['address'] ?? '')) === '' ? null : trim((string) $data['address']),
            'latitude' => $latitude,
            'longitude' => $longitude,
            'map_place_id' => trim((string) ($data['map_place_id'] ?? '')) === '' ? null : trim((string) $data['map_place_id']),
            'point_type' => $type,
            'is_suggested' => $suggested,
            'is_active' => !empty($data['is_active']) ? 1 : 0,
        ];
    }
}
