<?php
declare(strict_types=1);
namespace App\Controllers\Shared;

use App\Services\{FaceService, LearningService, VideoService};
use Core\{Auth, Controller, Database, Session};

/**
 * Streams local MP4 files that were moved out of the web root (tools/protect_videos.php).
 * Students are authorised per request: enrollment (LearningService::access) and, when the course
 * uses face verification, a valid verification grant. Supports HTTP Range so seeking works.
 */
final class StreamController extends Controller
{
    public function student(string $courseId, string $lessonId): void
    {
        $sid = (int)Auth::id(); $cid = (int)$courseId; $lid = (int)$lessonId;
        if (!LearningService::access($sid, $cid, $lid)['ok']) { abort_request(403, 'You do not have access to this lesson.'); }
        $load = Session::get("face_load_{$cid}_{$lid}");
        $gate = FaceService::gate($sid, $cid, $lid, $load !== null ? (int)$load : null, 0);
        if (!empty($gate['required'])) {
            if (!empty($gate['policy']['fail_record'])) { FaceService::recordEvent($sid, $cid, $lid, 'playback_blocked', 'info', ['via' => 'stream']); }
            abort_request(403, 'Identity verification is required to watch this lesson.');
        }
        $this->send((string)Database::fetchValue("SELECT video_url FROM lessons WHERE id = ? AND video_provider = 'mp4'", [$lid]));
    }

    public function staff(string $id): void
    {
        $l = Database::fetchOne("SELECT created_by, video_url FROM lessons WHERE id = ? AND video_provider = 'mp4'", [(int)$id]);
        if (!$l || (Auth::role() === 'instructor' && (int)$l['created_by'] !== (int)Auth::id())) { abort_request(404, 'Not found.'); }
        $this->send((string)$l['video_url']);
    }

    private function send(string $url): void
    {
        $name = VideoService::localName($url);
        $path = $name !== null ? VideoService::localFile($name) : null;
        if ($path === null) { abort_request(404, 'Video not found.'); }

        $size = (int)filesize($path); $start = 0; $end = $size - 1; $status = 200;
        if ($size < 1) { abort_request(404, 'Video not found.'); }
        if (isset($_SERVER['HTTP_RANGE'])) {
            if (!preg_match('/^bytes=(\d*)-(\d*)$/', trim((string)$_SERVER['HTTP_RANGE']), $m) || ($m[1] === '' && $m[2] === '')) {
                http_response_code(416); header("Content-Range: bytes */$size"); exit;
            }
            if ($m[1] === '') { $start = max(0, $size - (int)$m[2]); }                 // suffix range: last N bytes
            else { $start = (int)$m[1]; if ($m[2] !== '') { $end = min($end, (int)$m[2]); } }
            if ($start > $end || $start >= $size) { http_response_code(416); header("Content-Range: bytes */$size"); exit; }
            $status = 206;
        }

        session_write_close();                // do not hold the session lock while streaming (progress heartbeats need it)
        @set_time_limit(0);
        while (ob_get_level() > 0) { ob_end_clean(); }
        http_response_code($status);
        header('Content-Type: video/mp4');
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . ($end - $start + 1));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        if ($status === 206) { header("Content-Range: bytes $start-$end/$size"); }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') { exit; }

        $fh = fopen($path, 'rb');
        if ($fh === false || fseek($fh, $start) !== 0) { exit; }
        $left = $end - $start + 1;
        while ($left > 0 && !feof($fh) && !connection_aborted()) {
            $chunk = fread($fh, min(262144, $left));
            if ($chunk === false || $chunk === '') { break; }
            echo $chunk; $left -= strlen($chunk); flush();
        }
        fclose($fh);
        exit;
    }
}
