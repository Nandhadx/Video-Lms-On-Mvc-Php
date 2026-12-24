<?php
declare(strict_types=1);
namespace App\Services\Payments;

final class PaymentConfig
{
    public static function mode(): string
    {
        $mode = (string)config('payments', 'mode', 'test');
        if (!in_array($mode, ['test', 'live'], true)) {
            throw new PaymentGatewayException('Payment mode must be set to test or live.');
        }
        return $mode;
    }

    public static function value(string $gateway, string $key): string
    {
        $settings = config('payments', $gateway, []);
        return trim((string)($settings[$key] ?? ''));
    }

    public static function configured(string $gateway): bool
    {
        return match ($gateway) {
            'razorpay' => self::value($gateway, 'key_id') !== '' && self::value($gateway, 'key_secret') !== '',
            'stripe' => self::value($gateway, 'secret_key') !== '',
            'paypal' => self::value($gateway, 'client_id') !== '' && self::value($gateway, 'client_secret') !== '',
            default => false,
        };
    }

    public static function appUrl(string $path = ''): string
    {
        $base = (string)config('payments', 'app_url', '');
        if ($base === '') {
            throw new PaymentGatewayException('APP_URL must be configured before using online payment gateways.');
        }

        $parts = parse_url($base);
        if (!is_array($parts)) {
            throw new PaymentGatewayException('APP_URL must be an absolute HTTP(S) application URL without credentials, query, or fragment.');
        }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])) {
            throw new PaymentGatewayException('APP_URL must be an absolute HTTP(S) application URL without credentials, query, or fragment.');
        }
        if (self::mode() === 'live' && $scheme !== 'https') {
            throw new PaymentGatewayException('APP_URL must use HTTPS when live payments are enabled.');
        }

        return rtrim($base, '/') . '/' . ltrim($path, '/');
    }
}
