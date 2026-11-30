<?php

namespace App\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;

/**
 * Chỉ cho người chưa đăng nhập đi qua (trang login/register). Ai đã đăng nhập bị đưa về trang chủ.
 */
final class GuestMiddleware implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        if (Auth::check()) {
            return Response::redirect(Auth::isAdmin() ? '/admin' : '/');
        }

        return $next($request);
    }
}
