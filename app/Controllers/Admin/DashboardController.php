<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use Core\{Controller, Database};

final class DashboardController extends Controller
{
    public function index(): void
    {
        $count = fn(string $sql, array $p = []) => (int)Database::fetchValue($sql, $p);
        $stats = [
            'total_courses'           => $count("SELECT COUNT(*) FROM courses WHERE deleted_at IS NULL"),
            'published_courses'       => $count("SELECT COUNT(*) FROM courses WHERE publish_status='published' AND deleted_at IS NULL"),
            'total_instructors'       => $count("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug='instructor' AND u.deleted_at IS NULL"),
            'active_instructors'      => $count("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug='instructor' AND u.status='active' AND u.approval_status='approved' AND u.deleted_at IS NULL"),
            'total_students'          => $count("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug='student' AND u.deleted_at IS NULL"),
            'active_students'         => $count("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug='student' AND u.status='active' AND u.deleted_at IS NULL"),
            'total_enrollments'       => $count("SELECT COUNT(*) FROM course_enrollments WHERE status='active'"),
            'total_revenue'           => (float)Database::fetchValue("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid'"),
            'today_revenue'           => (float)Database::fetchValue("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid' AND DATE(paid_at)=CURDATE()"),
            'today_students'          => $count("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug='student' AND DATE(u.created_at)=CURDATE() AND u.deleted_at IS NULL"),
            'pending_instructors'     => $count("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug='instructor' AND u.approval_status='pending' AND u.deleted_at IS NULL"),
            'pending_courses'         => $count("SELECT COUNT(*) FROM courses WHERE approval_status='pending' AND deleted_at IS NULL"),
        ];

        // Last 6 months student registrations
        $regRows = Database::fetchAll(
            "SELECT DATE_FORMAT(u.created_at,'%Y-%m') AS ym, COUNT(*) AS c
             FROM users u JOIN roles r ON r.id=u.role_id
             WHERE r.slug='student' AND u.deleted_at IS NULL
               AND u.created_at >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
             GROUP BY ym ORDER BY ym"
        );
        $months = $this->lastMonths(6);
        $regMap = array_column($regRows, 'c', 'ym');
        $chartRegistrations = ['labels' => array_values($months), 'data' => array_map(fn($ym) => (int)($regMap[$ym] ?? 0), array_keys($months))];

        // Monthly revenue (paid)
        $revRows = Database::fetchAll(
            "SELECT DATE_FORMAT(COALESCE(paid_at, created_at),'%Y-%m') AS ym, COALESCE(SUM(amount),0) AS total
             FROM payments WHERE status='paid'
               AND COALESCE(paid_at, created_at) >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
             GROUP BY ym ORDER BY ym"
        );
        $revMap = array_column($revRows, 'total', 'ym');
        $chartRevenue = ['labels' => array_values($months), 'data' => array_map(fn($ym) => (float)($revMap[$ym] ?? 0), array_keys($months))];

        // Enrollments by month
        $enrRows = Database::fetchAll(
            "SELECT DATE_FORMAT(enrolled_at,'%Y-%m') AS ym, COUNT(*) AS c
             FROM course_enrollments
             WHERE enrolled_at >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
             GROUP BY ym ORDER BY ym"
        );
        $enrMap = array_column($enrRows, 'c', 'ym');
        $chartEnrollments = ['labels' => array_values($months), 'data' => array_map(fn($ym) => (int)($enrMap[$ym] ?? 0), array_keys($months))];

        // Free vs paid courses
        $freePaid = Database::fetchOne(
            "SELECT SUM(is_free=1) AS free_c, SUM(is_free=0) AS paid_c FROM courses WHERE deleted_at IS NULL"
        ) ?: ['free_c' => 0, 'paid_c' => 0];

        // Top instructors by enrollment
        $topInstructors = Database::fetchAll(
            "SELECT u.id, CONCAT(p.first_name,' ',p.last_name) AS name,
                    COUNT(DISTINCT c.id) AS courses,
                    COUNT(e.id) AS enrollments
             FROM users u
             JOIN roles r ON r.id=u.role_id AND r.slug='instructor'
             LEFT JOIN user_profiles p ON p.user_id=u.id
             LEFT JOIN courses c ON c.instructor_id=u.id AND c.deleted_at IS NULL
             LEFT JOIN course_enrollments e ON e.course_id=c.id AND e.status='active'
             WHERE u.deleted_at IS NULL
             GROUP BY u.id, name
             ORDER BY enrollments DESC, courses DESC
             LIMIT 5"
        );

        $popularCourses = Database::fetchAll(
            "SELECT c.id, c.title, COUNT(e.id) AS enrollments
             FROM courses c
             LEFT JOIN course_enrollments e ON e.course_id=c.id AND e.status='active'
             WHERE c.deleted_at IS NULL
             GROUP BY c.id, c.title
             ORDER BY enrollments DESC, c.id DESC
             LIMIT 5"
        );

        $recentStudents = Database::fetchAll(
            "SELECT u.id, u.email, u.created_at, CONCAT(p.first_name,' ',p.last_name) AS name
             FROM users u JOIN roles r ON r.id=u.role_id
             LEFT JOIN user_profiles p ON p.user_id=u.id
             WHERE r.slug='student' AND u.deleted_at IS NULL
             ORDER BY u.created_at DESC LIMIT 10"
        );

        $recentEnrollments = Database::fetchAll(
            "SELECT e.enrolled_at, c.title AS course, CONCAT(p.first_name,' ',p.last_name) AS student
             FROM course_enrollments e
             JOIN courses c ON c.id=e.course_id
             JOIN users u ON u.id=e.student_id
             LEFT JOIN user_profiles p ON p.user_id=u.id
             ORDER BY e.enrolled_at DESC LIMIT 10"
        );

        $recentPayments = Database::fetchAll(
            "SELECT pay.amount, pay.currency, pay.status, pay.created_at, pay.payable_type,
                    CONCAT(p.first_name,' ',p.last_name) AS student
             FROM payments pay
             JOIN users u ON u.id=pay.student_id
             LEFT JOIN user_profiles p ON p.user_id=u.id
             ORDER BY pay.created_at DESC LIMIT 10"
        );

        $recentActivity = Database::fetchAll(
            "SELECT a.action, a.entity_type, a.entity_id, a.details, a.created_at,
                    CONCAT(p.first_name,' ',p.last_name) AS actor
             FROM activity_logs a
             LEFT JOIN user_profiles p ON p.user_id=a.user_id
             ORDER BY a.created_at DESC LIMIT 10"
        );

        $this->view('admin/dashboard', [
            'title' => 'Admin Dashboard',
            'stats' => $stats,
            'charts' => [
                'registrations' => $chartRegistrations,
                'revenue'       => $chartRevenue,
                'enrollments'   => $chartEnrollments,
                'free_paid'     => ['free' => (int)$freePaid['free_c'], 'paid' => (int)$freePaid['paid_c']],
            ],
            'topInstructors'    => $topInstructors,
            'popularCourses'    => $popularCourses,
            'recentStudents'    => $recentStudents,
            'recentEnrollments' => $recentEnrollments,
            'recentPayments'    => $recentPayments,
            'recentActivity'    => $recentActivity,
            'chartjs'           => true,
        ]);
    }

    /** @return array<string,string> ym => label */
    private function lastMonths(int $n): array
    {
        $out = [];
        for ($i = $n - 1; $i >= 0; $i--) {
            $ts = strtotime("first day of -$i month");
            $ym = date('Y-m', $ts);
            $out[$ym] = date('M Y', $ts);
        }
        return $out;
    }
}
