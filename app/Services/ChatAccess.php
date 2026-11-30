<?php

namespace App\Services;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Models\Conversation;
use App\Models\MeetPoint;
use App\Models\Message;
use App\Models\User;

/**
 * Cổng an toàn và chuẩn hoá dữ liệu cho chat (Giai đoạn 4).
 *
 * Lý do đặt ở Service: cùng một quy tắc phải áp dụng cho cả trang /chat/{id}, luồng gửi tin AJAX
 * lẫn polling, và trigger trg_messages_bi trong DB vẫn chặn lần cuối nếu app bỏ sót.
 */
final class ChatAccess
{
    /** Số tin tối đa trong một cửa sổ rate limit theo session. */
    private const RATE_LIMIT = 20;

    private const RATE_WINDOW_SECONDS = 60;

    /**
     * Hội thoại người dùng này tham gia; không tồn tại -> 404, của người khác -> 403 theo đề bài.
     *
     * @return array<string, mixed>
     */
    public static function assertMember(int $conversationId): array
    {
        $userId = (int) Auth::id();
        $conversation = Conversation::find($conversationId);

        if ($conversation === null) {
            throw new HttpException(404, 'Không tìm thấy cuộc trò chuyện.');
        }

        if (!Conversation::isMember($conversation, $userId)) {
            throw new HttpException(403, 'Chỉ người mua và người bán của bài đăng này mới đọc được đoạn chat.');
        }

        return $conversation;
    }

    /**
     * Điều kiện được gửi tin: tài khoản ACTIVE và đã xác thực email. Snapshot trong session không
     * có email_verified_at nên phải đọc lại users; DB còn chặn tài khoản ngoài ACTIVE qua
     * trg_messages_bi, kiểm tra sớm ở đây để trả thông báo tiếng Việt rõ ràng thay vì lỗi chung.
     */
    public static function assertCanSend(): void
    {
        $userId = (int) Auth::id();

        if ($userId <= 0) {
            throw new HttpException(401, 'Vui lòng đăng nhập để tiếp tục.');
        }

        $account = User::findById($userId);

        if ($account === null || strtolower((string) $account['status']) !== 'active') {
            throw new HttpException(403, 'Tài khoản đang bị khóa nên không gửi được tin nhắn.');
        }

        if ($account['email_verified_at'] === null) {
            throw new HttpException(403, 'Bạn cần xác thực email trước khi nhắn tin cho người bán.');
        }
    }

    /**
     * Chặn gửi dồn dập theo session; đếm cả request hợp lệ lẫn thất bại để không lách bằng lỗi validate.
     */
    public static function assertRateLimit(): void
    {
        $now = time();
        $ticks = array_values(array_filter(
            (array) Session::get('_chatSendTicks', []),
            static fn (int $t): bool => $t > $now - self::RATE_WINDOW_SECONDS
        ));

        if (count($ticks) >= self::RATE_LIMIT) {
            throw new HttpException(429, 'Bạn gửi tin quá nhanh, hãy chờ một chút rồi thử lại.');
        }

        $ticks[] = $now;
        Session::set('_chatSendTicks', $ticks);
    }

    /**
     * Đọc và kiểm tra nội dung tin gửi lên, trả về đúng bộ tham số của sp_send_message.
     *
     * @return array{type: string, content: string|null, price: int|null, point: int|null}
     */
    public static function prepareSend(Request $request): array
    {
        $type = strtoupper(trim((string) $request->input('type', 'TEXT')));

        if (!in_array($type, Message::TYPES, true)) {
            throw new HttpException(422, 'Loại tin nhắn không hợp lệ.');
        }

        $content = trim((string) $request->input('content', ''));
        $content = $content === '' ? null : mb_substr($content, 0, Message::MAX_CONTENT);

        $price = null;
        $point = null;

        if ($type === 'PRICE_OFFER') {
            $price = self::price((string) $request->input('price', ''));

            if ($price === null) {
                throw new HttpException(422, 'Đề nghị giá cần một số tiền hợp lệ, lớn hơn 0đ.');
            }
        }

        if ($type === 'LOCATION') {
            $point = (int) $request->input('point', 0);

            if (MeetPoint::find($point) === null) {
                throw new HttpException(422, 'Hãy chọn một điểm hẹn đang hoạt động.');
            }

            $content = null;
        }

        if ($type === 'TEXT' && $content === null) {
            throw new HttpException(422, 'Nội dung tin nhắn không được để trống.');
        }

        return ['type' => $type, 'content' => $content, 'price' => $price, 'point' => $point];
    }

    /**
     * "1.500.000", "1,500,000" hoặc "1500000" -> 1500000; sai định dạng hoặc quá lớn -> null.
     */
    private static function price(string $raw): ?int
    {
        $text = str_replace(' ', '', trim($raw));

        // Người dùng gõ dấu chấm phẩy phân tách nghìn hoặc gõ liền một dãy số đều hợp lệ.
        if (preg_match('/^\d{1,3}([.,]\d{3})*$/', $text) !== 1 && preg_match('/^\d{1,12}$/', $text) !== 1) {
            return null;
        }

        $value = (int) preg_replace('/[^0-9]/', '', $text);

        return ($value > 0 && $value <= 999999999999) ? $value : null;
    }

    /**
     * Một dòng tin nhắn thành payload JSON: id, chiều bong bóng và mảnh HTML đã render.
     *
     * Nội dung được escape ngay trong partial chat/message bằng e(), nên JS chỉ việc chèn mảnh
     * HTML này vào khung chat. Đây là cách tránh XSS hai lớp: app không bao giờ đưa nội dung thô
     * (raw) sang phía trình duyệt để tự nối chuỗi.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function toPayload(array $row, int $viewerId): array
    {
        return [
            'id' => (int) $row['message_id'],
            'mine' => (int) $row['sender_id'] === $viewerId,
            'read' => (string) $row['status'] === 'READ',
            'html' => View::partial('chat/message', ['message' => $row, 'isMine' => (int) $row['sender_id'] === $viewerId]),
        ];
    }
}
