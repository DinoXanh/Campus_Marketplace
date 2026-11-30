<?php

namespace App\Core;

/**
 * Router tối giản hỗ trợ GET/POST, tham số động /products/{id}, nhóm route dùng middleware.
 */
final class Router
{
    /** @var array<string, array<int, array{uri: string, regex: string, keys: array<int, string>, action: mixed, middleware: array<int, mixed>}>> */
    private array $routes = ['GET' => [], 'POST' => []];

    /** @var array<int, mixed> Middleware áp dụng cho các route khai báo trong group */
    private array $groupMiddleware = [];

    private string $groupPrefix = '';

    /** @param array<int, mixed>|mixed $middleware */
    public function get(string $uri, mixed $action, mixed $middleware = []): void
    {
        $this->add('GET', $uri, $action, $middleware);
    }

    /** @param array<int, mixed>|mixed $middleware */
    public function post(string $uri, mixed $action, mixed $middleware = []): void
    {
        $this->add('POST', $uri, $action, $middleware);
    }

    /**
     * Nhóm route dùng chung middleware và tiền tố URI (key 'prefix').
     *
     * @param array{prefix?: string, middleware?: array<int, mixed>} $options
     */
    public function group(array $options, callable $callback): void
    {
        $previousMiddleware = $this->groupMiddleware;
        $previousPrefix = $this->groupPrefix;

        $this->groupMiddleware = array_merge($previousMiddleware, (array) ($options['middleware'] ?? []));
        $this->groupPrefix = $this->joinUri($previousPrefix, (string) ($options['prefix'] ?? ''));

        $callback($this, $this->groupPrefix);

        $this->groupMiddleware = $previousMiddleware;
        $this->groupPrefix = $previousPrefix;
    }

    /** Ghép tiền tố với URI: luôn bắt đầu bằng "/", không có "/" thừa. */
    private function joinUri(string $prefix, string $uri): string
    {
        $parts = array_filter(
            [trim($prefix, '/'), trim($uri, '/')],
            static fn (string $part): bool => $part !== ''
        );

        $path = rtrim('/' . implode('/', $parts), '/');

        return $path === '' ? '/' : $path;
    }

    /** @param array<int, mixed>|mixed $middleware */
    private function add(string $method, string $uri, mixed $action, mixed $middleware): void
    {
        $keys = [];
        $pattern = preg_replace_callback(
            '#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#',
            static function (array $m) use (&$keys): string {
                $keys[] = $m[1];

                return '([^/]+)';
            },
            $this->joinUri($this->groupPrefix, $uri)
        ) ?? '/';

        // Chấp nhận cả đường dẫn có hoặc không có dấu "/" ở cuối
        $patterns = ['^' . $pattern . '$'];

        if (!str_ends_with($pattern, '/')) {
            $patterns[] = '^' . $pattern . '/$';
        }

        $this->routes[$method][] = [
            'uri' => $pattern,
            'regex' => '#(?:' . implode('|', $patterns) . ')#',
            'keys' => $keys,
            'action' => $action,
            'middleware' => array_merge($this->groupMiddleware, (array) $middleware),
        ];
    }

    public function dispatch(Request $request): Response
    {
        $method = $request->method();
        $path = $request->path();

        if ($method === 'HEAD') {
            $method = 'GET';
        }

        $routes = $this->routes[$method] ?? [];
        $otherMethodExists = false;

        foreach ($routes as $route) {
            if (preg_match($route['regex'], $path, $matches) !== 1) {
                continue;
            }

            array_shift($matches);

            $params = [];

            foreach ($route['keys'] as $index => $key) {
                $params[$key] = $matches[$index] ?? null;
            }

            $request->setRouteParams($params);

            return $this->runWithMiddleware($route['middleware'], $request, fn (): Response => $this->callAction($route['action'], $request));
        }

        // Đường dẫn có tồn tại nhưng sai method => 405, ngược lại 404
        foreach (['GET', 'POST'] as $other) {
            if ($other === $method) {
                continue;
            }

            foreach ($this->routes[$other] as $route) {
                if (preg_match($route['regex'], $path) === 1) {
                    $otherMethodExists = true;

                    break 2;
                }
            }
        }

        if ($otherMethodExists) {
            throw new HttpException(405, 'Phương thức không được hỗ trợ cho đường dẫn này.');
        }

        throw new HttpException(404);
    }

    /**
     * @param array<int, mixed> $middleware
     */
    private function runWithMiddleware(array $middleware, Request $request, callable $destination): Response
    {
        $pipeline = array_reduce(
            array_reverse($middleware),
            static function (callable $next, mixed $middleware): callable {
                return static function (Request $request) use ($middleware, $next): Response {
                    if (is_string($middleware) && class_exists($middleware)) {
                        return (new $middleware())->handle($request, $next);
                    }

                    if (is_callable($middleware)) {
                        return $middleware($request, $next);
                    }

                    return $next($request);
                };
            },
            $destination
        );

        return $pipeline($request);
    }

    private function callAction(mixed $action, Request $request): Response
    {
        if (is_callable($action) && !is_array($action)) {
            $result = $action($request);
        } elseif (is_array($action) && count($action) === 2) {
            [$class, $method] = $action;

            if (!class_exists($class)) {
                throw new HttpException(500, 'Controller không tồn tại: ' . $class);
            }

            $controller = new $class($request);

            if (!method_exists($controller, $method)) {
                throw new HttpException(500, 'Action không tồn tại: ' . $class . '::' . $method);
            }

            $result = $controller->{$method}($request);
        } elseif (is_string($action) && str_contains($action, '@')) {
            [$class, $method] = explode('@', $action, 2);

            return $this->callAction([$class, $method], $request);
        } else {
            throw new HttpException(500, 'Action không hợp lệ trong routes/web.php.');
        }

        if ($result instanceof Response) {
            return $result;
        }

        if (is_array($result)) {
            return Response::json($result);
        }

        return Response::html((string) $result);
    }

    /** @return array<string, array<int, string>> Phục vụ debug route khi APP_ENV=local. */
    public function listRoutes(): array
    {
        $list = [];

        foreach ($this->routes as $method => $routes) {
            foreach ($routes as $route) {
                $list[$method][] = $route['uri'];
            }
        }

        return $list;
    }
}
