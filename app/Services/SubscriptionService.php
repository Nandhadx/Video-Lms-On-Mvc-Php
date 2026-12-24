<?php
declare(strict_types=1);
namespace App\Services;

use Core\Database;

final class SubscriptionService
{
    /** Current active subscription row for student, or null. */
    public static function activeFor(int $studentId): ?array
    {
        return Database::fetchOne(
            "SELECT ss.*, sp.name AS plan_name, sp.slug AS plan_slug, sp.course_access_type, sp.course_access_limit,
                    sp.allow_premium_courses, sp.allow_free_courses, sp.allow_downloads, sp.allow_certificates,
                    sp.duration_days, sp.price
             FROM student_subscriptions ss
             JOIN subscription_plans sp ON sp.id = ss.plan_id AND sp.deleted_at IS NULL
             WHERE ss.student_id = ? AND ss.status = 'active' AND ss.expires_at > NOW()
             ORDER BY ss.expires_at DESC LIMIT 1",
            [$studentId]
        ) ?: null;
    }

    public static function history(int $studentId): array
    {
        return Database::fetchAll(
            "SELECT ss.*, sp.name AS plan_name, sp.price, sp.billing_period
             FROM student_subscriptions ss
             JOIN subscription_plans sp ON sp.id = ss.plan_id
             WHERE ss.student_id = ?
             ORDER BY ss.id DESC",
            [$studentId]
        );
    }

    /**
     * After payment is paid, create/extend subscription.
     * Upgrade: previous active marked upgraded; new row starts now (or stacks remaining days optionally).
     */
    public static function activateFromPayment(array $payment, ?int $assignedBy = null): void
    {
        $plan = PlanService::find((int)$payment['plan_id'], true);
        if (!$plan) { return; }
        $studentId = (int)$payment['student_id'];
        Database::fetchOne("SELECT id FROM users WHERE id = ? FOR UPDATE", [$studentId]);
        $days = max(1, (int)$plan['duration_days']);
        $starts = date('Y-m-d H:i:s');
        $expires = date('Y-m-d H:i:s', strtotime("+{$days} days"));

        // Mark prior active as upgraded when buying a different (or same renew) plan
        $prev = self::activeFor($studentId);
        if ($prev) {
            // Renew same plan: extend from current expiry if still active
            if ((int)$prev['plan_id'] === (int)$plan['id']) {
                $base = max(strtotime($prev['expires_at']), time());
                $starts = date('Y-m-d H:i:s', $base);
                $expires = date('Y-m-d H:i:s', $base + $days * 86400);
            }
            Database::execute(
                "UPDATE student_subscriptions SET status = 'upgraded' WHERE id = ?",
                [(int)$prev['id']]
            );
        }

        Database::execute(
            "INSERT INTO student_subscriptions (student_id, plan_id, payment_id, assigned_by, starts_at, expires_at, status)
             VALUES (?,?,?,?,?,?, 'active')",
            [$studentId, (int)$plan['id'], (int)$payment['id'], $assignedBy, $starts, $expires]
        );

        Database::execute(
            "INSERT INTO notifications (user_id, type, title, body, link) VALUES (?,?,?,?,?)",
            [
                $studentId,
                'subscription',
                'Subscription active',
                $plan['name'] . ' is active until ' . date('M j, Y', strtotime($expires)),
                'student/subscriptions',
            ]
        );
        ActivityLog::log('subscription.activate', 'subscription_plan', (int)$plan['id'], "student $studentId");
    }

    /** Admin assigns a plan without payment. */
    public static function assignManual(int $studentId, int $planId, int $adminId, ?int $daysOverride = null): array
    {
        $plan = PlanService::find($planId);
        if (!$plan) { return ['ok' => false, 'error' => 'Plan not found.']; }
        $st = Database::fetchValue(
            "SELECT 1 FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.slug = 'student' AND u.deleted_at IS NULL",
            [$studentId]
        );
        if (!$st) { return ['ok' => false, 'error' => 'Student not found.']; }

        $days = $daysOverride ?? (int)$plan['duration_days'];
        $days = max(1, $days);
        $starts = date('Y-m-d H:i:s');
        $expires = date('Y-m-d H:i:s', strtotime("+{$days} days"));

        $prev = self::activeFor($studentId);
        if ($prev) {
            Database::execute("UPDATE student_subscriptions SET status = 'upgraded' WHERE id = ?", [(int)$prev['id']]);
        }

        Database::execute(
            "INSERT INTO student_subscriptions (student_id, plan_id, assigned_by, starts_at, expires_at, status)
             VALUES (?,?,?,?,?, 'active')",
            [$studentId, $planId, $adminId, $starts, $expires]
        );
        ActivityLog::log('subscription.assign', 'subscription_plan', $planId, "student $studentId");
        return ['ok' => true];
    }

    /**
     * Can this student access this course under an active subscription?
     * Free courses: always if plan allows free, or no plan needed for is_free self-enroll.
     */
    public static function canAccessCourse(int $studentId, array $course): array
    {
        if ((int)$course['is_free'] === 1) {
            return ['ok' => true, 'via' => 'free'];
        }

        $sub = self::activeFor($studentId);
        if (!$sub) {
            return ['ok' => false, 'error' => 'An active subscription is required for this course.'];
        }
        if (!(int)$sub['allow_premium_courses']) {
            return ['ok' => false, 'error' => 'Your plan does not include premium courses.'];
        }

        $type = $sub['course_access_type'];
        if ($type === 'unlimited') {
            return ['ok' => true, 'via' => 'subscription'];
        }
        if ($type === 'selected') {
            $allowed = PlanService::courseIds((int)$sub['plan_id']);
            if (!in_array((int)$course['id'], $allowed, true)) {
                return ['ok' => false, 'error' => 'This course is not included in your plan.'];
            }
            return ['ok' => true, 'via' => 'subscription'];
        }
        if ($type === 'limited') {
            $limit = (int)$sub['course_access_limit'];
            $used = (int)Database::fetchValue(
                "SELECT COUNT(*) FROM course_enrollments e
                 JOIN courses c ON c.id = e.course_id
                 WHERE e.student_id = ? AND e.status = 'active' AND e.source = 'subscription' AND c.is_free = 0",
                [$studentId]
            );
            // Allow if already enrolled
            $already = Database::fetchValue(
                "SELECT 1 FROM course_enrollments WHERE student_id = ? AND course_id = ? AND status = 'active'",
                [$studentId, $course['id']]
            );
            if ($already) { return ['ok' => true, 'via' => 'subscription']; }
            if ($used >= $limit) {
                return ['ok' => false, 'error' => "Your plan allows $limit paid course(s). Limit reached."];
            }
            return ['ok' => true, 'via' => 'subscription'];
        }
        return ['ok' => false, 'error' => 'Subscription access type not recognized.'];
    }

    /** Enroll paid course when subscription grants access. */
    public static function enrollWithSubscription(int $courseId, int $studentId): array
    {
        $c = CourseService::find($courseId);
        if (!$c || $c['publish_status'] !== 'published' || $c['approval_status'] !== 'approved') {
            return ['ok' => false, 'error' => 'Course is not available.'];
        }
        $access = self::canAccessCourse($studentId, $c);
        if (!$access['ok']) { return $access; }

        $row = Database::fetchOne(
            "SELECT id, status FROM course_enrollments WHERE student_id = ? AND course_id = ?",
            [$studentId, $courseId]
        );
        if ($row && $row['status'] === 'active') {
            return ['ok' => false, 'error' => 'You are already enrolled.'];
        }

        Database::transaction(function () use ($row, $studentId, $courseId) {
            if ($row) {
                Database::execute(
                    "UPDATE course_enrollments SET status='active', source='subscription' WHERE id=?",
                    [$row['id']]
                );
            } else {
                Database::execute(
                    "INSERT INTO course_enrollments (student_id, course_id, source) VALUES (?,?, 'subscription')",
                    [$studentId, $courseId]
                );
            }
            Database::execute(
                "INSERT INTO student_course_progress (student_id, course_id, total_lessons) VALUES (?,?,(SELECT COUNT(*) FROM course_lessons cl JOIN lessons l ON l.id = cl.lesson_id WHERE cl.course_id = ? AND l.status='published' AND cl.is_required = 1))
                 ON DUPLICATE KEY UPDATE total_lessons = VALUES(total_lessons)",
                [$studentId, $courseId, $courseId]
            );
            Database::execute(
                "INSERT INTO student_learning_activity (student_id, course_id, activity) VALUES (?,?, 'enrolled')",
                [$studentId, $courseId]
            );
            ActivityLog::log('course.sub_enroll', 'course', $courseId, "student $studentId");
        });
        return ['ok' => true];
    }

    /** Expire overdue active rows (call from cron or opportunistic). */
    public static function expireDue(): int
    {
        return Database::execute(
            "UPDATE student_subscriptions SET status = 'expired'
             WHERE status = 'active' AND expires_at <= NOW()"
        );
    }
}
