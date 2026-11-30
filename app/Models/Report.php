<?php

namespace App\Models;

use App\Core\BusinessException;
use App\Core\Database;
use App\Core\DatabaseException;

/**
 * Báo cáo vi phạm (bảng reports).
 *
 * Ghi duy nhất qua sp_submit_report; trg_reports_bi là nơi kiểm thật: tài khoản phải ACTIVE,
 * PRODUCT thì phải có product_id và không được là bài của chính mình, USER thì không được tự báo
 * cáo, và mọi báo cáo mới bị ép về status PENDING. Trùng báo cáo còn mở do hai UNIQUE KEY
 * uq_report_open_product / uq_report_open_user chặn (SQLSTATE 23000), không phải trigger.
 */
final class Report
{
    public const TARGETS = ['PRODUCT', 'USER'];

    /** ENUM reason của bảng reports - danh sách chọn trong modal, không cho nhập tự do. */
    public const REASONS = ['SPAM', 'FAKE_ITEM', 'PROHIBITED_ITEM', 'SCAM', 'HARASSMENT', 'WRONG_CATEGORY', 'OTHER'];

    /** ENUM status + action_taken. */
    public const STATUSES = ['PENDING', 'REVIEWING', 'RESOLVED', 'REJECTED'];
    public const ACTIONS = ['NONE', 'WARNING', 'PRODUCT_HIDDEN', 'USER_LOCKED'];

    /** VARCHAR(2000) và chk_report_desc yêu cầu mô tả dài ít nhất 10 ký tự. */
    public const MIN_DESCRIPTION = 10;
    public const MAX_DESCRIPTION = 2000;

    /** chk_report_evidence: JSON_LENGTH(evidence_urls) <= 5. */
    public const MAX_EVIDENCE = 5;

    /** @var array<string, string> Nhãn tiếng Việt cho modal và bảng tiến độ. */
    public const REASON_LABELS = [
        'SPAM' => 'Spam, bài lặp lại vô nghĩa',
        'FAKE_ITEM' => 'Hàng giả, thông tin sai lệch',
        'PROHIBITED_ITEM' => 'Mặt hàng cấm / không được phép bán',
        'SCAM' => 'Lừa đảo, có dấu hiệu chiếm đoạt tài sản',
        'HARASSMENT' => 'Quấy rối, đe dọa, lời lẽ thù địch',
        'WRONG_CATEGORY' => 'Đăng sai danh mục',
        'OTHER' => 'Vi phạm khác',
    ];

    public const STATUS_LABELS = [
        'PENDING' => 'Chờ xử lý',
        'REVIEWING' => 'Đang xem xét',
        'RESOLVED' => 'Đã xử lý',
        'REJECTED' => 'Không xử lý',
    ];

    public const STATUS_BADGES = [
        'PENDING' => 'badge-warning',
        'REVIEWING' => 'badge-info',
        'RESOLVED' => 'badge-success',
        'REJECTED' => 'badge-muted',
    ];

    public const ACTION_LABELS = [
        'NONE' => 'Chưa có hành động',
        'WARNING' => 'Đã cảnh báo người vi phạm',
        'PRODUCT_HIDDEN' => 'Đã ẩn bài đăng',
        'USER_LOCKED' => 'Đã khóa tài khoản',
    ];

    public const TARGET_LABELS = [
        'PRODUCT' => 'Bài đăng',
        'USER' => 'Tài khoản',
    ];

    /**
     * Gửi một báo cáo. Trả về report_id mới.
     *
     * @param array<int, string> $evidencePaths đường dẫn ảnh đã lưu ở tầng app (tối đa 5)
     */
    public static function submit(
        int $reporterId,
        string $targetType,
        ?int $productId,
        ?int $reportedUserId,
        string $reason,
        string $description,
        array $evidencePaths = []
    ): int {
        if (!in_array($targetType, self::TARGETS, true)) {
            throw new BusinessException('Đối tượng báo cáo không hợp lệ.');
        }

        if (!in_array($reason, self::REASONS, true)) {
            throw new BusinessException('Hãy chọn lý do báo cáo trong danh sách.');
        }

        $description = trim($description);

        if (mb_strlen($description) < self::MIN_DESCRIPTION) {
            throw new BusinessException('Mô tả cần ít nhất ' . self::MIN_DESCRIPTION . ' ký tự để quản trị viên đủ căn cứ xem xét.');
        }

        if (mb_strlen($description) > self::MAX_DESCRIPTION) {
            throw new BusinessException('Mô tả tối đa ' . self::MAX_DESCRIPTION . ' ký tự.');
        }

        if (($targetType === 'PRODUCT') !== ($productId !== null && $productId > 0)) {
            throw new BusinessException('Báo cáo bài đăng cần id bài đăng, báo cáo tài khoản cần id người dùng.');
        }

        $evidence = array_slice(array_values(array_filter(array_map('strval', $evidencePaths))), 0, self::MAX_EVIDENCE);

        try {
            $reportId = Database::callWithOut('sp_submit_report', [
                $reporterId,
                $targetType,
                $productId !== null && $productId > 0 ? $productId : null,
                $reportedUserId !== null && $reportedUserId > 0 ? $reportedUserId : null,
                $reason,
                $description,
                $evidence === [] ? null : json_encode($evidence, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                Database::OUT,
            ]);
        } catch (DatabaseException $e) {
            if (Database::isUniqueViolation($e)) {
                throw new BusinessException($targetType === 'PRODUCT'
                    ? 'Bạn đã có báo cáo còn mở cho bài đăng này; hãy chờ quản trị viên xử lý.'
                    : 'Bạn đã có báo cáo còn mở cho tài khoản này; hãy chờ quản trị viên xử lý.');
            }

            throw $e;
        }

        return (int) $reportId;
    }

    /**
     * Báo cáo tôi đã gửi, kèm nhãn đối tượng để link tới bài đăng/hồ sơ.
     *
     * $status là bộ lọc chip trên trang tiến độ; chuỗi rỗng = mọi trạng thái, giá trị lạ = rỗng
     * (ENUM đã chặn ở DB, ở đây chỉ cần không cho nhét tùy ý vào SQL).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forReporter(int $reporterId, int $limit, int $offset = 0, string $status = ''): array
    {
        $sql = 'SELECT r.report_id, r.target_type, r.product_id, r.reported_user_id, r.reason, r.description,
                       r.evidence_urls, r.status, r.action_taken, r.resolution_note, r.created_at, r.resolved_at,
                       p.title AS product_title, p.thumbnail_url, u.full_name AS reported_user_name
                  FROM reports r
                  LEFT JOIN products p ON p.product_id = r.product_id
                  LEFT JOIN users u ON u.user_id = r.reported_user_id
                 WHERE r.reporter_id = ?';
        $bindings = [$reporterId];

        if (in_array($status, self::STATUSES, true)) {
            $sql .= ' AND r.status = ?';
            $bindings[] = $status;
        }

        $sql .= ' ORDER BY r.report_id DESC LIMIT ? OFFSET ?';

        return Database::fetchAll($sql, array_merge($bindings, [$limit, $offset]));
    }

    public static function countForReporter(int $reporterId, string $status = ''): int
    {
        if (!in_array($status, self::STATUSES, true)) {
            return (int) Database::scalar('SELECT COUNT(*) FROM reports WHERE reporter_id = ?', [$reporterId]);
        }

        return (int) Database::scalar(
            'SELECT COUNT(*) FROM reports WHERE reporter_id = ? AND status = ?',
            [$reporterId, $status]
        );
    }

    /** @return array<int, array<string, mixed>> số báo cáo theo từng trạng thái, cho chip lọc */
    public static function statusCounts(int $reporterId): array
    {
        $rows = Database::fetchAll(
            'SELECT status, COUNT(*) AS total FROM reports WHERE reporter_id = ? GROUP BY status',
            [$reporterId]
        );

        $counts = array_fill_keys(self::STATUSES, 0);

        foreach ($rows as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }

        return $counts;
    }

    /** Một báo cáo, chỉ chủ báo cáo hoặc admin mới xem chi tiết được. */
    public static function find(int $reportId): ?array
    {
        return Database::fetch(
            'SELECT r.report_id, r.reporter_id, r.target_type, r.product_id, r.reported_user_id, r.reason,
                    r.description, r.evidence_urls, r.status, r.action_taken, r.handled_by, r.resolution_note,
                    r.created_at, r.resolved_at, p.title AS product_title, u.full_name AS reported_user_name
               FROM reports r
               LEFT JOIN products p ON p.product_id = r.product_id
               LEFT JOIN users u ON u.user_id = r.reported_user_id
              WHERE r.report_id = ?',
            [$reportId]
        );
    }

    /**
     * Hàng đợi của quản trị viên (v_admin_report_queue) - bài có nhiều báo cáo xếp lên trước.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function adminQueue(int $limit, int $offset = 0): array
    {
        return Database::fetchAll(
            'SELECT report_id, status, reason, target_type, created_at, waiting_hours, reporter_id, reporter_name,
                    product_id, product_title, product_status, reported_user_id, reported_user_name,
                    description_preview, other_reports_same_target, handled_by
               FROM v_admin_report_queue
              ORDER BY other_reports_same_target DESC, created_at
              LIMIT ? OFFSET ?',
            [$limit, $offset]
        );
    }

    public static function adminQueueCount(): int
    {
        return (int) Database::scalar('SELECT COUNT(*) FROM v_admin_report_queue');
    }

    /**
     * Ảnh bằng chứng lưu trong cột JSON; trả về mảng đường dẫn tương đối (rỗng nếu không có).
     *
     * @return array<int, string>
     */
    public static function evidenceOf(mixed $raw): array
    {
        $decoded = json_decode((string) $raw, true);

        if (!is_array($decoded)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn ($path): string => is_scalar($path) ? trim((string) $path) : '',
            $decoded
        ), static fn (string $path): bool => $path !== ''));
    }

    // -----------------------------------------------------------------
    // Khu vực quản trị (Giai đoạn 7)
    // -----------------------------------------------------------------

    /** Hàng đợi mở (PENDING + REVIEWING) theo đúng thứ tự ưu tiên của view. @return array<int, array<string, mixed>> */
    public static function adminQueuePage(string $orderBy, int $limit, int $offset): array
    {
        return Database::fetchAll(
            'SELECT report_id, status, reason, target_type, created_at, waiting_hours, reporter_id, reporter_name,
                    product_id, product_title, product_status, reported_user_id, reported_user_name,
                    description_preview, other_reports_same_target, handled_by
               FROM v_admin_report_queue
              ORDER BY ' . $orderBy . '
              LIMIT ? OFFSET ?',
            [$limit, $offset]
        );
    }

    /**
     * Mọi báo cáo đã có kết luận, phục vụ tab "Đã xử lý" - view chỉ chứa hai trạng thái mở nên
     * phải đọc thẳng bảng reports.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function adminClosed(string $orderBy, int $limit, int $offset): array
    {
        return Database::fetchAll(
            'SELECT r.report_id, r.status, r.reason, r.target_type, r.created_at, r.resolved_at,
                    TIMESTAMPDIFF(HOUR, r.created_at, IFNULL(r.resolved_at, NOW())) AS waiting_hours,
                    r.reporter_id, ur.full_name AS reporter_name, r.product_id, p.title AS product_title,
                    r.reported_user_id, uu.full_name AS reported_user_name, r.action_taken,
                    LEFT(r.description, 120) AS description_preview, 0 AS other_reports_same_target,
                    r.handled_by, ha.full_name AS handled_by_name
               FROM reports r
               JOIN users ur ON ur.user_id = r.reporter_id
               LEFT JOIN products p ON p.product_id = r.product_id
               LEFT JOIN users uu ON uu.user_id = r.reported_user_id
               LEFT JOIN users ha ON ha.user_id = r.handled_by
              WHERE r.status IN (\'RESOLVED\', \'REJECTED\')
              ORDER BY ' . $orderBy . '
              LIMIT ? OFFSET ?',
            [$limit, $offset]
        );
    }

    public static function adminClosedCount(): int
    {
        return (int) Database::scalar("SELECT COUNT(*) FROM reports WHERE status IN ('RESOLVED', 'REJECTED')");
    }

    /** Số báo cáo theo trạng thái cho chip lọc. @return array<string, int> */
    public static function adminStatusCounts(): array
    {
        $rows = Database::fetchAll('SELECT status, COUNT(*) AS total FROM reports GROUP BY status');
        $counts = array_fill_keys(self::STATUSES, 0);

        foreach ($rows as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }

        $counts['ALL'] = array_sum($counts);
        $counts['OPEN'] = $counts['PENDING'] + $counts['REVIEWING'];

        return $counts;
    }

    /**
     * Chuyển báo cáo từ PENDING sang "Đang xem xét" và ghi tên admin phụ trách.
     * sp_admin_start_review_report tự ghi REPORT_REVIEW; báo cáo không còn PENDING => DB báo lỗi.
     */
    public static function startReview(int $adminId, int $reportId): void
    {
        Database::call('sp_admin_start_review_report', [$adminId, $reportId]);
    }

    /**
     * Kết luận một báo cáo.
     *
     * p_action: NONE | WARNING | PRODUCT_HIDDEN | USER_LOCKED. Với PRODUCT_HIDDEN/USER_LOCKED thủ tục
     * gọi lại sp_i_hide_product / sp_i_lock_user nên việc ẩn bài khóa tài khoản và nhật ký đều do DB
     * quyết định; REJECTED luôn ép action về NONE.
     */
    public static function resolve(int $adminId, int $reportId, string $status, string $action, string $note): void
    {
        Database::call('sp_admin_resolve_report', [
            $adminId,
            $reportId,
            $status,
            in_array($action, self::ACTIONS, true) ? $action : 'NONE',
            $note === '' ? null : $note,
        ]);
    }

    /**
     * Toàn bộ báo cáo nhắm vào một tài khoản (kể cả đã xử lý), hiện ở trang chi tiết admin.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forUserAccount(int $userId, int $limit): array
    {
        return Database::fetchAll(
            'SELECT r.report_id, r.reporter_id, ur.full_name AS reporter_name, r.target_type, r.product_id,
                    p.title AS product_title, r.reason, r.status, r.action_taken, r.created_at, r.resolved_at
               FROM reports r
               JOIN users ur ON ur.user_id = r.reporter_id
               LEFT JOIN products p ON p.product_id = r.product_id
              WHERE r.reported_user_id = ?
              ORDER BY r.report_id DESC
              LIMIT ?',
            [$userId, $limit]
        );
    }

    /**
     * Toàn bộ báo cáo nhắm vào một bài đăng, hiện ở trang chi tiết admin.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forProduct(int $productId, int $limit): array
    {
        return Database::fetchAll(
            'SELECT r.report_id, r.reporter_id, ur.full_name AS reporter_name, r.reason, r.status,
                    r.action_taken, r.created_at, r.resolved_at
               FROM reports r
               JOIN users ur ON ur.user_id = r.reporter_id
              WHERE r.product_id = ?
              ORDER BY r.report_id DESC
              LIMIT ?',
            [$productId, $limit]
        );
    }

    /**
     * Toàn bộ báo cáo nhắm vào cùng một đối tượng, để admin thấy mức độ lặp lại khi xử lý.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function siblingsOf(array $report): array
    {
        return Database::fetchAll(
            'SELECT report_id, reporter_id, reason, status, created_at
               FROM reports
              WHERE target_type = ? AND product_id <=> ? AND reported_user_id <=> ?
              ORDER BY report_id',
            [(string) $report['target_type'], $report['product_id'], $report['reported_user_id']]
        );
    }
}
