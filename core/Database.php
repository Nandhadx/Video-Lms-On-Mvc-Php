<?php
declare(strict_types=1);
namespace Core;

use PDO;
use PDOStatement;

final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $c = config('database');
            $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['database']};charset={$c['charset']}";
            self::$pdo = new PDO($dsn, $c['username'], $c['password'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        }
        return self::$pdo;
    }

    public static function query(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st;
    }

    public static function fetchAll(string $sql, array $params = []): array { return self::query($sql, $params)->fetchAll(); }
    public static function fetchOne(string $sql, array $params = []): ?array { return self::query($sql, $params)->fetch() ?: null; }
    public static function fetchValue(string $sql, array $params = []): mixed { return self::query($sql, $params)->fetchColumn(); }
    public static function execute(string $sql, array $params = []): int { return self::query($sql, $params)->rowCount(); }
    public static function lastId(): int { return (int)self::pdo()->lastInsertId(); }

    /** Runs $fn inside a transaction; rolls back and rethrows on failure. */
    public static function transaction(callable $fn): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }
}
