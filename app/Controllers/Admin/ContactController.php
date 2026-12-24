<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use Core\{Controller, Database};

final class ContactController extends Controller
{
    public function index(): void
    {
        $status = $_GET['status'] ?? '';
        $where = ['1=1']; $p = [];
        if (in_array($status, ['new', 'read', 'replied'], true)) {
            $where[] = 'status = ?'; $p[] = $status;
        }
        $w = implode(' AND ', $where);
        $page = max(1, (int)($_GET['page'] ?? 1));
        $per = 20;
        $total = (int)Database::fetchValue("SELECT COUNT(*) FROM contact_messages WHERE $w", $p);
        $pages = max(1, (int)ceil($total / $per));
        $rows = Database::fetchAll(
            "SELECT * FROM contact_messages WHERE $w ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per),
            $p
        );
        $this->view('admin/contacts/index', [
            'title' => 'Contact messages',
            'rows' => $rows,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'status' => $status,
        ]);
    }

    public function show(string $id): void
    {
        $m = Database::fetchOne("SELECT * FROM contact_messages WHERE id = ?", [(int)$id]);
        if (!$m) { abort_request(404, 'Message not found.'); }
        if ($m['status'] === 'new') {
            Database::execute("UPDATE contact_messages SET status = 'read' WHERE id = ?", [(int)$id]);
            $m['status'] = 'read';
        }
        $this->view('admin/contacts/show', ['title' => 'Message #' . $id, 'message' => $m]);
    }

    public function status(string $id): void
    {
        $st = $_POST['status'] ?? '';
        if (!in_array($st, ['new', 'read', 'replied'], true)) {
            flash('danger', 'Invalid status.');
            redirect('admin/contacts/' . $id);
        }
        Database::execute("UPDATE contact_messages SET status = ? WHERE id = ?", [$st, (int)$id]);
        flash('success', 'Status updated.');
        redirect('admin/contacts/' . $id);
    }
}
