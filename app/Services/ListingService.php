<?php
declare(strict_types=1);
namespace App\Services;

use Core\Database;

/** One implementation of server-side pagination used by every listing page. */
final class ListingService
{
    public static function paginate(string $select, string $from, array $where, array $params, string $orderBy, int $page, int $perPage = 10): array
    {
        $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $total = (int)Database::fetchValue("SELECT COUNT(*) FROM $from$w", $params);
        $pages = max(1, (int)ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;
        $rows = Database::fetchAll("SELECT $select FROM $from$w ORDER BY $orderBy LIMIT $perPage OFFSET $offset", $params);
        return compact('rows', 'total', 'page', 'pages', 'perPage');
    }

    /** Whitelisted ORDER BY: $allowed maps request key => SQL expression. */
    public static function orderBy(array $allowed, ?string $key, ?string $dir, string $default): string
    {
        $col = $allowed[$key ?? ''] ?? $allowed[$default];
        return $col . ' ' . (strtolower((string)$dir) === 'asc' ? 'ASC' : 'DESC');
    }

    public static function like(string $term): string { return '%' . addcslashes($term, '%_\\') . '%'; }
}
