<?php
declare(strict_types=1);
namespace App\Services\Payments;

final class CurrencyAmount
{
    private const ZERO_DECIMAL = [
        'BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW',
        'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
    ];
    private const THREE_DECIMAL = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];

    public static function minorUnits(string|int|float $amount, string $currency): int
    {
        $amount = trim((string)$amount);
        if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $amount)) {
            throw new PaymentGatewayException('The payment amount is invalid.');
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        $digits = self::decimals($currency);
        if ($digits === 0 && trim($fraction, '0') !== '') {
            throw new PaymentGatewayException('This currency does not support a fractional payment amount.');
        }

        $scale = 10 ** $digits;
        $minor = ((int)$whole * $scale);
        if ($digits > 0) {
            $minor += (int)str_pad(substr($fraction, 0, $digits), $digits, '0');
        }
        return $minor;
    }

    public static function decimal(int $minorUnits, string $currency): string
    {
        $digits = self::decimals($currency);
        if ($digits === 0) {
            return (string)$minorUnits;
        }
        $scale = 10 ** $digits;
        return intdiv($minorUnits, $scale) . '.' . str_pad((string)($minorUnits % $scale), $digits, '0', STR_PAD_LEFT);
    }

    private static function decimals(string $currency): int
    {
        $currency = strtoupper($currency);
        if (in_array($currency, self::THREE_DECIMAL, true)) {
            throw new PaymentGatewayException('Three-decimal currencies are not supported by this payment integration.');
        }
        return in_array($currency, self::ZERO_DECIMAL, true) ? 0 : 2;
    }
}
