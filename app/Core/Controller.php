<?php

namespace App\Core;

use App\Models\Conversation;
use App\Models\Notification;

/**
 * Controller cơ sở: mỏng, chỉ nhận Request -> validate -> gọi Model/Service -> trả View/JSON.
 * Không viết SQL trong Controller.
 */
abstract class Controller
{
    protected Request $request;

    public function __construct(Request $request)
    {
        $this->request = $request;
    }

    /** Render view với layout mặc định của site (layouts/main). */
    protected function view(string $template, array $data = [], string $layout = 'main'): Response
    {
        $data = array_merge($this->sharedViewData(), $data);

        return Response::html(View::render($template, $data, $template === '' ? null : $layout));
    }

    /** Render view không dùng layout (trang lỗi toàn màn hình, JSON error...). */
    protected function fragment(string $template, array $data = []): Response
    {
        return Response::html(View::render($template, array_merge($this->sharedViewData(), $data), null));
    }

    /** @param array<string, mixed> $data */
    protected function json(mixed $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    protected function redirect(string $path, int $status = 302): Response
    {
        return Response::make('', $status, ['Location' => preg_match('#^https?://#i', $path) === 1 ? $path : url($path)]);
    }

    /** @param array<string, mixed> $query */
    protected function redirectTo(string $path, array $query = []): Response
    {
        return Response::redirect($path, $query);
    }

    protected function back(): Response
    {
        return Response::back();
    }

    /** Redirect kèm flash message - mẫu chuẩn sau mỗi thao tác POST. */
    protected function backWithFlash(string $type, string $message): Response
    {
        Flash::add($type, $message);

        return $this->back();
    }

    protected function redirectWithFlash(string $path, string $type, string $message): Response
    {
        Flash::add($type, $message);

        return $this->redirect($path);
    }

    /**
     * Validate dữ liệu request; thất bại ném ValidationException (Handler lo phần hiển thị).
     *
     * @param array<string, string> $rules
     * @param array<string, string> $labels
     * @return array<string, mixed>
     */
    protected function validate(array $rules, ?array $labels = null): array
    {
        return Validator::validate($this->request->all(), $rules, $labels ?? $this->defaultLabels());
    }

    /** Validate nhưng không ném exception, trả về Validator để Controller tự xử lý. */
    protected function validator(array $data, array $rules, ?array $labels = null): Validator
    {
        return Validator::make($data, $rules, $labels ?? $this->defaultLabels());
    }

    /** @return array<string, string> Nhãn tiếng Việt hay dùng; Controller có thể ghi đè. */
    protected function defaultLabels(): array
    {
        return [
            'email' => 'email',
            'password' => 'mật khẩu',
            'password_confirmation' => 'mật khẩu nhập lại',
            'full_name' => 'họ tên',
            'title' => 'tiêu đề',
            'description' => 'mô tả',
            'price' => 'giá',
            'category_id' => 'danh mục',
            'content' => 'nội dung',
            'keyword' => 'từ khóa',
            'rating' => 'điểm đánh giá',
        ];
    }

    /** Dữ liệu luôn có sẵn trong view: user hiện tại, flash, old input, errors. */
    protected function sharedViewData(): array
    {
        $errors = Session::get('_errors', []);
        $oldInput = Session::get('_old', []);
        $demoLink = Session::get('_demoLink');
        $user = Auth::user();

        // Lỗi validate, dữ liệu nhập lại và liên kết demo chỉ dùng cho một lần render
        Session::forget('_errors');
        Session::forget('_old');
        Session::forget('_demoLink');

        return [
            'appName' => (string) config('app.name', 'Campus Marketplace'),
            'authUser' => $user,
            'flashes' => Flash::pull(),
            'errors' => is_array($errors) ? $errors : [],
            'oldInput' => is_array($oldInput) ? $oldInput : [],
            'demoLink' => is_string($demoLink) ? $demoLink : '',
            'currentPath' => $this->request->path(),
            // Header luôn cần hai con số này; cả hai đều đếm trên index có sẵn nên rẻ.
            'notificationCount' => $user === null ? 0 : Notification::unreadCount((int) $user['user_id']),
            'messageUnread' => $user === null ? 0 : Conversation::unreadTotal((int) $user['user_id']),
        ];
    }

    /**
     * Khi chạy local, email chỉ ghi ra storage/mails nên hiển thị tạm liên kết trên màn hình
     * để giáo viên/demo bấm được ngay. Không áp dụng ở môi trường thật.
     */
    protected function showDemoLink(string $url): void
    {
        if (show_dev_ui()) {
            Session::set('_demoLink', $url);
        }
    }

    /** Ngắt request với mã lỗi HTTP (403, 404...). */
    protected function abort(int $status, string $message = ''): void
    {
        throw new HttpException($status, $message);
    }

    /** Ghi log phục vụ debug admin. */
    protected function log(string $level, string $message, array $context = []): void
    {
        Logger::write($level, $message, $context);
    }
}
