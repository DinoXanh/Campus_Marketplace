<?php

namespace App\Middleware;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;

/**
 * Kiểm tra CSRF token cho mọi request POST. Thiếu/sai token => HTTP 419.
 */
final class CsrfMiddleware implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        if ($request->isPost()) {
            Csrf::verify($request);
        }

        return $next($request);
    }
}
