<?php
declare(strict_types=1);
namespace App\Controllers\Shared;

use App\Services\UserService;
use App\Services\StudentPreferences;
use Core\{Auth, Controller, Database, Session};

final class ProfileController extends Controller
{
    public function show(): void
    {
        $role = (string)Auth::role();
        $user = UserService::find($role, (int)Auth::id());
        if (!$user) { abort_request(404, 'Profile not found.'); }

        $this->view('shared/profile', [
            'title' => 'My Profile',
            'u' => $user,
            'socials' => UserService::socials((int)$user['id']),
            'studentPreferences' => $role === 'student' ? StudentPreferences::get((int)$user['id']) : null,
            'profilePath' => "$role/profile",
        ]);
    }

    public function preferences(): void
    {
        if (Auth::role() !== 'student') { abort_request(403, 'Student settings are not available.'); }

        $result = StudentPreferences::save((int)Auth::id(), $_POST);
        flash($result['ok'] ? 'success' : 'danger', $result['ok'] ? 'Accessibility settings saved.' : ($result['error'] ?? 'Settings could not be saved.'));
        redirect('student/profile');
    }

    public function update(): void
    {
        $user = auth_user();
        $role = (string)$user['role'];
        $fields = ['first_name', 'last_name', 'phone', 'date_of_birth', 'qualification', 'address', 'bio', 'social', 'remove_profile_image'];
        $input = array_intersect_key($_POST, array_flip($fields));
        $input['email'] = $user['email'];
        $input['password'] = '';
        if (!isset($input['social']) || !is_array($input['social'])) { $input['social'] = []; }
        $files = isset($_FILES['profile_image']) ? ['profile_image' => $_FILES['profile_image']] : [];
        $result = UserService::save($role, (int)$user['id'], $input, $files, $user);

        if (!$result['ok']) {
            foreach ($result['errors'] as $error) { flash('danger', $error); }
            $fields = ['first_name', 'last_name', 'email', 'phone', 'date_of_birth', 'qualification', 'address', 'bio', 'social', 'remove_profile_image'];
            Session::flashOld(array_intersect_key($input, array_flip($fields)));
            redirect("$role/profile");
        }

        flash('success', 'Profile updated.');
        redirect("$role/profile");
    }

    public function password(): void
    {
        $current = (string)($_POST['current_password'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['password_confirm'] ?? '');
        $min = (int)config('app', 'password_min_length');
        $hash = Database::fetchValue('SELECT password_hash FROM users WHERE id = ?', [Auth::id()]);

        $errors = [];
        if (!password_verify($current, (string)$hash)) { $errors[] = 'Current password is incorrect.'; }
        if (strlen($password) < $min) { $errors[] = "New password must be at least $min characters."; }
        if ($password !== $confirm) { $errors[] = 'New passwords do not match.'; }
        if ($errors) {
            foreach ($errors as $error) { flash('danger', $error); }
            redirect((string)Auth::role() . '/profile');
        }

        Database::execute('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), Auth::id()]);
        \App\Services\ActivityLog::log('profile.password', 'user', (int)Auth::id());
        flash('success', 'Password changed.');
        redirect((string)Auth::role() . '/profile');
    }
}
