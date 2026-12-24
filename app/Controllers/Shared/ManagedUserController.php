<?php
declare(strict_types=1);
namespace App\Controllers\Shared;

use App\Services\{ActivityLog, ListingService, UserService};
use Core\{Auth, Controller, Database, Session};

/**
 * Base for list/create/edit/view screens over one user role.
 * Subclasses set $role (instructor|student) and $base (URL prefix), and may restrict scope for instructors.
 */
abstract class ManagedUserController extends Controller
{
    protected string $role;       // role being managed
    protected string $base;       // e.g. admin/instructors
    protected string $label;      // e.g. Instructors

    protected function isAdmin(): bool { return Auth::role() === 'admin'; }

    /** Extra WHERE for non-admin actors. */
    protected function scope(array &$params): ?string { return null; }

    /** Can the current actor edit this row? */
    protected function canEdit(array $u): bool { return $this->isAdmin(); }

    protected function managed(int $id): array
    {
        $u = UserService::find($this->role, $id);
        $params = [];
        if ($u && ($sql = $this->scope($params))) {
            if (!Database::fetchValue("SELECT 1 FROM users u WHERE u.id = ? AND $sql", [$id, ...$params])) { $u = null; }
        }
        if (!$u) { abort_request(404, 'Record not found.'); }
        return $u;
    }

    protected function editable(int $id): array
    {
        $u = $this->managed($id);
        if (!$this->canEdit($u)) { abort_request(403, 'You do not have permission to edit this record.'); }
        return $u;
    }

    public function index(): void
    {
        $where = ['r.slug = ?', 'u.deleted_at IS NULL']; $p = [$this->role];
        if ($sql = $this->scope($p)) { $where[] = $sql; }
        if (($s = trim((string)($_GET['q'] ?? ''))) !== '') {
            $where[] = "(CONCAT(p.first_name,' ',p.last_name) LIKE ? OR u.email LIKE ? OR p.phone LIKE ?)";
            $like = ListingService::like($s); array_push($p, $like, $like, $like);
        }
        if (in_array($_GET['status'] ?? '', ['active', 'inactive', 'suspended'], true)) { $where[] = 'u.status = ?'; $p[] = $_GET['status']; }
        if ($this->role === 'instructor' && in_array($_GET['approval'] ?? '', ['pending', 'approved', 'rejected'], true)) { $where[] = 'u.approval_status = ?'; $p[] = $_GET['approval']; }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '')) { $where[] = 'DATE(u.created_at) >= ?'; $p[] = $_GET['from']; }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? ''))   { $where[] = 'DATE(u.created_at) <= ?'; $p[] = $_GET['to']; }
        if (($ql = trim((string)($_GET['qualification'] ?? ''))) !== '') { $where[] = 'p.qualification LIKE ?'; $p[] = ListingService::like($ql); }

        $order = ListingService::orderBy(['name' => 'p.first_name', 'email' => 'u.email', 'status' => 'u.status', 'approval' => 'u.approval_status', 'created' => 'u.created_at'],
            $_GET['sort'] ?? null, $_GET['dir'] ?? null, 'created');
        $count = $this->role === 'instructor'
            ? "(SELECT COUNT(*) FROM courses c WHERE c.instructor_id = u.id AND c.deleted_at IS NULL)"
            : "(SELECT COUNT(*) FROM course_enrollments e WHERE e.student_id = u.id)";
        $list = ListingService::paginate(
            "u.id, u.email, u.status, u.approval_status, u.created_at, p.first_name, p.last_name, p.profile_image, p.qualification, p.phone, $count AS item_count, u.created_by",
            "users u JOIN roles r ON r.id = u.role_id LEFT JOIN user_profiles p ON p.user_id = u.id",
            $where, $p, $order . ', u.id DESC', (int)($_GET['page'] ?? 1), 10);

        $this->view('shared/users/index', $list + $this->ctx() + ['title' => $this->label, 'pending' => $this->pendingCount()]);
    }

    protected function ctx(): array
    {
        return ['role' => $this->role, 'base' => $this->base, 'label' => $this->label, 'admin' => $this->isAdmin(), 'self' => $this, 'me' => Auth::id()];
    }

    public function canEditPublic(array $row): bool { return $this->canEdit($row + ['id' => $row['id']]); }

    private function pendingCount(): int
    {
        return $this->role === 'instructor' && $this->isAdmin()
            ? (int)Database::fetchValue("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug='instructor' AND u.approval_status='pending' AND u.deleted_at IS NULL") : 0;
    }

    public function create(): void { $this->view('shared/users/form', $this->ctx() + ['u' => null, 'socials' => [], 'docs' => [], 'title' => 'Add ' . rtrim($this->label, 's')]); }

    public function edit(string $id): void
    {
        $u = $this->editable((int)$id);
        $this->view('shared/users/form', $this->ctx() + ['u' => $u, 'socials' => UserService::socials((int)$u['id']), 'docs' => UserService::documents((int)$u['id']), 'title' => 'Edit ' . rtrim($this->label, 's')]);
    }

    public function store(): void { $this->persist(null); }
    public function update(string $id): void { $this->editable((int)$id); $this->persist((int)$id); }

    private function persist(?int $id): void
    {
        $res = UserService::save($this->role, $id, $_POST, $_FILES, auth_user());
        if (!$res['ok']) {
            foreach ($res['errors'] as $e) { flash('danger', $e); }
            Session::flashOld($_POST);
            redirect($id ? "{$this->base}/$id/edit" : "{$this->base}/create");
        }
        flash('success', $id ? 'Saved.' : 'Created.');
        redirect("{$this->base}/{$res['id']}");
    }

    public function show(string $id): void
    {
        $u = $this->managed((int)$id); $uid = (int)$u['id'];
        $data = $this->ctx() + ['u' => $u, 'socials' => UserService::socials($uid), 'docs' => UserService::documents($uid), 'title' => rtrim($this->label, 's') . ' Details', 'canEdit' => $this->canEdit($u)];
        if ($this->role === 'instructor') {
            $data['courses'] = Database::fetchAll("SELECT id, title, publish_status, approval_status FROM courses WHERE instructor_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 20", [$uid]);
            $data['studentCount'] = (int)Database::fetchValue("SELECT COUNT(DISTINCT e.student_id) FROM course_enrollments e JOIN courses c ON c.id = e.course_id WHERE c.instructor_id = ?", [$uid]);
        } else {
            $data['enrollments'] = Database::fetchAll(
                "SELECT c.title, e.source, e.status, e.enrolled_at, COALESCE(sp.progress_percent, 0) AS progress, COALESCE(sp.status, 'not_started') AS progress_status
                 FROM course_enrollments e JOIN courses c ON c.id = e.course_id
                 LEFT JOIN student_course_progress sp ON sp.course_id = e.course_id AND sp.student_id = e.student_id
                 WHERE e.student_id = ? ORDER BY e.enrolled_at DESC", [$uid]);
            $data['subscriptions'] = Database::fetchAll("SELECT p.name, s.starts_at, s.expires_at, s.status FROM student_subscriptions s JOIN subscription_plans p ON p.id = s.plan_id WHERE s.student_id = ? ORDER BY s.id DESC", [$uid]);
            $data['certificates'] = Database::fetchAll("SELECT c.certificate_no, c.issued_at, co.title FROM certificates c JOIN courses co ON co.id = c.course_id WHERE c.student_id = ?", [$uid]);
        }
        $this->view('shared/users/show', $data);
    }

    // ---- admin-only actions (routes registered only for admin controllers) ----
    private function guardSelf(int $id): void
    {
        if ($id === Auth::id()) { flash('danger', 'You cannot change your own account here.'); redirect($this->base); }
    }

    public function status(string $id): void
    {
        $u = $this->managed((int)$id); $this->guardSelf((int)$u['id']);
        $new = $_POST['status'] ?? '';
        if (!in_array($new, ['active', 'inactive', 'suspended'], true)) { abort_request(422, 'Invalid status.'); }
        Database::execute("UPDATE users SET status = ? WHERE id = ?", [$new, $u['id']]);
        ActivityLog::log("user.status.$new", 'user', (int)$u['id'], $u['email']);
        flash('success', 'Status changed to ' . $new . '.');
        redirect($_POST['return'] === 'show' ? "{$this->base}/{$u['id']}" : $this->base);
    }

    public function review(string $id): void      // approve | reject (instructors)
    {
        $u = $this->managed((int)$id);
        $decision = $_POST['decision'] ?? '';
        if ($this->role !== 'instructor' || !in_array($decision, ['approved', 'rejected'], true)) { abort_request(422, 'Invalid request.'); }
        Database::execute("UPDATE users SET approval_status = ?, approved_by = ?, approved_at = NOW() WHERE id = ?", [$decision, Auth::id(), $u['id']]);
        Database::execute("INSERT INTO notifications (user_id, type, title, body) VALUES (?,?,?,?)",
            [$u['id'], "account_$decision", $decision === 'approved' ? 'Your instructor account was approved' : 'Your instructor registration was not approved',
             $decision === 'approved' ? 'You can now log in and create courses.' : 'Contact support if you think this is a mistake.']);
        ActivityLog::log("instructor.$decision", 'user', (int)$u['id'], $u['email']);
        flash('success', 'Instructor ' . $decision . '.');
        redirect($_POST['return'] === 'show' ? "{$this->base}/{$u['id']}" : $this->base . '?approval=pending');
    }

    public function delete(string $id): void
    {
        $u = $this->managed((int)$id); $this->guardSelf((int)$u['id']);
        if ($this->role === 'instructor' && ($n = (int)Database::fetchValue("SELECT COUNT(*) FROM courses WHERE instructor_id = ? AND deleted_at IS NULL", [$u['id']]))) {
            flash('danger', "This instructor owns $n course(s). Reassign or delete the courses first."); redirect($this->base);
        }
        UserService::softDelete((int)$u['id']);
        ActivityLog::log("user.delete.{$this->role}", 'user', (int)$u['id'], $u['email']);
        flash('success', 'Deleted.');
        redirect($this->base);
    }

    public function bulk(): void
    {
        $action = $_POST['action'] ?? '';
        $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($i) => $i > 0));
        $allowed = ['activate', 'deactivate', 'delete'] + ($this->role === 'instructor' ? [3 => 'approve', 4 => 'reject'] : []);
        if (!$ids || !in_array($action, $allowed, true)) { flash('warning', 'Select rows and an action.'); redirect($this->base); }
        $done = 0; $skipped = 0;
        foreach ($ids as $id) {
            $u = UserService::find($this->role, $id);
            if (!$u || $id === Auth::id()) { $skipped++; continue; }
            switch ($action) {
                case 'activate':   Database::execute("UPDATE users SET status='active' WHERE id=?", [$id]); break;
                case 'deactivate': Database::execute("UPDATE users SET status='inactive' WHERE id=?", [$id]); break;
                case 'approve': case 'reject':
                    Database::execute("UPDATE users SET approval_status=?, approved_by=?, approved_at=NOW() WHERE id=?", [$action === 'approve' ? 'approved' : 'rejected', Auth::id(), $id]); break;
                case 'delete':
                    if ($this->role === 'instructor' && Database::fetchValue("SELECT 1 FROM courses WHERE instructor_id=? AND deleted_at IS NULL LIMIT 1", [$id])) { $skipped++; continue 2; }
                    UserService::softDelete($id); break;
            }
            ActivityLog::log("user.bulk_$action.{$this->role}", 'user', $id); $done++;
        }
        flash($done ? 'success' : 'warning', "$done updated" . ($skipped ? ", $skipped skipped." : '.'));
        redirect($this->base);
    }
}
