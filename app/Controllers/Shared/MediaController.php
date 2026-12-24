<?php
declare(strict_types=1);
namespace App\Controllers\Shared;

use Core\Controller;

/** Serves uploaded images from outside the web root. Only whitelisted folders and hash-named image files. */
final class MediaController extends Controller
{
    public function show(string $folder, string $file): void
    {
        if (!in_array($folder, ['profiles', 'courses', 'lessons', 'questions'], true) || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|gif)$/', $file)) { abort_request(404, 'Not found.'); }
        $path = ROOT_PATH . "/uploads/$folder/$file";
        if (!is_file($path)) { abort_request(404, 'Not found.'); }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        header("Content-Type: $mime");
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: public, max-age=86400');
        readfile($path);
        exit;
    }
}
