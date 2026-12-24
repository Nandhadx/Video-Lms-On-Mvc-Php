<?php
declare(strict_types=1);

use Core\Session;
use Core\Csrf;

function config(string $file, ?string $key = null, mixed $default = null): mixed
{
    static $cache = [];
    if (!isset($cache[$file])) { $cache[$file] = require ROOT_PATH . "/config/$file.php"; }
    if ($key === null) { return $cache[$file]; }
    return $cache[$file][$key] ?? $default;
}

function e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $path = ''): string { return BASE_PATH . '/' . ltrim($path, '/'); }
function asset(string $path): string { return url('assets/' . ltrim($path, '/')); }

function site_url(string $path = ''): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = trim((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $host = preg_replace('/[^a-z0-9\.\-\:\[\]]/i', '', $host) ?: 'localhost';
    $base = rtrim(BASE_PATH, '/');
    $path = '/' . ltrim($path, '/');
    if ($path === '/') { $path = ''; }
    return ($https ? 'https://' : 'http://') . $host . $base . $path;
}

function canonical_url(): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    return site_url($path);
}

function redirect(string $path): never
{
    header('Location: ' . (str_starts_with($path, 'http') ? $path : url($path)));
    exit;
}

function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">'; }
function csrf_token(): string { return Csrf::token(); }

function flash(string $type, string $message): void { Session::flash($type, $message); }
function old(string $key, string $default = ''): string { return e(Session::old($key, $default)); }

function auth_user(): ?array { return Core\Auth::user(); }

function slugify(string $text): string
{
    $text = strtolower(trim(preg_replace('~[^\pL\d]+~u', '-', $text), '-'));
    return $text !== '' ? $text : 'n-a';
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function dashboard_path_for(string $role): string
{
    return match ($role) { 'admin' => 'admin/dashboard', 'instructor' => 'instructor/dashboard', default => 'student/dashboard' };
}

/** Current URL path + query with overrides (null removes a key). Used by pagination/sort links. */
function query_url(array $overrides = []): string
{
    $q = array_merge($_GET, $overrides);
    $q = array_filter($q, fn($v) => $v !== null && $v !== '');
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    return $path . ($q ? '?' . http_build_query($q) : '');
}

function abort_request(int $code, string $msg): never
{
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') {
        json_response(['success' => false, 'message' => $msg], $code);
    }
    http_response_code($code);
    $title = $code; $msg = $msg;
    require ROOT_PATH . '/views/layouts/error.php';
    exit;
}

function role_prefix(): string { return Core\Auth::role() ?? 'student'; }

function money(float|string|null $v): string
{
    $cur = App\Services\Settings::get('currency', 'INR');
    return $cur . ' ' . number_format((float)$v, 2);
}
