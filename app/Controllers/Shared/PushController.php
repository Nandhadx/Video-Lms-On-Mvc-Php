<?php
declare(strict_types=1);
namespace App\Controllers\Shared;

use App\Services\WebPushService;
use Core\{Auth, Controller, Database};

final class PushController extends Controller
{
    public function key(): void
    {
        try {
            json_response(['key' => WebPushService::keys()['public']]);
        } catch (\Throwable $e) {
            error_log('Push VAPID key unavailable: ' . $e->getMessage());
            json_response(['ok' => false, 'error' => 'Push notifications are temporarily unavailable.'], 503);
        }
    }

    public function subscribe(): void
    {
        $endpoint = $this->input('endpoint'); $p256dh = $this->input('p256dh'); $auth = $this->input('auth');
        if (!WebPushService::validSubscription($endpoint, $p256dh, $auth)) {
            json_response(['ok' => false, 'error' => 'This browser sent an unsupported subscription.'], 422);
        }
        Database::execute(
            'INSERT INTO push_subscriptions (user_id, endpoint, endpoint_hash, p256dh, auth) VALUES (?,?,?,?,?)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), p256dh = VALUES(p256dh), auth = VALUES(auth)',
            [Auth::id(), $endpoint, hash('sha256', $endpoint), $p256dh, $auth]);
        json_response(['ok' => true]);
    }

    public function unsubscribe(): void
    {
        Database::execute('DELETE FROM push_subscriptions WHERE endpoint_hash = ? AND user_id = ?',
            [hash('sha256', $this->input('endpoint')), Auth::id()]);
        json_response(['ok' => true]);
    }

    /** Served from the app root so its scope covers every page, including sub-folder installs. */
    public function worker(): void
    {
        header('Content-Type: text/javascript; charset=utf-8');
        header('Cache-Control: no-cache');
        readfile(ROOT_PATH . '/public/assets/js/sw.js');
        exit;
    }

    public function manifest(): void
    {
        header('Content-Type: application/manifest+json; charset=utf-8');
        $name = (string)config('app', 'name');
        echo json_encode([
            'name' => $name, 'short_name' => mb_substr($name, 0, 12), 'start_url' => url(''), 'scope' => url(''),
            'display' => 'standalone', 'background_color' => '#ffffff', 'theme_color' => '#333333',
            'icons' => array_map(static fn(int $s): array => ['src' => asset("images/icon-$s.png"), 'sizes' => "{$s}x$s", 'type' => 'image/png'], [192, 512]),
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }
}
