<?php

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;

/**
 * Hợp đồng middleware: chặn/đi tiếp request qua $next.
 */
interface Middleware
{
    /** @param callable(Request): Response $next */
    public function handle(Request $request, callable $next): Response;
}
