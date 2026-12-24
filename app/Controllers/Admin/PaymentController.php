<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Services\{ListingService, PaymentService, PlanService, SubscriptionService};
use Core\{Auth, Controller, Database};

final class PaymentController extends Controller
{
    public function index(): void
    {
        $where = ['1=1']; $p = [];
        if (in_array($_GET['status'] ?? '', ['pending', 'paid', 'failed', 'refunded'], true)) {
            $where[] = 'p.status = ?'; $p[] = $_GET['status'];
        }
        if (($s = trim((string)($_GET['q'] ?? ''))) !== '') {
            $where[] = '(p.invoice_no LIKE ? OR u.email LIKE ? OR CONCAT(pr.first_name," ",pr.last_name) LIKE ?)';
            $like = ListingService::like($s); $p[] = $like; $p[] = $like; $p[] = $like;
        }
        $page = max(1, (int)($_GET['page'] ?? 1));
        $per = 20;
        $w = implode(' AND ', $where);
        $total = (int)Database::fetchValue(
            "SELECT COUNT(*) FROM payments p
             JOIN users u ON u.id = p.student_id
             LEFT JOIN user_profiles pr ON pr.user_id = u.id
             WHERE $w", $p
        );
        $rows = Database::fetchAll(
            "SELECT p.*, u.email, CONCAT(pr.first_name,' ',pr.last_name) AS student_name,
                    sp.name AS plan_name, c.title AS course_name
             FROM payments p
             JOIN users u ON u.id = p.student_id
             LEFT JOIN user_profiles pr ON pr.user_id = u.id
             LEFT JOIN subscription_plans sp ON sp.id = p.plan_id
             LEFT JOIN courses c ON c.id = p.course_id
             WHERE $w
             ORDER BY p.id DESC
             LIMIT $per OFFSET " . (($page - 1) * $per),
            $p
        );
        $this->view('admin/payments/index', [
            'title' => 'Payments',
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => $per,
            'pages' => (int)ceil(max(1, $total) / $per),
        ]);
    }

    public function show(string $id): void
    {
        $payment = PaymentService::find((int)$id);
        if (!$payment) { abort_request(404, 'Payment not found.'); }
        $student = Database::fetchOne(
            "SELECT u.email, pr.first_name, pr.last_name FROM users u LEFT JOIN user_profiles pr ON pr.user_id = u.id WHERE u.id = ?",
            [$payment['student_id']]
        );
        $plan = $payment['plan_id'] ? PlanService::find((int)$payment['plan_id'], true) : null;
        $course = $payment['course_id']
            ? Database::fetchOne("SELECT title FROM courses WHERE id = ?", [(int)$payment['course_id']])
            : null;
        $tx = Database::fetchAll(
            "SELECT * FROM payment_transactions WHERE payment_id = ? ORDER BY id",
            [(int)$id]
        );
        $this->view('admin/payments/show', [
            'title' => 'Payment #' . $id,
            'payment' => $payment,
            'student' => $student,
            'plan' => $plan,
            'course' => $course,
            'transactions' => $tx,
        ]);
    }

    public function confirm(string $id): void
    {
        $res = PaymentService::markPaid((int)$id, Auth::id(), [
            'note' => trim((string)($_POST['note'] ?? '')),
            'reference' => trim((string)($_POST['reference'] ?? '')),
        ]);
        flash($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Payment marked as paid. Access granted if applicable.' : ($res['error'] ?? 'Error'));
        redirect('admin/payments/' . $id);
    }

    public function fail(string $id): void
    {
        $res = PaymentService::markFailed((int)$id, trim((string)($_POST['reason'] ?? 'Admin marked failed')));
        flash($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Payment marked failed.' : ($res['error'] ?? 'Error'));
        redirect('admin/payments/' . $id);
    }

    public function assign(): void
    {
        $studentId = (int)($_POST['student_id'] ?? 0);
        $planId = (int)($_POST['plan_id'] ?? 0);
        $days = ($_POST['days'] ?? '') !== '' ? (int)$_POST['days'] : null;
        $res = SubscriptionService::assignManual($studentId, $planId, Auth::id(), $days);
        flash($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Subscription assigned.' : ($res['error'] ?? 'Error'));
        redirect($_POST['redirect'] ?? 'admin/payments');
    }
}
