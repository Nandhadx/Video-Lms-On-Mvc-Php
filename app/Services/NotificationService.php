<?php
declare(strict_types=1);
namespace App\Services;

use Core\Database;

final class NotificationService
{
    public static function create(int $userId, string $type, string $title, ?string $body = null, ?string $link = null): void
    {
        Database::execute(
            "INSERT INTO notifications (user_id, type, title, body, link) VALUES (?,?,?,?,?)",
            [$userId, $type, $title, $body, $link]
        );
    }

    /** @return list<array> */
    public static function recent(int $userId, int $limit = 15): array
    {
        return Database::fetchAll(
            "SELECT id, type, title, body, link, read_at, created_at, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age_seconds
             FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT " . (int)$limit,
            [$userId]
        );
    }

    public static function unreadCount(int $userId): int
    {
        return (int)Database::fetchValue(
            "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL",
            [$userId]
        );
    }

    public static function markRead(int $userId, int $id): bool
    {
        $n = Database::execute(
            "UPDATE notifications SET read_at = NOW() WHERE id = ? AND user_id = ? AND read_at IS NULL",
            [$id, $userId]
        );
        return $n > 0;
    }

    public static function markAllRead(int $userId): void
    {
        Database::execute(
            "UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL",
            [$userId]
        );
    }
}
