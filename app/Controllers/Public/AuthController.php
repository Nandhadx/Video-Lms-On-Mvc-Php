<?php
declare(strict_types=1);
namespace App\Controllers\Public;

use Core\{Auth, Controller, Database, Session};

final class AuthController extends Controller
{
    public function showLogin(): void { $this->view('public/login', ['title' => 'Log in'], 'layouts/auth'); }

    public function login(): void
    {
        $email = $this->input('email');
        $result = Auth::attempt($email, (string)($_POST['password'] ?? ''));
        if (!$result['ok']) {
            Session::flashOld(['email' => $email]);
            flash('danger', $result['error']);
            redirect('login');
        }
        redirect(dashboard_path_for(Auth::role()));
    }

    public function logout(): void { Auth::logout(); Session::start(); flash('success', 'You have been logged out.'); redirect('login'); }

    public function showRegisterStudent(): void    { $this->view('public/register', ['title' => 'Student registration', 'role' => 'student'], 'layouts/auth'); }
    public function showRegisterInstructor(): void { $this->view('public/register', ['title' => 'Instructor registration', 'role' => 'instructor'], 'layouts/auth'); }
    public function registerStudent(): void    { $this->register('student'); }
    public function registerInstructor(): void { $this->register('instructor'); }

    private function register(string $role): void
    {
        $in = [
            'first_name' => $this->input('first_name'), 'last_name' => $this->input('last_name'),
            'email' => strtolower($this->input('email')), 'phone' => $this->input('phone'),
        ];
        $pass = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['password_confirm'] ?? '');
        $min = (int)config('app', 'password_min_length');

        $errors = [];
        if ($in['first_name'] === '' || mb_strlen($in['first_name']) > 100) { $errors[] = 'First name is required (max 100 characters).'; }
        if ($in['last_name'] === ''  || mb_strlen($in['last_name']) > 100)  { $errors[] = 'Last name is required (max 100 characters).'; }
        if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL)) { $errors[] = 'Enter a valid email address.'; }
        if ($in['phone'] !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $in['phone'])) { $errors[] = 'Enter a valid phone number.'; }
        if (strlen($pass) < $min) { $errors[] = "Password must be at least $min characters."; }
        if ($pass !== $confirm) { $errors[] = 'Passwords do not match.'; }
        if (!$errors && Database::fetchValue("SELECT 1 FROM users WHERE email = ?", [$in['email']])) { $errors[] = 'That email is already registered.'; }

        if ($errors) {
            Session::flashOld($in);
            foreach ($errors as $e) { flash('danger', $e); }
            redirect($role === 'student' ? 'register' : 'register/instructor');
        }

        $approval = $role === 'instructor' ? 'pending' : 'approved';
        $userId = Database::transaction(function () use ($in, $pass, $role, $approval) {
            $roleId = (int)Database::fetchValue("SELECT id FROM roles WHERE slug = ?", [$role]);
            Database::execute(
                "INSERT INTO users (role_id, email, password_hash, status, approval_status) VALUES (?,?,?,?,?)",
                [$roleId, $in['email'], password_hash($pass, PASSWORD_DEFAULT), 'active', $approval]);
            $uid = Database::lastId();
            Database::execute("INSERT INTO user_profiles (user_id, first_name, last_name, phone) VALUES (?,?,?,?)",
                [$uid, $in['first_name'], $in['last_name'], $in['phone'] ?: null]);

            if ($role === 'instructor') {   // notify every active admin
                $admins = Database::fetchAll("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug='admin' AND u.deleted_at IS NULL");
                foreach ($admins as $a) {
                    Database::execute("INSERT INTO notifications (user_id, type, title, body, link) VALUES (?,?,?,?,?)",
                        [$a['id'], 'instructor_pending', 'New instructor awaiting approval', "{$in['first_name']} {$in['last_name']} ({$in['email']}) registered.", 'admin/instructors?approval=pending']);
                }
            }
            Database::execute("INSERT INTO activity_logs (user_id, action, entity_type, entity_id, ip_address) VALUES (?,?,?,?,?)",
                [$uid, 'register', 'user', $uid, $_SERVER['REMOTE_ADDR'] ?? null]);
            return $uid;
        });

        flash('success', $role === 'instructor'
            ? 'Registration received. An administrator must approve your account before you can log in.'
            : 'Account created. You can now log in.');
        redirect('login');
    }

    public function showForgot(): void
    {
        $this->view('public/forgot', ['title' => 'Forgot password'], 'layouts/auth');
    }

    public function forgot(): void
    {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $generic = 'If that email is registered, a reset link has been prepared. Check the on-screen token in development.';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('danger', 'Enter a valid email address.');
            redirect('forgot-password');
        }

        $user = Database::fetchOne(
            "SELECT u.id FROM users u WHERE u.email = ? AND u.deleted_at IS NULL AND u.status = 'active'",
            [$email]
        );

        if ($user) {
            Database::execute(
                "UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL",
                [$user['id']]
            );
            $token = bin2hex(random_bytes(32));
            $hash  = hash('sha256', $token);
            Database::execute(
                "INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?,?, DATE_ADD(NOW(), INTERVAL 1 HOUR))",
                [$user['id'], $hash]
            );
            if (config('app', 'debug')) {
                Session::set('reset_dev_link', url('reset-password?token=' . $token));
            }
        }

        flash('success', $generic);
        redirect('forgot-password');
    }

    public function showReset(): void
    {
        $token = (string)($_GET['token'] ?? '');
        if ($token === '' || !$this->validResetToken($token)) {
            flash('danger', 'This reset link is invalid or has expired.');
            redirect('forgot-password');
        }
        $this->view('public/reset', ['title' => 'Reset password', 'token' => $token], 'layouts/auth');
    }

    public function reset(): void
    {
        $token = (string)($_POST['token'] ?? '');
        $pass  = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['password_confirm'] ?? '');
        $min = (int)config('app', 'password_min_length');

        $row = $this->validResetToken($token);
        if (!$row) {
            flash('danger', 'This reset link is invalid or has expired.');
            redirect('forgot-password');
        }

        $errors = [];
        if (strlen($pass) < $min) { $errors[] = "Password must be at least $min characters."; }
        if ($pass !== $confirm) { $errors[] = 'Passwords do not match.'; }
        if ($errors) {
            foreach ($errors as $e) { flash('danger', $e); }
            redirect('reset-password?token=' . urlencode($token));
        }

        Database::transaction(function () use ($row, $pass) {
            Database::execute(
                "UPDATE users SET password_hash = ? WHERE id = ?",
                [password_hash($pass, PASSWORD_DEFAULT), $row['user_id']]
            );
            Database::execute(
                "UPDATE password_resets SET used_at = NOW() WHERE id = ?",
                [$row['id']]
            );
            Database::execute(
                "UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL",
                [$row['user_id']]
            );
        });

        flash('success', 'Password updated. You can log in with your new password.');
        redirect('login');
    }

    /** @return array{id:int,user_id:int}|null */
    private function validResetToken(string $token): ?array
    {
        if ($token === '' || strlen($token) < 32) { return null; }
        $hash = hash('sha256', $token);
        $row = Database::fetchOne(
            "SELECT id, user_id FROM password_resets
             WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()",
            [$hash]
        );
        return $row ?: null;
    }
}
