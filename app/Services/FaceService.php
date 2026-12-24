<?php
declare(strict_types=1);
namespace App\Services;

use Core\{Auth, Database};

/**
 * Face verification & anti-cheat, server side.
 *
 * Trust model: the browser (face-api.js) only produces a 128-d descriptor from the live
 * camera. The reference descriptor is stored encrypted and NEVER sent to the browser; the
 * server decrypts it, measures the distance itself and decides pass/fail. A pass creates a
 * time-limited grant row that LearnController and the progress/answer endpoints re-check on
 * every request. This is software-based face matching, NOT presentation-attack-resistant
 * liveness: a photo or video of the student shown to the camera may pass.
 *
 * A course is only affected when global master switch is on AND course_face_settings.enabled=1.
 * Every other course never reaches any code path in this class other than effective() => null.
 */
final class FaceService
{
    /** Extra distance beyond the threshold treated as "uncertain" (retry, never penalised). */
    private const UNCERTAIN_MARGIN = 0.08;
    /** Grace added to a periodic grant so the client's own timer fires before the server expires it. */
    private const GRANT_GRACE_MINUTES = 1;
    private const INTERVALS = [2, 5, 10, 15];

    /* ------------------------------------------------------------------ settings */

    public static function globalSettings(): array
    {
        $g = static fn(string $k, string $d): string => (string)Settings::get($k, $d);
        return [
            'enabled'          => $g('face_global_enabled', '0') === '1',
            'camera'           => $g('face_camera_enabled', '1') === '1',
            'matching'         => $g('face_matching_enabled', '1') === '1',
            'periodic'         => $g('face_periodic_enabled', '1') === '1',
            'interval'         => max(1, min(120, (int)$g('face_default_interval_minutes', '10'))),
            'threshold'        => self::clampThreshold((float)$g('face_match_threshold', '0.50')),
            'max_attempts'     => max(1, min(10, (int)$g('face_max_attempts', '3'))),
            'session_ttl'      => max(2, min(60, (int)$g('face_session_ttl_minutes', '10'))),
            'store_snapshots'  => $g('face_store_snapshots', '0') === '1',
            'retention_days'   => max(0, (int)$g('face_retention_days', '365')),
            'log_retention'    => max(0, (int)$g('face_log_retention_days', '180')),
            'review_contact'   => $g('face_manual_review_contact', ''),
        ];
    }

    public static function clampThreshold(float $t): float
    {
        return round(max(0.30, min(0.80, $t)), 3);
    }

    public static function courseSettings(int $courseId): ?array
    {
        return Database::fetchOne("SELECT * FROM course_face_settings WHERE course_id = ?", [$courseId]);
    }

    /**
     * Effective policy for a course, or null when face verification does not apply.
     * Global switch is a master gate (documented in the admin UI); a course's own values are
     * never overwritten by global ones, global values only fill in what the course leaves unset.
     */
    public static function effective(int $courseId): ?array
    {
        // Cheapest possible exit for the (default) case where the feature is off: one indexed lookup.
        // Any failure (e.g. migration 005 not yet applied) must never break the normal player.
        try {
            if (Settings::get('face_global_enabled', '0') !== '1') { return null; }
            $c = self::courseSettings($courseId);
            if (!$c || (int)$c['enabled'] !== 1) { return null; }
            $g = self::globalSettings();
        } catch (\Throwable $e) {
            error_log('FaceService::effective: ' . $e->getMessage());
            return null;
        }

        $interval = (int)$c['verification_interval_minutes'];
        if ($interval < 1) { $interval = $g['interval']; }
        return [
            'course_id'        => $courseId,
            'camera'           => $g['camera'],
            'matching'         => $g['camera'] && $g['matching'],
            'before_start'     => (bool)$c['verify_before_start'],
            'require_reference'=> (bool)$c['require_reference'] && $g['matching'],
            'before_lesson'    => (bool)$c['verify_before_lesson'],
            'on_resume'        => (bool)$c['verify_on_resume'],
            'periodic'         => (bool)$c['periodic_verification'] && $g['periodic'],
            'interval'         => $interval,
            'multi_face'       => (bool)$c['detect_multiple_faces'],
            'absence'          => (bool)$c['absence_detection'],
            'absence_seconds'  => max(5, (int)$c['absence_seconds']),
            'after_suspicious' => (bool)$c['verify_after_suspicious'],
            'threshold'        => $c['match_threshold'] !== null ? self::clampThreshold((float)$c['match_threshold']) : $g['threshold'],
            'max_attempts'     => max(1, (int)$c['max_attempts']),
            'fail_pause'       => (bool)$c['fail_pause_video'],
            'fail_popup'       => (bool)$c['fail_show_popup'],
            'fail_retry'       => (bool)$c['fail_allow_retry'],
            'fail_lock_minutes'=> (int)$c['fail_lock_minutes'],
            'fail_record'      => (bool)$c['fail_record_suspicious'],
            'fail_review'      => (bool)$c['fail_require_review'],
            'session_ttl'      => $g['session_ttl'],
            'store_snapshots'  => $g['store_snapshots'],
        ];
    }

    /** Validate and persist the course form's face fields. Returns error strings (empty = ok). */
    public static function saveCourseSettings(int $courseId, array $in): array
    {
        $existing = self::courseSettings($courseId);
        $enabled = !empty($in['face_enabled']) ? 1 : 0;
        // Form not submitted with face fields at all (e.g. a form from before this feature): leave untouched.
        if (!array_key_exists('face_form', $in)) { return []; }
        // Disabled and never configured: do not create a row, so the course stays untouched.
        if (!$enabled && !$existing) { return []; }

        $b = static fn(string $k): int => !empty($in[$k]) ? 1 : 0;
        $errors = [];

        $intervalChoice = (string)($in['face_interval'] ?? '10');
        if ($intervalChoice === 'custom') { $interval = (int)($in['face_interval_custom'] ?? 0); }
        else { $interval = (int)$intervalChoice; }
        if ($enabled && !empty($in['face_periodic']) && ($interval < 1 || $interval > 120)) {
            $errors[] = 'Verification interval must be between 1 and 120 minutes.';
        }
        if ($intervalChoice !== 'custom' && !in_array($interval, self::INTERVALS, true)) { $interval = 10; }
        $interval = max(1, min(120, $interval ?: 10));

        $thr = trim((string)($in['face_match_threshold'] ?? ''));
        $threshold = null;
        if ($thr !== '') {
            $f = filter_var($thr, FILTER_VALIDATE_FLOAT);
            if ($f === false || $f < 0.30 || $f > 0.80) { $errors[] = 'Match threshold must be between 0.30 and 0.80 (lower is stricter).'; }
            else { $threshold = number_format($f, 3, '.', ''); }
        }
        $maxAttempts = (int)($in['face_max_attempts'] ?? 3);
        if ($maxAttempts < 1 || $maxAttempts > 10) { $errors[] = 'Maximum attempts must be between 1 and 10.'; $maxAttempts = 3; }
        $lock = (int)($in['face_lock_minutes'] ?? 0);
        if ($lock < 0 || $lock > 1440) { $errors[] = 'Lock duration must be between 0 and 1440 minutes.'; $lock = 0; }
        $absence = (int)($in['face_absence_seconds'] ?? 20);
        if ($absence < 5 || $absence > 600) { $errors[] = 'Absence threshold must be between 5 and 600 seconds.'; $absence = 20; }
        if ($errors) { return $errors; }

        $v = [
            $enabled, $b('face_before_start'), $b('face_require_reference'), $b('face_before_lesson'), $b('face_on_resume'),
            $b('face_periodic'), $interval, $b('face_multi'), $b('face_absence'), $absence, $b('face_after_suspicious'),
            $threshold, $maxAttempts, $b('face_fail_pause'), $b('face_fail_popup'), $b('face_fail_retry'),
            $lock, $b('face_fail_record'), $b('face_fail_review'),
        ];
        Database::execute(
            "INSERT INTO course_face_settings
               (course_id, enabled, verify_before_start, require_reference, verify_before_lesson, verify_on_resume,
                periodic_verification, verification_interval_minutes, detect_multiple_faces, absence_detection, absence_seconds,
                verify_after_suspicious, match_threshold, max_attempts, fail_pause_video, fail_show_popup, fail_allow_retry,
                fail_lock_minutes, fail_record_suspicious, fail_require_review)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE
               enabled=VALUES(enabled), verify_before_start=VALUES(verify_before_start), require_reference=VALUES(require_reference),
               verify_before_lesson=VALUES(verify_before_lesson), verify_on_resume=VALUES(verify_on_resume),
               periodic_verification=VALUES(periodic_verification), verification_interval_minutes=VALUES(verification_interval_minutes),
               detect_multiple_faces=VALUES(detect_multiple_faces), absence_detection=VALUES(absence_detection),
               absence_seconds=VALUES(absence_seconds), verify_after_suspicious=VALUES(verify_after_suspicious),
               match_threshold=VALUES(match_threshold), max_attempts=VALUES(max_attempts), fail_pause_video=VALUES(fail_pause_video),
               fail_show_popup=VALUES(fail_show_popup), fail_allow_retry=VALUES(fail_allow_retry),
               fail_lock_minutes=VALUES(fail_lock_minutes), fail_record_suspicious=VALUES(fail_record_suspicious),
               fail_require_review=VALUES(fail_require_review)",
            [$courseId, ...$v]
        );
        ActivityLog::log('face.course_settings', 'course', $courseId, $enabled ? 'enabled' : 'disabled');
        return [];
    }

    /** Persist the global admin form (Settings → Security & Face Verification). */
    public static function saveGlobalSettings(array $in): array
    {
        $errors = [];
        $thr = filter_var($in['face_match_threshold'] ?? '', FILTER_VALIDATE_FLOAT);
        if ($thr === false || $thr < 0.30 || $thr > 0.80) { $errors[] = 'Match threshold must be between 0.30 and 0.80.'; }
        $interval = (int)($in['face_default_interval_minutes'] ?? 0);
        if ($interval < 1 || $interval > 120) { $errors[] = 'Default interval must be between 1 and 120 minutes.'; }
        $attempts = (int)($in['face_max_attempts'] ?? 0);
        if ($attempts < 1 || $attempts > 10) { $errors[] = 'Maximum attempts must be between 1 and 10.'; }
        $ttl = (int)($in['face_session_ttl_minutes'] ?? 0);
        if ($ttl < 2 || $ttl > 60) { $errors[] = 'Verification session lifetime must be between 2 and 60 minutes.'; }
        $ret = (int)($in['face_retention_days'] ?? -1);
        $lret = (int)($in['face_log_retention_days'] ?? -1);
        if ($ret < 0 || $ret > 3650 || $lret < 0 || $lret > 3650) { $errors[] = 'Retention must be between 0 (keep until deleted) and 3650 days.'; }
        $contact = trim((string)($in['face_manual_review_contact'] ?? ''));
        if (mb_strlen($contact) > 190) { $errors[] = 'Manual review contact is too long.'; }
        if ($errors) { return ['ok' => false, 'errors' => $errors]; }

        foreach (['face_global_enabled', 'face_camera_enabled', 'face_matching_enabled', 'face_periodic_enabled', 'face_store_snapshots'] as $k) {
            Settings::set($k, !empty($in[$k]) ? '1' : '0');
        }
        Settings::set('face_default_interval_minutes', (string)$interval);
        Settings::set('face_match_threshold', number_format((float)$thr, 2, '.', ''));
        Settings::set('face_max_attempts', (string)$attempts);
        Settings::set('face_session_ttl_minutes', (string)$ttl);
        Settings::set('face_retention_days', (string)$ret);
        Settings::set('face_log_retention_days', (string)$lret);
        Settings::set('face_manual_review_contact', $contact);
        ActivityLog::log('face.global_settings', 'admin_settings', null, 'face verification settings saved');
        return ['ok' => true, 'errors' => []];
    }

    /* ------------------------------------------------------------------ crypto */

    private static function key(): string
    {
        $raw = base64_decode((string)config('face', 'enc_key'), true);
        if ($raw === false || strlen($raw) !== 32) { throw new \RuntimeException('Face encryption key is missing or invalid (need base64 of 32 bytes).'); }
        return $raw;
    }

    /** @param float[] $d */
    private static function encrypt(array $d): string
    {
        $iv = random_bytes(12);
        $ct = openssl_encrypt(json_encode(array_map('floatval', $d)), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($ct === false) { throw new \RuntimeException('Could not encrypt face descriptor.'); }
        return base64_encode($iv . $tag . $ct);
    }

    /** @return float[]|null */
    private static function decrypt(string $blob): ?array
    {
        $raw = base64_decode($blob, true);
        if ($raw === false || strlen($raw) < 29) { return null; }
        $pt = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        $arr = $pt === false ? null : json_decode($pt, true);
        return is_array($arr) ? $arr : null;
    }

    /** @return float[]|null normalised descriptor, or null when it is not a plausible 128-d face vector */
    public static function cleanDescriptor(mixed $d): ?array
    {
        if (!is_array($d) || count($d) !== (int)config('face', 'descriptor_len', 128)) { return null; }
        $out = [];
        foreach ($d as $x) {
            if (!is_int($x) && !is_float($x)) { return null; }
            $f = (float)$x;
            if (!is_finite($f) || abs($f) > 5.0) { return null; }
            $out[] = $f;
        }
        return count(array_unique(array_map(static fn($v) => (string)round($v, 4), $out))) < 8 ? null : $out;
    }

    private static function distance(array $a, array $b): float
    {
        $s = 0.0;
        foreach ($a as $i => $v) { $d = $v - (float)($b[$i] ?? 0.0); $s += $d * $d; }
        return sqrt($s);
    }

    /** Indicative score only: 100 at distance 0, 50 at the threshold, 0 at twice the threshold. */
    public static function confidence(float $distance, float $threshold): float
    {
        return round(max(0.0, min(100.0, 100.0 * (1.0 - $distance / (2.0 * $threshold)))), 2);
    }

    /* ------------------------------------------------------------------ reference face + consent */

    public static function hasReference(int $studentId): bool
    {
        return (bool)Database::fetchValue(
            "SELECT 1 FROM student_face_profiles WHERE student_id = ? AND consent_status = 'granted'
               AND (retention_until IS NULL OR retention_until > NOW())", [$studentId]);
    }

    public static function profileSummary(int $studentId): ?array
    {
        return Database::fetchOne(
            "SELECT consent_status, consented_at, created_at, updated_at, retention_until, consent_text_version
               FROM student_face_profiles WHERE student_id = ?", [$studentId]);
    }

    public static function hasCourseConsent(int $studentId, int $courseId): bool
    {
        $a = Database::fetchValue(
            "SELECT action FROM student_face_consents WHERE student_id = ? AND course_id = ? ORDER BY id DESC LIMIT 1",
            [$studentId, $courseId]);
        return $a === 'granted';
    }

    public static function recordConsent(int $studentId, ?int $courseId, string $action): void
    {
        Database::execute(
            "INSERT INTO student_face_consents (student_id, course_id, action, text_version, ip_address) VALUES (?,?,?,?,?)",
            [$studentId, $courseId, $action, (string)config('face', 'consent_version'), $_SERVER['REMOTE_ADDR'] ?? null]);
    }

    /** @return array{ok:bool,error?:string} */
    public static function registerReference(int $studentId, mixed $descriptor, bool $consent, ?int $courseId = null): array
    {
        if (!$consent) { return ['ok' => false, 'error' => 'Your explicit consent is required to register a reference face.']; }
        $d = self::cleanDescriptor($descriptor);
        if ($d === null) { return ['ok' => false, 'error' => 'The face data was not valid. Please retake the photo.']; }

        $g = self::globalSettings();
        $retention = $g['retention_days'] > 0 ? date('Y-m-d H:i:s', time() + $g['retention_days'] * 86400) : null;
        Database::transaction(function () use ($studentId, $d, $retention, $courseId) {
            Database::execute(
                "INSERT INTO student_face_profiles (student_id, encrypted_face_descriptor, model_version, consent_status, consent_text_version, consented_at, retention_until)
                 VALUES (?,?,?,'granted',?,NOW(),?)
                 ON DUPLICATE KEY UPDATE encrypted_face_descriptor=VALUES(encrypted_face_descriptor), model_version=VALUES(model_version),
                    consent_status='granted', consent_text_version=VALUES(consent_text_version), consented_at=NOW(), retention_until=VALUES(retention_until)",
                [$studentId, self::encrypt($d), (string)config('face', 'model_version'), (string)config('face', 'consent_version'), $retention]);
            self::recordConsent($studentId, null, 'granted');
            if ($courseId) { self::recordConsent($studentId, $courseId, 'granted'); }
        });
        ActivityLog::log('face.reference_registered', 'user', $studentId, null);
        return ['ok' => true];
    }

    /** Securely remove the reference face, any stored image, and withdraw all consents. */
    public static function deleteReference(int $studentId): void
    {
        $row = Database::fetchOne("SELECT reference_image_path FROM student_face_profiles WHERE student_id = ?", [$studentId]);
        if ($row && !empty($row['reference_image_path'])) {
            $path = ROOT_PATH . '/uploads/' . ltrim((string)$row['reference_image_path'], '/');
            if (is_file($path) && str_starts_with(realpath($path) ?: '', realpath(ROOT_PATH . '/uploads') ?: "\0")) {
                $size = (int)filesize($path);
                if ($size > 0 && ($fh = @fopen($path, 'r+b'))) { fwrite($fh, random_bytes($size)); fflush($fh); fclose($fh); }
                @unlink($path);
            }
        }
        Database::transaction(function () use ($studentId) {
            Database::execute("DELETE FROM student_face_profiles WHERE student_id = ?", [$studentId]);
            Database::execute("UPDATE face_verification_sessions SET status='expired', valid_until=NOW() WHERE student_id = ? AND status IN ('pending','passed')", [$studentId]);
            self::recordConsent($studentId, null, 'withdrawn');
            $courses = Database::fetchAll("SELECT DISTINCT course_id FROM student_face_consents WHERE student_id = ? AND course_id IS NOT NULL", [$studentId]);
            foreach ($courses as $c) { self::recordConsent($studentId, (int)$c['course_id'], 'withdrawn'); }
        });
        ActivityLog::log('face.reference_deleted', 'user', $studentId, null);
    }

    /** Scheduled/cron entry point: purge expired references and old logs per the configured retention. */
    public static function purgeExpired(): array
    {
        $g = self::globalSettings();
        $ids = Database::fetchAll("SELECT student_id FROM student_face_profiles WHERE retention_until IS NOT NULL AND retention_until <= NOW()");
        foreach ($ids as $r) { self::deleteReference((int)$r['student_id']); }
        $logs = 0;
        if ($g['log_retention'] > 0) {
            $logs = Database::execute("DELETE FROM face_verification_logs WHERE created_at < (NOW() - INTERVAL " . (int)$g['log_retention'] . " DAY)");
            Database::execute("DELETE FROM face_suspicious_events WHERE created_at < (NOW() - INTERVAL " . (int)$g['log_retention'] . " DAY)");
            Database::execute("DELETE FROM face_verification_sessions WHERE created_at < (NOW() - INTERVAL " . (int)$g['log_retention'] . " DAY)");
        }
        return ['references' => count($ids), 'logs' => $logs];
    }

    /* ------------------------------------------------------------------ sessions + matching */

    public static function enrolled(int $studentId, int $courseId): bool
    {
        return (bool)Database::fetchValue(
            "SELECT 1 FROM course_enrollments e JOIN courses c ON c.id = e.course_id AND c.deleted_at IS NULL
              WHERE e.student_id = ? AND e.course_id = ? AND e.status = 'active'", [$studentId, $courseId]);
    }

    /** Failed (mismatch) attempts inside the active lock window, when a temporary lock is configured. */
    public static function lockedUntil(int $studentId, int $courseId, array $policy): ?string
    {
        $mins = (int)$policy['fail_lock_minutes'];
        if ($mins <= 0) { return null; }
        $row = Database::fetchOne(
            "SELECT COUNT(*) AS n, MAX(created_at) AS last_at
               FROM face_verification_logs
              WHERE student_id = ? AND course_id = ? AND failure_reason = 'mismatch'
                AND created_at > (NOW() - INTERVAL $mins MINUTE)
                AND created_at > COALESCE((SELECT MAX(passed_at) FROM face_verification_sessions WHERE student_id = ? AND course_id = ? AND status='passed'), '2000-01-01')",
            [$studentId, $courseId, $studentId, $courseId]);
        if (!$row || (int)$row['n'] < (int)$policy['max_attempts']) { return null; }
        return Database::fetchValue("SELECT DATE_ADD(?, INTERVAL $mins MINUTE)", [$row['last_at']]) ?: null;
    }


    /** True while a failed verification is waiting for an admin decision (only when the course requires review). */
    public static function awaitingReview(int $studentId, int $courseId, array $policy): bool
    {
        if (empty($policy['fail_review'])) { return false; }
        return (bool)Database::fetchValue(
            "SELECT 1 FROM face_verification_logs WHERE student_id = ? AND course_id = ? AND review_status = 'pending' LIMIT 1", [$studentId, $courseId]);
    }

    /** @return array{ok:bool,error?:string,token?:string,expires_in?:int,threshold?:float,policy?:array} */
    public static function startSession(int $studentId, int $courseId, ?int $lessonId, string $type): array
    {
        $policy = self::effective($courseId);
        if (!$policy) { return ['ok' => false, 'error' => 'Face verification is not required for this course.']; }
        if (!self::enrolled($studentId, $courseId)) { return ['ok' => false, 'error' => 'You are not enrolled in this course.', 'status' => 403]; }
        if ($lessonId !== null && !LearningService::access($studentId, $courseId, $lessonId)['ok']) {
            return ['ok' => false, 'error' => 'Lesson not available in this course.', 'status' => 403];
        }
        if (!in_array($type, ['start', 'lesson', 'resume', 'periodic', 'suspicious'], true)) { $type = 'start'; }
        if (!$policy['matching']) { return ['ok' => false, 'error' => 'Face matching is disabled by the administrator.']; }
        if (!self::hasReference($studentId)) { return ['ok' => false, 'error' => 'No reference face is registered.', 'code' => 'no_reference']; }
        if (!self::hasCourseConsent($studentId, $courseId)) { return ['ok' => false, 'error' => 'Consent for this course has not been given.', 'code' => 'no_consent']; }
        if ($until = self::lockedUntil($studentId, $courseId, $policy)) {
            return ['ok' => false, 'error' => 'Verification is temporarily locked after repeated failures.', 'code' => 'locked', 'locked_until' => $until];
        }
        if (self::awaitingReview($studentId, $courseId, $policy)) {
            return ['ok' => false, 'error' => 'Your last verification is awaiting manual review.', 'code' => 'locked', 'locked_until' => null];
        }
        // Rate limit: session creation per student
        $recent = (int)Database::fetchValue("SELECT COUNT(*) FROM face_verification_sessions WHERE student_id = ? AND created_at > (NOW() - INTERVAL 10 MINUTE)", [$studentId]);
        if ($recent >= 30) { return ['ok' => false, 'error' => 'Too many verification requests. Please wait a few minutes.', 'status' => 429]; }

        // Retire older pending sessions for this scope
        Database::execute("UPDATE face_verification_sessions SET status='expired' WHERE student_id = ? AND course_id = ? AND status = 'pending'", [$studentId, $courseId]);
        $token = bin2hex(random_bytes(32));
        $ttl = (int)$policy['session_ttl'];
        Database::execute(
            "INSERT INTO face_verification_sessions (token_hash, student_id, course_id, lesson_id, verification_type, ip_address, expires_at)
             VALUES (?,?,?,?,?,?, DATE_ADD(NOW(), INTERVAL $ttl MINUTE))",
            [hash('sha256', $token), $studentId, $courseId, $lessonId, $type, $_SERVER['REMOTE_ADDR'] ?? null]);
        return ['ok' => true, 'token' => $token, 'expires_in' => $ttl * 60, 'threshold' => $policy['threshold']];
    }

    /**
     * Server-side decision. $faceCount is what the browser saw; it is advisory input (a client that lies
     * about it can only make a check fail more often or skip the multi-face signal, never fake a match).
     * @return array{ok:bool,status:string,reason?:string,confidence?:float,attempts_left?:int,locked_until?:?string,message:string}
     */
    public static function submit(int $studentId, string $token, mixed $descriptor, int $faceCount, array $client = []): array
    {
        $sess = Database::fetchOne(
            "SELECT * FROM face_verification_sessions WHERE token_hash = ? AND student_id = ?", [hash('sha256', $token), $studentId]);
        if (!$sess) { return self::fail('session_invalid', 'This verification session is not valid. Please start again.'); }
        if ($sess['status'] !== 'pending') { return self::fail('session_used', 'This verification session has already been used. Please start again.'); }
        $courseId = (int)$sess['course_id'];
        $lessonId = $sess['lesson_id'] !== null ? (int)$sess['lesson_id'] : null;
        $policy = self::effective($courseId);
        if (!$policy || !self::enrolled($studentId, $courseId)) { return self::fail('not_allowed', 'Verification is not available for this course.'); }
        $expired = Database::fetchValue("SELECT expires_at < NOW() FROM face_verification_sessions WHERE id = ?", [$sess['id']]);
        if ($expired) {
            Database::execute("UPDATE face_verification_sessions SET status='expired' WHERE id = ?", [$sess['id']]);
            return self::fail('session_expired', 'This verification session expired. Please start again.');
        }
        if ($until = self::lockedUntil($studentId, $courseId, $policy)) {
            return ['ok' => false, 'status' => 'locked', 'reason' => 'locked', 'locked_until' => $until, 'message' => 'Verification is temporarily locked after repeated failures.'];
        }
        // Burst limit on submissions
        if ((int)Database::fetchValue("SELECT COUNT(*) FROM face_verification_logs WHERE student_id = ? AND created_at > (NOW() - INTERVAL 1 MINUTE)", [$studentId]) >= 20) {
            return self::fail('rate_limited', 'Too many attempts. Please wait a moment.');
        }

        $attempt = (int)$sess['attempts'] + 1;
        $meta = self::cleanMeta($client);
        $log = function (string $status, ?string $reason, ?float $dist, ?float $conf) use ($sess, $studentId, $courseId, $lessonId, $attempt, $meta): int {
            Database::execute(
                "INSERT INTO face_verification_logs (session_id, student_id, course_id, lesson_id, verification_type, verification_status, match_distance, confidence_score, failure_reason, attempt_no, event_metadata)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)",
                [$sess['id'], $studentId, $courseId, $lessonId, $sess['verification_type'], $status, $dist, $conf, $reason, $attempt, json_encode($meta)]);
            return Database::lastId();
        };

        // Camera/detection problems: logged, but never counted against the student.
        if ($faceCount === 0) {
            $log('failed', 'no_face', null, null);
            return ['ok' => false, 'status' => 'retry', 'reason' => 'no_face', 'attempts_left' => null, 'message' => 'No face was detected. Please face the camera in good light.'];
        }
        if ($faceCount > 1 && $policy['multi_face']) {
            $log('failed', 'multiple_faces', null, null);
            if ($policy['fail_record']) { self::recordEvent($studentId, $courseId, $lessonId, 'multiple_faces', 'warning', ['during' => 'verification']); }
            return ['ok' => false, 'status' => 'retry', 'reason' => 'multiple_faces', 'attempts_left' => null, 'message' => 'More than one face is visible. Only the enrolled student should be in view.'];
        }
        $live = self::cleanDescriptor($descriptor);
        if ($live === null) {
            $log('error', 'invalid_descriptor', null, null);
            return ['ok' => false, 'status' => 'retry', 'reason' => 'invalid_descriptor', 'attempts_left' => null, 'message' => 'The camera data could not be read. Please try again.'];
        }
        $ref = Database::fetchValue("SELECT encrypted_face_descriptor FROM student_face_profiles WHERE student_id = ? AND consent_status='granted'", [$studentId]);
        $refD = $ref ? self::decrypt((string)$ref) : null;
        if ($refD === null) {
            $log('error', 'no_reference', null, null);
            return ['ok' => false, 'status' => 'register', 'reason' => 'no_reference', 'message' => 'Your reference face is missing. Please register it again.'];
        }

        $dist = self::distance($live, $refD);
        $thr = (float)$policy['threshold'];
        $conf = self::confidence($dist, $thr);

        if ($dist <= $thr) {
            $logId = $log('success', null, round($dist, 4), $conf);
            $validMin = $policy['periodic'] ? $policy['interval'] + self::GRANT_GRACE_MINUTES : 240;
            Database::execute(
                "UPDATE face_verification_sessions SET status='passed', attempts=?, passed_at=NOW(), valid_until=DATE_ADD(NOW(), INTERVAL $validMin MINUTE) WHERE id = ?",
                [$attempt, $sess['id']]);
            return ['ok' => true, 'status' => 'passed', 'confidence' => $conf, 'log_id' => $logId, 'valid_minutes' => $validMin, 'message' => 'Identity verified.'];
        }
        if ($dist <= $thr + self::UNCERTAIN_MARGIN) {
            $log('uncertain', 'uncertain_match', round($dist, 4), $conf);
            return ['ok' => false, 'status' => 'retry', 'reason' => 'uncertain_match', 'confidence' => $conf, 'message' => 'We could not be sure it is you. Please adjust the light and try again.'];
        }

        // Clear mismatch: counts towards the attempt limit.
        $logId = $log('failed', 'mismatch', round($dist, 4), $conf);
        Database::execute("UPDATE face_verification_sessions SET attempts=? WHERE id = ?", [$attempt, $sess['id']]);
        if ($policy['fail_record']) { self::recordEvent($studentId, $courseId, $lessonId, 'face_mismatch', 'high', ['attempt' => $attempt]); }
        $left = max(0, $policy['max_attempts'] - $attempt);
        $locked = null;
        if ($left === 0) {
            Database::execute("UPDATE face_verification_sessions SET status='failed' WHERE id = ?", [$sess['id']]);
            if ($policy['fail_require_review']) { Database::execute("UPDATE face_verification_logs SET review_status='pending' WHERE id = ?", [$logId]); }
            $locked = self::lockedUntil($studentId, $courseId, $policy);
        } elseif (!$policy['fail_retry']) {
            Database::execute("UPDATE face_verification_sessions SET status='failed' WHERE id = ?", [$sess['id']]);
            $left = 0;
        }
        return [
            'ok' => false, 'status' => $left > 0 ? 'retry' : 'failed', 'reason' => 'mismatch', 'confidence' => $conf,
            'attempts_left' => $left, 'locked_until' => $locked,
            'message' => $left > 0 ? "The face did not match the registered student. $left attempt(s) left." : 'The face did not match. Verification failed.',
        ];
    }

    private static function fail(string $reason, string $message): array
    {
        return ['ok' => false, 'status' => 'error', 'reason' => $reason, 'message' => $message];
    }

    /** Keep only a small whitelist of client diagnostics. */
    private static function cleanMeta(array $c): array
    {
        $out = [];
        foreach (['det_score' => 'float', 'face_count' => 'int', 'ua_mobile' => 'bool', 'models' => 'string'] as $k => $t) {
            if (!isset($c[$k])) { continue; }
            $out[$k] = match ($t) { 'float' => round((float)$c[$k], 3), 'int' => (int)$c[$k], 'bool' => (bool)$c[$k], default => mb_substr((string)$c[$k], 0, 40) };
        }
        return $out;
    }

    /* ------------------------------------------------------------------ playback gate */

    /**
     * What (if anything) must the student do before playback may continue? Evaluated by the server on
     * page load and on every progress/answer request. Returns required=false for courses without face verification.
     * @return array{required:bool,type?:string,reason?:string,locked_until?:?string,policy?:array}
     */
    public static function gate(int $studentId, int $courseId, int $lessonId, ?int $pageLoadedAt = null, int $lastPosition = 0): array
    {
        $p = self::effective($courseId);
        if (!$p) { return ['required' => false]; }
        $any = $p['before_start'] || $p['before_lesson'] || $p['on_resume'] || $p['periodic'] || $p['after_suspicious'];
        if (!$any || !$p['matching']) { return ['required' => false, 'policy' => $p]; }

        if (!self::hasReference($studentId)) { return ['required' => true, 'type' => 'register', 'reason' => 'no_reference', 'policy' => $p]; }
        if (!self::hasCourseConsent($studentId, $courseId)) { return ['required' => true, 'type' => 'consent', 'reason' => 'no_consent', 'policy' => $p]; }
        if ($until = self::lockedUntil($studentId, $courseId, $p)) { return ['required' => true, 'type' => 'locked', 'reason' => 'locked', 'locked_until' => $until, 'policy' => $p]; }

        if (self::awaitingReview($studentId, $courseId, $p)) { return ['required' => true, 'type' => 'locked', 'reason' => 'awaiting_review', 'locked_until' => null, 'policy' => $p]; }

        $grant = Database::fetchOne(
            "SELECT lesson_id, UNIX_TIMESTAMP(passed_at) AS passed_ts, verification_type FROM face_verification_sessions
              WHERE student_id = ? AND course_id = ? AND status='passed' AND valid_until > NOW()
              ORDER BY (lesson_id <=> ?) DESC, passed_at DESC LIMIT 1", [$studentId, $courseId, $lessonId]);
        $lessonGrant = Database::fetchValue(
            "SELECT 1 FROM face_verification_sessions WHERE student_id = ? AND course_id = ? AND lesson_id = ? AND status='passed' AND valid_until > NOW() LIMIT 1",
            [$studentId, $courseId, $lessonId]);

        $needed = static fn(string $type, string $reason): array => ['required' => true, 'type' => $type, 'reason' => $reason, 'policy' => $p];

        if (!$grant) {
            $had = (bool)Database::fetchValue(
                "SELECT 1 FROM face_verification_sessions WHERE student_id = ? AND course_id = ? AND status='passed' AND passed_at > (NOW() - INTERVAL 12 HOUR) LIMIT 1", [$studentId, $courseId]);
            return $needed($had && $p['periodic'] ? 'periodic' : 'start', 'no_active_grant');
        }
        if ($p['before_lesson'] && !$lessonGrant) { return $needed('lesson', 'lesson_not_verified'); }
        if ($p['on_resume'] && $lastPosition > 0 && $pageLoadedAt !== null && (int)$grant['passed_ts'] < $pageLoadedAt) { return $needed('resume', 'resume_not_verified'); }
        if ($p['after_suspicious']) {
            $flag = Database::fetchValue(
                "SELECT 1 FROM face_suspicious_events e WHERE e.student_id = ? AND e.course_id = ? AND e.severity = 'high'
                    AND e.created_at > FROM_UNIXTIME(?) LIMIT 1", [$studentId, $courseId, (int)$grant['passed_ts']]);
            if ($flag) { return $needed('suspicious', 'suspicious_activity'); }
        }
        return ['required' => false, 'policy' => $p];
    }

    /* ------------------------------------------------------------------ suspicious events */

    private const EVENT_TYPES = [
        'no_face' => 'warning', 'multiple_faces' => 'warning', 'face_mismatch' => 'high', 'face_absent_prolonged' => 'warning',
        'camera_permission_revoked' => 'warning', 'camera_disconnected' => 'warning', 'camera_stream_interrupted' => 'info',
        'camera_unavailable' => 'info', 'tab_hidden' => 'info', 'window_blur' => 'info', 'fullscreen_exit' => 'info',
        'verification_bypass_attempt' => 'high', 'repeated_interruptions' => 'warning', 'playback_blocked' => 'info',
    ];

    public static function recordEvent(int $studentId, int $courseId, ?int $lessonId, string $type, ?string $severity = null, array $meta = []): bool
    {
        if (!isset(self::EVENT_TYPES[$type])) { return false; }
        // Cap volume per student+course so the client cannot flood the table.
        $n = (int)Database::fetchValue("SELECT COUNT(*) FROM face_suspicious_events WHERE student_id = ? AND course_id = ? AND created_at > (NOW() - INTERVAL 1 HOUR)", [$studentId, $courseId]);
        if ($n >= 120) { return false; }
        $sev = in_array($severity, ['info', 'warning', 'high'], true) ? $severity : self::EVENT_TYPES[$type];
        Database::execute(
            "INSERT INTO face_suspicious_events (student_id, course_id, lesson_id, event_type, severity, event_metadata) VALUES (?,?,?,?,?,?)",
            [$studentId, $courseId, $lessonId, $type, $sev, json_encode(self::cleanEventMeta($meta))]);
        return true;
    }

    /** Client-reported browser/camera events: the client may only report low-trust signals, never 'high' ones. */
    public static function recordClientEvent(int $studentId, int $courseId, int $lessonId, string $type, array $meta): array
    {
        $p = self::effective($courseId);
        if (!$p || !self::enrolled($studentId, $courseId)) { return ['ok' => false]; }
        $clientTypes = array_diff(array_keys(self::EVENT_TYPES), ['face_mismatch']);
        if (!in_array($type, $clientTypes, true)) { return ['ok' => false]; }
        $sev = $type === 'verification_bypass_attempt' ? 'warning' : null;   // clamp: client claims never reach 'high'
        $stored = self::recordEvent($studentId, $courseId, $lessonId, $type, $sev, $meta);
        return ['ok' => $stored];
    }

    private static function cleanEventMeta(array $m): array
    {
        $out = [];
        foreach (array_slice($m, 0, 8, true) as $k => $v) {
            if (!is_string($k) || !preg_match('/^[a-z_]{1,24}$/', $k)) { continue; }
            if (is_int($v) || is_float($v) || is_bool($v)) { $out[$k] = $v; }
            elseif (is_string($v)) { $out[$k] = mb_substr($v, 0, 60); }
        }
        return $out;
    }

    /* ------------------------------------------------------------------ manual review */

    /** @return array{ok:bool,error?:string} */
    public static function reviewLog(int $logId, int $adminId, string $decision, string $note): array
    {
        if (!in_array($decision, ['approved', 'rejected'], true)) { return ['ok' => false, 'error' => 'Invalid decision.']; }
        $note = trim($note);
        if (mb_strlen($note) > 500) { return ['ok' => false, 'error' => 'Note is too long (max 500).']; }
        $log = Database::fetchOne("SELECT * FROM face_verification_logs WHERE id = ?", [$logId]);
        if (!$log) { return ['ok' => false, 'error' => 'Log entry not found.']; }
        Database::transaction(function () use ($log, $logId, $adminId, $decision, $note) {
            Database::execute(
                "UPDATE face_verification_logs SET review_status=?, reviewed_by=?, reviewed_at=NOW(), review_note=? WHERE id = ?",
                [$decision, $adminId, $note !== '' ? $note : null, $logId]);
            if ($decision === 'approved' && $log['verification_status'] !== 'success') {
                // Reviewer vouches for the student: open a normal-length grant so playback can continue.
                $p = self::effective((int)$log['course_id']);
                $mins = $p && $p['periodic'] ? $p['interval'] + self::GRANT_GRACE_MINUTES : 240;
                Database::execute(
                    "INSERT INTO face_verification_sessions (token_hash, student_id, course_id, lesson_id, verification_type, status, attempts, expires_at, passed_at, valid_until)
                     VALUES (?,?,?,?,?, 'passed', 0, NOW(), NOW(), DATE_ADD(NOW(), INTERVAL $mins MINUTE))",
                    [hash('sha256', 'manual:' . bin2hex(random_bytes(16))), $log['student_id'], $log['course_id'], $log['lesson_id'], in_array($log['verification_type'], ['start','lesson','resume','periodic','suspicious'], true) ? $log['verification_type'] : 'start']);
                // Clear the failure streak that triggered any temporary lock.
                Database::execute("UPDATE face_verification_logs SET failure_reason='mismatch_reviewed' WHERE student_id = ? AND course_id = ? AND failure_reason='mismatch'", [$log['student_id'], $log['course_id']]);
            }
        });
        ActivityLog::log('face.review.' . $decision, 'face_verification_log', $logId, $note !== '' ? $note : null);
        return ['ok' => true];
    }
}
