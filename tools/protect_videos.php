<?php
// Moves local MP4 files used ONLY by face-verification courses out of the web root, so they can no longer be
// opened by a direct URL and are streamed after an enrollment + verification check instead.
//   php tools/protect_videos.php            # dry run (default): shows what would move and what is skipped
//   php tools/protect_videos.php --apply    # move the files to storage/protected-videos/
//   php tools/protect_videos.php --restore  # move every protected file back to public/assets/videos/
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit('CLI only.'); }
require dirname(__DIR__) . '/core/bootstrap.php';
use App\Services\VideoService;
use Core\Database;

$mode = in_array('--apply', $argv, true) ? 'apply' : (in_array('--restore', $argv, true) ? 'restore' : 'dry');
$dir = VideoService::protectedDir();

if ($mode === 'restore') {
    foreach (glob($dir . '/*.mp4') ?: [] as $f) {
        $to = ROOT_PATH . '/public/assets/videos/' . basename($f);
        echo (is_file($to) ? "SKIP (already public) " : (rename($f, $to) ? "restored " : "FAILED ")) . basename($f) . "\n";
    }
    exit(0);
}

$rows = Database::fetchAll(
    "SELECT l.id AS lesson_id, l.video_url, l.is_free_preview AS l_prev, cl.course_id, cl.is_free_preview AS c_prev,
            COALESCE(cfs.enabled, 0) AS face_on
       FROM lessons l LEFT JOIN course_lessons cl ON cl.lesson_id = l.id
       LEFT JOIN course_face_settings cfs ON cfs.course_id = cl.course_id
      WHERE l.video_provider = 'mp4' AND l.video_url LIKE 'assets/videos/%'");
$files = [];
foreach ($rows as $r) {
    $name = VideoService::localName((string)$r['video_url']);
    if ($name === null) { continue; }
    $f = &$files[$name];
    $f ??= ['courses' => 0, 'face' => 0, 'preview' => false, 'orphan' => true];
    if ($r['course_id'] !== null) { $f['orphan'] = false; $f['courses']++; $f['face'] += (int)$r['face_on']; }
    if ((int)$r['l_prev'] === 1 || (int)$r['c_prev'] === 1) { $f['preview'] = true; }
    unset($f);
}
@mkdir($dir, 0750, true);
foreach ($files as $name => $f) {
    $src = ROOT_PATH . '/public/assets/videos/' . $name;
    if (!is_file($src)) { echo "skip  $name (not in public/assets/videos)\n"; continue; }
    if ($f['orphan'] || $f['courses'] === 0) { echo "skip  $name (not used by any course)\n"; continue; }
    if ($f['face'] < $f['courses']) { echo "skip  $name (also used by " . ($f['courses'] - $f['face']) . " course(s) without face verification)\n"; continue; }
    if ($f['preview']) { echo "skip  $name (is a free preview, which must stay public)\n"; continue; }
    if ($mode === 'dry') { echo "would move $name\n"; continue; }
    echo (rename($src, $dir . '/' . $name) ? "moved " : "FAILED ") . $name . "\n";
}
echo $mode === 'dry' ? "\nDry run only. Re-run with --apply to move the files.\n" : "\nDone. Undo with --restore.\n";
