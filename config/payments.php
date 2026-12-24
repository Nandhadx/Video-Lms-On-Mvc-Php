
<?php

$envFile = dirname(__DIR__) . '/.env';

$env = static function (string $name, string $default = '') use ($envFile): string {
    $processValue = getenv($name);
    if ($processValue !== false) {
        return trim((string)$processValue);
    }

    static $variables = null;

    if ($variables === null) {
        $variables = [];

        if (is_readable($envFile)) {
            $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

            foreach ($lines as $line) {
                $line = trim($line);

                if ($line === '' || str_starts_with($line, '#')) {
                    continue;
                }

                if (!str_contains($line, '=')) {
                    continue;
                }

                [$key, $value] = explode('=', $line, 2);

                $key = trim($key);
                $value = trim($value);

                // Remove surrounding quotes
                $value = trim($value, "\"'");

                if ($key !== '') {
                    $variables[$key] = $value;
                }
            }
        }
    }

    return trim((string) ($variables[$name] ?? $default));
};

return [
    'mode' => strtolower($env('PAYMENT_MODE', 'test')),

    'app_url' => rtrim($env('APP_URL'), '/'),

    'manual_enabled' => filter_var(
        $env('PAYMENTS_ENABLE_MANUAL', 'true'),
        FILTER_VALIDATE_BOOLEAN
    ),

    'razorpay' => [
        'key_id' => $env('RAZORPAY_KEY_ID'),
        'key_secret' => $env('RAZORPAY_KEY_SECRET'),
        'webhook_secret' => $env('RAZORPAY_WEBHOOK_SECRET'),
    ],

    'stripe' => [
        'secret_key' => $env('STRIPE_SECRET_KEY'),
        'webhook_secret' => $env('STRIPE_WEBHOOK_SECRET'),
    ],

    'paypal' => [
        'client_id' => $env('PAYPAL_CLIENT_ID'),
        'client_secret' => $env('PAYPAL_CLIENT_SECRET'),
        'webhook_id' => $env('PAYPAL_WEBHOOK_ID'),
    ],
];
