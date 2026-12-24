<?php
declare(strict_types=1);
namespace App\Services\Payments;

use App\Services\PaymentService;

final class RazorpayGateway implements PaymentGatewayInterface
{
    private const API_URL = 'https://api.razorpay.com/v1';

    public function name(): string { return 'razorpay'; }

    public function initiate(array $payment, array $context = []): array
    {
        [$keyId, $keySecret] = $this->credentials();
        $amount = CurrencyAmount::minorUnits((string)$payment['amount'], (string)$payment['currency']);
        if ($amount < 1) {
            throw new PaymentGatewayException('Razorpay requires a positive payment amount.');
        }

        $order = GatewayHttpClient::request('POST', self::API_URL . '/orders', [
            'Authorization' => 'Basic ' . base64_encode($keyId . ':' . $keySecret),
            'Content-Type' => 'application/json',
        ], json_encode([
            'amount' => $amount,
            'currency' => strtoupper((string)$payment['currency']),
            'receipt' => substr((string)$payment['invoice_no'], 0, 40),
            'notes' => ['payment_id' => (string)$payment['id']],
        ], JSON_THROW_ON_ERROR));

        if (empty($order['id'])) {
            throw new PaymentGatewayException('Razorpay did not return an order reference.');
        }
        PaymentService::recordTransaction(
            (int)$payment['id'],
            (string)$order['id'],
            'order.created',
            'pending',
            ['amount' => $amount, 'currency' => strtoupper((string)$payment['currency'])]
        );

        return [
            'ok' => true,
            'type' => 'razorpay',
            'key_id' => $keyId,
            'order_id' => (string)$order['id'],
            'amount' => $amount,
            'currency' => strtoupper((string)$payment['currency']),
            'description' => (string)($context['plan_name'] ?? 'Subscription plan'),
            'callback_url' => (string)($context['razorpay_callback_url'] ?? ''),
            'return_url' => (string)($context['return_url'] ?? ''),
        ];
    }

    public function confirm(array $payment, array $input = []): array
    {
        [$keyId, $keySecret] = $this->credentials();
        $orderId = trim((string)($input['razorpay_order_id'] ?? $input['order_id'] ?? ''));
        $paymentId = trim((string)($input['razorpay_payment_id'] ?? $input['payment_id'] ?? ''));
        $signature = trim((string)($input['razorpay_signature'] ?? ''));
        $source = (string)($input['source'] ?? 'callback');

        if ($orderId === '' || $paymentId === '' || !$this->matchesStoredOrder((int)$payment['id'], $orderId)) {
            return ['ok' => false, 'error' => 'Razorpay order does not match this payment.'];
        }
        if ($source !== 'webhook' && !self::verifyCheckoutSignature($orderId, $paymentId, $signature, $keySecret)) {
            return ['ok' => false, 'error' => 'Razorpay payment signature is invalid.'];
        }

        $auth = ['Authorization' => 'Basic ' . base64_encode($keyId . ':' . $keySecret)];
        $captured = GatewayHttpClient::request('GET', self::API_URL . '/payments/' . rawurlencode($paymentId), $auth);
        if (($captured['order_id'] ?? '') !== $orderId) {
            return ['ok' => false, 'error' => 'Razorpay payment is linked to a different order.'];
        }
        if (($captured['status'] ?? '') === 'authorized') {
            $amount = CurrencyAmount::minorUnits((string)$payment['amount'], (string)$payment['currency']);
            $captured = GatewayHttpClient::request('POST', self::API_URL . '/payments/' . rawurlencode($paymentId) . '/capture', [
                'Authorization' => $auth['Authorization'],
                'Content-Type' => 'application/json',
            ], json_encode([
                'amount' => $amount,
                'currency' => strtoupper((string)$payment['currency']),
            ], JSON_THROW_ON_ERROR));
        }

        $expectedAmount = CurrencyAmount::minorUnits((string)$payment['amount'], (string)$payment['currency']);
        if (($captured['status'] ?? '') !== 'captured'
            || (int)($captured['amount'] ?? -1) !== $expectedAmount
            || strtoupper((string)($captured['currency'] ?? '')) !== strtoupper((string)$payment['currency'])) {
            return ['ok' => false, 'error' => 'Razorpay payment is not captured for the expected amount and currency.'];
        }

        PaymentService::recordTransaction(
            (int)$payment['id'],
            $paymentId,
            'verified.' . ($source === 'webhook' ? 'webhook' : 'callback'),
            'paid',
            ['order_id' => $orderId, 'payment_id' => $paymentId, 'status' => 'captured']
        );
        return ['ok' => true, 'status' => 'paid'];
    }

    public static function verifyCheckoutSignature(string $orderId, string $paymentId, string $signature, string $secret): bool
    {
        if ($orderId === '' || $paymentId === '' || $signature === '' || $secret === '') {
            return false;
        }
        return hash_equals(hash_hmac('sha256', $orderId . '|' . $paymentId, $secret), $signature);
    }

    public static function verifyWebhookSignature(string $payload, string $signature): bool
    {
        $secret = PaymentConfig::value('razorpay', 'webhook_secret');
        return $secret !== '' && $signature !== ''
            && hash_equals(hash_hmac('sha256', $payload, $secret), $signature);
    }

    private function matchesStoredOrder(int $paymentId, string $orderId): bool
    {
        return hash_equals(PaymentService::referenceFor($paymentId, 'order.created'), $orderId);
    }

    private function credentials(): array
    {
        $keyId = PaymentConfig::value('razorpay', 'key_id');
        $keySecret = PaymentConfig::value('razorpay', 'key_secret');
        $prefix = PaymentConfig::mode() === 'test' ? 'rzp_test_' : 'rzp_live_';
        if ($keyId === '' || $keySecret === '') {
            throw new PaymentGatewayException('Razorpay is not configured. Add its credentials to the server environment.');
        }
        if (!str_starts_with($keyId, $prefix)) {
            throw new PaymentGatewayException('Razorpay key does not match the configured payment mode.');
        }
        return [$keyId, $keySecret];
    }
}
