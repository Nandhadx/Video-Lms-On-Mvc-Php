<?php
declare(strict_types=1);
namespace App\Services;

use Core\Database;

/**
 * Certificates are issued only when the student has completed the course
 * and their plan (if any) allows certificates — or the course is free.
 */
final class CertificateService
{
    public static function find(int $id): ?array
    {
        return Database::fetchOne("SELECT * FROM certificates WHERE id = ?", [$id]) ?: null;
    }

    public static function findByNo(string $no, bool $audit = false): ?array
    {
        $no = trim($no);
        if ($no === '') { return null; }
        $row = Database::fetchOne(
            "SELECT c.*, co.title AS course_title, co.slug AS course_slug,
                    CONCAT(pr.first_name,' ',pr.last_name) AS student_name, u.email
             FROM certificates c
             JOIN courses co ON co.id = c.course_id
             JOIN users u ON u.id = c.student_id
             LEFT JOIN user_profiles pr ON pr.user_id = u.id
             WHERE c.certificate_no = ?",
            [$no]
        ) ?: null;
        if ($audit && $row) {
            Database::execute(
                "INSERT INTO certificate_verifications (certificate_id, ip_address) VALUES (?,?)",
                [(int)$row['id'], $_SERVER['REMOTE_ADDR'] ?? null]
            );
        }
        return $row;
    }

    public static function forStudent(int $studentId): array
    {
        return Database::fetchAll(
            "SELECT c.*, co.title AS course_title, co.slug AS course_slug
             FROM certificates c
             JOIN courses co ON co.id = c.course_id AND co.deleted_at IS NULL
             WHERE c.student_id = ?
             ORDER BY c.issued_at DESC",
            [$studentId]
        );
    }

    public static function forStudentCourse(int $studentId, int $courseId): ?array
    {
        return Database::fetchOne(
            "SELECT * FROM certificates WHERE student_id = ? AND course_id = ?",
            [$studentId, $courseId]
        ) ?: null;
    }

    public static function generateNo(): string
    {
        return 'VLMS-' . strtoupper(date('Y')) . '-' . strtoupper(bin2hex(random_bytes(4)));
    }

    /**
     * Issue if eligible. Idempotent.
     * @return array{ok:bool,error?:string,certificate?:array,created?:bool}
     */
    public static function issueIfEligible(int $studentId, int $courseId): array
    {
        $existing = self::forStudentCourse($studentId, $courseId);
        if ($existing) {
            return ['ok' => true, 'certificate' => $existing, 'created' => false];
        }

        $course = CourseService::find($courseId);
        if (!$course || $course['publish_status'] !== 'published') {
            return ['ok' => false, 'error' => 'Course not available.'];
        }

        $progress = Database::fetchOne(
            "SELECT status FROM student_course_progress WHERE student_id = ? AND course_id = ?",
            [$studentId, $courseId]
        );
        if (!$progress || $progress['status'] !== 'completed') {
            return ['ok' => false, 'error' => 'Course is not completed yet.'];
        }

        // Certificate permission: free courses always; paid need active plan with allow_certificates
        if (!(int)$course['is_free']) {
            $sub = SubscriptionService::activeFor($studentId);
            if (!$sub || !(int)$sub['allow_certificates']) {
                // Also allow if they completed while previously subscribed — check any historical active-at-completion is complex;
                // require current plan flag OR any paid subscription history that had certificates.
                $had = Database::fetchValue(
                    "SELECT 1 FROM student_subscriptions ss
                     JOIN subscription_plans sp ON sp.id = ss.plan_id
                     WHERE ss.student_id = ? AND sp.allow_certificates = 1
                     LIMIT 1",
                    [$studentId]
                );
                if (!$had) {
                    return ['ok' => false, 'error' => 'Your plan does not include certificates.'];
                }
            }
        }

        $no = self::generateNo();
        while (Database::fetchValue("SELECT 1 FROM certificates WHERE certificate_no = ?", [$no])) {
            $no = self::generateNo();
        }

        Database::execute(
            "INSERT INTO certificates (certificate_no, student_id, course_id) VALUES (?,?,?)",
            [$no, $studentId, $courseId]
        );
        $id = (int)Database::lastId();

        Database::execute(
            "INSERT INTO student_learning_activity (student_id, course_id, activity) VALUES (?,?, 'certificate_earned')",
            [$studentId, $courseId]
        );
        Database::execute(
            "INSERT INTO notifications (user_id, type, title, body, link) VALUES (?,?,?,?,?)",
            [
                $studentId,
                'certificate',
                'Certificate earned',
                'You earned a certificate for ' . $course['title'],
                'student/certificates',
            ]
        );
        ActivityLog::log('certificate.issue', 'certificate', $id, "course $courseId student $studentId");

        return ['ok' => true, 'certificate' => self::find($id), 'created' => true];
    }

    /** Called when course progress becomes completed. */
    public static function tryIssueOnCourseComplete(int $studentId, int $courseId): void
    {
        try {
            self::issueIfEligible($studentId, $courseId);
        } catch (\Throwable $e) {
            error_log('Certificate issue failed: ' . $e->getMessage());
        }
    }
}
