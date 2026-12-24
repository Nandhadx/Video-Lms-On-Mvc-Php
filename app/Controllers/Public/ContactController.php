<?php
declare(strict_types=1);
namespace App\Controllers\Public;

use App\Services\Settings;
use Core\{Controller, Database, Session};

final class ContactController extends Controller
{
    public function show(): void
    {
        $this->view('public/contact', [
            'title' => 'Contact us',
            'meta_description' => 'Get in touch with ' . (Settings::get('site_name') ?: config('app', 'name')),
            'canonical_url' => site_url('/contact'),
            'og_type' => 'website',
            'contact_email' => Settings::get('contact_email'),
            'support_phone' => Settings::get('support_phone'),
        ], 'layouts/public');
    }

    public function submit(): void
    {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $subject = trim((string)($_POST['subject'] ?? ''));
        $message = trim((string)($_POST['message'] ?? ''));

        $error = null;
        if ($name === '' || mb_strlen($name) > 120) { $error = 'Please enter your name (max 120 characters).'; }
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) { $error = 'Enter a valid email address.'; }
        elseif ($subject === '' || mb_strlen($subject) > 200) { $error = 'Subject is required (max 200 characters).'; }
        elseif ($message === '' || mb_strlen($message) > 5000) { $error = 'Message is required (max 5000 characters).'; }
        elseif ($phone !== '' && mb_strlen($phone) > 30) { $error = 'Phone is too long.'; }

        // Simple rate limit: max 5 messages per email per day
        if (!$error) {
            $count = (int)Database::fetchValue(
                "SELECT COUNT(*) FROM contact_messages WHERE email = ? AND created_at >= CURDATE()",
                [$email]
            );
            if ($count >= 5) { $error = 'Too many messages from this email today. Try again tomorrow.'; }
        }

        if ($error) {
            flash('danger', $error);
            Session::flashOld($_POST);
            redirect('contact');
        }

        Database::execute(
            "INSERT INTO contact_messages (name, email, phone, subject, message) VALUES (?,?,?,?,?)",
            [$name, $email, $phone !== '' ? $phone : null, $subject, $message]
        );

        // Notify admins
        $admins = Database::fetchAll(
            "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'admin' AND u.status = 'active' AND u.deleted_at IS NULL"
        );
        foreach ($admins as $a) {
            Database::execute(
                "INSERT INTO notifications (user_id, type, title, body, link) VALUES (?,?,?,?,?)",
                [(int)$a['id'], 'contact', 'New contact message', $subject, 'admin/contacts']
            );
        }

        flash('success', 'Thanks — your message was sent. We will get back to you soon.');
        redirect('contact');
    }
}
