<?php
declare(strict_types=1);
namespace App\Controllers\Shared;

use App\Services\NotificationService;
use Core\{Auth, Controller};

/** JSON endpoints for the header notification bell. */
final class NotificationController extends Controller
{
    public function index(): void
    {
        $uid = Auth::id();
        json_response([
            'unread' => NotificationService::unreadCount($uid),
            'items'  => NotificationService::recent($uid, 20),
        ]);
    }

    public function markRead(string $id): void
    {
        NotificationService::markRead(Auth::id(), (int)$id);
        json_response(['ok' => true, 'unread' => NotificationService::unreadCount(Auth::id())]);
    }

    public function markAll(): void
    {
        NotificationService::markAllRead(Auth::id());
        json_response(['ok' => true, 'unread' => 0]);
    }
}
