<?php
declare(strict_types=1);
namespace App\Controllers\Student;

use App\Services\LearningService;
use Core\{Auth, Controller, Database};

final class DashboardController extends Controller
{
    public function index(): void
    {
        $id = Auth::id();
        $enrollments = Database::fetchAll(
            "SELECT course_id FROM course_enrollments WHERE student_id=? AND status='active'",
            [$id]
        );
        foreach ($enrollments as $enrollment) {
            LearningService::refreshCourseProgress($id, (int)$enrollment['course_id']);
        }

        $plan = Database::fetchOne(
            "SELECT sp.name, ss.starts_at, ss.expires_at, ss.status
             FROM student_subscriptions ss
             JOIN subscription_plans sp ON sp.id = ss.plan_id
             WHERE ss.student_id=? AND ss.status='active'
             ORDER BY ss.expires_at DESC LIMIT 1", [$id]
        );

        $courses = Database::fetchAll(
            "SELECT c.id, c.title, c.thumbnail, c.featured_image, c.slug,
                    COALESCE(scp.progress_percent,0) AS progress, COALESCE(scp.status,'not_started') AS progress_status,
                    COALESCE(scp.completed_lessons,0) AS completed_lessons, COALESCE(scp.total_lessons,0) AS total_lessons,
                    e.enrolled_at
             FROM course_enrollments e
             JOIN courses c ON c.id=e.course_id AND c.deleted_at IS NULL
             LEFT JOIN student_course_progress scp ON scp.student_id=e.student_id AND scp.course_id=c.id
             WHERE e.student_id=? AND e.status='active'
             ORDER BY e.enrolled_at DESC LIMIT 6", [$id]
        );

        $activity = Database::fetchAll(
            "SELECT a.activity, a.course_id, a.lesson_id, a.seconds_spent, a.created_at,
                    c.title AS course_title, l.title AS lesson_title
             FROM student_learning_activity a
             LEFT JOIN courses c ON c.id=a.course_id
             LEFT JOIN lessons l ON l.id=a.lesson_id
             WHERE a.student_id=? ORDER BY a.created_at DESC LIMIT 10", [$id]
        );

        $this->view('student/dashboard', [
            'title' => 'My Learning',
            'plan' => $plan,
            'courses' => $courses,
            'activity' => $activity,
        ]);
    }
}
