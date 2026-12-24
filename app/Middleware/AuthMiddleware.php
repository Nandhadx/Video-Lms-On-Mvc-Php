<?php
declare(strict_types=1);
namespace App\Middleware;

use Core\Auth;

final class AuthMiddleware
{
    public function handle(): void
    {
        if (!Auth::check()) {
            flash('warning', 'Please log in to continue.');
            redirect('login');
        }
    }
}
