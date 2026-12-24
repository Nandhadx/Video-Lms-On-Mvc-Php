<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Services\{ActivityLog, FaceService, ListingService};
use Core\{Auth, Controller, Database};

final class FaceAdminController extends Controller
{
    public function settings(): void
    {
        $this->view('admin/security/face_settings', [
            'title' => 'Security & Face Verification',
            'v' => FaceService::globalSettings(),
            'stats' => $this->safe(fn() => [
                'enabled_courses' => (int)Database::fetchValue("SELECT COUNT(*) FROM course_face_settings WHERE enabled = 1"),
                'profiles' => (int)Database::fetchValue("SELECT COUNT(*) FROM student_face_profiles"),
                'pending_reviews' => (int)Database::fetchValue("SELECT COUNT(*) FROM face_verification_logs WHERE review_status = 'pending'"),
            ], ['enabled_courses' => 0, 'profiles' => 0, 'pending_reviews' => 0]),
        ]);
    }

    public function save(): void
    {
        $res = FaceService::saveGlobalSettings($_POST);
        if ($res['ok']) { flash('success', 'Security settings saved.'); }
        else { foreach ($res['errors'] as $e) { flash('danger', $e); } }
        redirect('admin/security/face-settings');
    }

    /** tab = logs | failed | suspicious */
    public function logs(): void
    {
        $role = Auth::role();
        if (!in_array($role, ['admin', 'instructor'], true)) { abort_request(403, 'Not authorized.'); }
        $isAdmin = $role === 'admin';
        $basePath = $isAdmin ? 'admin/security/face-logs' : 'instructor/security/face-logs';
        $tab = in_array($_GET['tab'] ?? '', ['failed', 'suspicious'], true) ? $_GET['tab'] : 'logs';
        ActivityLog::log($isAdmin ? 'face.admin_view' : 'face.instructor_view', 'face_report', null, $tab);
        $p = []; $where = [];
        $date = static fn(string $k): ?string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET[$k] ?? '')) ? $_GET[$k] : null;

        if ($tab === 'suspicious') {
            $from = "face_suspicious_events x JOIN users u ON u.id = x.student_id LEFT JOIN user_profiles pr ON pr.user_id = u.id
                     JOIN courses c ON c.id = x.course_id LEFT JOIN lessons l ON l.id = x.lesson_id";
            $select = "x.id, x.student_id, x.event_type, x.severity, x.event_metadata, x.created_at, u.email, CONCAT(pr.first_name,' ',pr.last_name) AS student_name, c.title AS course_title, l.title AS lesson_title";
            if (!$isAdmin) { $where[] = 'c.instructor_id = ?'; $p[] = Auth::id(); }
            if ((int)($_GET['course'] ?? 0) > 0) { $where[] = 'x.course_id = ?'; $p[] = (int)$_GET['course']; }
            if ((int)($_GET['student'] ?? 0) > 0) { $where[] = 'x.student_id = ?'; $p[] = (int)$_GET['student']; }
            if (in_array($_GET['severity'] ?? '', ['info', 'warning', 'high'], true)) { $where[] = 'x.severity = ?'; $p[] = $_GET['severity']; }
            if ($d = $date('from')) { $where[] = 'DATE(x.created_at) >= ?'; $p[] = $d; }
            if ($d = $date('to')) { $where[] = 'DATE(x.created_at) <= ?'; $p[] = $d; }
            $list = $this->safe(fn() => ListingService::paginate($select, $from, $where, $p, 'x.id DESC', (int)($_GET['page'] ?? 1), 20), $this->emptyList());
        } else {
            $from = "face_verification_logs f JOIN users u ON u.id = f.student_id LEFT JOIN user_profiles pr ON pr.user_id = u.id
                     JOIN courses c ON c.id = f.course_id LEFT JOIN lessons l ON l.id = f.lesson_id";
            $select = "f.id, f.student_id, f.verification_type, f.verification_status, f.confidence_score, f.failure_reason, f.attempt_no, f.review_status, f.review_note, f.created_at,
                       u.email, CONCAT(pr.first_name,' ',pr.last_name) AS student_name, c.title AS course_title, l.title AS lesson_title,
                       (SELECT COUNT(*) FROM face_suspicious_events x WHERE x.student_id = f.student_id AND x.course_id = f.course_id AND DATE(x.created_at) = DATE(f.created_at)) AS suspicious_count";
            if (!$isAdmin) { $where[] = 'c.instructor_id = ?'; $p[] = Auth::id(); }
            if ($tab === 'failed') { $where[] = "f.verification_status IN ('failed','uncertain')"; }
            if ((int)($_GET['course'] ?? 0) > 0) { $where[] = 'f.course_id = ?'; $p[] = (int)$_GET['course']; }
            if ((int)($_GET['student'] ?? 0) > 0) { $where[] = 'f.student_id = ?'; $p[] = (int)$_GET['student']; }
            if (($q = trim((string)($_GET['q'] ?? ''))) !== '') { $l = ListingService::like($q); $where[] = "(u.email LIKE ? OR CONCAT(pr.first_name,' ',pr.last_name) LIKE ?)"; array_push($p, $l, $l); }
            if (in_array($_GET['result'] ?? '', ['success', 'failed', 'uncertain', 'error'], true)) { $where[] = 'f.verification_status = ?'; $p[] = $_GET['result']; }
            if (($_GET['review'] ?? '') === 'pending') { $where[] = "f.review_status = 'pending'"; }
            if (($_GET['suspicious'] ?? '') === '1') { $where[] = "EXISTS (SELECT 1 FROM face_suspicious_events x WHERE x.student_id = f.student_id AND x.course_id = f.course_id AND DATE(x.created_at) = DATE(f.created_at))"; }
            if ($d = $date('from')) { $where[] = 'DATE(f.created_at) >= ?'; $p[] = $d; }
            if ($d = $date('to')) { $where[] = 'DATE(f.created_at) <= ?'; $p[] = $d; }
            $list = $this->safe(fn() => ListingService::paginate($select, $from, $where, $p, 'f.id DESC', (int)($_GET['page'] ?? 1), 20), $this->emptyList());
        }
        $this->view('admin/security/face_logs', $list + [
            'title' => 'Face Verification Logs', 'tab' => $tab, 'isAdmin' => $isAdmin, 'basePath' => $basePath,
            'courses' => Database::fetchAll(
                "SELECT id, title FROM courses WHERE deleted_at IS NULL" . ($isAdmin ? '' : ' AND instructor_id = ?') . " ORDER BY title",
                $isAdmin ? [] : [Auth::id()]
            ),
        ]);
    }

    public function history(string $id): void
    {
        $sid = (int)$id;
        $student = Database::fetchOne("SELECT u.id, u.email, CONCAT(p.first_name,' ',p.last_name) AS name FROM users u LEFT JOIN user_profiles p ON p.user_id = u.id WHERE u.id = ?", [$sid]);
        if (!$student) { abort_request(404, 'Student not found.'); }
        ActivityLog::log('face.admin_view', 'user', $sid, 'history');
        $this->view('admin/security/face_history', [
            'title' => 'Verification history',
            'student' => $student,
            'profile' => FaceService::profileSummary($sid),
            'logs' => Database::fetchAll(
                "SELECT f.*, c.title AS course_title, l.title AS lesson_title FROM face_verification_logs f
                   JOIN courses c ON c.id = f.course_id LEFT JOIN lessons l ON l.id = f.lesson_id
                  WHERE f.student_id = ? ORDER BY f.id DESC LIMIT 200", [$sid]),
            'events' => Database::fetchAll(
                "SELECT x.*, c.title AS course_title FROM face_suspicious_events x JOIN courses c ON c.id = x.course_id
                  WHERE x.student_id = ? ORDER BY x.id DESC LIMIT 200", [$sid]),
        ]);
    }

    public function review(string $id): void
    {
        $res = FaceService::reviewLog((int)$id, (int)Auth::id(), (string)($_POST['decision'] ?? ''), (string)($_POST['note'] ?? ''));
        flash($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Review saved.' : ($res['error'] ?? 'Error'));
        $back = (string)($_POST['back'] ?? '');
        redirect(str_starts_with($back, 'admin/security/') ? $back : 'admin/security/face-logs');
    }


    /** Explains why face verification is (not) active for a course/student. */
    public function diagnose(): void
    {
        $checks = [];
        $add = static function (string $label, bool $ok, string $detail = '') use (&$checks): void { $checks[] = [$label, $ok, $detail]; };

        $tables = ['student_face_profiles', 'student_face_consents', 'course_face_settings', 'face_verification_sessions', 'face_verification_logs', 'face_suspicious_events'];
        $missing = [];
        foreach ($tables as $t) { if (!Database::fetchValue("SHOW TABLES LIKE '$t'")) { $missing[] = $t; } }
        $add('Database migration applied', !$missing, $missing ? 'Missing tables: ' . implode(', ', $missing) . '. Run database/migrations/005_face_verification.sql.' : 'All tables exist.');

        $global = (string)\App\Services\Settings::get('face_global_enabled', '0');
        $add('Master switch is ON (Security & Face Settings)', $global === '1', 'face_global_enabled = ' . var_export($global, true));

        $courseId = (int)($_GET['course'] ?? 0);
        $row = null; $eff = null; $gate = null; $lessonId = 0;
        if ($courseId > 0 && !$missing) {
            $row = FaceService::courseSettings($courseId);
            $add('Course has a saved face setting row', (bool)$row, $row ? 'enabled = ' . (int)$row['enabled'] : 'No row. Save the course again as ADMIN with the toggle on (instructors cannot set it).');
            $add('Course toggle "Enable Face Verification" is ON', $row && (int)$row['enabled'] === 1);
            $eff = FaceService::effective($courseId);
            $add('Policy is active for this course', $eff !== null, $eff ? 'Yes: students are checked.' : 'No: master switch off, row missing or disabled.');
            if ($eff) {
                $any = $eff['before_start'] || $eff['before_lesson'] || $eff['on_resume'] || $eff['periodic'] || $eff['after_suspicious'];
                $add('At least one check option is ticked (e.g. "Verify before starting")', $any, $any ? '' : 'All verification triggers are off, so nothing ever prompts.');
                $add('Face matching is enabled globally', (bool)$eff['matching'], 'Camera/matching switches in Security & Face Settings.');
            }
            $lessonId = (int)Database::fetchValue("SELECT lesson_id FROM course_lessons WHERE course_id = ? ORDER BY sort_order, id LIMIT 1", [$courseId]);
            $sid = (int)($_GET['student'] ?? 0);
            if ($sid > 0 && $lessonId > 0) {
                $role = Database::fetchValue("SELECT r.slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?", [$sid]);
                $add('That user is a student', $role === 'student', 'Role is ' . var_export($role, true) . '. Admins and instructors never see the popup.');
                $add('Student is enrolled', FaceService::enrolled($sid, $courseId));
                $gate = FaceService::gate($sid, $courseId, $lessonId, time(), 0);
                $add('Server says verification is required for this student now', !empty($gate['required']), !empty($gate['required']) ? 'Needed: ' . ($gate['type'] ?? '?') . ' (' . ($gate['reason'] ?? '') . ')' : 'Not required: the student already has a valid verification, or no trigger applies.');
            }
        }

        $base = ROOT_PATH . '/public/assets/vendor/face-api';
        foreach (['face-api.min.js', 'models/ssd_mobilenetv1_model.bin', 'models/face_landmark_68_model.bin', 'models/face_recognition_model.bin'] as $f) {
            $add("File present: vendor/face-api/$f", is_file("$base/$f"));
        }
        $add('File present: public/assets/js/face-verify.js', is_file(ROOT_PATH . '/public/assets/js/face-verify.js'));
        $add('File present: views/components/face_modal.php', is_file(ROOT_PATH . '/views/components/face_modal.php'));
        $key = base64_decode((string)config('face', 'enc_key'), true);
        $add('Encryption key available', $key !== false && strlen((string)$key) === 32);
        $add('PHP supports AES-256-GCM (openssl)', function_exists('openssl_get_cipher_methods') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true));

        $this->view('admin/security/face_diagnose', [
            'title' => 'Face verification diagnostics', 'checks' => $checks, 'courseId' => $courseId,
            'courses' => Database::fetchAll("SELECT id, title FROM courses WHERE deleted_at IS NULL ORDER BY title"),
            'students' => Database::fetchAll("SELECT u.id, u.email FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'student' AND u.deleted_at IS NULL ORDER BY u.email LIMIT 200"),
        ]);
    }

    private function emptyList(): array { return ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1, 'perPage' => 20]; }

    /** Reports must degrade to an empty page, not a 500, if migration 005 has not been applied yet. */
    private function safe(callable $fn, array $fallback): array
    {
        try { return $fn(); } catch (\Throwable $e) { error_log('Face admin: ' . $e->getMessage()); flash('warning', 'Face verification tables are not available. Apply database/migrations/005_face_verification.sql.'); return $fallback; }
    }
}
