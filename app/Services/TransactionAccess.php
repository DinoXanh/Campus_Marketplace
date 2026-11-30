<?php

namespace App\Services;

use App\Core\Auth;
use App\Core\HttpException;
use App\Models\Review;
use App\Models\Transaction;

/**
 * Quyền xem và các nút hành động của một giao dịch.
 *
 * Hai việc tách biệt rõ ràng:
 *  - assertVisible() là lá chắn thật: người thứ ba nhận 403, kể cả khi gõ tay id vào URL.
 *    Admin không phải bên tham gia vẫn xem được để đối chiếu.
 *  - actions() chỉ quyết định nút nào được vẽ, mô phỏng lại máy trạng thái trong DB.
 *    Mọi request POST vẫn đi thẳng qua sp_* và trigger trg_transactions_bu, nên nếu ai đó
 *    đoán URL của một hành động bị cấm thì DB trả về thông báo tiếng Việt và dữ liệu không đổi.
 */
final class TransactionAccess
{
    public const ROLE_BUYER = 'BUYER';
    public const ROLE_SELLER = 'SELLER';
    public const ROLE_ADMIN = 'ADMIN';

    /**
     * @return array<string, mixed> dòng v_transaction_detail đã bổ sung cột nghiệp vụ
     */
    public static function assertVisible(int $transactionId): array
    {
        $transaction = Transaction::detail($transactionId);

        if ($transaction === null) {
            throw new HttpException(404, 'Không tìm thấy giao dịch.');
        }

        $userId = (int) Auth::id();

        if ($userId > 0 && self::role($transaction, $userId) !== '') {
            return $transaction;
        }

        throw new HttpException(403, 'Chỉ người mua, người bán hoặc quản trị viên mới xem được giao dịch này.');
    }

    /** '' khi người dùng không liên quan đến giao dịch. */
    public static function role(array $transaction, int $userId): string
    {
        if ($userId <= 0) {
            return '';
        }

        if (Auth::isAdmin()) {
            return self::ROLE_ADMIN;
        }

        if ((int) $transaction['buyer_id'] === $userId) {
            return self::ROLE_BUYER;
        }

        return (int) $transaction['seller_id'] === $userId ? self::ROLE_SELLER : '';
    }

    /**
     * Danh sách hành động người dùng hiện tại được phép bấm trên giao dịch này.
     *
     * @return array<int, string> các khóa: confirm, reject, terms, start, handover, cancel, pay, review
     */
    public static function actions(array $transaction, int $userId): array
    {
        $role = self::role($transaction, $userId);
        $status = (string) $transaction['status'];
        $isParty = $role === self::ROLE_BUYER || $role === self::ROLE_SELLER;

        if (!$isParty) {
            return [];
        }

        $actions = [];

        // Người bán chỉ phản hồi được yêu cầu còn đang chờ.
        if ($role === self::ROLE_SELLER && $status === 'PENDING') {
            $actions[] = 'confirm';
            $actions[] = 'reject';
        }

        // Điều khoản (giá, điểm hẹn, giờ hẹn, phương thức) chỉ đổi được trước khi bắt đầu.
        if (in_array($status, ['PENDING', 'CONFIRMED'], true)) {
            $actions[] = 'terms';
        }

        // Bắt đầu cần điểm hẹn; trg_transactions_bu còn chặn nếu thiếu nên ở đây ẩn nút khi chưa chốt.
        if ($status === 'CONFIRMED' && $transaction['meeting_point_id'] !== null) {
            $actions[] = 'start';
        }

        if ($status === 'IN_PROGRESS') {
            $own = $role === self::ROLE_BUYER ? 'buyer_confirmed_handover' : 'seller_confirmed_handover';

            if ((int) $transaction[$own] === 0) {
                $actions[] = 'handover';
            }
        }

        if (in_array($status, ['PENDING', 'CONFIRMED', 'IN_PROGRESS'], true)) {
            $actions[] = 'cancel';
        }

        // Cổng sandbox chỉ người mua bấm được, và DB từ chối tạo thanh toán sau khi đơn đã kết thúc.
        if ($role === self::ROLE_BUYER
            && (string) $transaction['payment_method'] === 'SANDBOX'
            && in_array($status, ['CONFIRMED', 'IN_PROGRESS'], true)
            && (string) ($transaction['payment_status'] ?? '') !== 'PAID') {
            $actions[] = 'pay';
        }

        // Đánh giá: Review::state đã kiểm COMPLETED + đúng bên + còn trong review_window_days.
        // trg_reviews_bi vẫn kiểm lại khi ghi, nên đây chỉ là nút hiển thị.
        if (Review::state($transaction, $userId)['allowed']) {
            $actions[] = 'review';
        }

        return $actions;
    }

    /** @param array<int, string> $actions */
    public static function allows(array $actions, string $action): bool
    {
        return in_array($action, $actions, true);
    }

    /** Nhãn tiếng Việt cho vai trò, dùng ở màn chi tiết và danh sách. */
    public static function roleLabel(string $role): string
    {
        return match ($role) {
            self::ROLE_BUYER => 'Bạn là người mua',
            self::ROLE_SELLER => 'Bạn là người bán',
            self::ROLE_ADMIN => 'Quản trị viên',
            default => 'Người ngoài',
        };
    }
}
