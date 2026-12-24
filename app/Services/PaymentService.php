<?php
declare(strict_types=1);
namespace App\Services;

use App\Services\Payments\GatewayFactory;
use App\Services\Payments\PaymentConfig;
use App\Services\Payments\PaymentGatewayException;
use Core\Database;

final class PaymentService
{
    public static function currency(): string
    {
        $c = strtoupper((string)Settings::get('currency', 'INR'));
        return preg_match('/^[A-Z]{3}$/', $c) ? $c : 'INR';
    }

    public static function find(int $id): ?array
    {
        return Database::fetchOne("SELECT * FROM payments WHERE id = ?", [$id]) ?: null;
    }

    public static function findByGatewayReference(string $gateway, string $reference): ?array
    {
        if ($gateway === '' || $reference === '') { return null; }
        return Database::fetchOne(
            "SELECT p.* FROM payments p
             JOIN payment_transactions pt ON pt.payment_id = p.id
             WHERE p.gateway = ? AND pt.gateway_reference = ?
             ORDER BY pt.id DESC LIMIT 1",
            [$gateway, $reference]
        ) ?: null;
    }

    public static function referenceFor(int $paymentId, string $event): string
    {
        return (string)(Database::fetchValue(
            "SELECT gateway_reference FROM payment_transactions
             WHERE payment_id = ? AND event = ? ORDER BY id DESC LIMIT 1",
            [$paymentId, $event]
        ) ?: '');
    }

    public static function recordTransaction(
        int $paymentId,
        string $reference,
        string $event,
        string $status,
        array $payload
    ): void {
        Database::execute(
            "INSERT INTO payment_transactions (payment_id, gateway_reference, event, status, payload)
             VALUES (?,?,?,?,?)
             ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)",
            [
                $paymentId,
                $reference,
                $event,
                $status,
                json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            ]
        );
    }

    public static function invoiceNo(): string
    {
        return 'INV-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    /**
     * Create a pending payment for a plan. Amount is always taken from the plan row.
     * @return array{ok:bool,error?:string,payment?:array,gateway?:array}
     */
    public static function createPlanPayment(int $studentId, int $planId, string $gateway = 'manual', ?string $note = null): array
    {
        $plan = PlanService::find($planId);
        if (!$plan || $plan['status'] !== 'active') {
            return ['ok' => false, 'error' => 'Plan is not available.'];
        }
        $student = Database::fetchOne(
            "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND r.slug = 'student' AND u.status = 'active' AND u.deleted_at IS NULL",
            [$studentId]
        );
        if (!$student) {
            return ['ok' => false, 'error' => 'Student account not found.'];
        }

        $amount = (string)$plan['price'];
        $currency = self::currency();
        $gateway = strtolower(trim($gateway));
        if (!in_array($gateway, GatewayFactory::available(), true)) {
            return ['ok' => false, 'error' => 'The selected payment method is not configured.'];
        }
        $gw = GatewayFactory::make($gateway);

        $paymentId = 0;
        Database::transaction(function () use ($studentId, $planId, $amount, $currency, $gw, &$paymentId) {
            Database::execute(
                "INSERT INTO payments (student_id, payable_type, plan_id, amount, currency, gateway, status, invoice_no)
                 VALUES (?, 'plan', ?, ?, ?, ?, 'pending', ?)",
                [$studentId, $planId, $amount, $currency, $gw->name(), self::invoiceNo()]
            );
            $paymentId = (int)Database::lastId();
        });

        $payment = self::find($paymentId);
        try {
            $init = $gw->initiate($payment, [
                'note' => $note,
                'plan_name' => (string)$plan['name'],
                'plan_description' => (string)($plan['description'] ?? ''),
                'razorpay_callback_url' => PaymentConfig::appUrl('payments/razorpay/callback'),
                'stripe_success_url' => PaymentConfig::appUrl('payments/stripe/return') . '?session_id={CHECKOUT_SESSION_ID}',
                'paypal_return_url' => PaymentConfig::appUrl('payments/paypal/return'),
                'cancel_url' => PaymentConfig::appUrl('payments/cancelled?payment_id=' . $paymentId),
                'return_url' => PaymentConfig::appUrl('student/subscriptions'),
            ]);
        } catch (PaymentGatewayException $e) {
            self::markFailed($paymentId, $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        if (!$init['ok']) {
            Database::execute("UPDATE payments SET status = 'failed' WHERE id = ?", [$paymentId]);
            return ['ok' => false, 'error' => $init['error'] ?? 'Gateway error.'];
        }

        ActivityLog::log('payment.create', 'payment', $paymentId, 'plan ' . $planId);
        return ['ok' => true, 'payment' => self::find($paymentId), 'gateway' => $init];
    }

    /**
     * Create a pending payment for a published paid course.
     * @return array{ok:bool,error?:string,payment?:array,gateway?:array}
     */
    public static function createCoursePayment(int $studentId, int $courseId, string $gateway = 'manual', ?string $note = null): array
    {
        $course = CourseService::find($courseId);
        if (!$course || $course['publish_status'] !== 'published' || $course['approval_status'] !== 'approved') {
            return ['ok' => false, 'error' => 'Course is not available.'];
        }
        if ((int)$course['is_free'] === 1) {
            return ['ok' => false, 'error' => 'This course is free. Enroll without payment.'];
        }
        $enrollment = Database::fetchOne(
            "SELECT source FROM course_enrollments WHERE student_id = ? AND course_id = ? AND status = 'active'",
            [$studentId, $courseId]
        );
        if ($enrollment && $enrollment['source'] !== 'subscription') {
            return ['ok' => false, 'error' => 'You already have access to this course.'];
        }

        $amount = number_format((float)($course['discount_price'] ?? $course['price']), 2, '.', '');
        if ((float)$amount <= 0) {
            return ['ok' => false, 'error' => 'This course does not have a payable price.'];
        }
        $student = Database::fetchOne(
            "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND r.slug = 'student' AND u.status = 'active' AND u.deleted_at IS NULL",
            [$studentId]
        );
        if (!$student) {
            return ['ok' => false, 'error' => 'Student account not found.'];
        }

        $currency = self::currency();
        $gateway = strtolower(trim($gateway));
        if (!in_array($gateway, GatewayFactory::available(), true)) {
            return ['ok' => false, 'error' => 'The selected payment method is not configured.'];
        }
        $gw = GatewayFactory::make($gateway);

        $paymentId = 0;
        Database::transaction(function () use ($studentId, $courseId, $amount, $currency, $gw, &$paymentId) {
            Database::execute(
                "INSERT INTO payments (student_id, payable_type, course_id, amount, currency, gateway, status, invoice_no)
                 VALUES (?, 'course', ?, ?, ?, ?, 'pending', ?)",
                [$studentId, $courseId, $amount, $currency, $gw->name(), self::invoiceNo()]
            );
            $paymentId = (int)Database::lastId();
        });

        $payment = self::find($paymentId);
        try {
            $init = $gw->initiate($payment, [
                'note' => $note,
                'plan_name' => (string)$course['title'],
                'plan_description' => (string)($course['short_description'] ?? ''),
                'razorpay_callback_url' => PaymentConfig::appUrl('payments/razorpay/callback'),
                'stripe_success_url' => PaymentConfig::appUrl('payments/stripe/return') . '?session_id={CHECKOUT_SESSION_ID}',
                'paypal_return_url' => PaymentConfig::appUrl('payments/paypal/return'),
                'cancel_url' => PaymentConfig::appUrl('payments/cancelled?payment_id=' . $paymentId),
                'return_url' => PaymentConfig::appUrl('student/courses/' . $courseId),
            ]);
        } catch (PaymentGatewayException $e) {
            self::markFailed($paymentId, $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        if (!$init['ok']) {
            Database::execute("UPDATE payments SET status = 'failed' WHERE id = ?", [$paymentId]);
            return ['ok' => false, 'error' => $init['error'] ?? 'Gateway error.'];
        }

        ActivityLog::log('payment.create', 'payment', $paymentId, 'course ' . $courseId);
        return ['ok' => true, 'payment' => self::find($paymentId), 'gateway' => $init];
    }

    /**
     * Mark payment paid and activate subscription (or enroll course if course payable).
     * @return array{ok:bool,error?:string}
     */
    public static function markPaid(int $paymentId, ?int $adminId = null, array $input = []): array
    {
        $payment = self::find($paymentId);
        if (!$payment) { return ['ok' => false, 'error' => 'Payment not found.']; }
        if ($payment['status'] === 'paid') { return ['ok' => true]; }
        if ($payment['status'] === 'refunded') { return ['ok' => false, 'error' => 'Payment was refunded.']; }

        try {
            $gw = GatewayFactory::make($payment['gateway']);
            $conf = $gw->confirm($payment, array_merge($input, ['admin_id' => $adminId]));
        } catch (PaymentGatewayException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        if (!$conf['ok']) {
            return ['ok' => false, 'error' => $conf['error'] ?? 'Could not confirm.'];
        }

        $result = Database::transaction(function () use ($paymentId, $adminId) {
            $lockedPayment = Database::fetchOne("SELECT * FROM payments WHERE id = ? FOR UPDATE", [$paymentId]);
            if (!$lockedPayment) { return ['ok' => false, 'error' => 'Payment not found.']; }
            if ($lockedPayment['status'] === 'paid') { return ['ok' => true, 'already_paid' => true]; }
            if ($lockedPayment['status'] === 'refunded') { return ['ok' => false, 'error' => 'Payment was refunded.']; }

            $course = null;
            if ($lockedPayment['payable_type'] === 'course') {
                if (empty($lockedPayment['course_id'])) { return ['ok' => false, 'error' => 'Course payment has no course.']; }
                $course = Database::fetchOne(
                    "SELECT id, title FROM courses WHERE id = ? FOR UPDATE",
                    [(int)$lockedPayment['course_id']]
                );
                if (!$course) { return ['ok' => false, 'error' => 'Course for this payment was not found.']; }
            }

            Database::execute(
                "UPDATE payments SET status = 'paid', paid_at = NOW() WHERE id = ? AND status <> 'refunded'",
                [$paymentId]
            );

            if ($lockedPayment['payable_type'] === 'plan' && $lockedPayment['plan_id']) {
                SubscriptionService::activateFromPayment($lockedPayment, $adminId);
            } elseif ($lockedPayment['payable_type'] === 'course' && $course) {
                self::activateCourseEnrollment($lockedPayment);
            }
            $isCourse = $lockedPayment['payable_type'] === 'course';
            ActivityLog::log('payment.paid', 'payment', $paymentId);
            Database::execute(
                "INSERT INTO notifications (user_id, type, title, body, link) VALUES (?,?,?,?,?)",
                [
                    (int)$lockedPayment['student_id'],
                    'payment',
                    $isCourse ? 'Course purchase confirmed' : 'Payment confirmed',
                    $isCourse
                        ? ($course['title'] . ' is now available in My Learning.')
                        : ('Your payment ' . ($lockedPayment['invoice_no'] ?? ('#' . $paymentId)) . ' was confirmed.'),
                    $isCourse ? 'student/courses/' . (int)$lockedPayment['course_id'] : 'student/subscriptions',
                ]
            );
            return ['ok' => true, 'already_paid' => false];
        });
        return $result;
    }

    private static function activateCourseEnrollment(array $payment): void
    {
        $studentId = (int)$payment['student_id'];
        $courseId = (int)$payment['course_id'];
        $enrollment = Database::fetchOne(
            "SELECT id FROM course_enrollments WHERE student_id = ? AND course_id = ? FOR UPDATE",
            [$studentId, $courseId]
        );
        if ($enrollment) {
            Database::execute(
                "UPDATE course_enrollments SET status = 'active', source = 'purchase', payment_id = ?, assigned_by = NULL WHERE id = ?",
                [(int)$payment['id'], (int)$enrollment['id']]
            );
        } else {
            Database::execute(
                "INSERT INTO course_enrollments (student_id, course_id, source, payment_id) VALUES (?, ?, 'purchase', ?)",
                [$studentId, $courseId, (int)$payment['id']]
            );
        }
        Database::execute(
            "INSERT INTO student_course_progress (student_id, course_id, total_lessons)
             VALUES (?, ?, (SELECT COUNT(*) FROM course_lessons cl JOIN lessons l ON l.id = cl.lesson_id
                            WHERE cl.course_id = ? AND l.status = 'published' AND cl.is_required = 1))
             ON DUPLICATE KEY UPDATE total_lessons = VALUES(total_lessons)",
            [$studentId, $courseId, $courseId]
        );
        Database::execute(
            "INSERT INTO student_learning_activity (student_id, course_id, activity) VALUES (?, ?, 'enrolled')",
            [$studentId, $courseId]
        );
        ActivityLog::log('course.purchase_enroll', 'course', $courseId, 'student ' . $studentId);
    }

    public static function markFailed(int $paymentId, string $reason = ''): array
    {
        return Database::transaction(function () use ($paymentId, $reason) {
            $payment = Database::fetchOne("SELECT * FROM payments WHERE id = ? FOR UPDATE", [$paymentId]);
            if (!$payment) { return ['ok' => false, 'error' => 'Payment not found.']; }
            if ($payment['status'] === 'paid') { return ['ok' => false, 'error' => 'Already paid.']; }
            if ($payment['status'] === 'refunded') { return ['ok' => false, 'error' => 'Payment was refunded.']; }

            Database::execute("UPDATE payments SET status = 'failed' WHERE id = ?", [$paymentId]);
            self::recordTransaction(
                $paymentId,
                'FAIL-' . $paymentId . '-' . bin2hex(random_bytes(4)),
                'failed',
                'failed',
                ['reason' => $reason]
            );
            return ['ok' => true];
        });
    }
}
