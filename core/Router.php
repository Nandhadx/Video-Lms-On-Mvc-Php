<?php
declare(strict_types=1);
namespace Core;

use App\Middleware\{AuthMiddleware, GuestMiddleware, RoleMiddleware};

final class Router
{
    private array $routes = [];

    public function get(string $path, array $handler, array $mw = []): void  { $this->add('GET', $path, $handler, $mw); }
    public function post(string $path, array $handler, array $mw = [], bool $csrf = true): void { $this->add('POST', $path, $handler, $mw, $csrf); }

    private function add(string $method, string $path, array $handler, array $mw, bool $csrf = true): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', rtrim($path, '/') ?: '/') . '$#';
        $this->routes[] = compact('method', 'regex', 'handler', 'mw', 'csrf');
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        if (BASE_PATH !== '' && str_starts_with($path, BASE_PATH)) { $path = substr($path, strlen(BASE_PATH)); }
        $path = rtrim($path, '/') ?: '/';

        foreach ($this->routes as $r) {
            if ($r['method'] !== $method || !preg_match($r['regex'], $path, $m)) { continue; }
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);

            // CSRF is enforced on every state-changing request.
            if ($method !== 'GET' && $r['csrf']) {
                $token = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
                if (!Csrf::verify($token)) { $this->abort(419, 'Invalid or expired security token. Please go back and retry.'); }
            }
            foreach ($r['mw'] as $name) { $this->runMiddleware($name); }

            [$class, $action] = $r['handler'];
            (new $class())->$action(...array_values($params));
            return;
        }
        $this->abort(404, 'Page not found.');
    }

    private function runMiddleware(string $name): void
    {
        [$key, $arg] = array_pad(explode(':', $name, 2), 2, null);
        match ($key) {
            'auth'  => (new AuthMiddleware())->handle(),
            'guest' => (new GuestMiddleware())->handle(),
            'role'  => (new RoleMiddleware(explode(',', (string)$arg)))->handle(),
            default => throw new \RuntimeException("Unknown middleware: $name"),
        };
    }

    public function abort(int $code, string $message): never
    {
        http_response_code($code);
        $isJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
        if ($isJson) { json_response(['success' => false, 'message' => $message], $code); }
        $title = $code; $msg = $message;
        require ROOT_PATH . '/views/layouts/error.php';
        exit;
    }
}
