<?php
declare(strict_types=1);
namespace App\Services;

use Core\Database;

/** Web Push (RFC 8030/8291/8292) using only ext-openssl and ext-curl; no Composer packages. */
final class WebPushService
{
    /** Only real browser push services, so a forged subscription cannot make the server call other hosts. */
    private const HOSTS = '/(^|\.)(fcm\.googleapis\.com|push\.services\.mozilla\.com|push\.apple\.com|notify\.windows\.com)$/';

    public static function b64(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
    public static function unb64(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/')); }

    public static function validSubscription(string $endpoint, string $p256dh, string $auth): bool
    {
        $u = parse_url($endpoint);
        $key = self::unb64($p256dh);
        return strlen($endpoint) <= 700 && ($u['scheme'] ?? '') === 'https' && !isset($u['user']) && !isset($u['port'])
            && preg_match(self::HOSTS, $u['host'] ?? '') === 1
            && strlen($key) === 65 && $key[0] === "\x04" && strlen(self::unb64($auth)) === 16;
    }

    private static function newKey(): \OpenSSLAsymmetricKey
    {
        $options = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
        $config = self::opensslConfigFile();
        if ($config !== null) { $options['config'] = $config; }
        $k = openssl_pkey_new($options);
        if ($k === false) { throw new \RuntimeException('OpenSSL could not create an EC key (check openssl.cnf).'); }
        return $k;
    }

    private static function opensslConfigFile(): ?string
    {
        $candidates = [];
        $environmentConfig = getenv('OPENSSL_CONF');
        if ($environmentConfig !== false && $environmentConfig !== '') { $candidates[] = $environmentConfig; }

        $phpDirectory = dirname(PHP_BINARY);
        $candidates[] = $phpDirectory . DIRECTORY_SEPARATOR . 'extras' . DIRECTORY_SEPARATOR . 'ssl' . DIRECTORY_SEPARATOR . 'openssl.cnf';
        $candidates[] = $phpDirectory . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'conf' . DIRECTORY_SEPARATOR . 'openssl.cnf';
        $certArea = openssl_get_cert_locations()['default_cert_area'] ?? '';
        if ($certArea !== '') { $candidates[] = $certArea . DIRECTORY_SEPARATOR . 'openssl.cnf'; }

        foreach ($candidates as $candidate) {
            $resolved = realpath($candidate);
            if ($resolved !== false && is_file($resolved)) { return $resolved; }
        }
        return null;
    }

    private static function point(\OpenSSLAsymmetricKey $k): string
    {
        $ec = openssl_pkey_get_details($k)['ec'];
        return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    /** VAPID key pair, created once on first use. */
    public static function keys(): array
    {
        $stored = Settings::get('push_vapid_keys');
        if ($stored === null) {
            $config = self::opensslConfigFile();
            $key = self::newKey();
            $exportOptions = $config !== null ? ['config' => $config] : [];
            if (!openssl_pkey_export($key, $pem, null, $exportOptions)) { throw new \RuntimeException('OpenSSL could not export the VAPID private key.'); }
            Database::execute('INSERT IGNORE INTO admin_settings (setting_key, setting_value) VALUES (?,?)',
                ['push_vapid_keys', json_encode(['public' => self::b64(self::point($key)), 'private' => $pem])]);
            $stored = Settings::get('push_vapid_keys'); // the first writer wins
        }
        $keys = json_decode((string)$stored, true);
        if (
            !is_array($keys)
            || !is_string($keys['public'] ?? null)
            || !is_string($keys['private'] ?? null)
            || strlen(self::unb64($keys['public'])) !== 65
            || self::unb64($keys['public'])[0] !== "\x04"
            || openssl_pkey_get_private($keys['private']) === false
        ) {
            throw new \RuntimeException('Stored VAPID keys are invalid.');
        }
        return $keys;
    }

    /** aes128gcm body for one subscriber. */
    public static function encrypt(string $payload, string $p256dh, string $auth): string
    {
        $theirs = self::unb64($p256dh);
        $pem = "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $theirs), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
        $local = self::newKey();
        $shared = openssl_pkey_derive($pem, $local, 32);
        if ($shared === false) { throw new \RuntimeException('Invalid subscriber key.'); }
        $shared = str_pad($shared, 32, "\0", STR_PAD_LEFT);
        $mine = self::point($local);
        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $theirs . $mine, self::unb64($auth));
        $salt = random_bytes(16);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
        return $salt . pack('N', 4096) . chr(65) . $mine . $cipher . $tag;
    }

    public static function vapidHeader(string $endpoint): string
    {
        $keys = self::keys();
        $u = parse_url($endpoint);
        $subject = (string)Settings::get('contact_email', '');
        $data = self::b64(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.' . self::b64(json_encode([
            'aud' => $u['scheme'] . '://' . $u['host'], 'exp' => time() + 43200,
            'sub' => 'mailto:' . (filter_var($subject, FILTER_VALIDATE_EMAIL) ? $subject : 'admin@example.com'),
        ], JSON_UNESCAPED_SLASHES));
        openssl_sign($data, $der, $keys['private'], OPENSSL_ALGO_SHA256);
        // DER SEQUENCE(INTEGER r, INTEGER s) -> fixed 64-byte r||s
        $rl = ord($der[3]);
        $r = substr($der, 4, $rl);
        $s = substr($der, 6 + $rl, ord($der[5 + $rl]));
        $fix = static fn(string $n): string => str_pad(ltrim($n, "\0"), 32, "\0", STR_PAD_LEFT);
        return 'vapid t=' . $data . '.' . self::b64($fix($r) . $fix($s)) . ', k=' . $keys['public'];
    }

    /** Sends every new notification whose owner has subscribed devices. Safe to call concurrently. */
    public static function flush(): void
    {
        $rows = Database::fetchAll(
            "SELECT n.id, n.user_id, n.title, n.body, n.link FROM notifications n
             JOIN users u ON u.id = n.user_id AND u.status = 'active' AND u.deleted_at IS NULL
             WHERE n.pushed_at IS NULL AND n.created_at > NOW() - INTERVAL 10 MINUTE
               AND EXISTS (SELECT 1 FROM push_subscriptions s WHERE s.user_id = n.user_id)
             ORDER BY n.id LIMIT 20");
        $multi = curl_multi_init();
        $handles = [];
        foreach ($rows as $n) {
            // Claim first so two requests never send the same notification.
            if (Database::execute('UPDATE notifications SET pushed_at = NOW() WHERE id = ? AND pushed_at IS NULL', [$n['id']]) !== 1) { continue; }
            $payload = json_encode([
                'id' => (int)$n['id'], 'title' => mb_substr((string)$n['title'], 0, 120),
                'body' => mb_substr((string)$n['body'], 0, 300), 'link' => (string)$n['link'],
            ], JSON_UNESCAPED_UNICODE);
            foreach (Database::fetchAll('SELECT * FROM push_subscriptions WHERE user_id = ?', [$n['user_id']]) as $s) {
                try {
                    $ch = curl_init($s['endpoint']);
                    curl_setopt_array($ch, [
                        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5,
                        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false,
                        CURLOPT_POSTFIELDS => self::encrypt($payload, $s['p256dh'], $s['auth']),
                        CURLOPT_HTTPHEADER => ['Authorization: ' . self::vapidHeader($s['endpoint']), 'Content-Encoding: aes128gcm',
                            'Content-Type: application/octet-stream', 'TTL: 86400', 'Urgency: normal'],
                    ]);
                    curl_multi_add_handle($multi, $ch);
                    $handles[] = [$ch, $s['id']];
                } catch (\Throwable $e) { error_log('Push: ' . $e->getMessage()); }
            }
        }
        do { curl_multi_exec($multi, $running); if ($running) { curl_multi_select($multi, 1.0); } } while ($running);
        foreach ($handles as [$ch, $subId]) {
            $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            if ($code === 404 || $code === 410) { Database::execute('DELETE FROM push_subscriptions WHERE id = ?', [$subId]); }
            elseif ($code < 200 || $code >= 300) { error_log("Push failed with HTTP $code (subscription $subId)"); }
            curl_multi_remove_handle($multi, $ch);
        }
        curl_multi_close($multi);
    }
}
