<?php
declare(strict_types=1);
namespace Core;

final class Auth
{
    private static ?array $user = null;

    public static function user(): ?array
    {
        if (self::$user !== null) { return self::$user; }
        $id = Session::get('user_id');
        if (!$id) { return null; }
        // Always re-read from DB so role/status changes apply immediately.
        $u = Database::fetchOne(
            "SELECT u.id, u.email, u.status, u.approval_status, r.slug AS role, p.first_name, p.last_name, p.profile_image
             FROM users u JOIN roles r ON r.id = u.role_id
             LEFT JOIN user_profiles p ON p.user_id = u.id
             WHERE u.id = ? AND u.deleted_at IS NULL", [$id]);
        if (!$u || $u['status'] !== 'active' || $u['approval_status'] !== 'approved') {
            Session::forget('user_id');
            return null;
        }
        return self::$user = $u;
    }

    public static function check(): bool { return self::user() !== null; }
    public static function id(): ?int { return self::user()['id'] ?? null; }
    public static function role(): ?string { return self::user()['role'] ?? null; }
    public static function hasRole(string ...$roles): bool { return in_array(self::role(), $roles, true); }

    public static function hasPermission(string $slug): bool
    {
        $u = self::user();
        if (!$u) { return false; }
        return (bool)Database::fetchValue(
            "SELECT 1 FROM role_permissions rp
             JOIN permissions pm ON pm.id = rp.permission_id
             JOIN roles r ON r.id = rp.role_id
             WHERE r.slug = ? AND pm.slug = ? LIMIT 1", [$u['role'], $slug]);
    }

    /** @return array{ok:bool,error?:string} */
    public static function attempt(string $email, string $password): array
    {
        $email = strtolower(trim($email));
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $max = (int)config('app', 'max_login_attempts');
        $mins = (int)config('app', 'lockout_minutes');

        $fails = (int)Database::fetchValue(
            "SELECT COUNT(*) FROM login_attempts
             WHERE (email = ? OR ip_address = ?) AND was_successful = 0
               AND attempted_at > (NOW() - INTERVAL $mins MINUTE)", [$email, $ip]);
        if ($fails >= $max) {
            return ['ok' => false, 'error' => "Too many failed attempts. Try again in $mins minutes."];
        }

        $u = Database::fetchOne("SELECT id, password_hash, status, approval_status FROM users WHERE email = ? AND deleted_at IS NULL", [$email]);
        $valid = $u && password_verify($password, $u['password_hash']);
        Database::execute("INSERT INTO login_attempts (email, ip_address, was_successful) VALUES (?,?,?)", [$email, $ip, $valid ? 1 : 0]);

        if (!$valid) { return ['ok' => false, 'error' => 'Invalid email or password.']; }
        if ($u['approval_status'] === 'pending')  { return ['ok' => false, 'error' => 'Your account is awaiting admin approval.']; }
        if ($u['approval_status'] === 'rejected') { return ['ok' => false, 'error' => 'Your registration was not approved.']; }
        if ($u['status'] !== 'active')            { return ['ok' => false, 'error' => 'Your account is not active. Contact support.']; }

        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            Database::execute("UPDATE users SET password_hash = ? WHERE id = ?", [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
        }
        Session::regenerate();
        Session::set('user_id', (int)$u['id']);
        Database::execute("UPDATE users SET last_login_at = NOW() WHERE id = ?", [$u['id']]);
        self::$user = null;
        return ['ok' => true];
    }

    public static function logout(): void { self::$user = null; Session::destroy(); }
}
