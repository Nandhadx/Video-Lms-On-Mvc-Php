<?php
declare(strict_types=1);
namespace App\Services\Payments;

use App\Services\PaymentService;

final class PayPalGateway implements PaymentGatewayInterface
{
    private ?string $accessToken = null;
    private string $apiUrl;

    public function __construct()
    {
        $this->apiUrl = PaymentConfig::mode() === 'test'
            ? 'https://api-m.sandbox.paypal.com'
            : 'https://api-m.paypal.com';
    }

    public function name(): string { return 'paypal'; }

    public function initiate(array $payment, array $context = []): array
    {
        $amount = CurrencyAmount::minorUnits((string)$payment['amount'], (string)$payment['currency']);
        if ($amount < 1) {
            throw new PaymentGatewayException('PayPal requires a positive payment amount.');
        }

        $order = $this->request('POST', '/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => (string)$payment['id'],
                'custom_id' => (string)$payment['id'],
                'invoice_id' => (string)$payment['invoice_no'],
                'description' => (string)($context['plan_name'] ?? 'Video LMS subscription'),
                'amount' => [
                    'currency_code' => strtoupper((string)$payment['currency']),
                    'value' => CurrencyAmount::decimal($amount, (string)$payment['currency']),
                ],
            ]],
            'application_context' => [
                'brand_name' => config('app', 'name'),
                'user_action' => 'PAY_NOW',
                'return_url' => (string)($context['paypal_return_url'] ?? ''),
                'cancel_url' => (string)($context['cancel_url'] ?? ''),
            ],
        ], ['PayPal-Request-Id' => 'lms-order-' . (int)$payment['id']]);

        $orderId = trim((string)($order['id'] ?? ''));
        $approveUrl = '';
        foreach (($order['links'] ?? []) as $link) {
            if (($link['rel'] ?? '') === 'approve') {
                $approveUrl = (string)($link['href'] ?? '');
                break;
            }
        }
        if ($orderId === '' || !$this->isApprovalUrl($approveUrl)) {
            throw new PaymentGatewayException('PayPal did not return a valid approval URL.');
        }
        PaymentService::recordTransaction(
            (int)$payment['id'],
            $orderId,
            'order.created',
            'pending',
            ['status' => (string)($order['status'] ?? ''), 'currency' => strtoupper((string)$payment['currency'])]
        );
        return ['ok' => true, 'type' => 'redirect', 'redirect_url' => $approveUrl, 'reference' => $orderId];
    }

    public function confirm(array $payment, array $input = []): array
    {
        $orderId = trim((string)($input['order_id'] ?? $input['token'] ?? ''));
        if ($orderId === '' || !hash_equals(PaymentService::referenceFor((int)$payment['id'], 'order.created'), $orderId)) {
            return ['ok' => false, 'error' => 'PayPal order does not match this payment.'];
        }

        $order = $this->request('GET', '/v2/checkout/orders/' . rawurlencode($orderId));
        if (!$this->orderMatchesPayment($order, $payment)) {
            return ['ok' => false, 'error' => 'PayPal order does not match the expected payment amount.'];
        }
        if (($order['status'] ?? '') === 'APPROVED') {
            $order = $this->request(
                'POST',
                '/v2/checkout/orders/' . rawurlencode($orderId) . '/capture',
                new \stdClass(),
                ['PayPal-Request-Id' => 'lms-capture-' . (int)$payment['id']]
            );
        }

        $capture = $order['purchase_units'][0]['payments']['captures'][0] ?? null;
        $expectedAmount = CurrencyAmount::decimal(
            CurrencyAmount::minorUnits((string)$payment['amount'], (string)$payment['currency']),
            (string)$payment['currency']
        );
        if (($order['status'] ?? '') !== 'COMPLETED'
            || !is_array($capture)
            || ($capture['status'] ?? '') !== 'COMPLETED'
            || ($capture['amount']['value'] ?? '') !== $expectedAmount
            || strtoupper((string)($capture['amount']['currency_code'] ?? '')) !== strtoupper((string)$payment['currency'])) {
            return ['ok' => false, 'error' => 'PayPal has not captured the expected payment.'];
        }

        PaymentService::recordTransaction(
            (int)$payment['id'],
            (string)($capture['id'] ?? $orderId),
            'verified.' . (($input['source'] ?? '') === 'webhook' ? 'webhook' : 'callback'),
            'paid',
            ['order_id' => $orderId, 'capture_id' => (string)($capture['id'] ?? ''), 'status' => 'COMPLETED']
        );
        return ['ok' => true, 'status' => 'paid'];
    }

    public function verifyWebhook(array $headers, array $event): bool
    {
        $webhookId = PaymentConfig::value('paypal', 'webhook_id');
        $required = [
            'transmission_id' => $headers['paypal-transmission-id'] ?? '',
            'transmission_time' => $headers['paypal-transmission-time'] ?? '',
            'cert_url' => $headers['paypal-cert-url'] ?? '',
            'auth_algo' => $headers['paypal-auth-algo'] ?? '',
            'transmission_sig' => $headers['paypal-transmission-sig'] ?? '',
            'webhook_id' => $webhookId,
            'webhook_event' => $event,
        ];
        if ($webhookId === '' || in_array('', array_slice($required, 0, 5), true)) {
            return false;
        }
        $response = $this->request('POST', '/v1/notifications/verify-webhook-signature', $required);
        return ($response['verification_status'] ?? '') === 'SUCCESS';
    }

    private function orderMatchesPayment(array $order, array $payment): bool
    {
        $unit = $order['purchase_units'][0] ?? [];
        $amount = $unit['amount'] ?? [];
        return (string)($unit['custom_id'] ?? '') === (string)$payment['id']
            && (string)($unit['reference_id'] ?? '') === (string)$payment['id']
            && ($amount['value'] ?? '') === CurrencyAmount::decimal(
                CurrencyAmount::minorUnits((string)$payment['amount'], (string)$payment['currency']),
                (string)$payment['currency']
            )
            && strtoupper((string)($amount['currency_code'] ?? '')) === strtoupper((string)$payment['currency']);
    }

    private function request(string $method, string $path, array|\stdClass|null $payload = null, array $extraHeaders = []): array
    {
        $clientId = PaymentConfig::value('paypal', 'client_id');
        $clientSecret = PaymentConfig::value('paypal', 'client_secret');
        if ($clientId === '' || $clientSecret === '') {
            throw new PaymentGatewayException('PayPal is not configured. Add its credentials to the server environment.');
        }
        $headers = ['Authorization' => 'Bearer ' . $this->token()] + $extraHeaders;
        if ($payload === null) {
            return GatewayHttpClient::request($method, $this->apiUrl . $path, $headers);
        }
        $headers['Content-Type'] = 'application/json';
        return GatewayHttpClient::request(
            $method,
            $this->apiUrl . $path,
            $headers,
            json_encode($payload, JSON_THROW_ON_ERROR)
        );
    }

    private function token(): string
    {
        if ($this->accessToken !== null) {
            return $this->accessToken;
        }
        $clientId = PaymentConfig::value('paypal', 'client_id');
        $clientSecret = PaymentConfig::value('paypal', 'client_secret');
        $response = GatewayHttpClient::request('POST', $this->apiUrl . '/v1/oauth2/token', [
            'Authorization' => 'Basic ' . base64_encode($clientId . ':' . $clientSecret),
            'Content-Type' => 'application/x-www-form-urlencoded',
        ], 'grant_type=client_credentials');
        $token = trim((string)($response['access_token'] ?? ''));
        if ($token === '') {
            throw new PaymentGatewayException('PayPal did not issue an API access token.');
        }
        $this->accessToken = $token;
        return $token;
    }

    private function isApprovalUrl(string $url): bool
    {
        $parts = parse_url($url);
        $allowedHosts = PaymentConfig::mode() === 'test'
            ? ['www.sandbox.paypal.com', 'sandbox.paypal.com']
            : ['www.paypal.com', 'paypal.com'];
        return ($parts['scheme'] ?? '') === 'https'
            && in_array(strtolower((string)($parts['host'] ?? '')), $allowedHosts, true);
    }
}
