<?php
declare(strict_types=1);
namespace App\Middleware;

use Core\Auth;

final class GuestMiddleware
{
    public function handle(): void
    {
        if (Auth::check()) { redirect(dashboard_path_for(Auth::role())); }
    }
}
