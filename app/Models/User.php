<?php

namespace App\Models;

use App\Core\Database;

/**
 * Model tài khoản.
 *
 * Ghi chú nghiệp vụ: database không cung cấp thủ tục sp_* cho việc tạo tài khoản và sửa hồ sơ
 * (chỉ có sp_verify_email / sp_reset_password / sp_login_failed / sp_login_success /
 * sp_create_verification_token), nên các INSERT/UPDATE ở đây dùng prepared statement và vẫn
 * đi qua đầy đủ trigger trg_users_bi / trg_users_bu / trg_users_au của bảng users.
 */
final class User
{
    /** @return array<string, mixed>|null Bản ghi đầy đủ, chỉ dùng trong luồng xác thực (có password_hash). */
    public static function findByEmail(string $email): ?array
    {
        return Database::fetch(
            'SELECT user_id, domain_id, email, password_hash, full_name, student_code, faculty, phone,
                    avatar_url, bio, role, status, email_verified_at, failed_login_attempts,
                    login_locked_until, locked_at, locked_reason, last_login_at, rating_avg, rating_count, created_at
               FROM users
              WHERE email = ?',
            [$email]
        );
    }

    /** @return array<string, mixed>|null */
    public static function findById(int $userId): ?array
    {
        return Database::fetch(
            'SELECT u.user_id, u.domain_id, u.email, u.full_name, u.student_code, u.faculty, u.phone,
                    u.avatar_url, u.bio, u.role, u.status, u.email_verified_at, u.last_login_at,
                    u.rating_avg, u.rating_count, u.created_at, d.university_name, d.email_domain
               FROM users u
               LEFT JOIN university_domains d ON d.domain_id = u.domain_id
              WHERE u.user_id = ?',
            [$userId]
        );
    }

    /** Hash mật khẩu hiện hành, chỉ dùng để đối chiếu mật khẩu cũ khi đổi mật khẩu. */
    public static function passwordHash(int $userId): string
    {
        return (string) Database::scalar('SELECT password_hash FROM users WHERE user_id = ?', [$userId]);
    }

    public static function emailExists(string $email): bool
    {
        return (int) Database::scalar('SELECT COUNT(*) FROM users WHERE email = ?', [$email]) > 0;
    }

    /**
     * Hồ sơ công khai (view v_user_public_profile chỉ chứa tài khoản ACTIVE).
     *
     * @return array<string, mixed>|null
     */
    public static function publicProfile(int $userId): ?array
    {
        return Database::fetch(
            'SELECT user_id, full_name, avatar_url, bio, faculty, university_name, rating_avg, rating_count,
                    member_since, selling_count, sold_count, bought_count, follower_count
               FROM v_user_public_profile
              WHERE user_id = ?',
            [$userId]
        );
    }

    /**
     * Tạo tài khoản mới ở trạng thái UNVERIFIED.
     *
     * @param array<string, mixed> $data domain_id, email, password_hash, full_name, student_code, faculty, phone
     * @return int user_id vừa tạo
     */
    public static function register(array $data): int
    {
        Database::execute(
            'INSERT INTO users (domain_id, email, password_hash, full_name, student_code, faculty, phone, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, \'UNVERIFIED\')',
            [
                (int) $data['domain_id'],
                (string) $data['email'],
                (string) $data['password_hash'],
                (string) $data['full_name'],
                $data['student_code'] ?? null,
                $data['faculty'] ?? null,
                $data['phone'] ?? null,
            ]
        );

        return Database::lastInsertId();
    }

    /** @param array<string, mixed> $data full_name, phone: những trường người dùng được tự sửa */
    public static function updateProfile(int $userId, array $data): void
    {
        Database::execute(
            'UPDATE users SET full_name = ?, phone = ? WHERE user_id = ?',
            [
                (string) $data['full_name'],
                $data['phone'] ?? null,
                $userId,
            ]
        );
    }

    public static function updateAvatar(int $userId, ?string $avatarUrl): void
    {
        Database::execute('UPDATE users SET avatar_url = ? WHERE user_id = ?', [$avatarUrl, $userId]);
    }

    /** Đổi mật khẩu khi người dùng còn đăng nhập và đã xác nhận mật khẩu cũ. */
    public static function updatePasswordHash(int $userId, string $passwordHash): void
    {
        Database::execute('UPDATE users SET password_hash = ? WHERE user_id = ?', [$passwordHash, $userId]);
    }

    // -----------------------------------------------------------------
    // Khu vực quản trị (Giai đoạn 7)
    // -----------------------------------------------------------------

    public const ROLES = ['STUDENT', 'ADMIN'];
    public const STATUS_LABELS = [
        'ACTIVE' => 'Đang hoạt động',
        'UNVERIFIED' => 'Chưa xác minh email',
        'LOCKED' => 'Bị khóa',
    ];

    public const STATUS_BADGES = [
        'ACTIVE' => 'badge-success',
        'UNVERIFIED' => 'badge-warning',
        'LOCKED' => 'badge-danger',
    ];

    public const ROLE_LABELS = [
        'STUDENT' => 'Sinh viên',
        'ADMIN' => 'Quản trị viên',
    ];

    /**
     * Danh sách tài khoản cho /admin/users.
     *
     * $filters: q (từ khóa), status, role, domain. $orderBy đến từ AdminGrid nên đã qua whitelist,
     * không phải chuỗi nối từ request.
     *
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public static function adminPage(array $filters, string $orderBy, int $limit, int $offset): array
    {
        [$where, $bindings] = self::adminWhere($filters);
        $bindings[] = $limit;
        $bindings[] = $offset;

        return Database::fetchAll(
            'SELECT u.user_id, u.email, u.full_name, u.student_code, u.faculty, u.phone, u.avatar_url,
                    u.role, u.status, u.email_verified_at, u.last_login_at, u.rating_avg, u.rating_count,
                    u.locked_at, u.locked_reason, u.created_at, u.domain_id, d.university_name,
                    (SELECT COUNT(*) FROM products p WHERE p.seller_id = u.user_id AND p.deleted_at IS NULL) AS product_count,
                    (SELECT COUNT(*) FROM transactions t WHERE t.buyer_id = u.user_id OR t.seller_id = u.user_id) AS transaction_count
               FROM users u
               LEFT JOIN university_domains d ON d.domain_id = u.domain_id
               ' . $where . '
              ORDER BY ' . $orderBy . '
              LIMIT ? OFFSET ?',
            $bindings
        );
    }

    /** @param array<string, mixed> $filters */
    public static function adminCount(array $filters): int
    {
        [$where, $bindings] = self::adminWhere($filters);

        return (int) Database::scalar('SELECT COUNT(*) FROM users u ' . $where, $bindings);
    }

    /** Số tài khoản theo từng trạng thái, hiển thị trên chip lọc. @return array<string, int> */
    public static function adminStatusCounts(): array
    {
        $rows = Database::fetchAll('SELECT status, COUNT(*) AS total FROM users GROUP BY status');
        $counts = array_fill_keys(array_keys(self::STATUS_LABELS), 0);

        foreach ($rows as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }

        $counts['ALL'] = array_sum($counts);

        return $counts;
    }

    /**
     * Khóa tài khoản qua sp_admin_lock_user.
     *
     * Thủ tục tự kiểm tra "không tự khóa mình", "không khóa admin khác", bắt buộc lý do, tự gửi
     * thông báo ACCOUNT_LOCKED và ghi admin_logs. Lý do trả về nguyên văn tiếng Việt nên đưa thẳng
     * cho flash.
     */
    public static function lock(int $adminId, int $userId, string $reason, ?int $reportId = null): void
    {
        Database::call('sp_admin_lock_user', [$adminId, $userId, $reason, $reportId]);
    }

    /** Mở khóa + đăng lại các bài bị ẩn vì tài khoản khóa (sp_admin_unlock_user). */
    public static function unlock(int $adminId, int $userId): void
    {
        Database::call('sp_admin_unlock_user', [$adminId, $userId]);
    }

    /**
     * @return array{0: string, 1: array<int, mixed>}
     */
    private static function adminWhere(array $filters): array
    {
        $where = 'WHERE 1 = 1';
        $bindings = [];

        $keyword = trim((string) ($filters['q'] ?? ''));

        if ($keyword !== '') {
            $where .= ' AND (u.email LIKE ? OR u.full_name LIKE ? OR u.student_code LIKE ?)';
            $like = '%' . $keyword . '%';
            $bindings[] = $like;
            $bindings[] = $like;
            $bindings[] = $like;
        }

        if (isset(self::STATUS_LABELS[$filters['status'] ?? ''])) {
            $where .= ' AND u.status = ?';
            $bindings[] = (string) $filters['status'];
        }

        if (in_array($filters['role'] ?? '', self::ROLES, true)) {
            $where .= ' AND u.role = ?';
            $bindings[] = (string) $filters['role'];
        }

        $domainId = (int) ($filters['domain'] ?? 0);

        if ($domainId > 0) {
            $where .= ' AND u.domain_id = ?';
            $bindings[] = $domainId;
        }

        return [$where, $bindings];
    }
}
