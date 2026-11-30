<?php

namespace App\Models;

use App\Core\Database;

/**
 * Giao dịch / yêu cầu mua.
 *
 * Toàn bộ thao tác ghi đi qua sp_*: thủ tục tự mở transaction, tự khóa dòng (FOR UPDATE),
 * tự đặt @app_user_id và để lại trigger trg_transactions_bi/bu kiểm tra tính hợp lệ lần cuối.
 * Vì vậy lớp này không INSERT/UPDATE bảng transactions: mọi quy tắc chuyển trạng thái
 * (PENDING -> CONFIRMED -> IN_PROGRESS -> COMPLETED, nhánh CANCELLED) đều nằm trong DB,
 * PHP chỉ gọi thủ tục và hiển thị thông báo lỗi tiếng Việt mà DB trả về.
 */
final class Transaction
{
    /** ENUM status của bảng transactions. */
    public const STATUSES = ['PENDING', 'CONFIRMED', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED'];

    /** @var array<string, string> Nhãn tiếng Việt theo đúng thứ tự luồng nghiệp vụ. */
    public const STATUS_LABELS = [
        'PENDING' => 'Chờ xác nhận',
        'CONFIRMED' => 'Đã xác nhận',
        'IN_PROGRESS' => 'Đang giao dịch',
        'COMPLETED' => 'Hoàn thành',
        'CANCELLED' => 'Đã hủy',
    ];

    /** @var array<string, string> Lớp badge vuông ứng với từng trạng thái. */
    public const STATUS_BADGES = [
        'PENDING' => 'badge-warning',
        'CONFIRMED' => 'badge-info',
        'IN_PROGRESS' => 'badge-info',
        'COMPLETED' => 'badge-success',
        'CANCELLED' => 'badge-muted',
    ];

    /** ENUM payment_method của bảng transactions. */
    public const METHODS = ['CASH', 'BANK_TRANSFER', 'SANDBOX'];

    /** @var array<string, string> */
    public const METHOD_LABELS = [
        'CASH' => 'Trả tiền mặt khi giao hàng',
        'BANK_TRANSFER' => 'Chuyển khoản ngân hàng',
        'SANDBOX' => 'Thanh toán sandbox (mô phỏng)',
    ];

    /** @var array<string, string> Ngắn gọn dùng cho dòng danh sách và modal. */
    public const METHOD_SHORT = [
        'CASH' => 'Tiền mặt',
        'BANK_TRANSFER' => 'Chuyển khoản',
        'SANDBOX' => 'Sandbox',
    ];

    /** Hai phía của danh sách "Giao dịch của tôi". */
    public const SIDES = ['buy', 'sell'];

    // ------------------------------------------------------------------
    // Đọc
    // ------------------------------------------------------------------

    /** Dòng giao dịch thô, dùng khi cần cả cột không có trong view. */
    public static function find(int $transactionId): ?array
    {
        return Database::fetch('SELECT * FROM transactions WHERE transaction_id = ?', [$transactionId]);
    }

    /**
     * Chi tiết giao dịch cho màn hình /transactions/{id}: view v_transaction_detail đã ghép sẵn
     * sản phẩm, hai bên, điểm hẹn và trạng thái thanh toán; câu hỏi này bổ sung mấy cột nghiệp vụ
     * mà view không expose (hội thoại, ghi chú, cờ bán lại, trạng thái/thương lượng của bài).
     */
    public static function detail(int $transactionId): ?array
    {
        return Database::fetch(
            'SELECT v.*, t.conversation_id, t.buyer_note, t.relist_on_cancel, t.cancelled_by,
                    p.status AS product_status, p.is_negotiable, mp.address AS meeting_address,
                    mp.description AS meeting_description, mp.point_type AS meeting_point_type
               FROM v_transaction_detail v
               JOIN transactions t ON t.transaction_id = v.transaction_id
               JOIN products p ON p.product_id = v.product_id
               LEFT JOIN meeting_points mp ON mp.point_id = v.meeting_point_id
              WHERE v.transaction_id = ?',
            [$transactionId]
        );
    }

    /**
     * Danh sách "Tôi mua" / "Tôi bán".
     *
     * @param string $side buy = vai trò người mua, sell = vai trò người bán
     * @param string $status rỗng = mọi trạng thái
     * @return array<int, array<string, mixed>>
     */
    public static function forUser(int $userId, string $side, string $status, int $limit, int $offset): array
    {
        [$where, $bindings] = self::userWhere($userId, $side, $status);
        $bindings[] = $limit;
        $bindings[] = $offset;

        return Database::fetchAll(
            'SELECT transaction_id, transaction_code, status, requested_at, agreed_price, listed_price,
                    payment_method, meet_time, product_id, product_title, thumbnail_url,
                    buyer_id, buyer_name, seller_id, seller_name, meeting_point_name, payment_status,
                    buyer_confirmed_handover, seller_confirmed_handover
               FROM v_transaction_detail
               ' . $where . '
              ORDER BY requested_at DESC, transaction_id DESC
              LIMIT ? OFFSET ?',
            $bindings
        );
    }

    public static function countForUser(int $userId, string $side, string $status): int
    {
        [$where, $bindings] = self::userWhere($userId, $side, $status);

        return (int) Database::scalar('SELECT COUNT(*) FROM v_transaction_detail ' . $where, $bindings);
    }

    /** Số giao dịch theo từng trạng thái để hiện trên tab. @return array<string, int> */
    public static function statusCounts(int $userId, string $side): array
    {
        $column = $side === 'sell' ? 'seller_id' : 'buyer_id';
        $rows = Database::fetchAll(
            'SELECT status, COUNT(*) AS total FROM v_transaction_detail
              WHERE ' . $column . ' = ? GROUP BY status',
            [$userId]
        );

        $counts = [];

        foreach ($rows as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }

        $counts['ALL'] = array_sum($counts);

        return $counts;
    }

    /**
     * Timeline trạng thái của một giao dịch (bảng append-only transaction_status_history).
     * Dòng đầu tiên có old_status NULL (= tạo yêu cầu) và changed_by NULL (= hệ thống).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function history(int $transactionId): array
    {
        return Database::fetchAll(
            'SELECT h.history_id, h.old_status, h.new_status, h.changed_by, h.note, h.changed_at,
                    u.full_name AS changed_by_name
               FROM transaction_status_history h
               LEFT JOIN users u ON u.user_id = h.changed_by
              WHERE h.transaction_id = ?
              ORDER BY h.changed_at, h.history_id',
            [$transactionId]
        );
    }

    /**
     * Giao dịch gần nhất của một hội thoại, dùng cho liên kết "Xem giao dịch" trong khung chat.
     * Ưu tiên giao dịch còn đang chạy để link luôn dẫn tới đơn người dùng quan tâm.
     */
    public static function forConversation(int $conversationId): ?array
    {
        return Database::fetch(
            "SELECT transaction_id, transaction_code, status, agreed_price, payment_method
               FROM transactions
              WHERE conversation_id = ?
              ORDER BY (status IN ('PENDING', 'CONFIRMED', 'IN_PROGRESS')) DESC,
                       requested_at DESC, transaction_id DESC
              LIMIT 1",
            [$conversationId]
        );
    }

    /**
     * Giao dịch còn hiệu lực của chính người xem trên một bài đăng, để trang chi tiết sản phẩm
     * hiện "Xem yêu cầu mua" thay vì nút mua khi họ đã gửi yêu cầu rồi.
     */
    public static function activeForProduct(int $productId, int $userId): ?array
    {
        return Database::fetch(
            "SELECT transaction_id, transaction_code, status
               FROM transactions
              WHERE product_id = ? AND buyer_id = ? AND status IN ('PENDING', 'CONFIRMED', 'IN_PROGRESS')
              ORDER BY transaction_id DESC
              LIMIT 1",
            [$productId, $userId]
        );
    }

    /** @return array{0: string, 1: array<int, mixed>} */
    private static function userWhere(int $userId, string $side, string $status): array
    {
        $column = $side === 'sell' ? 'seller_id' : 'buyer_id';
        $where = 'WHERE ' . $column . ' = ?';
        $bindings = [$userId];

        if ($status !== '' && in_array($status, self::STATUSES, true)) {
            $where .= ' AND status = ?';
            $bindings[] = $status;
        }

        return [$where, $bindings];
    }

    // ------------------------------------------------------------------
    // Ghi - tất cả qua sp_*
    // ------------------------------------------------------------------

    /**
     * Gửi yêu cầu mua qua sp_request_purchase; thủ tục tự tạo/nối hội thoại chat và trả id mới.
     * Các chặn "tự mua bài của mình", "bài không còn đang bán", "trùng yêu cầu chờ" do
     * trg_transactions_bi và UNIQUE generated-column quyết định, không cần kiểm tra ở app.
     *
     * @return int id giao dịch vừa tạo
     */
    public static function requestPurchase(int $productId, int $buyerId, ?int $offer, string $method, ?string $note): int
    {
        return (int) Database::callWithOut(
            'sp_request_purchase',
            [$productId, $buyerId, $offer, $method, $note, Database::OUT]
        );
    }

    /** Người bán xác nhận + chốt điểm hẹn/giờ hẹn; các yêu cầu chờ khác của bài bị DB tự hủy. */
    public static function confirm(int $transactionId, int $sellerId, ?int $meetingPointId, ?string $meetTime): void
    {
        Database::call('sp_confirm_transaction', [$transactionId, $sellerId, $meetingPointId, $meetTime]);
    }

    public static function reject(int $transactionId, int $sellerId, ?string $reason): void
    {
        Database::call('sp_reject_transaction', [$transactionId, $sellerId, $reason]);
    }

    /**
     * Hai bên thống nhất lại điều khoản (giá, điểm hẹn, giờ hẹn, phương thức). Truyền null ở
     * trường nào nghĩa là giữ nguyên trường đó; DB chỉ cho đổi khi giao dịch còn PENDING/CONFIRMED.
     */
    public static function agreeTerms(
        int $transactionId,
        int $userId,
        ?int $price,
        ?int $meetingPointId,
        ?string $meetTime,
        ?string $method
    ): void {
        Database::call('sp_agree_terms', [$transactionId, $userId, $price, $meetingPointId, $meetTime, $method]);
    }

    public static function start(int $transactionId, int $userId): void
    {
        Database::call('sp_start_transaction', [$transactionId, $userId]);
    }

    /** Bên nào bấm cũng chỉ đóng dấu xác nhận của bên đó; đủ hai bên thì trigger đổi COMPLETED. */
    public static function confirmHandover(int $transactionId, int $userId): string
    {
        return (string) Database::callWithOut('sp_confirm_handover', [$transactionId, $userId, Database::OUT]);
    }

    /** $relist: 1 = đưa bài về "Đang bán", 0 = ẩn bài (sp_i_product_release quyết định). */
    public static function cancel(int $transactionId, int $userId, string $reason, bool $relist): void
    {
        Database::call('sp_cancel_transaction', [$transactionId, $userId, $reason, $relist ? 1 : 0]);
    }

    // ------------------------------------------------------------------
    // Khu vực quản trị (Giai đoạn 7) - chỉ đọc
    // ------------------------------------------------------------------

    /**
     * Danh sách mọi giao dịch cho /admin/transactions, nền là v_transaction_detail nên có sẵn
     * tên hai bên, bài đăng, điểm hẹn và trạng thái thanh toán.
     *
     * Không có hàm ghi nào ở đây: đề bài cấm admin sửa giao dịch đã hoàn thành và DB cũng không có
     * thủ tục cho việc đó. Hành động duy nhất admin có là hoàn tiền (Payment::refund).
     *
     * @param array<string, mixed> $filters q, status, method, party, from, to
     * @return array<int, array<string, mixed>>
     */
    public static function adminPage(array $filters, string $orderBy, int $limit, int $offset): array
    {
        [$where, $bindings] = self::adminWhere($filters);
        $bindings[] = $limit;
        $bindings[] = $offset;

        return Database::fetchAll(
            'SELECT transaction_id, transaction_code, status, requested_at, confirmed_at, started_at,
                    completed_at, cancelled_at, cancel_reason, listed_price, agreed_price, payment_method,
                    meet_time, product_id, product_title, thumbnail_url, buyer_id, buyer_name,
                    seller_id, seller_name, meeting_point_name, payment_status,
                    buyer_confirmed_handover, seller_confirmed_handover, buyer_reviewed, seller_reviewed
               FROM v_transaction_detail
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

        return (int) Database::scalar('SELECT COUNT(*) FROM v_transaction_detail ' . $where, $bindings);
    }

    /** Tổng giá trị giao dịch theo bộ lọc đang dùng, hiển thị ngay trên đầu bảng. */
    public static function adminSum(array $filters): string
    {
        [$where, $bindings] = self::adminWhere($filters);

        return (string) Database::scalar(
            'SELECT IFNULL(SUM(agreed_price), 0) FROM v_transaction_detail ' . $where,
            $bindings
        );
    }

    /** Số giao dịch theo trạng thái cho chip lọc. @return array<string, int> */
    public static function adminStatusCounts(): array
    {
        $rows = Database::fetchAll('SELECT status, COUNT(*) AS total FROM transactions GROUP BY status');
        $counts = array_fill_keys(self::STATUSES, 0);

        foreach ($rows as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }

        $counts['ALL'] = array_sum($counts);

        return $counts;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: array<int, mixed>}
     */
    private static function adminWhere(array $filters): array
    {
        $where = 'WHERE 1 = 1';
        $bindings = [];

        $keyword = trim((string) ($filters['q'] ?? ''));

        if ($keyword !== '') {
            $where .= ' AND (transaction_code LIKE ? OR product_title LIKE ? OR buyer_name LIKE ? OR seller_name LIKE ?)';
            $like = '%' . $keyword . '%';
            $bindings = array_merge($bindings, [$like, $like, $like, $like]);
        }

        if (in_array($filters['status'] ?? '', self::STATUSES, true)) {
            $where .= ' AND status = ?';
            $bindings[] = (string) $filters['status'];
        }

        if (in_array($filters['method'] ?? '', self::METHODS, true)) {
            $where .= ' AND payment_method = ?';
            $bindings[] = (string) $filters['method'];
        }

        $productId = (int) ($filters['product'] ?? 0);

        if ($productId > 0) {
            $where .= ' AND product_id = ?';
            $bindings[] = $productId;
        }

        $sellerId = (int) ($filters['party'] ?? 0);

        if ($sellerId > 0) {
            $where .= ' AND (buyer_id = ? OR seller_id = ?)';
            $bindings[] = $sellerId;
            $bindings[] = $sellerId;
        }

        foreach ([['from', 'requested_at >= ?'], ['to', 'requested_at <= ?']] as [$key, $clause]) {
            $value = trim((string) ($filters[$key] ?? ''));

            if ($value === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
                continue;
            }

            $where .= ' AND ' . $clause;
            $bindings[] = $key === 'from' ? $value . ' 00:00:00' : $value . ' 23:59:59';
        }

        return [$where, $bindings];
    }
}
