<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use Core\{Controller, Database};

final class ReportController extends Controller
{
    public function index(): void
    {
        $days = max(7, min(90, (int)($_GET['days'] ?? 30)));

        $enrollments = Database::fetchAll(
            "SELECT DATE(enrolled_at) AS d, COUNT(*) AS c FROM course_enrollments
             WHERE enrolled_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
             GROUP BY DATE(enrolled_at) ORDER BY d",
            [$days]
        );
        $payments = Database::fetchAll(
            "SELECT DATE(created_at) AS d,
                    SUM(CASE WHEN status='paid' THEN amount ELSE 0 END) AS revenue,
                    SUM(CASE WHEN status='paid' THEN 1 ELSE 0 END) AS paid_count,
                    SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) AS pending_count
             FROM payments
             WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
             GROUP BY DATE(created_at) ORDER BY d",
            [$days]
        );
        $completions = Database::fetchAll(
            "SELECT DATE(completed_at) AS d, COUNT(*) AS c FROM student_course_progress
             WHERE status='completed' AND completed_at IS NOT NULL
               AND completed_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
             GROUP BY DATE(completed_at) ORDER BY d",
            [$days]
        );
        $topCourses = Database::fetchAll(
            "SELECT c.title, COUNT(e.id) AS enrollments
             FROM course_enrollments e
             JOIN courses c ON c.id = e.course_id
             WHERE e.status = 'active'
             GROUP BY c.id ORDER BY enrollments DESC LIMIT 10"
        );
        $summary = [
            'active_students' => (int)Database::fetchValue(
                "SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug='student' AND u.status='active' AND u.deleted_at IS NULL"
            ),
            'active_subs' => (int)Database::fetchValue(
                "SELECT COUNT(*) FROM student_subscriptions WHERE status='active' AND expires_at > NOW()"
            ),
            'revenue_period' => (float)Database::fetchValue(
                "SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid' AND created_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY)",
                [$days]
            ),
            'certs' => (int)Database::fetchValue("SELECT COUNT(*) FROM certificates"),
            'new_contacts' => (int)Database::fetchValue("SELECT COUNT(*) FROM contact_messages WHERE status='new'"),
        ];

        $this->view('admin/reports', [
            'title' => 'Reports',
            'days' => $days,
            'enrollments' => $enrollments,
            'payments' => $payments,
            'completions' => $completions,
            'topCourses' => $topCourses,
            'summary' => $summary,
        ]);
    }
}
