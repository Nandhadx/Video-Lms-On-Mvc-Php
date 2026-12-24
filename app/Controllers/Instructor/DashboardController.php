<?php
declare(strict_types=1);
namespace App\Controllers\Instructor;

use Core\{Auth, Controller, Database};

final class DashboardController extends Controller
{
    public function index(): void
    {
        $id = Auth::id();
        $count = fn(string $sql, array $p = []) => (int)Database::fetchValue($sql, $p);

        $stats = [
            'my_courses'        => $count("SELECT COUNT(*) FROM courses WHERE instructor_id=? AND deleted_at IS NULL", [$id]),
            'published_courses' => $count("SELECT COUNT(*) FROM courses WHERE instructor_id=? AND publish_status='published' AND deleted_at IS NULL", [$id]),
            'draft_courses'     => $count("SELECT COUNT(*) FROM courses WHERE instructor_id=? AND approval_status IN ('draft','changes_requested') AND deleted_at IS NULL", [$id]),
            'pending_approval'  => $count("SELECT COUNT(*) FROM courses WHERE instructor_id=? AND approval_status='pending' AND deleted_at IS NULL", [$id]),
            'my_students'       => $count(
                "SELECT COUNT(DISTINCT e.student_id) FROM course_enrollments e
                 JOIN courses c ON c.id=e.course_id
                 WHERE c.instructor_id=? AND e.status='active'", [$id]
            ),
            'total_enrollments' => $count(
                "SELECT COUNT(*) FROM course_enrollments e JOIN courses c ON c.id=e.course_id WHERE c.instructor_id=?", [$id]
            ),
            'completed_courses' => $count(
                "SELECT COUNT(*) FROM student_course_progress scp
                 JOIN courses c ON c.id=scp.course_id
                 WHERE c.instructor_id=? AND scp.status='completed'", [$id]
            ),
        ];

        // Enrollment trend (own courses)
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $ts = strtotime("first day of -$i month");
            $months[date('Y-m', $ts)] = date('M Y', $ts);
        }
        $enrRows = Database::fetchAll(
            "SELECT DATE_FORMAT(e.enrolled_at,'%Y-%m') AS ym, COUNT(*) AS c
             FROM course_enrollments e
             JOIN courses c ON c.id=e.course_id
             WHERE c.instructor_id=? AND e.enrolled_at >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
             GROUP BY ym ORDER BY ym", [$id]
        );
        $enrMap = array_column($enrRows, 'c', 'ym');
        $chartEnrollments = [
            'labels' => array_values($months),
            'data'   => array_map(fn($ym) => (int)($enrMap[$ym] ?? 0), array_keys($months)),
        ];

        $topCourses = Database::fetchAll(
            "SELECT c.id, c.title, COUNT(e.id) AS enrollments,
                    COALESCE(AVG(scp.progress_percent),0) AS avg_progress
             FROM courses c
             LEFT JOIN course_enrollments e ON e.course_id=c.id AND e.status='active'
             LEFT JOIN student_course_progress scp ON scp.course_id=c.id
             WHERE c.instructor_id=? AND c.deleted_at IS NULL
             GROUP BY c.id, c.title
             ORDER BY enrollments DESC LIMIT 5", [$id]
        );

        $recentStudents = Database::fetchAll(
            "SELECT e.enrolled_at, c.title AS course, CONCAT(p.first_name,' ',p.last_name) AS student, u.email
             FROM course_enrollments e
             JOIN courses c ON c.id=e.course_id
             JOIN users u ON u.id=e.student_id
             LEFT JOIN user_profiles p ON p.user_id=u.id
             WHERE c.instructor_id=?
             ORDER BY e.enrolled_at DESC LIMIT 10", [$id]
        );

        $recentReviews = Database::fetchAll(
            "SELECT r.rating, r.review AS comment, r.created_at, c.title AS course, CONCAT(p.first_name,' ',p.last_name) AS student
             FROM course_reviews r
             JOIN courses c ON c.id=r.course_id
             JOIN users u ON u.id=r.student_id
             LEFT JOIN user_profiles p ON p.user_id=u.id
             WHERE c.instructor_id=?
             ORDER BY r.created_at DESC LIMIT 10", [$id]
        );

        $this->view('instructor/dashboard', [
            'title' => 'Instructor Dashboard',
            'stats' => $stats,
            'charts' => ['enrollments' => $chartEnrollments],
            'topCourses' => $topCourses,
            'recentStudents' => $recentStudents,
            'recentReviews' => $recentReviews,
            'chartjs' => true,
        ]);
    }
}
