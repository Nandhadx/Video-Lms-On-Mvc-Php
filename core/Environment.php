<?php
declare(strict_types=1);
namespace Core;

final class Environment
{
    private const DATABASE_KEYS = ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS'];

    private static bool $loaded = false;
    private static array $processValues = [];

    public static function load(?string $path = null): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;

        foreach (self::DATABASE_KEYS as $key) {
            $value = getenv($key);
            if ($value !== false && ($value !== '' || $key === 'DB_PASS')) {
                self::$processValues[$key] = (string)$value;
            }
        }

        $path ??= ROOT_PATH . '/.env';
        if (!is_file($path)) {
            return;
        }
        if (!is_readable($path)) {
            throw new \RuntimeException('The environment file is not readable.');
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new \RuntimeException('The environment file could not be read.');
        }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = substr($line, 7);
            }
            if (!str_contains($line, '=')) {
                continue;
            }

            [$key, $rawValue] = explode('=', $line, 2);
            $key = trim($key);
            $currentValue = getenv($key);
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)
                || ($currentValue !== false && ($currentValue !== '' || $key === 'DB_PASS'))) {
                continue;
            }

            $value = self::decodeValue(trim($rawValue));
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }

    public static function processValue(string $key): ?string
    {
        $value = self::$processValues[$key] ?? null;
        return $value === '' && $key !== 'DB_PASS' ? null : $value;
    }

    /** @param array<string,string> $values */
    public static function writeDatabaseConfig(array $values): void
    {
        $path = ROOT_PATH . '/.env';
        foreach (self::DATABASE_KEYS as $key) {
            if (!\array_key_exists($key, $values)) {
                throw new \InvalidArgumentException('All database environment values are required.');
            }
            if (preg_match('/[\r\n\0]/', $values[$key])) {
                throw new \InvalidArgumentException('Database environment values cannot contain line breaks.');
            }
        }

        if (is_file($path) && !is_writable($path)) {
            throw new \RuntimeException('The .env file is not writable by the PHP process.');
        }
        if (!is_file($path) && !is_writable(ROOT_PATH)) {
            throw new \RuntimeException('The application folder must be writable to create .env.');
        }

        $contents = '';
        if (is_file($path)) {
            $contents = file_get_contents($path);
            if ($contents === false) {
                throw new \RuntimeException('The existing .env file could not be read.');
            }
        }

        $lines = $contents === '' ? [] : preg_split('/\r\n|\n|\r/', $contents);
        if ($lines === false) {
            throw new \RuntimeException('The existing .env file could not be parsed.');
        }

        $written = [];
        $updated = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*(?:export\s+)?(DB_HOST|DB_PORT|DB_NAME|DB_USER|DB_PASS)\s*=/', $line, $match)) {
                $key = $match[1];
                if (isset($written[$key])) {
                    continue;
                }
                $updated[] = $key . '=' . self::encodeValue($values[$key]);
                $written[$key] = true;
                continue;
            }
            $updated[] = $line;
        }
        foreach (self::DATABASE_KEYS as $key) {
            if (!isset($written[$key])) {
                $updated[] = $key . '=' . self::encodeValue($values[$key]);
            }
        }

        if (file_put_contents($path, implode(PHP_EOL, $updated) . PHP_EOL, LOCK_EX) === false) {
            throw new \RuntimeException('The database settings could not be saved to .env.');
        }
    }

    private static function decodeValue(string $value): string
    {
        $length = \strlen($value);
        if ($length >= 2 && $value[0] === '"' && $value[$length - 1] === '"') {
            return stripcslashes(substr($value, 1, -1));
        }
        if ($length >= 2 && $value[0] === "'" && $value[$length - 1] === "'") {
            return substr($value, 1, -1);
        }

        return trim((string)preg_replace('/\s+#.*$/', '', $value));
    }

    private static function encodeValue(string $value): string
    {
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    }
}
