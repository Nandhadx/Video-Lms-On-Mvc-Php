<?php
declare(strict_types=1);
namespace App\Services\Payments;

final class GatewayHttpClient
{
    public static function request(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        if (!function_exists('curl_init')) {
            throw new PaymentGatewayException('Online payments require the PHP cURL extension.');
        }

        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $headerLines,
        ]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }

        $response = curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($curl);
        curl_close($curl);

        if ($response === false) {
            throw new PaymentGatewayException('Could not connect to the payment provider.' . ($curlError !== '' ? ' ' . $curlError : ''));
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            throw new PaymentGatewayException('The payment provider returned an invalid response.');
        }
        if ($status < 200 || $status >= 300) {
            $error = $decoded['error']['description']
                ?? $decoded['error_description']
                ?? $decoded['message']
                ?? null;
            $message = is_string($error) && $error !== '' ? $error : 'The payment provider rejected the request.';
            if ($status === 401 || $status === 403
                || preg_match('/\b(api key|secret|credential|authorization)\b/i', $message)) {
                $message = 'Payment provider authentication failed. Check the configured test/live credentials.';
            } else {
                $message = preg_replace('/\b(?:sk|rk)_(?:test|live)_[A-Za-z0-9_]+\b/', '[redacted]', $message);
                $message = preg_replace('/\brzp_(?:test|live)_[A-Za-z0-9_]+\b/', '[redacted]', $message);
            }
            throw new PaymentGatewayException($message);
        }
        return $decoded;
    }

    public static function formBody(array $fields): string
    {
        return http_build_query($fields, '', '&', PHP_QUERY_RFC3986);
    }
}
