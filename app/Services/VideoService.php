<?php
declare(strict_types=1);
namespace App\Services;

/** Validates video URLs and derives the provider + player configuration. */
final class VideoService
{
    public const PROVIDERS = ['youtube', 'vimeo', 'mp4'];
    private const MAX_URL_LENGTH = 4096;

    public static function allowedProviders(): array
    {
        $cfg = Settings::get('allowed_video_providers', implode(',', self::PROVIDERS));
        return array_values(array_intersect(self::PROVIDERS, array_map('trim', explode(',', (string)$cfg))));
    }

    /** @return array{ok:bool,error?:string,provider?:string,external_id?:?string,url?:string} */
    public static function parse(string $url): array
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > self::MAX_URL_LENGTH) { return ['ok' => false, 'error' => 'Enter a video URL (max 4096 characters).']; }
        $localPath = ltrim($url, '/');
        if (preg_match('#\Aassets/videos/[A-Za-z0-9][A-Za-z0-9._-]*\.mp4\z#i', $localPath)) {
            if (self::localFile(basename($localPath)) === null) {
                return ['ok' => false, 'error' => 'The local MP4 video file was not found.'];
            }
            return self::allowed([
                'ok' => true,
                'provider' => 'mp4',
                'external_id' => null,
                'url' => $localPath,
            ]);
        }

        $p = parse_url($url);
        if (!$p || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host'])) {
            return ['ok' => false, 'error' => 'The video URL must start with http:// or https://.'];
        }
        $host = strtolower(preg_replace('/^www\./', '', $p['host']));
        $path = $p['path'] ?? '';
        parse_str($p['query'] ?? '', $q);

        $yt = null;
        if (in_array($host, ['youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com'], true)) {
            if ($path === '/watch' && isset($q['v'])) { $yt = $q['v']; }
            elseif (preg_match('#^/(?:embed|shorts|live)/([^/?]+)#', $path, $m)) { $yt = $m[1]; }
        } elseif ($host === 'youtu.be' && preg_match('#^/([^/?]+)#', $path, $m)) { $yt = $m[1]; }
        if ($yt !== null || str_contains($host, 'youtube') || $host === 'youtu.be') {
            if (!is_string($yt) || !preg_match('/^[A-Za-z0-9_-]{11}$/', $yt)) { return ['ok' => false, 'error' => 'Could not find a valid YouTube video id in that URL.']; }
            return self::allowed(['ok' => true, 'provider' => 'youtube', 'external_id' => $yt, 'url' => $url]);
        }

        if ($host === 'vimeo.com' || $host === 'player.vimeo.com') {
            if (preg_match('#^/(?:video/|channels/[^/]+/|groups/[^/]+/videos/)?(\d{5,12})(?:/|$)#', $path, $m)) {
                return self::allowed(['ok' => true, 'provider' => 'vimeo', 'external_id' => $m[1], 'url' => $url]);
            }
            return ['ok' => false, 'error' => 'Could not find a valid Vimeo video id in that URL.'];
        }

        if (preg_match('/\.mp4$/i', $path)) {
            return self::allowed(['ok' => true, 'provider' => 'mp4', 'external_id' => null, 'url' => $url]);
        }
        return ['ok' => false, 'error' => 'Unsupported video URL. Use a YouTube link, a Vimeo link, or a direct .mp4 URL (including an Amazon S3 object URL).'];
    }


    /* ---- local MP4 files: public/assets/videos/<name> or, when protected, storage/protected-videos/<name> (outside the web root) ---- */

    public static function protectedDir(): string { return ROOT_PATH . '/storage/protected-videos'; }

    /** "assets/videos/name.mp4" (leading slash optional) => "name.mp4", or null for anything else. */
    public static function localName(string $url): ?string
    {
        return preg_match('#\A/?assets/videos/([A-Za-z0-9][A-Za-z0-9._-]*\.mp4)\z#i', trim($url), $m) ? $m[1] : null;
    }

    /** Absolute path of a local video, protected copy first. */
    public static function localFile(string $name): ?string
    {
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]*\.mp4\z/i', $name)) { return null; }
        foreach ([self::protectedDir() . '/' . $name, ROOT_PATH . '/public/assets/videos/' . $name] as $f) {
            if (is_file($f)) { return $f; }
        }
        return null;
    }

    /** True when the file has been moved out of the public folder and can only be streamed by an authorised request. */
    public static function isProtected(string $url): bool
    {
        $n = self::localName($url);
        return $n !== null && is_file(self::protectedDir() . '/' . $n);
    }

    private static function allowed(array $r): array
    {
        if (!in_array($r['provider'], self::allowedProviders(), true)) {
            return ['ok' => false, 'error' => ucfirst($r['provider']) . ' videos are disabled by the administrator.'];
        }
        return $r;
    }

    /** Player configuration consumed by the preview page (and the Phase 6 player). */
    public static function playerConfig(string $provider, ?string $externalId, string $url): array
    {
        return match ($provider) {
            'youtube' => ['type' => 'iframe', 'src' => 'https://www.youtube-nocookie.com/embed/' . rawurlencode((string)$externalId) . '?rel=0&enablejsapi=1'],
            'vimeo'   => ['type' => 'iframe', 'src' => self::vimeoEmbedUrl($externalId, $url)],
            default   => [
                'type' => 'video',
                'src' => str_starts_with(ltrim($url, '/'), 'assets/videos/')
                    ? url($url)
                    : $url,
            ],
        };
    }

    private static function vimeoEmbedUrl(?string $externalId, string $url): string
    {
        $src = 'https://player.vimeo.com/video/' . rawurlencode((string)$externalId);
        $parts = parse_url($url);
        if (!\is_array($parts)) { return $src; }

        parse_str((string)($parts['query'] ?? ''), $query);
        $hash = $query['h'] ?? null;
        if (!\is_string($hash) || !preg_match('/\A[A-Za-z0-9_-]{6,64}\z/', $hash)) {
            if (!preg_match('#/\d+/([A-Za-z0-9_-]{6,64})(?:/|$)#', (string)($parts['path'] ?? ''), $match)) {
                return $src;
            }
            $hash = $match[1];
        }

        return $src . '?h=' . rawurlencode($hash);
    }
}
