<?php
declare(strict_types=1);
namespace App\Services;

use Core\Database;

/** Create/update accounts for admin-managed users and authenticated profile editors. */
final class UserService
{
    public const SOCIAL = ['website' => 'Website', 'linkedin' => 'LinkedIn', 'twitter' => 'X / Twitter', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube', 'github' => 'GitHub'];

    public static function find(string $role, int $id): ?array
    {
        return Database::fetchOne(
            "SELECT u.*, r.slug AS role, p.first_name, p.last_name, p.phone, p.date_of_birth, p.profile_image, p.qualification, p.bio, p.address
             FROM users u JOIN roles r ON r.id = u.role_id LEFT JOIN user_profiles p ON p.user_id = u.id
             WHERE u.id = ? AND r.slug = ? AND u.deleted_at IS NULL", [$id, $role]);
    }

    public static function socials(int $uid): array
    {
        $out = [];
        foreach (Database::fetchAll("SELECT platform, url FROM user_social_profiles WHERE user_id = ?", [$uid]) as $r) { $out[$r['platform']] = $r['url']; }
        return $out;
    }

    public static function documents(int $uid): array
    {
        return Database::fetchAll("SELECT id, title, mime_type, file_size, created_at FROM user_documents WHERE user_id = ? ORDER BY id DESC", [$uid]);
    }

    /** Instructor may view a student they created, were linked to, or who is enrolled in one of their courses. */
    public static function instructorCanView(int $instructorId, int $studentId): bool
    {
        return (bool)Database::fetchValue(
            "SELECT 1 FROM users u WHERE u.id = ? AND (u.created_by = ?
               OR EXISTS (SELECT 1 FROM instructor_students s WHERE s.student_id = u.id AND s.instructor_id = ?)
               OR EXISTS (SELECT 1 FROM course_enrollments e JOIN courses c ON c.id = e.course_id WHERE e.student_id = u.id AND c.instructor_id = ?)) LIMIT 1",
            [$studentId, $instructorId, $instructorId, $instructorId]);
    }

    /** SQL fragment (alias u) limiting users to those an instructor may see; appends 3 params. */
    public static function instructorScope(int $me, array &$params): string
    {
        array_push($params, $me, $me, $me);
        return "(u.created_by = ? OR EXISTS (SELECT 1 FROM instructor_students s WHERE s.student_id = u.id AND s.instructor_id = ?)
                 OR EXISTS (SELECT 1 FROM course_enrollments e JOIN courses c ON c.id = e.course_id WHERE e.student_id = u.id AND c.instructor_id = ?))";
    }

    /** @return array{ok:bool,errors:string[],id:?int} */
    public static function save(string $role, ?int $id, array $in, array $files, array $actor): array
    {
        $errors = [];
        $existing = $id ? self::find($role, $id) : null;

        $first = trim((string)($in['first_name'] ?? '')); $last = trim((string)($in['last_name'] ?? ''));
        if ($first === '' || mb_strlen($first) > 100) { $errors[] = 'First name is required (max 100 characters).'; }
        if ($last === '' || mb_strlen($last) > 100)   { $errors[] = 'Last name is required (max 100 characters).'; }

        $email = strtolower(trim((string)($in['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 160) { $errors[] = 'Enter a valid email address.'; }
        elseif (Database::fetchValue("SELECT 1 FROM users WHERE email = ? AND id <> ?", [$email, $id ?? 0])) { $errors[] = 'That email is already registered.'; }

        $pass = (string)($in['password'] ?? ''); $min = (int)config('app', 'password_min_length');
        if (!$existing && $pass === '') { $errors[] = 'Password is required.'; }
        elseif ($pass !== '' && strlen($pass) < $min) { $errors[] = "Password must be at least $min characters."; }

        $phone = trim((string)($in['phone'] ?? ''));
        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) { $errors[] = 'Enter a valid phone number.'; }

        $dob = trim((string)($in['date_of_birth'] ?? '')) ?: null;
        if ($dob !== null) {
            $d = \DateTime::createFromFormat('Y-m-d', $dob);
            if (!$d || $d->format('Y-m-d') !== $dob || $d > new \DateTime('today') || $d < new \DateTime('1900-01-01')) { $errors[] = 'Enter a valid date of birth.'; }
        }
        foreach (['qualification' => 150, 'bio' => 5000, 'address' => 500] as $f => $max) {
            if (mb_strlen((string)($in[$f] ?? '')) > $max) { $errors[] = ucfirst($f) . " is too long (max $max)."; }
        }

        $isAdmin = $actor['role'] === 'admin';
        $status = $existing['status'] ?? 'active';
        if ($isAdmin && in_array($in['status'] ?? '', ['active', 'inactive', 'suspended'], true)) { $status = $in['status']; }

        $approval = $existing['approval_status'] ?? 'approved';
        if ($role === 'instructor') {
            if (!$existing) { $approval = config('app', 'instructor_auto_approve_admin_created') ? 'approved' : 'pending'; }
            if ($isAdmin && in_array($in['approval_status'] ?? '', ['pending', 'approved', 'rejected'], true)) { $approval = $in['approval_status']; }
        }

        $social = [];
        foreach (self::SOCIAL as $k => $_) {
            $u = trim((string)($in['social'][$k] ?? ''));
            if ($u === '') { continue; }
            if (strlen($u) > 255 || !filter_var($u, FILTER_VALIDATE_URL) || !in_array(strtolower(parse_url($u, PHP_URL_SCHEME) ?: ''), ['http', 'https'], true)) {
                $errors[] = self::SOCIAL[$k] . ' link must be a valid http(s) URL.'; continue;
            }
            $social[$k] = $u;
        }

        $photo = $files['profile_image'] ?? null;
        if ($e = Uploader::validateImage($photo, 'Profile image')) { $errors[] = $e; }
        $removePhoto = !empty($in['remove_profile_image']);

        $docs = [];
        if (isset($files['documents']['name']) && is_array($files['documents']['name'])) {
            foreach (array_keys($files['documents']['name']) as $i) {
                $f = Uploader::at($files, 'documents', $i);
                if (!Uploader::hasFile($f)) { continue; }
                if ($e = Uploader::validateDocument($f, 'Document "' . $f['name'] . '"')) { $errors[] = $e; continue; }
                $title = trim((string)($in['document_titles'][$i] ?? '')) ?: pathinfo($f['name'], PATHINFO_FILENAME);
                $docs[] = ['file' => $f, 'title' => mb_substr($title, 0, 150)];
            }
            if (count($docs) > 5) { $errors[] = 'Upload at most 5 documents at a time.'; }
        }
        $removeDocs = array_values(array_filter(array_map('intval', (array)($in['remove_documents'] ?? []))));

        if ($errors) { return ['ok' => false, 'errors' => $errors, 'id' => $id]; }

        $newFiles = []; $oldFiles = [];
        try {
            $uid = Database::transaction(function () use ($role, $existing, $first, $last, $email, $pass, $phone, $dob, $in, $status, $approval, $social, $photo, $removePhoto, $docs, $removeDocs, $actor, &$newFiles, &$oldFiles) {
                $image = $existing['profile_image'] ?? null;
                if ($image && ($removePhoto || Uploader::hasFile($photo))) { $oldFiles[] = $image; $image = null; }
                if (Uploader::hasFile($photo)) { $image = Uploader::storeImage($photo, 'profiles'); $newFiles[] = $image; }

                if ($existing) {
                    $uid = (int)$existing['id'];
                    Database::execute("UPDATE users SET email=?, status=?, approval_status=? WHERE id=?", [$email, $status, $approval, $uid]);
                    if ($pass !== '') { Database::execute("UPDATE users SET password_hash=? WHERE id=?", [password_hash($pass, PASSWORD_DEFAULT), $uid]); }
                    Database::execute("UPDATE user_profiles SET first_name=?, last_name=?, phone=?, date_of_birth=?, profile_image=?, qualification=?, bio=?, address=? WHERE user_id=?",
                        [$first, $last, $phone ?: null, $dob, $image, trim((string)$in['qualification']) ?: null, trim((string)$in['bio']) ?: null, trim((string)$in['address']) ?: null, $uid]);
                } else {
                    $roleId = (int)Database::fetchValue("SELECT id FROM roles WHERE slug = ?", [$role]);
                    Database::execute("INSERT INTO users (role_id, email, password_hash, status, approval_status, approved_by, approved_at, created_by) VALUES (?,?,?,?,?,?,?,?)",
                        [$roleId, $email, password_hash($pass, PASSWORD_DEFAULT), $status, $approval, $approval === 'approved' ? $actor['id'] : null, $approval === 'approved' ? date('Y-m-d H:i:s') : null, $actor['id']]);
                    $uid = Database::lastId();
                    Database::execute("INSERT INTO user_profiles (user_id, first_name, last_name, phone, date_of_birth, profile_image, qualification, bio, address) VALUES (?,?,?,?,?,?,?,?,?)",
                        [$uid, $first, $last, $phone ?: null, $dob, $image, trim((string)$in['qualification']) ?: null, trim((string)$in['bio']) ?: null, trim((string)$in['address']) ?: null]);
                    if ($actor['role'] === 'instructor' && $role === 'student') {
                        Database::execute("INSERT INTO instructor_students (instructor_id, student_id) VALUES (?,?)", [$actor['id'], $uid]);
                    }
                }

                Database::execute("DELETE FROM user_social_profiles WHERE user_id = ?", [$uid]);
                foreach ($social as $platform => $url) { Database::execute("INSERT INTO user_social_profiles (user_id, platform, url) VALUES (?,?,?)", [$uid, $platform, $url]); }

                foreach ($removeDocs as $did) {                       // only documents that belong to this user
                    $row = Database::fetchOne("SELECT file_path FROM user_documents WHERE id = ? AND user_id = ?", [$did, $uid]);
                    if ($row) { Database::execute("DELETE FROM user_documents WHERE id = ?", [$did]); $oldFiles[] = $row['file_path']; }
                }
                foreach ($docs as $d) {
                    $s = Uploader::storeDocument($d['file']); $newFiles[] = $s['path'];
                    Database::execute("INSERT INTO user_documents (user_id, title, file_path, mime_type, file_size) VALUES (?,?,?,?,?)", [$uid, $d['title'], $s['path'], $s['mime'], $s['size']]);
                }
                ActivityLog::log(($existing ? 'user.update' : 'user.create') . ".$role", 'user', $uid, $email);
                return $uid;
            });
        } catch (\Throwable $e) {
            foreach ($newFiles as $f) { Uploader::delete($f); }
            throw $e;
        }
        foreach ($oldFiles as $f) { Uploader::delete($f); }
        return ['ok' => true, 'errors' => [], 'id' => $uid];
    }

    /** Soft delete; email is freed so the address can be registered again. */
    public static function softDelete(int $uid): void
    {
        Database::execute("UPDATE users SET deleted_at = NOW(), status = 'inactive', email = CONCAT('deleted+', id, '+', email) WHERE id = ?", [$uid]);
    }
}
