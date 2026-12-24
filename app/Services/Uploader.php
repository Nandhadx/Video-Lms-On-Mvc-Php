<?php
declare(strict_types=1);
namespace App\Services;

/** Secure image uploads: size limit, real MIME sniffing, decoded-image check, random filenames. Files live outside the web root. */
final class Uploader
{
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    private const DIRS = ['profiles', 'courses', 'lessons', 'questions', 'documents', 'certificates'];

    public static function hasFile(?array $f): bool { return $f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE; }

    /** Pick one file out of a nested $_FILES['field'][...][$i] structure. */
    public static function at(array $files, string $field, string|int $i): ?array
    {
        if (!isset($files[$field]['name'][$i])) { return null; }
        $f = $files[$field];
        return ['name' => $f['name'][$i], 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }

    public static function validateImage(?array $f, string $label = 'Image'): ?string
    {
        if (!self::hasFile($f)) { return null; }
        if ($f['error'] !== UPLOAD_ERR_OK) { return "$label upload failed (code {$f['error']})."; }
        if ($f['size'] > (int)config('app', 'upload_max_bytes')) { return "$label is larger than " . round(config('app', 'upload_max_bytes') / 1048576) . ' MB.'; }
        if (!is_uploaded_file($f['tmp_name']) && !(defined('LMS_TESTING') && is_file($f['tmp_name']))) { return "$label upload is invalid."; }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if (!isset(self::TYPES[$mime]) || @getimagesize($f['tmp_name']) === false) { return "$label must be a JPG, PNG, WEBP or GIF image."; }
        return null;
    }

    private const DOC_TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    /** Documents: PDF, JPG or PNG (type is sniffed from content, never from the filename). */
    public static function validateDocument(?array $f, string $label = 'Document'): ?string
    {
        if (!self::hasFile($f)) { return null; }
        if ($f['error'] !== UPLOAD_ERR_OK) { return "$label upload failed (code {$f['error']})."; }
        if ($f['size'] > (int)config('app', 'upload_max_bytes')) { return "$label is larger than " . round(config('app', 'upload_max_bytes') / 1048576) . ' MB.'; }
        if (!is_uploaded_file($f['tmp_name'])) { return "$label upload is invalid."; }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        return isset(self::DOC_TYPES[$mime]) ? null : "$label must be a PDF, JPG or PNG file.";
    }

    /** @return array{path:string,mime:string,size:int} */
    public static function storeDocument(array $f): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        $name = bin2hex(random_bytes(16)) . '.' . self::DOC_TYPES[$mime];
        if (!move_uploaded_file($f['tmp_name'], ROOT_PATH . "/uploads/documents/$name")) { throw new \RuntimeException('Could not save uploaded file.'); }
        return ['path' => "documents/$name", 'mime' => $mime, 'size' => (int)$f['size']];
    }

    /** @return string relative path such as "questions/ab12….png" */
    public static function storeImage(array $f, string $dir): string
    {
        if (!in_array($dir, self::DIRS, true)) { throw new \InvalidArgumentException('Bad upload dir'); }
        $ext = self::TYPES[(new \finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name'])];
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        $target = ROOT_PATH . "/uploads/$dir/$name";
        $ok = is_uploaded_file($f['tmp_name']) ? move_uploaded_file($f['tmp_name'], $target) : copy($f['tmp_name'], $target);
        if (!$ok) { throw new \RuntimeException('Could not save uploaded file.'); }
        return "$dir/$name";
    }

    public static function storePngDataUrl(string $dataUrl, string $dir): string
    {
        if (!in_array($dir, self::DIRS, true)) { throw new \InvalidArgumentException('Bad upload dir'); }

        $maxBytes = (int)config('app', 'upload_max_bytes');
        $prefix = 'data:image/png;base64,';
        $maxEncodedLength = strlen($prefix) + 4 * (int)ceil($maxBytes / 3);
        if (strlen($dataUrl) > $maxEncodedLength
            || !preg_match('/\Adata:image\/png;base64,([A-Za-z0-9+\/]+={0,2})\z/', $dataUrl, $matches)) {
            throw new \InvalidArgumentException('Drawing must be a valid PNG image.');
        }

        $contents = base64_decode($matches[1], true);
        if ($contents === false || strlen($contents) > $maxBytes) {
            throw new \InvalidArgumentException('Drawing exceeds the image upload limit.');
        }

        $image = getimagesizefromstring($contents);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        if (
            $image === false
            || $mime !== 'image/png'
            || $image['mime'] !== 'image/png'
            || $image[0] < 1
            || $image[0] > 2000
            || $image[1] < 1
            || $image[1] > 1500
        ) {
            throw new \InvalidArgumentException('Drawing must be a valid PNG no larger than 2000 × 1500 pixels.');
        }

        $directory = ROOT_PATH . "/uploads/$dir";
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new \RuntimeException('Could not create the image upload directory.');
        }

        $name = bin2hex(random_bytes(16)) . '.png';
        $path = "$dir/$name";
        $target = "$directory/$name";
        $written = file_put_contents($target, $contents, LOCK_EX);
        if ($written !== strlen($contents)) {
            if (is_file($target)) { unlink($target); }
            throw new \RuntimeException('Could not save drawing.');
        }
        return $path;
    }

    public static function delete(?string $rel): void
    {
        if (!$rel || !preg_match('#^(profiles|courses|lessons|questions|documents|certificates)/[a-f0-9]{32}\.[a-z]+$#', $rel)) { return; }
        $p = ROOT_PATH . '/uploads/' . $rel;
        if (is_file($p)) { @unlink($p); }
    }
}
