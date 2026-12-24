<?php
// One-time installer: downloads @vladmandic/face-api + the 3 models it needs into public/assets/vendor/face-api/
// so the LMS serves them locally (no CDN at runtime).   Usage:  php tools/install_face_api.php
// Prints the exact reason when a download fails. Internet access is only needed while this runs.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit('CLI only.'); }
set_time_limit(0);

$dest = dirname(__DIR__) . '/public/assets/vendor/face-api';
$version = '1.7.13';
$models = ['ssd_mobilenetv1_model', 'face_landmark_68_model', 'face_recognition_model'];
$mirrors = [
    "https://cdn.jsdelivr.net/npm/@vladmandic/face-api@$version",
    "https://unpkg.com/@vladmandic/face-api@$version",
    "https://cdn.jsdelivr.net/gh/vladmandic/face-api@master",
];
@mkdir($dest . '/models', 0755, true);

/** @return array{0:?string,1:string} body or null, plus a human-readable reason */
function get(string $url): array
{
    if (function_exists('curl_init')) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 600, CURLOPT_USERAGENT => 'lms-face-installer', CURLOPT_ENCODING => '']);
        $b = curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE); $err = curl_error($c); curl_close($c);
        if ($b === false) { return [null, 'curl error: ' . $err]; }
        return $code === 200 ? [(string)$b, 'ok'] : [null, "HTTP $code"];
    }
    $ctx = stream_context_create(['http' => ['timeout' => 600, 'user_agent' => 'lms-face-installer']]);
    $b = @file_get_contents($url, false, $ctx);
    return $b === false ? [null, 'request failed (enable the php curl extension or allow_url_fopen)'] : [$b, 'ok'];
}

/** Try each mirror (3 attempts each) until $valid($body) accepts the download. */
function download(array $mirrors, string $path, callable $valid): ?string
{
    foreach ($mirrors as $m) {
        for ($try = 1; $try <= 3; $try++) {
            [$body, $why] = get("$m/$path");
            if ($body !== null && $valid($body)) { echo "  ok    $path  (" . number_format(strlen($body) / 1024, 0) . " KB from " . parse_url($m, PHP_URL_HOST) . ")\n"; return $body; }
            echo "  retry $path  " . parse_url($m, PHP_URL_HOST) . " attempt $try: " . ($body === null ? $why : 'content did not look right (' . strlen($body) . ' bytes)') . "\n";
            if ($why === 'HTTP 404') { break; }      // file simply does not exist on this mirror
            sleep(1);
        }
    }
    return null;
}

$lib = download($mirrors, 'dist/face-api.js', fn($b) => strlen($b) > 200000 && str_contains($b, 'faceapi'));
if ($lib === null) { fwrite(STDERR, "\nCould not download the library.\n"); exit(1); }

$files = [];
foreach ($models as $m) {
    // The weights manifest is published as "<name>-weights_manifest.json" (older layout) or "<name>.json" (newer);
    // whichever exists is saved under BOTH names so either loader convention finds it.
    $json = null;
    foreach (["model/$m-weights_manifest.json", "model/$m.json"] as $cand) {
        $json = download($mirrors, $cand, fn($b) => json_decode(ltrim($b, "\xEF\xBB\xBF"), true) !== null);
        if ($json !== null) { break; }
    }
    $bin  = download($mirrors, "model/$m.bin", fn($b) => strlen($b) > 10000);
    if ($json === null || $bin === null) {
        fwrite(STDERR, "\nCould not download model $m. Nothing was changed. Open the URLs above in a browser to see the error, or download the files manually (see README.md in this folder).\n");
        exit(1);
    }
    $json = ltrim($json, "\xEF\xBB\xBF");
    $files["models/$m.json"] = $json; $files["models/$m-weights_manifest.json"] = $json; $files["models/$m.bin"] = $bin;
}
file_put_contents("$dest/face-api.min.js", $lib);
foreach ($files as $name => $data) { file_put_contents("$dest/$name", $data); }
file_put_contents("$dest/VERSION.txt", "@vladmandic/face-api $version\n");
echo "\nInstalled. Now open /assets/vendor/face-api/check.html in your browser: every line should say OK.\n";
