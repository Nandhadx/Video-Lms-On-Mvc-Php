<?php
declare(strict_types=1);
namespace App\Controllers\Student;

use App\Services\{PaymentService, PlanService, SubscriptionService};
use App\Services\Payments\{GatewayFactory, PaymentConfig};
use Core\{Auth, Controller, Database};

final class SubscriptionController extends Controller
{
    public function index(): void
    {
        SubscriptionService::expireDue();
        $active = SubscriptionService::activeFor(Auth::id());
        $history = SubscriptionService::history(Auth::id());
        $plans = PlanService::catalog();
        $payments = Database::fetchAll(
            "SELECT p.*, sp.name AS plan_name, c.title AS course_name FROM payments p
             LEFT JOIN subscription_plans sp ON sp.id = p.plan_id
             LEFT JOIN courses c ON c.id = p.course_id
             WHERE p.student_id = ? ORDER BY p.id DESC LIMIT 30",
            [Auth::id()]
        );
        $this->view('student/subscriptions', [
            'title' => 'Subscriptions',
            'active' => $active,
            'history' => $history,
            'plans' => $plans,
            'payments' => $payments,
            'currency' => PaymentService::currency(),
        ]);
    }

    public function buy(string $planId): void
    {
        $plan = PlanService::find((int)$planId);
        if (!$plan || $plan['status'] !== 'active') {
            flash('danger', 'Plan not available.');
            redirect('student/subscriptions');
        }
        $this->view('student/subscribe_confirm', [
            'title' => 'Subscribe · ' . $plan['name'],
            'plan' => $plan,
            'features' => PlanService::features((int)$planId),
            'currency' => PaymentService::currency(),
            'paymentMode' => PaymentConfig::mode(),
            'gatewayOptions' => GatewayFactory::options(),
        ]);
    }

    public function checkout(string $planId): void
    {
        $note = trim((string)($_POST['note'] ?? ''));
        $gateway = strtolower(trim((string)($_POST['gateway'] ?? '')));
        $res = PaymentService::createPlanPayment(Auth::id(), (int)$planId, $gateway, $note);
        if (!$res['ok']) {
            flash('danger', $res['error'] ?? 'Could not create payment.');
            redirect('student/subscriptions/' . $planId . '/buy');
        }

        if ($gateway === 'razorpay') {
            $this->view('student/razorpay_checkout', [
                'title' => 'Complete Razorpay payment',
                'payment' => $res['payment'],
                'checkout' => $res['gateway'],
                'itemLabel' => 'Subscription',
                'returnUrl' => url('student/subscriptions'),
                'cancelUrl' => url('student/subscriptions'),
            ]);
            return;
        }
        if (in_array($gateway, ['stripe', 'paypal'], true)) {
            $redirectUrl = (string)($res['gateway']['redirect_url'] ?? '');
            if ($redirectUrl === '') {
                flash('danger', 'The payment provider did not return a checkout URL.');
                redirect('student/subscriptions');
            }
            redirect($redirectUrl);
        }

        flash('success', $res['gateway']['message'] ?? 'Order placed. Awaiting administrator confirmation.');
        redirect('student/subscriptions');
    }

}
