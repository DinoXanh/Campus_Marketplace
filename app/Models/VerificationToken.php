<?php

namespace App\Models;

use App\Core\Database;

/**
 * Mã xác thực email / đặt lại mật khẩu. Toàn bộ việc ghi và kiểm tra tính chất "dùng một lần,
 * có hạn" do các thủ tục sp_* đảm nhiệm, model chỉ gọi thủ tục.
 */
final class VerificationToken
{
    public const TYPE_VERIFY_EMAIL = 'VERIFY_EMAIL';
    public const TYPE_RESET_PASSWORD = 'RESET_PASSWORD';

    /**
     * Vô hiệu các mã cũ cùng loại và tạo mã mới (hạn mặc định theo system_settings
     * verification_ttl_hours).
     *
     * @return int token_id
     */
    public static function issue(int $userId, string $type, string $tokenHash, ?int $ttlHours = null): int
    {
        $tokenId = Database::callWithOut('sp_create_verification_token', [
            $userId,
            $type,
            $tokenHash,
            $ttlHours,
            Database::OUT,
        ]);

        return (int) $tokenId;
    }

    /**
     * Xác thực email bằng bản băm token; mã sai/hết hạn/dùng rồi sẽ bị thủ tục raise lỗi
     * nghiệp vụ 45000 (BusinessException).
     *
     * @return int user_id được xác thực
     */
    public static function verifyEmail(string $tokenHash): int
    {
        return (int) Database::callWithOut('sp_verify_email', [$tokenHash, Database::OUT]);
    }

    /**
     * Đặt lại mật khẩu bằng bản băm token; thủ tục đánh dấu mã đã dùng, đổi hash mật khẩu
     * và thu hồi mọi phiên đăng nhập đang mở của tài khoản.
     *
     * @return int user_id vừa đổi mật khẩu
     */
    public static function resetPassword(string $tokenHash, string $newPasswordHash): int
    {
        return (int) Database::callWithOut('sp_reset_password', [$tokenHash, $newPasswordHash, Database::OUT]);
    }

    /**
     * Số giây còn phải chờ trước khi được gửi lại mã cùng loại (đếm từ lần tạo gần nhất).
     * Dùng để chặn spam email xác thực.
     */
    public static function secondsUntilNextIssue(int $userId, string $type, int $cooldownSeconds): int
    {
        $last = Database::scalar(
            'SELECT MAX(created_at) FROM verification_tokens WHERE user_id = ? AND token_type = ?',
            [$userId, $type]
        );

        if ($last === null) {
            return 0;
        }

        $elapsed = time() - strtotime((string) $last);

        return max(0, $cooldownSeconds - $elapsed);
    }
}
