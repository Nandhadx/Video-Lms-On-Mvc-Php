<?php
declare(strict_types=1);
namespace App\Services;

use Core\Database;
use Core\Environment;
use PDO;
use PDOException;

final class InstallerService
{
    public static function status(): string
    {
        try {
            $pdo = Database::pdo();
            $tableCount = (int)$pdo->query(
                'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()'
            )->fetchColumn();
            if ($tableCount === 0) {
                return 'empty';
            }

            $hasUsers = (int)$pdo->query(
                "SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = DATABASE() AND table_name = 'users'"
            )->fetchColumn();
            if ($hasUsers === 0) {
                return 'incomplete';
            }

            return (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0
                ? 'installed'
                : 'incomplete';
        } catch (PDOException) {
            return 'unavailable';
        }
    }

    /** @return array{db_host:string,db_port:string,db_name:string,db_user:string} */
    public static function formDefaults(): array
    {
        $config = config('database');
        return [
            'db_host' => (string)($config['host'] ?? '127.0.0.1'),
            'db_port' => (string)($config['port'] ?? '3306'),
            'db_name' => (string)($config['database'] ?? 'video_lms'),
            'db_user' => (string)($config['username'] ?? ''),
        ];
    }

    /** @param array<string,mixed> $input */
    public static function install(array $input): void
    {
        if (!\in_array(self::status(), ['empty', 'unavailable'], true)) {
            throw new \RuntimeException('The configured database is not ready for first-time installation.');
        }

        $defaults = self::formDefaults();
        $host = self::inputValue($input, 'db_host', 'DB_HOST', $defaults['db_host']);
        $port = self::inputValue($input, 'db_port', 'DB_PORT', $defaults['db_port']);
        $name = self::inputValue($input, 'db_name', 'DB_NAME', $defaults['db_name']);
        $user = self::inputValue($input, 'db_user', 'DB_USER', $defaults['db_user']);
        $password = self::inputValue($input, 'db_pass', 'DB_PASS', '');

        if (!preg_match('/^[A-Za-z0-9._:-]{1,255}$/', $host)) {
            throw new \InvalidArgumentException('Enter a valid database host.');
        }
        if (!ctype_digit($port) || (int)$port < 1 || (int)$port > 65535) {
            throw new \InvalidArgumentException('Enter a valid database port.');
        }
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
            throw new \InvalidArgumentException('Database name may contain only letters, numbers, and underscores.');
        }
        if ($user === '' || \strlen($user) > 128) {
            throw new \InvalidArgumentException('Enter a valid database username.');
        }
        if (preg_match('/[\r\n\0]/', $password)) {
            throw new \InvalidArgumentException('The database password cannot contain line breaks.');
        }

        $server = new PDO(
            "mysql:host=$host;port=$port;charset=utf8mb4",
            $user,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );

        $databaseCheck = $server->prepare('SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = ?');
        $databaseCheck->execute([$name]);
        $databaseExists = (int)$databaseCheck->fetchColumn() > 0;
        if ($databaseExists) {
            $tableCheck = $server->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ?');
            $tableCheck->execute([$name]);
            if ((int)$tableCheck->fetchColumn() > 0) {
                throw new \InvalidArgumentException('That database already contains tables. Choose an empty database; the installer will not overwrite existing data.');
            }
        }

        $createdDatabase = false;
        try {
            if (!$databaseExists) {
                $server->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $createdDatabase = true;
            }
            $server->exec("USE `$name`");

            self::importFile($server, ROOT_PATH . '/database/install.sql');

            Environment::writeDatabaseConfig([
                'DB_HOST' => $host,
                'DB_PORT' => $port,
                'DB_NAME' => $name,
                'DB_USER' => $user,
                'DB_PASS' => $password,
            ]);
        } catch (\Throwable $error) {
            if ($createdDatabase) {
                try {
                    $server->exec("DROP DATABASE `$name`");
                } catch (\Throwable $cleanupError) {
                    error_log('Installer cleanup failed: ' . $cleanupError->getMessage());
                }
            }
            throw $error;
        }
    }

    /** @param array<string,mixed> $input */
    private static function inputValue(array $input, string $field, string $key, string $default): string
    {
        $value = $input[$field] ?? '';
        if (!\is_string($value)) {
            throw new \InvalidArgumentException('Enter valid database connection details.');
        }
        if ($field !== 'db_pass') {
            $value = trim($value);
        }

        $processValue = Environment::processValue($key);
        if ($processValue !== null) {
            if ($value !== '' && $value !== $processValue) {
                throw new \InvalidArgumentException("$key is controlled by the server environment. Update it there instead.");
            }
            return $processValue;
        }

        return $value !== '' ? $value : $default;
    }

    private static function importFile(PDO $pdo, string $path): void
    {
        $sql = file_get_contents($path);
        if ($sql === false) {
            throw new \RuntimeException('A required database initialization file could not be read.');
        }

        $sections = preg_split('/^-- VIDEO_LMS_SEED_START[ \t]*\r?$/m', $sql);
        if ($sections === false || !isset($sections[1]) || isset($sections[2])) {
            throw new \RuntimeException('The combined database file is missing its demo-seed section marker.');
        }

        self::executeSql($pdo, $sections[0]);
        $pdo->beginTransaction();
        try {
            self::executeSql($pdo, $sections[1]);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    private static function executeSql(PDO $pdo, string $sql): void
    {
        foreach (self::splitStatements($sql) as $index => $statement) {
            if (preg_match('/^(?:CREATE\s+DATABASE|USE)\b/i', ltrim($statement))) {
                continue;
            }
            try {
                $pdo->exec($statement);
            } catch (PDOException $error) {
                $statementNumber = $index + 1;
                throw new \RuntimeException(
                    'Database initialization failed at statement ' . $statementNumber . '. Check the MySQL version and privileges.',
                    0,
                    $error
                );
            }
        }
    }

    /** @return list<string> */
    private static function splitStatements(string $sql): array
    {
        $statements = [];
        $statement = '';
        $quote = null;
        $lineComment = false;
        $blockComment = false;
        $length = \strlen($sql);

        for ($index = 0; $index < $length; $index++) {
            $character = $sql[$index];
            $next = $sql[$index + 1] ?? '';

            if ($lineComment) {
                if ($character === "\n") {
                    $lineComment = false;
                    $statement .= "\n";
                }
                continue;
            }
            if ($blockComment) {
                if ($character === '*' && $next === '/') {
                    $blockComment = false;
                    $index++;
                }
                continue;
            }
            if ($quote !== null) {
                $statement .= $character;
                if ($quote !== '`' && $character === '\\' && $next !== '') {
                    $statement .= $next;
                    $index++;
                } elseif ($character === $quote) {
                    if ($next === $quote) {
                        $statement .= $next;
                        $index++;
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }

            $commentSuffix = $sql[$index + 2] ?? '';
            if ($character === '-' && $next === '-' && ($commentSuffix === '' || ctype_space($commentSuffix))) {
                $lineComment = true;
                $index++;
                continue;
            }
            if ($character === '#') {
                $lineComment = true;
                continue;
            }
            if ($character === '/' && $next === '*') {
                $blockComment = true;
                $index++;
                continue;
            }
            if ($character === "'" || $character === '"' || $character === '`') {
                $quote = $character;
                $statement .= $character;
                continue;
            }
            if ($character === ';') {
                $trimmed = trim($statement, " \t\n\r\0\x0B\xEF\xBB\xBF");
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $statement = '';
                continue;
            }
            $statement .= $character;
        }

        if ($quote !== null || $blockComment) {
            throw new \RuntimeException('A database initialization file contains an incomplete SQL statement.');
        }
        $remaining = trim($statement, " \t\n\r\0\x0B\xEF\xBB\xBF");
        if ($remaining !== '') {
            $statements[] = $remaining;
        }

        return $statements;
    }
}
