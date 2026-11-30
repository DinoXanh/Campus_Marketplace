<?php

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;

/**
 * Bắt buộc đăng nhập. Trang cần tài khoản ACTIVE; tài khoản LOCKED bị đăng xuất.
 */
final class AuthMiddleware implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        if (!Auth::check()) {
            if ($request->wantsJson()) {
                return Response::json(['ok' => false, 'message' => 'Vui lòng đăng nhập để tiếp tục.'], 401);
            }

            Flash::warning('Vui lòng đăng nhập để tiếp tục.');

            return Response::redirect('/login', ['next' => $request->fullPath()]);
        }

        $status = (string) (Auth::user()['status'] ?? '');

        if ($status === 'LOCKED') {
            Auth::logout();
            Flash::error('Tài khoản của bạn đã bị khóa. Vui lòng liên hệ quản trị viên.');

            return $request->wantsJson()
                ? Response::json(['ok' => false, 'message' => 'Tài khoản đã bị khóa.'], 403)
                : Response::redirect('/login');
        }

        return $next($request);
    }
}
