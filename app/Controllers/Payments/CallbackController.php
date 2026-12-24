<?php
declare(strict_types=1);
namespace App\Controllers\Payments;

use App\Services\PaymentService;
use App\Services\Payments\{PayPalGateway, RazorpayGateway, StripeGateway};

final class CallbackController
{
    public function razorpayCallback(): void
    {
        $rawPayload = $this->requestPayload();
        $input = $_POST;
        if (!$input) {
            $decoded = json_decode($rawPayload, true);
            if (is_array($decoded)) { $input = $decoded; }
        }
        $orderId = trim((string)($input['razorpay_order_id'] ?? ''));
        $payment = PaymentService::findByGatewayReference('razorpay', $orderId);
        if (!$payment) {
            json_response(['ok' => false, 'error' => 'Payment order was not found.'], 404);
        }

        $input['source'] = 'callback';
        $result = PaymentService::markPaid((int)$payment['id'], null, $input);
        if (!$result['ok']) {
            json_response(['ok' => false, 'error' => $result['error'] ?? 'Razorpay could not confirm the payment.'], 400);
        }
        json_response(['ok' => true, 'redirect' => url($this->returnPath($payment))]);
    }

    public function stripeReturn(): void
    {
        $sessionId = trim((string)($_GET['session_id'] ?? ''));
        $payment = PaymentService::findByGatewayReference('stripe', $sessionId);
        if (!$payment) {
            flash('danger', 'The Stripe Checkout session could not be matched to a payment.');
            redirect('student/subscriptions');
        }
        $result = PaymentService::markPaid(
            (int)$payment['id'],
            null,
            ['session_id' => $sessionId, 'source' => 'callback']
        );
        flash(
            $result['ok'] ? 'success' : 'danger',
            $result['ok'] ? $this->successMessage($payment) : ($result['error'] ?? 'Stripe has not confirmed this payment.')
        );
        redirect($this->returnPath($payment));
    }

    public function paypalReturn(): void
    {
        $orderId = trim((string)($_GET['token'] ?? ''));
        $payment = PaymentService::findByGatewayReference('paypal', $orderId);
        if (!$payment) {
            flash('danger', 'The PayPal order could not be matched to a payment.');
            redirect('student/subscriptions');
        }
        $result = PaymentService::markPaid(
            (int)$payment['id'],
            null,
            ['order_id' => $orderId, 'source' => 'callback']
        );
        flash(
            $result['ok'] ? 'success' : 'danger',
            $result['ok'] ? $this->successMessage($payment) : ($result['error'] ?? 'PayPal has not confirmed this payment.')
        );
        redirect($this->returnPath($payment));
    }

    public function cancelled(): void
    {
        $payment = PaymentService::find((int)($_GET['payment_id'] ?? 0));
        flash('info', 'Checkout was cancelled. No access was granted.');
        redirect($this->returnPath($payment));
    }

    public function razorpayWebhook(): void
    {
        $payload = $this->requestPayload();
        $signature = (string)($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '');
        if (!RazorpayGateway::verifyWebhookSignature($payload, $signature)) {
            json_response(['ok' => false, 'error' => 'Invalid webhook signature.'], 400);
        }
        $event = json_decode($payload, true);
        if (!is_array($event)) {
            json_response(['ok' => false, 'error' => 'Invalid webhook payload.'], 400);
        }
        if (!in_array($event['event'] ?? '', ['payment.captured', 'order.paid'], true)) {
            json_response(['ok' => true, 'ignored' => true]);
        }

        $entity = $event['payload']['payment']['entity'] ?? [];
        $orderId = (string)($entity['order_id'] ?? '');
        $providerPaymentId = (string)($entity['id'] ?? '');
        $payment = PaymentService::findByGatewayReference('razorpay', $orderId);
        if (!$payment || $orderId === '' || $providerPaymentId === '') {
            error_log('Razorpay webhook received an unmatched payment reference.');
            json_response(['ok' => true, 'ignored' => true]);
        }
        $eventId = (string)($_SERVER['HTTP_X_RAZORPAY_EVENT_ID'] ?? hash('sha256', $payload));
        PaymentService::recordTransaction(
            (int)$payment['id'],
            $eventId,
            'webhook.' . str_replace('.', '_', (string)$event['event']),
            'received',
            ['event' => (string)$event['event']]
        );
        $result = PaymentService::markPaid((int)$payment['id'], null, [
            'order_id' => $orderId,
            'payment_id' => $providerPaymentId,
            'source' => 'webhook',
        ]);
        if (!$result['ok']) {
            json_response(['ok' => false, 'error' => $result['error'] ?? 'Payment verification failed.'], 500);
        }
        json_response(['ok' => true]);
    }

    public function stripeWebhook(): void
    {
        $payload = $this->requestPayload();
        $signature = (string)($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');
        if (!StripeGateway::verifyWebhookSignature($payload, $signature)) {
            json_response(['ok' => false, 'error' => 'Invalid webhook signature.'], 400);
        }
        $event = json_decode($payload, true);
        if (!is_array($event)) {
            json_response(['ok' => false, 'error' => 'Invalid webhook payload.'], 400);
        }
        $type = (string)($event['type'] ?? '');
        if (!in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            json_response(['ok' => true, 'ignored' => true]);
        }
        $session = $event['data']['object'] ?? [];
        if (($session['payment_status'] ?? '') !== 'paid') {
            json_response(['ok' => true, 'ignored' => true]);
        }
        $sessionId = (string)($session['id'] ?? '');
        $payment = PaymentService::findByGatewayReference('stripe', $sessionId);
        if (!$payment || $sessionId === '') {
            error_log('Stripe webhook received an unmatched Checkout session.');
            json_response(['ok' => true, 'ignored' => true]);
        }
        PaymentService::recordTransaction(
            (int)$payment['id'],
            (string)($event['id'] ?? hash('sha256', $payload)),
            'webhook.' . str_replace('.', '_', $type),
            'received',
            ['event' => $type, 'session_id' => $sessionId]
        );
        $result = PaymentService::markPaid((int)$payment['id'], null, [
            'session_id' => $sessionId,
            'source' => 'webhook',
        ]);
        if (!$result['ok']) {
            json_response(['ok' => false, 'error' => $result['error'] ?? 'Payment verification failed.'], 500);
        }
        json_response(['ok' => true]);
    }

    public function paypalWebhook(): void
    {
        $payload = $this->requestPayload();
        $event = json_decode($payload, true);
        if (!is_array($event)) {
            json_response(['ok' => false, 'error' => 'Invalid webhook payload.'], 400);
        }

        try {
            if (!(new PayPalGateway())->verifyWebhook($this->headers(), $event)) {
                json_response(['ok' => false, 'error' => 'Invalid webhook signature.'], 400);
            }
        } catch (\App\Services\Payments\PaymentGatewayException $e) {
            error_log('PayPal webhook verification failed: ' . $e->getMessage());
            json_response(['ok' => false, 'error' => 'PayPal webhook verification is temporarily unavailable.'], 503);
        }

        if (($event['event_type'] ?? '') !== 'PAYMENT.CAPTURE.COMPLETED') {
            json_response(['ok' => true, 'ignored' => true]);
        }
        $orderId = (string)($event['resource']['supplementary_data']['related_ids']['order_id'] ?? '');
        $payment = PaymentService::findByGatewayReference('paypal', $orderId);
        if (!$payment || $orderId === '') {
            error_log('PayPal webhook received an unmatched order reference.');
            json_response(['ok' => true, 'ignored' => true]);
        }
        PaymentService::recordTransaction(
            (int)$payment['id'],
            (string)($event['id'] ?? hash('sha256', $payload)),
            'webhook.payment_capture_completed',
            'received',
            ['event' => 'PAYMENT.CAPTURE.COMPLETED', 'order_id' => $orderId]
        );
        $result = PaymentService::markPaid((int)$payment['id'], null, [
            'order_id' => $orderId,
            'source' => 'webhook',
        ]);
        if (!$result['ok']) {
            json_response(['ok' => false, 'error' => $result['error'] ?? 'Payment verification failed.'], 500);
        }
        json_response(['ok' => true]);
    }

    private function headers(): array
    {
        $headers = [];
        $requestHeaders = function_exists('getallheaders') ? getallheaders() : [];
        if (is_array($requestHeaders)) {
            foreach ($requestHeaders as $name => $value) {
                $headers[strtolower((string)$name)] = (string)$value;
            }
        }
        foreach ($_SERVER as $name => $value) {
            if (str_starts_with($name, 'HTTP_PAYPAL_')) {
                $headers[strtolower(str_replace('_', '-', substr($name, 5)))] = (string)$value;
            }
        }
        return $headers;
    }

    private function returnPath(?array $payment): string
    {
        if (($payment['payable_type'] ?? '') === 'course' && !empty($payment['course_id'])) {
            return 'student/courses/' . (int)$payment['course_id'];
        }
        return 'student/subscriptions';
    }

    private function successMessage(array $payment): string
    {
        return ($payment['payable_type'] ?? '') === 'course'
            ? 'Payment confirmed. Your course is now available in My Learning.'
            : 'Payment confirmed. Your subscription is active.';
    }

    private function requestPayload(): string
    {
        $maxBytes = 1048576;
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $maxBytes) {
            json_response(['ok' => false, 'error' => 'Webhook payload is too large.'], 413);
        }
        $payload = (string)file_get_contents('php://input');
        if (strlen($payload) > $maxBytes) {
            json_response(['ok' => false, 'error' => 'Webhook payload is too large.'], 413);
        }
        return $payload;
    }
}
