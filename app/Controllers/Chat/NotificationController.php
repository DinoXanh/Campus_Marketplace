<?php

namespace App\Controllers\Chat;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Notification;
use App\Services\PaginationService;

/**
 * Chuông thông báo trên header và trang /notifications.
 *
 * Ghi vào bảng notifications luôn thuộc về DB (sp_notify, trg_transactions_au, trg_reports_au,
 * trg_products_ai...), app chỉ đọc và đánh dấu đã đọc:
 * - nhóm chat đi qua sp_mark_conversation_read vì đó là thủ tục duy nhất vừa đổi messages.status
 *   vừa dọn notification NEW_MESSAGE;
 * - nhóm còn lại UPDATE is_read = 1 đúng phạm vi user_id hiện tại, read_at do trg_notifications_bu
 *   tự điền.
 * Trang này lọc theo kiểu và theo trạng thái đọc, phân trang; mỗi dòng tự liên kết tới trang nghiệp
 * vụ tương ứng nhờ ref_type/ref_id (bảng liên kết nằm trong view notifications/index.php).
 */
final class NotificationController extends Controller
{
    private const PER_PAGE = 20;

    /** Giới hạn số hội thoại một lần "đánh dấu tất cả đã đọc" chạm tới, tránh request kéo dài. */
    private const MARK_ALL_LIMIT = 50;

    public function index(Request $request): Response
    {
        $userId = (int) Auth::id();
        $type = $this->typeFilter($request->str('type'));
        $read = $this->readFilter($request->str('read'));
        $total = Notification::countFiltered($userId, $type, $read);
        $page = PaginationService::clampPage(max(1, $request->int('page')), $total, self::PER_PAGE);

        return $this->view('notifications/index', [
            'title' => 'Thông báo',
            'items' => Notification::list($userId, self::PER_PAGE, ($page - 1) * self::PER_PAGE, $type, $read),
            'total' => $total,
            'unread' => Notification::unreadCount($userId),
            'unreadByType' => $this->unreadByType($userId),
            'currentType' => $type,
            'currentRead' => $read,
            'types' => Notification::TYPE_LABELS,
            'extraScripts' => ['js/notifications.js'],
            'pagination' => PaginationService::make(
                $total,
                self::PER_PAGE,
                $page,
                '/notifications',
                array_filter(['type' => $type, 'read' => $read], static fn (string $v): bool => $v !== '')
            ),
        ]);
    }

    /** JSON cho chuông header: chỉ trả số chưa đọc, không đụng tới nội dung. */
    public function count(Request $request): Response
    {
        return $this->json(['ok' => true, 'unread' => Notification::unreadCount((int) Auth::id())]);
    }

    /**
     * "Đánh dấu tất cả đã đọc": dọn nhóm chat qua sp_mark_conversation_read để messages.status
     * đổi theo, phần còn lại đánh dấu hàng loạt qua Notification::markAllReadExceptMessages.
     */
    public function read(Request $request): Response
    {
        $userId = (int) Auth::id();
        $targets = array_slice(
            array_values(array_unique(array_merge(
                Notification::unreadConversationIds($userId),
                Conversation::unreadConversationIds($userId)
            ))),
            0,
            self::MARK_ALL_LIMIT
        );

        $marked = 0;
        foreach ($targets as $conversationId) {
            $marked += Message::markRead($conversationId, $userId);
        }

        $marked += Notification::markAllReadExceptMessages($userId);

        if (!$request->wantsJson()) {
            return $this->redirectWithFlash(
                'notifications',
                $marked > 0 ? 'success' : 'info',
                $marked > 0 ? 'Đã đánh dấu ' . $marked . ' thông báo là đã đọc.' : 'Không còn thông báo nào chưa đọc.'
            );
        }

        return $this->json([
            'ok' => true,
            'marked' => $marked,
            'unread' => Notification::unreadCount($userId),
        ]);
    }

    /**
     * Đánh dấu một thông báo. Route này là đích bắn AJAX khi bấm vào dòng thông báo, vì thế
     * người ngoài chủ thông báo nhận 404 chứ không phải 403 - tránh dò id trên bảng notifications.
     */
    public function readOne(Request $request): Response
    {
        $userId = (int) Auth::id();
        $notificationId = (int) $request->param('id', 0);
        $notification = $notificationId > 0 ? Notification::findForUser($notificationId, $userId) : null;

        if ($notification === null) {
            $this->abort(404, 'Không tìm thấy thông báo.');
        }

        // Tin nhắn chat vẫn cần thủ tục của DB để đánh dấu luôn phía hội thoại.
        if ((string) $notification['type'] === 'NEW_MESSAGE' && (string) $notification['ref_type'] === 'CONVERSATION') {
            $marked = Message::markRead((int) $notification['ref_id'], $userId);
        } else {
            $marked = Notification::markRead($userId, [$notificationId]);
        }

        if (!$request->wantsJson()) {
            return $this->backWithFlash($marked > 0 ? 'success' : 'info', $marked > 0
                ? 'Đã đánh dấu thông báo là đã đọc.'
                : 'Thông báo này đã được đánh dấu đọc trước đó.');
        }

        return $this->json([
            'ok' => true,
            'marked' => $marked,
            'unread' => Notification::unreadCount($userId),
        ]);
    }

    /**
     * Số chưa đọc theo từng kiểu, dùng cho nhãn bộ lọc trên trang /notifications.
     *
     * @return array<string, int>
     */
    private function unreadByType(int $userId): array
    {
        $counts = array_fill_keys(array_keys(Notification::TYPE_LABELS), 0);

        foreach (Notification::unreadTypeCounts($userId) as $row) {
            $counts[(string) $row['type']] = (int) $row['total'];
        }

        return $counts;
    }

    /** Chỉ nhận đúng giá trị ENUM notifications.type; khác = không lọc. */
    private function typeFilter(string $raw): string
    {
        $type = strtoupper(trim($raw));

        return array_key_exists($type, Notification::TYPE_LABELS) ? $type : '';
    }

    /** '0' = chưa đọc, '1' = đã đọc, còn lại hiểu là không lọc. */
    private function readFilter(string $raw): string
    {
        return in_array($raw, ['0', '1'], true) ? $raw : '';
    }
}
