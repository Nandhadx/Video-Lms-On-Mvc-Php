<?php
declare(strict_types=1);
namespace App\Services;

use Core\{Auth, Database};

final class ActivityLog
{
    public static function log(string $action, ?string $entity = null, ?int $id = null, ?string $details = null): void
    {
        Database::execute(
            "INSERT INTO activity_logs (user_id, action, entity_type, entity_id, details, ip_address) VALUES (?,?,?,?,?,?)",
            [Auth::id(), $action, $entity, $id, $details, $_SERVER['REMOTE_ADDR'] ?? null]);
    }
}
