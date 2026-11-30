<?php

namespace App\Core;

use Throwable;

/**
 * Bộ xử lý exception tập trung: biến mọi lỗi thành phản hồi thân thiện, chi tiết kỹ thuật
 * chỉ ghi ra storage/logs.
 */
final class Handler
{
    public static function render(Throwable $e, Request $request): Response
    {
        if ($e instanceof ValidationException) {
            Session::set('_old', self::oldInput($request));
            Session::set('_errors', $e->errors());
            Flash::error($e->firstMessage());

            return $request->wantsJson()
                ? Response::json(['ok' => false, 'message' => $e->firstMessage(), 'errors' => $e->errors()], 422)
                : Response::back();
        }

        if ($e instanceof BusinessException) {
            // Lỗi nghiệp vụ (SQLSTATE 45000) => hiển thị đúng thông báo tiếng Việt cho người dùng
            if ($request->wantsJson()) {
                return Response::json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            Flash::error($e->getMessage());
            Session::set('_old', self::oldInput($request));

            return Response::back();
        }

        if ($e instanceof HttpException) {
            $status = $e->status();

            if ($status >= 500) {
                Logger::exception($e, ['path' => $request->path()]);
            }

            return $request->wantsJson()
                ? Response::json(['ok' => false, 'message' => $e->getMessage()], $status)
                : self::errorPage($status, $e->getMessage(), $e);
        }

        if ($e instanceof DatabaseException) {
            Logger::exception($e, ['path' => $request->path()]);

            if ($request->wantsJson()) {
                return Response::json(['ok' => false, 'message' => 'Hệ thống đang gặp sự cố, vui lòng thử lại sau.'], 500);
            }

            return self::errorPage(500, 'Hệ thống đang gặp sự cố, vui lòng thử lại sau.', $e);
        }

        Logger::exception($e, ['path' => $request->path(), 'method' => $request->method()]);

        if ($request->wantsJson()) {
            $message = config('app.debug') ? $e->getMessage() : 'Hệ thống đang gặp sự cố, vui lòng thử lại sau.';

            return Response::json(['ok' => false, 'message' => $message], 500);
        }

        return self::errorPage(500, HttpException::defaultMessage(500), $e);
    }

    /**
     * Dữ liệu nhập lại cho form: loại bỏ mật khẩu/token để không lưu bản rõ trong session.
     *
     * @return array<string, mixed>
     */
    private static function oldInput(Request $request): array
    {
        return array_filter(
            $request->body(),
            static fn (string $key): bool => preg_match('/password|passwd|token|secret|otp/i', $key) !== 1,
            ARRAY_FILTER_USE_KEY
        );
    }

    private static function errorPage(int $status, string $message, ?Throwable $e = null): Response
    {
        $template = match (true) {
            $status === 419 => 'errors/419',
            in_array($status, [401, 403], true) => 'errors/403',
            in_array($status, [400, 404, 405, 408, 429], true) => 'errors/404',
            $status >= 500 => 'errors/500',
            default => 'errors/500',
        };

        $data = [
            'status' => $status,
            'message' => $message ?: HttpException::defaultMessage($status),
            'title' => 'Lỗi ' . $status . ' - ' . config('app.name', 'Campus Marketplace'),
            'appName' => (string) config('app.name', 'Campus Marketplace'),
            'authUser' => Auth::user(),
            'flashes' => [],
            'errors' => [],
            'oldInput' => [],
            'debugTrace' => (config('app.debug') && show_dev_ui() && $e !== null) ? $e->getFile() . ':' . $e->getLine() . ' - ' . $e->getMessage() : null,
        ];

        try {
            $html = View::render($template, $data, 'main');
        } catch (Throwable) {
            // Layout lỗi (chưa import DB, thiếu file...) => trả HTML tối giản để không trắng trang
            $html = '<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>Lỗi '
                . $status . '</title></head><body><h1>Lỗi ' . $status . '</h1><p>'
                . htmlspecialchars($data['message'], ENT_QUOTES, 'UTF-8') . '</p></body></html>';
        }

        return Response::html($html, $status);
    }
}
