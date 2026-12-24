<?php
declare(strict_types=1);
namespace App\Middleware;

use Core\Auth;

final class RoleMiddleware
{
    public function __construct(private array $roles) {}

    public function handle(): void
    {
        if (!Auth::check()) { flash('warning', 'Please log in to continue.'); redirect('login'); }
        if (!Auth::hasRole(...$this->roles)) {
            http_response_code(403);
            $title = 403; $msg = 'You do not have permission to access this page.';
            require ROOT_PATH . '/views/layouts/error.php';
            exit;
        }
    }
}
