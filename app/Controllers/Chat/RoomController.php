<?php

namespace App\Controllers\Chat;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Conversation;
use App\Models\MeetPoint;
use App\Models\Message;
use App\Models\Transaction;
use App\Services\ChatAccess;
use App\Services\PaginationService;

/**
 * Hộp thư và phòng chat: /chat (danh sách) cùng /chat/{id} (khung tin nhắn).
 *
 * Người ngoài cuộc trò chuyện nhận 403 ngay ở ChatAccess::assertMember, kể cả khi gõ tay id vào
 * URL, vì đề bài yêu cầu chặn đọc chứ không ẩn đối tượng như bài đăng không tồn tại.
 */
final class RoomController extends Controller
{
    private const PER_PAGE = 20;

    /** Số tin nạp sẵn khi mở phòng; tin cũ hơn do người dùng bấm "Xem tin cũ hơn". */
    private const TAIL = 60;

    public function index(Request $request): Response
    {
        return $this->renderInbox($request, 0);
    }

    public function show(Request $request): Response
    {
        $userId = (int) Auth::id();
        $conversationId = (int) $request->param('id', 0);
        ChatAccess::assertMember($conversationId);

        // ?before=<id>: trang trước của lịch sử, cho phép cuộn về những tin cũ hơn 60 tin cuối.
        $before = max(0, $request->int('before'));
        $messages = Message::tail($conversationId, self::TAIL, $before);
        $firstMessageId = $messages === [] ? 0 : (int) $messages[array_key_first($messages)]['message_id'];
        $inbox = Conversation::inboxRow($userId, $conversationId);

        // Mở phòng là đọc: sp_mark_conversation_read đổi messages.status và dọn thông báo
        // NEW_MESSAGE trong cùng transaction, nên app không được tự UPDATE hai bảng này.
        Message::markRead($conversationId, $userId);

        return $this->renderInbox($request, $conversationId, [
            'title' => 'Chat: ' . (string) ($inbox['product_title'] ?? 'Cuộc trò chuyện'),
            'inbox' => $inbox,
            'messages' => $messages,
            'olderCount' => Message::countBefore($conversationId, $firstMessageId),
            'olderCursor' => $firstMessageId,
            'points' => MeetPoint::suggested(),
            //DB ghi conversation_id vào giao dịch nên hai người chat vẫn thấy đơn của nhau;
            //quyền xem thật vẫn do TransactionAccess::assertVisible + trg/sp trong DB quyết định.
            'transaction' => Transaction::forConversation($conversationId),
            'lastMessageId' => $messages === [] ? 0 : (int) $messages[array_key_last($messages)]['message_id'],
        ]);
    }

    /**
     * Khung trang chung cho cả hai màn: danh sách hội thoại luôn nằm ở cột trái, phòng chat
     * (nếu có id) nằm ở cột phải.
     *
     * @param array<string, mixed> $room
     */
    private function renderInbox(Request $request, int $activeConversation, array $room = []): Response
    {
        $userId = (int) Auth::id();
        $total = Conversation::countInbox($userId);
        $page = PaginationService::clampPage(max(1, $request->int('page')), $total, self::PER_PAGE);
        $conversations = Conversation::inbox($userId, self::PER_PAGE, ($page - 1) * self::PER_PAGE);

        return $this->view('chat/index', array_merge([
            'title' => 'Tin nhắn',
            'conversations' => $conversations,
            'total' => $total,
            'activeConversation' => $activeConversation,
            'unreadTotal' => Conversation::unreadTotal($userId),
            'pagination' => PaginationService::make($total, self::PER_PAGE, $page, '/chat', $request->queryAll()),
            'extraScripts' => ['js/chat-room.js'],
        ], $room));
    }
}
