<?php
declare(strict_types=1);

putenv('PAYMENT_MODE=test');
putenv('APP_URL=https://video-lms.test/base/');
putenv('PAYMENTS_ENABLE_MANUAL=true');
putenv('RAZORPAY_KEY_ID=rzp_test_local');
putenv('RAZORPAY_KEY_SECRET=local-secret');
putenv('RAZORPAY_WEBHOOK_SECRET=razorpay-webhook-secret');
putenv('STRIPE_SECRET_KEY=sk_test_local');
putenv('STRIPE_WEBHOOK_SECRET=stripe-webhook-secret');
putenv('PAYPAL_CLIENT_ID=paypal-sandbox-client');
putenv('PAYPAL_CLIENT_SECRET=paypal-sandbox-secret');

require dirname(__DIR__) . '/core/bootstrap.php';

use App\Services\Payments\CurrencyAmount;
use App\Services\Payments\GatewayFactory;
use App\Services\Payments\PaymentConfig;
use App\Services\Payments\RazorpayGateway;
use App\Services\Payments\StripeGateway;

$passed = 0;
$failed = 0;
$check = static function (string $name, bool $condition) use (&$passed, &$failed): void {
    if ($condition) {
        $passed++;
        echo "ok   $name\n";
    } else {
        $failed++;
        echo "FAIL $name\n";
    }
};

$check('configured sandbox gateways are available', GatewayFactory::available() === ['razorpay', 'stripe', 'paypal', 'manual']);
$check('student payment choices include every configured gateway', array_keys(GatewayFactory::options()) === GatewayFactory::available());
$check('configured app URL is used for provider callbacks', PaymentConfig::appUrl('payments/stripe/return') === 'https://video-lms.test/base/payments/stripe/return');
$check('INR converts to minor units exactly', CurrencyAmount::minorUnits('1499.50', 'INR') === 149950);
$check('zero-decimal currency converts exactly', CurrencyAmount::minorUnits('1499.00', 'JPY') === 1499);
$check('minor units format back to a decimal amount', CurrencyAmount::decimal(149950, 'INR') === '1499.50');
$threeDecimalRejected = false;
try {
    CurrencyAmount::minorUnits('1499.00', 'KWD');
} catch (\App\Services\Payments\PaymentGatewayException) {
    $threeDecimalRejected = true;
}
$check('unsupported three-decimal currencies are rejected', $threeDecimalRejected);
$check('Razorpay checkout HMAC verifies', RazorpayGateway::verifyCheckoutSignature(
    'order_test_1',
    'pay_test_1',
    hash_hmac('sha256', 'order_test_1|pay_test_1', 'checkout-secret'),
    'checkout-secret'
));
$check('Razorpay rejects an invalid checkout HMAC', !RazorpayGateway::verifyCheckoutSignature(
    'order_test_1',
    'pay_test_1',
    'invalid',
    'checkout-secret'
));

$razorpayPayload = '{"event":"payment.captured"}';
$razorpaySignature = hash_hmac('sha256', $razorpayPayload, 'razorpay-webhook-secret');
$check('Razorpay webhook HMAC verifies', RazorpayGateway::verifyWebhookSignature($razorpayPayload, $razorpaySignature));
$check('Razorpay rejects an invalid webhook HMAC', !RazorpayGateway::verifyWebhookSignature($razorpayPayload, 'invalid'));

$stripePayload = '{"type":"checkout.session.completed"}';
$timestamp = time();
$stripeSignature = hash_hmac('sha256', $timestamp . '.' . $stripePayload, 'stripe-webhook-secret');
$check('Stripe webhook signature verifies', StripeGateway::verifyWebhookSignature(
    $stripePayload,
    't=' . $timestamp . ',v1=' . $stripeSignature
));
$staleTimestamp = $timestamp - 301;
$staleSignature = hash_hmac('sha256', $staleTimestamp . '.' . $stripePayload, 'stripe-webhook-secret');
$check('Stripe rejects stale webhook signatures', !StripeGateway::verifyWebhookSignature(
    $stripePayload,
    't=' . $staleTimestamp . ',v1=' . $staleSignature
));

echo "RESULT: $passed passed, $failed failed.\n";
exit($failed === 0 ? 0 : 1);
