<?php

namespace App\Controllers\Chat;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\ChatAccess;

/**
 * Gửi và nhận tin trong một phòng chat (Giai đoạn 4).
 *
 * Mọi luồng đều đi qua ChatAccess::assertMember trước khi động tới nội dung tin nhắn, kể cả
 * polling: đề bài yêu cầu tài khoản thứ ba không đọc được hội thoại, nên bản thân danh sách tin
 * cũng là dữ liệu riêng tư.
 */
final class MessageController extends Controller
{
    /** Số tin tối đa một lần poll trả về; JS gọi mỗi 2,5 giây nên dư dùng cho hội thoại bình thường. */
    private const POLL_LIMIT = 60;

    public function send(Request $request): Response
    {
        $userId = (int) Auth::id();
        $conversationId = (int) $request->param('id', 0);
        ChatAccess::assertMember($conversationId);
        ChatAccess::assertCanSend();
        ChatAccess::assertRateLimit();

        $draft = ChatAccess::prepareSend($request);
        $messageId = Message::send($conversationId, $userId, $draft['type'], $draft['content'], $draft['price'], $draft['point']);

        // Gửi tin cũng là lúc đang xem phòng, nên đánh dấu đọc phần của đối phương ngay.
        Message::markRead($conversationId, $userId);

        $sent = Message::after($conversationId, $messageId - 1, 1);

        if (!$request->wantsJson()) {
            return $this->redirect('chat/' . $conversationId);
        }

        return $this->json([
            'ok' => true,
            'message' => $sent === [] ? null : ChatAccess::toPayload($sent[0], $userId),
            'last_id' => Message::lastId($conversationId),
            'awaiting_read' => Message::awaitingRead($conversationId, $userId),
            'unread_total' => Conversation::unreadTotal($userId),
        ]);
    }

    /**
     * GET /chat/{id}/poll?after_id=N: trả tin mới hơn N.
     *
     * Polling ngắn (2-3 giây) thay vì long-poll 25 giây vì PHP giữ lock file session trong suốt
     * request, một request treo sẽ chặn mọi thao tác khác của chính người dùng đó.
     */
    public function poll(Request $request): Response
    {
        $userId = (int) Auth::id();
        $conversationId = (int) $request->param('id', 0);
        ChatAccess::assertMember($conversationId);

        $afterId = max(0, $request->int('after_id'));
        $rows = Message::after($conversationId, $afterId, self::POLL_LIMIT);

        // Đang xem phòng mà có tin mới của đối phương thì tính là đã đọc ngay.
        if ($rows !== []) {
            Message::markRead($conversationId, $userId);
        }

        return $this->json([
            'ok' => true,
            'messages' => array_map(static fn (array $row): array => ChatAccess::toPayload($row, $userId), $rows),
            'last_id' => Message::lastId($conversationId),
            'awaiting_read' => Message::awaitingRead($conversationId, $userId),
            'unread_total' => Conversation::unreadTotal($userId),
        ]);
    }

    /**
     * POST /chat/{id}/read: đánh dấu đã đọc khi tab quay lại trạng thái hiển thị.
     * Trả số tin vừa chuyển trạng thái để JS cập nhật huy hiệu chưa đọc của danh sách bên trái.
     */
    public function read(Request $request): Response
    {
        $userId = (int) Auth::id();
        $conversationId = (int) $request->param('id', 0);
        ChatAccess::assertMember($conversationId);

        $marked = Message::markRead($conversationId, $userId);

        if (!$request->wantsJson()) {
            return $this->redirect('chat/' . $conversationId);
        }

        return $this->json([
            'ok' => true,
            'marked' => $marked,
            'unread_total' => Conversation::unreadTotal($userId),
        ]);
    }
}
