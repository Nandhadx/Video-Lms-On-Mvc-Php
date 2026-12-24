<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Services\{ActivityLog, ListingService, Uploader};
use Core\{Controller, Database, Session};

/** Course categories: two levels (parent → child), image, description. */
final class CourseCategoryController extends Controller
{
    public function index(): void
    {
        $where = []; $p = [];
        if (($s = trim((string)($_GET['q'] ?? ''))) !== '') { $where[] = 'c.name LIKE ?'; $p[] = ListingService::like($s); }
        if (in_array($_GET['status'] ?? '', ['active', 'inactive'], true)) { $where[] = 'c.status = ?'; $p[] = $_GET['status']; }
        if ((int)($_GET['parent'] ?? 0) > 0) { $where[] = 'c.parent_id = ?'; $p[] = (int)$_GET['parent']; }
        $order = ListingService::orderBy(['name' => 'c.name', 'status' => 'c.status', 'created' => 'c.created_at'], $_GET['sort'] ?? null, $_GET['dir'] ?? null, 'name');
        $list = ListingService::paginate(
            "c.id, c.name, c.slug, c.status, c.image, c.created_at, p.name AS parent_name,
             (SELECT COUNT(*) FROM courses co WHERE co.category_id = c.id AND co.deleted_at IS NULL) AS course_count,
             (SELECT COUNT(*) FROM course_categories ch WHERE ch.parent_id = c.id) AS child_count",
            "course_categories c LEFT JOIN course_categories p ON p.id = c.parent_id", $where, $p, $order, (int)($_GET['page'] ?? 1), 10);
        $edit = isset($_GET['edit']) ? Database::fetchOne("SELECT * FROM course_categories WHERE id = ?", [(int)$_GET['edit']]) : null;
        $this->view('admin/course_categories', $list + [
            'title' => 'Course Categories', 'edit' => $edit,
            'parents' => Database::fetchAll("SELECT id, name FROM course_categories WHERE parent_id IS NULL ORDER BY name"),
        ]);
    }

    public function store(): void { $this->save(null); }
    public function update(string $id): void { $this->save((int)$id); }

    private function save(?int $id): void
    {
        $existing = $id ? Database::fetchOne("SELECT * FROM course_categories WHERE id = ?", [$id]) : null;
        if ($id && !$existing) { abort_request(404, 'Not found.'); }
        $name = $this->input('name'); $desc = $this->input('description');
        $status = $this->input('status') === 'inactive' ? 'inactive' : 'active';
        $parent = (int)$this->input('parent_id') ?: null;
        $errors = [];
        if ($name === '' || mb_strlen($name) > 150) { $errors[] = 'Name is required (max 150 characters).'; }
        elseif (Database::fetchValue("SELECT 1 FROM course_categories WHERE LOWER(name) = LOWER(?) AND COALESCE(parent_id,0) = ? AND id <> ?", [$name, $parent ?? 0, $id ?? 0])) { $errors[] = 'That name already exists at this level.'; }
        if (mb_strlen($desc) > 2000) { $errors[] = 'Description is too long.'; }
        if ($parent) {
            $pr = Database::fetchOne("SELECT id, parent_id FROM course_categories WHERE id = ?", [$parent]);
            if (!$pr || $pr['parent_id'] !== null) { $errors[] = 'Choose a top-level category as the parent.'; }
            if ($id && $parent === $id) { $errors[] = 'A category cannot be its own parent.'; }
            if ($id && Database::fetchValue("SELECT 1 FROM course_categories WHERE parent_id = ?", [$id])) { $errors[] = 'A category that has sub-categories cannot become a sub-category.'; }
        }
        $img = $_FILES['image'] ?? null;
        if ($e = Uploader::validateImage($img, 'Category image')) { $errors[] = $e; }
        if ($errors) { foreach ($errors as $e) { flash('danger', $e); } Session::flashOld($_POST); redirect('admin/course-categories' . ($id ? "?edit=$id" : '')); }

        $slug = $base = slugify($name); $i = 2;
        while (Database::fetchValue("SELECT 1 FROM course_categories WHERE slug = ? AND id <> ?", [$slug, $id ?? 0])) { $slug = $base . '-' . $i++; }
        $image = $existing['image'] ?? null; $old = null;
        if (Uploader::hasFile($img)) { $old = $image; $image = Uploader::storeImage($img, 'courses'); }
        elseif ($image && !empty($_POST['remove_image'])) { $old = $image; $image = null; }

        if ($existing) { Database::execute("UPDATE course_categories SET parent_id=?, name=?, slug=?, description=?, image=?, status=? WHERE id=?", [$parent, $name, $slug, $desc ?: null, $image, $status, $id]); }
        else { Database::execute("INSERT INTO course_categories (parent_id, name, slug, description, image, status) VALUES (?,?,?,?,?,?)", [$parent, $name, $slug, $desc ?: null, $image, $status]); $id = Database::lastId(); }
        Uploader::delete($old);
        ActivityLog::log('course_category.save', 'course_category', $id, $name);
        flash('success', 'Saved.'); redirect('admin/course-categories');
    }

    public function delete(string $id): void
    {
        $c = Database::fetchOne("SELECT * FROM course_categories WHERE id = ?", [(int)$id]);
        if (!$c) { abort_request(404, 'Not found.'); }
        if ($n = (int)Database::fetchValue("SELECT COUNT(*) FROM courses WHERE category_id = ? AND deleted_at IS NULL", [$c['id']])) {
            flash('danger', "$n course(s) use this category. Move them to another category first."); redirect('admin/course-categories');
        }
        if ($n = (int)Database::fetchValue("SELECT COUNT(*) FROM course_categories WHERE parent_id = ?", [$c['id']])) {
            flash('danger', "This category has $n sub-categor" . ($n > 1 ? 'ies' : 'y') . '. Delete or move them first.'); redirect('admin/course-categories');
        }
        Database::execute("DELETE FROM course_categories WHERE id = ?", [$c['id']]);
        Uploader::delete($c['image']);
        ActivityLog::log('course_category.delete', 'course_category', (int)$c['id'], $c['name']);
        flash('success', 'Deleted.'); redirect('admin/course-categories');
    }
}
