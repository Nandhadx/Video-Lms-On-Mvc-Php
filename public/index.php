<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core/bootstrap.php';

use Core\Router;

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$router = new Router();
require ROOT_PATH . '/routes/web.php';

// Controllers exit early, so deliver new push notifications at shutdown.
if ($_SERVER['REQUEST_METHOD'] === 'POST' || str_contains($_SERVER['REQUEST_URI'], '/payments/')) {
    register_shutdown_function(static function (): void {
        session_write_close();
        if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); }
        try { App\Services\WebPushService::flush(); } catch (Throwable $e) { error_log('Push: ' . $e->getMessage()); }
    });
}

try {
    $router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
} catch (Throwable $e) {
    error_log((string)$e);
    $router->abort(500, config('app', 'debug') ? $e->getMessage() : 'Something went wrong. Please try again.');
}
