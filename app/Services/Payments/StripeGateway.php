<?php
declare(strict_types=1);
namespace App\Services\Payments;

use App\Services\PaymentService;

final class StripeGateway implements PaymentGatewayInterface
{
    private const API_URL = 'https://api.stripe.com/v1';

    public function name(): string { return 'stripe'; }

    public function initiate(array $payment, array $context = []): array
    {
        $secret = $this->secretKey();
        $currency = strtolower((string)$payment['currency']);
        $amount = CurrencyAmount::minorUnits((string)$payment['amount'], $currency);
        if ($amount < 1) {
            throw new PaymentGatewayException('Stripe requires a positive payment amount.');
        }

        $successUrl = (string)($context['stripe_success_url'] ?? '');
        $cancelUrl = (string)($context['cancel_url'] ?? '');
        $body = GatewayHttpClient::formBody([
            'mode' => 'payment',
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'client_reference_id' => (string)$payment['id'],
            'metadata[payment_id]' => (string)$payment['id'],
            'payment_intent_data[metadata][payment_id]' => (string)$payment['id'],
            'line_items[0][quantity]' => '1',
            'line_items[0][price_data][currency]' => $currency,
            'line_items[0][price_data][unit_amount]' => (string)$amount,
            'line_items[0][price_data][product_data][name]' => (string)($context['plan_name'] ?? 'Subscription plan'),
            'line_items[0][price_data][product_data][description]' => (string)($context['plan_description'] ?? 'Video LMS subscription'),
        ]);
        $body = str_replace('%7BCHECKOUT_SESSION_ID%7D', '{CHECKOUT_SESSION_ID}', $body);
        $session = GatewayHttpClient::request('POST', self::API_URL . '/checkout/sessions', [
            'Authorization' => 'Bearer ' . $secret,
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Idempotency-Key' => 'lms-payment-' . (int)$payment['id'],
        ], $body);

        $sessionId = trim((string)($session['id'] ?? ''));
        $url = trim((string)($session['url'] ?? ''));
        if ($sessionId === '' || !$this->isCheckoutUrl($url)) {
            throw new PaymentGatewayException('Stripe did not return a valid Checkout URL.');
        }
        PaymentService::recordTransaction(
            (int)$payment['id'],
            $sessionId,
            'checkout.created',
            'pending',
            ['mode' => (string)($session['mode'] ?? ''), 'currency' => $currency, 'amount' => $amount]
        );
        return ['ok' => true, 'type' => 'redirect', 'redirect_url' => $url, 'reference' => $sessionId];
    }

    public function confirm(array $payment, array $input = []): array
    {
        $sessionId = trim((string)($input['session_id'] ?? $input['id'] ?? ''));
        if ($sessionId === '' || !hash_equals(PaymentService::referenceFor((int)$payment['id'], 'checkout.created'), $sessionId)) {
            return ['ok' => false, 'error' => 'Stripe Checkout session does not match this payment.'];
        }
        $session = GatewayHttpClient::request(
            'GET',
            self::API_URL . '/checkout/sessions/' . rawurlencode($sessionId),
            ['Authorization' => 'Bearer ' . $this->secretKey()]
        );

        $expectedAmount = CurrencyAmount::minorUnits((string)$payment['amount'], (string)$payment['currency']);
        $matches = ($session['payment_status'] ?? '') === 'paid'
            && ($session['mode'] ?? '') === 'payment'
            && (string)($session['metadata']['payment_id'] ?? '') === (string)$payment['id']
            && (string)($session['client_reference_id'] ?? '') === (string)$payment['id']
            && (int)($session['amount_total'] ?? -1) === $expectedAmount
            && strtolower((string)($session['currency'] ?? '')) === strtolower((string)$payment['currency'])
            && ((bool)($session['livemode'] ?? false) === (PaymentConfig::mode() === 'live'));
        if (!$matches) {
            return ['ok' => false, 'error' => 'Stripe has not confirmed the expected payment.'];
        }

        PaymentService::recordTransaction(
            (int)$payment['id'],
            $sessionId,
            'verified.' . (($input['source'] ?? '') === 'webhook' ? 'webhook' : 'callback'),
            'paid',
            ['payment_status' => 'paid', 'amount_total' => $expectedAmount, 'currency' => strtoupper((string)$payment['currency'])]
        );
        return ['ok' => true, 'status' => 'paid'];
    }

    public static function verifyWebhookSignature(string $payload, string $signatureHeader): bool
    {
        $secret = PaymentConfig::value('stripe', 'webhook_secret');
        if ($secret === '' || $signatureHeader === '') {
            return false;
        }

        $timestamp = '';
        $signatures = [];
        foreach (explode(',', $signatureHeader) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't') { $timestamp = $value; }
            if ($key === 'v1' && $value !== '') { $signatures[] = $value; }
        }
        if (!ctype_digit($timestamp) || abs(time() - (int)$timestamp) > 300 || !$signatures) {
            return false;
        }
        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) { return true; }
        }
        return false;
    }

    private function secretKey(): string
    {
        $secret = PaymentConfig::value('stripe', 'secret_key');
        $prefix = PaymentConfig::mode() === 'test' ? ['sk_test_', 'rk_test_'] : ['sk_live_', 'rk_live_'];
        if ($secret === '') {
            throw new PaymentGatewayException('Stripe is not configured. Add its secret key to the server environment.');
        }
        foreach ($prefix as $allowed) {
            if (str_starts_with($secret, $allowed)) { return $secret; }
        }
        throw new PaymentGatewayException('Stripe key does not match the configured payment mode.');
    }

    private function isCheckoutUrl(string $url): bool
    {
        $parts = parse_url($url);
        return ($parts['scheme'] ?? '') === 'https'
            && in_array(strtolower((string)($parts['host'] ?? '')), ['checkout.stripe.com'], true);
    }
}
