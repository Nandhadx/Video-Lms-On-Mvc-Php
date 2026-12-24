<?php
// Usage: php database/create_admin.php admin@example.com "StrongPassword123" "First" "Last"
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit('CLI only.'); }
require dirname(__DIR__) . '/core/bootstrap.php';
use Core\Database;

[$script, $email, $password, $first, $last] = array_pad($argv, 5, null);
$first ??= 'Site'; $last ??= 'Admin';
if (!$email || !$password || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
    exit("Usage: php database/create_admin.php <email> <password (8+ chars)> [first] [last]\n");
}
if (Database::fetchValue("SELECT 1 FROM users WHERE email = ?", [strtolower($email)])) { exit("User already exists.\n"); }

Database::transaction(function () use ($email, $password, $first, $last) {
    $roleId = (int)Database::fetchValue("SELECT id FROM roles WHERE slug='admin'");
    Database::execute("INSERT INTO users (role_id,email,password_hash,status,approval_status,approved_at) VALUES (?,?,?,?,?,NOW())",
        [$roleId, strtolower($email), password_hash($password, PASSWORD_DEFAULT), 'active', 'approved']);
    Database::execute("INSERT INTO user_profiles (user_id, first_name, last_name) VALUES (?,?,?)", [Database::lastId(), $first, $last]);
});
echo "Admin created: $email\n";
