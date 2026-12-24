<?php
declare(strict_types=1);
namespace App\Services\Payments;

final class GatewayFactory
{
    public static function make(string $name = 'manual'): PaymentGatewayInterface
    {
        return match (strtolower($name)) {
            'manual' => new ManualGateway(),
            'razorpay' => new RazorpayGateway(),
            'stripe' => new StripeGateway(),
            'paypal' => new PayPalGateway(),
            default => throw new \InvalidArgumentException('Unsupported payment gateway.'),
        };
    }

    /** @return list<string> */
    public static function available(): array
    {
        $available = [];
        if (PaymentConfig::configured('razorpay')) { $available[] = 'razorpay'; }
        if (PaymentConfig::configured('stripe')) { $available[] = 'stripe'; }
        if (PaymentConfig::configured('paypal')) { $available[] = 'paypal'; }
        if ((bool)config('payments', 'manual_enabled', true)) { $available[] = 'manual'; }
        return $available;
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        $labels = [
            'razorpay' => 'Razorpay',
            'stripe' => 'Stripe',
            'paypal' => 'PayPal',
            'manual' => 'Manual / offline (administrator confirmation)',
        ];
        $options = [];
        foreach (self::available() as $gateway) {
            $options[$gateway] = $labels[$gateway];
        }
        return $options;
    }
}
