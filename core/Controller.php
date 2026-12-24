<?php
declare(strict_types=1);
namespace Core;

abstract class Controller
{
    protected function view(string $view, array $data = [], string $layout = 'layouts/dashboard'): void
    {
        $user = auth_user();
        if ($layout === 'layouts/dashboard' && ($user['role'] ?? null) === 'student') {
            $layout = 'layouts/student';
        }

        extract($data, EXTR_SKIP);
        ob_start();
        require ROOT_PATH . "/views/$view.php";
        $content = ob_get_clean();
        require ROOT_PATH . "/views/$layout.php";
        Session::clearOld();
    }

    protected function input(string $key, string $default = ''): string
    {
        return trim((string)($_POST[$key] ?? $default));
    }
}
