<?php
declare(strict_types=1);
namespace App\Controllers\Shared;

use App\Services\UserService;
use Core\{Auth, Controller, Database};

/** Private document download: owner, admin, or an instructor who may view that student. */
final class DocumentController extends Controller
{
    public function download(string $id): void
    {
        $d = Database::fetchOne("SELECT d.*, r.slug AS owner_role FROM user_documents d JOIN users u ON u.id = d.user_id JOIN roles r ON r.id = u.role_id WHERE d.id = ? AND u.deleted_at IS NULL", [(int)$id]);
        $ok = $d && (Auth::hasRole('admin') || (int)$d['user_id'] === Auth::id()
            || (Auth::hasRole('instructor') && $d['owner_role'] === 'student' && UserService::instructorCanView((int)Auth::id(), (int)$d['user_id'])));
        $path = $d ? ROOT_PATH . '/uploads/' . $d['file_path'] : '';
        if (!$ok || !is_file($path)) { abort_request(404, 'Document not found.'); }
        $ext = pathinfo($path, PATHINFO_EXTENSION);
        header('Content-Type: ' . $d['mime_type']);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="document-' . (int)$d['id'] . '.' . $ext . '"');
        header('Cache-Control: private, no-store');
        readfile($path); exit;
    }
}
