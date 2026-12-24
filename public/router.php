<?php
// Dev-server router: php -S localhost:8000 -t public public/router.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$demoVideoPath = '/assets/videos/demo-black-screen-10min.mp4';
$demoVideoFile = __DIR__ . $demoVideoPath;
if (
    $path === $demoVideoPath
    && is_file($demoVideoFile)
    && in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)
) {
    $size = filesize($demoVideoFile);
    $start = 0;
    $end = $size - 1;
    $status = 200;

    if (isset($_SERVER['HTTP_RANGE'])) {
        $range = trim($_SERVER['HTTP_RANGE']);
        if (!preg_match('/^bytes=(\d*)-(\d*)$/', $range, $matches)
            || ($matches[1] === '' && $matches[2] === '')) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            exit;
        }

        if ($matches[1] === '') {
            $suffixLength = (int)$matches[2];
            $start = max(0, $size - $suffixLength);
        } else {
            $start = (int)$matches[1];
            $end = $matches[2] === '' ? $end : min((int)$matches[2], $end);
        }

        if ($start >= $size || $end < $start) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            exit;
        }

        $status = 206;
    }

    $video = null;
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $video = fopen($demoVideoFile, 'rb');
        if ($video === false || fseek($video, $start) !== 0) {
            http_response_code(500);
            header('Content-Length: 0');
            exit;
        }
    }

    http_response_code($status);
    header('Content-Type: video/mp4');
    header('Accept-Ranges: bytes');
    header('Content-Length: ' . ($end - $start + 1));
    if ($status === 206) {
        header("Content-Range: bytes $start-$end/$size");
    }

    if ($video === null) {
        exit;
    }

    $remaining = $end - $start + 1;
    while ($remaining > 0 && !feof($video)) {
        $chunk = fread($video, min(8192, $remaining));
        if ($chunk === false || $chunk === '') {
            break;
        }
        echo $chunk;
        $remaining -= strlen($chunk);
    }
    fclose($video);
    exit;
}

$file = __DIR__ . $path;
if ($path !== '/' && is_file($file) && !str_ends_with($file, '.php')) { return false; }   // real static assets (css/js)
$_SERVER['SCRIPT_NAME'] = '/index.php';   // keep BASE_PATH empty when the URL itself looks like a file
require __DIR__ . '/index.php';
