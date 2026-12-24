<?php
/**
 * Face verification configuration.
 * The descriptor encryption key is read from FACE_ENC_KEY (base64, 32 bytes) in the
 * environment or .env. If absent, a key file is generated once in storage/ (outside
 * the web root, mode 0600). Back this key up: without it stored descriptors cannot be
 * decrypted and students would have to re-register.
 */
$faceEncryptionKey = getenv('FACE_ENC_KEY') ?: null;
if (!$faceEncryptionKey) {
    $envFile = dirname(__DIR__) . '/.env';
    if (is_file($envFile) && preg_match('/^FACE_ENC_KEY=(.+)$/m', (string)file_get_contents($envFile), $m)) {
        $faceEncryptionKey = trim($m[1], " \t\r\n\"'");
    }
}
if (!$faceEncryptionKey) {
    $keyFile = dirname(__DIR__) . '/storage/face.key';
    if (!is_file($keyFile)) {
        @file_put_contents($keyFile, base64_encode(random_bytes(32)), LOCK_EX);
        @chmod($keyFile, 0600);
    }
    $faceEncryptionKey = is_file($keyFile) ? trim((string)file_get_contents($keyFile)) : null;
}
return [
    'enc_key'          => $faceEncryptionKey,
    'model_version'    => 'face-api-0.22.2-ssd-recognition-v1',
    'consent_version'  => '1.0',
    'descriptor_len'   => 128,
    'min_det_score'    => 0.6,
];
