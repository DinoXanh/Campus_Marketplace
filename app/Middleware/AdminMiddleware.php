<?php

namespace App\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

/**
 * Chỉ cho tài khoản có role ADMIN đi qua. Đồng nhất với fn_is_admin() trong DB:
 * role = ADMIN và status = ACTIVE.
 */
final class AdminMiddleware implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        if (!Auth::check()) {
            throw new HttpException(401, 'Vui lòng đăng nhập để tiếp tục.');
        }

        if (!Auth::isAdmin()) {
            throw new HttpException(403);
        }

        return $next($request);
    }
}
