<?php
declare(strict_types=1);
namespace App\Services\Payments;

use App\Services\PaymentService;
use Core\Database;

final class ManualGateway implements PaymentGatewayInterface
{
    public function name(): string { return 'manual'; }

    public function initiate(array $payment, array $context = []): array
    {
        $ref = 'MAN-' . strtoupper(bin2hex(random_bytes(4))) . '-' . $payment['id'];
        Database::execute(
            "INSERT INTO payment_transactions (payment_id, gateway_reference, event, status, payload) VALUES (?,?,?,?,?)",
            [(int)$payment['id'], $ref, 'initiated', 'pending', json_encode(['note' => $context['note'] ?? null], JSON_UNESCAPED_UNICODE)]
        );
        return [
            'ok' => true,
            'payment_id' => (int)$payment['id'],
            'status' => 'pending',
            'reference' => $ref,
            'message' => 'Order placed. An administrator will confirm payment. Reference: ' . $ref,
        ];
    }

    public function confirm(array $payment, array $input = []): array
    {
        if (($payment['status'] ?? '') === 'paid') {
            return ['ok' => true, 'status' => 'paid'];
        }
        $ref = (string)($input['reference'] ?? ('MAN-CONF-' . $payment['id'] . '-' . time()));
        PaymentService::recordTransaction((int)$payment['id'], $ref, 'confirmed', 'paid', $input);
        return ['ok' => true, 'status' => 'paid'];
    }
}
