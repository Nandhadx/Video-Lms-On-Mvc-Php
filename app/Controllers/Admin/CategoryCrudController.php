<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Services\{ActivityLog, ListingService};
use Core\{Controller, Database, Session};

/** Generic name/slug/status CRUD used for lookup tables. Subclasses set $table, $label, $route. */
abstract class CategoryCrudController extends Controller
{
    protected string $table; protected string $label; protected string $route;

    public function index(): void
    {
        $where = []; $p = [];
        if (($s = trim((string)($_GET['q'] ?? ''))) !== '') { $where[] = 'name LIKE ?'; $p[] = ListingService::like($s); }
        if (in_array($_GET['status'] ?? '', ['active', 'inactive'], true)) { $where[] = 'status = ?'; $p[] = $_GET['status']; }
        $order = ListingService::orderBy(['name' => 'name', 'status' => 'status', 'created' => 'created_at'], $_GET['sort'] ?? null, $_GET['dir'] ?? null, 'name');
        $list = ListingService::paginate('id, name, slug, status, created_at', $this->table, $where, $p, $order, (int)($_GET['page'] ?? 1), 10);
        $edit = isset($_GET['edit']) ? Database::fetchOne("SELECT * FROM {$this->table} WHERE id = ?", [(int)$_GET['edit']]) : null;
        $this->view('admin/categories', $list + ['title' => $this->label, 'route' => $this->route, 'edit' => $edit]);
    }

    public function store(): void { $this->save(null); }
    public function update(string $id): void { $this->save((int)$id); }

    private function save(?int $id): void
    {
        $name = $this->input('name');
        $status = $this->input('status') === 'inactive' ? 'inactive' : 'active';
        $error = null;
        if ($name === '' || mb_strlen($name) > 150) { $error = 'Name is required (max 150 characters).'; }
        elseif (Database::fetchValue("SELECT 1 FROM {$this->table} WHERE LOWER(name) = LOWER(?) AND id <> ?", [$name, $id ?? 0])) { $error = 'A category with that name already exists.'; }
        elseif ($id && !Database::fetchValue("SELECT 1 FROM {$this->table} WHERE id = ?", [$id])) { abort_request(404, 'Not found.'); }

        if ($error) {
            flash('danger', $error); Session::flashOld($_POST);
            redirect("admin/{$this->route}" . ($id ? "?edit=$id" : ''));
        }
        $slug = $base = slugify($name); $i = 2;
        while (Database::fetchValue("SELECT 1 FROM {$this->table} WHERE slug = ? AND id <> ?", [$slug, $id ?? 0])) { $slug = $base . '-' . $i++; }

        if ($id) { Database::execute("UPDATE {$this->table} SET name=?, slug=?, status=? WHERE id=?", [$name, $slug, $status, $id]); }
        else     { Database::execute("INSERT INTO {$this->table} (name, slug, status) VALUES (?,?,?)", [$name, $slug, $status]); $id = Database::lastId(); }
        ActivityLog::log(($id ? 'category.save' : 'category.create'), $this->table, $id, $name);
        flash('success', 'Saved.');
        redirect("admin/{$this->route}");
    }

    public function delete(string $id): void
    {
        $row = Database::fetchOne("SELECT name FROM {$this->table} WHERE id = ?", [(int)$id]);
        if (!$row) { abort_request(404, 'Not found.'); }
        Database::execute("DELETE FROM {$this->table} WHERE id = ?", [(int)$id]);   // FKs use ON DELETE SET NULL
        ActivityLog::log('category.delete', $this->table, (int)$id, $row['name']);
        flash('success', 'Deleted.');
        redirect("admin/{$this->route}");
    }
}
