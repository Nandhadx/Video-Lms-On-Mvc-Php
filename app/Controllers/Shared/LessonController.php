<?php
declare(strict_types=1);
namespace App\Controllers\Shared;

use App\Services\{ActivityLog, LessonService, ListingService, Settings, VideoService};
use Core\{Auth, Controller, Database, Session};

/** Shared by /admin/lessons and /instructor/lessons. Instructors only touch lessons they created. */
final class LessonController extends Controller
{
    private function isInstructor(): bool { return Auth::role() === 'instructor'; }

    private function owned(int $id): array
    {
        $l = LessonService::find($id);
        if (!$l || ($this->isInstructor() && (int)$l['created_by'] !== Auth::id())) { abort_request(404, 'Lesson not found.'); }
        return $l;
    }

    private function needsApproval(): bool { return $this->isInstructor() && Settings::get('instructor_lessons_need_approval', '0') === '1'; }

    public function index(): void
    {
        $where = ['l.deleted_at IS NULL']; $p = [];
        if ($this->isInstructor()) { $where[] = 'l.created_by = ?'; $p[] = Auth::id(); }
        if (($s = trim((string)($_GET['q'] ?? ''))) !== '') { $where[] = 'l.title LIKE ?'; $p[] = ListingService::like($s); }
        if (in_array($_GET['status'] ?? '', ['draft', 'published'], true)) { $where[] = 'l.status = ?'; $p[] = $_GET['status']; }
        if (in_array($_GET['level'] ?? '', LessonService::LEVELS, true))   { $where[] = 'l.level = ?';  $p[] = $_GET['level']; }
        if (in_array($_GET['provider'] ?? '', VideoService::PROVIDERS, true)) { $where[] = 'l.video_provider = ?'; $p[] = $_GET['provider']; }
        if ((int)($_GET['category'] ?? 0) > 0) { $where[] = 'l.category_id = ?'; $p[] = (int)$_GET['category']; }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '')) { $where[] = 'DATE(l.created_at) >= ?'; $p[] = $_GET['from']; }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? ''))   { $where[] = 'DATE(l.created_at) <= ?'; $p[] = $_GET['to']; }

        $order = ListingService::orderBy(['title' => 'l.title', 'status' => 'l.status', 'level' => 'l.level', 'duration' => 'l.video_duration_seconds', 'created' => 'l.created_at'],
            $_GET['sort'] ?? null, $_GET['dir'] ?? null, 'created');
        $list = ListingService::paginate(
            "l.id, l.title, l.status, l.level, l.video_provider, l.video_duration_seconds, l.is_free_preview, l.created_at, c.name AS category_name,
             CONCAT(pr.first_name,' ',pr.last_name) AS creator,
             (SELECT COUNT(*) FROM lesson_questions lq WHERE lq.lesson_id = l.id AND lq.is_active = 1) AS question_count,
             (SELECT COUNT(*) FROM course_lessons cl WHERE cl.lesson_id = l.id) AS course_count",
            "lessons l LEFT JOIN lesson_categories c ON c.id = l.category_id LEFT JOIN user_profiles pr ON pr.user_id = l.created_by",
            $where, $p, $order . ', l.id DESC', (int)($_GET['page'] ?? 1), 10);

        $this->view('shared/lessons/index', $list + [
            'title' => 'Lessons', 'prefix' => role_prefix(), 'canPublish' => !$this->needsApproval(),
            'categories' => Database::fetchAll("SELECT id, name FROM lesson_categories WHERE status='active' ORDER BY name"),
        ]);
    }

    private function formData(?array $l): array
    {
        return [
            'l' => $l, 'timeline' => $l ? LessonService::timeline((int)$l['id']) : [],
            'categories' => Database::fetchAll("SELECT id, name FROM lesson_categories WHERE status='active' ORDER BY name"),
            'prefix' => role_prefix(), 'title' => $l ? 'Edit Lesson' : 'Add Lesson',
            'scripts' => ['js/lesson-form.js'], 'select2' => true,
            'providers' => VideoService::allowedProviders(),
        ];
    }

    public function create(): void { $this->view('shared/lessons/form', $this->formData(null)); }
    public function edit(string $id): void { $this->view('shared/lessons/form', $this->formData($this->owned((int)$id))); }
    public function store(): void { $this->persist(null); }
    public function update(string $id): void { $this->owned((int)$id); $this->persist((int)$id); }

    private function persist(?int $id): void
    {
        $res = LessonService::save($id, $_POST, $_FILES, auth_user());
        $prefix = role_prefix();
        if (!$res['ok']) {
            foreach ($res['errors'] as $e) { flash('danger', $e); }
            Session::flashOld($_POST);
            redirect($id ? "$prefix/lessons/$id/edit" : "$prefix/lessons/create");
        }
        flash('success', $id ? 'Lesson updated.' : 'Lesson created.');
        if ($res['status_forced']) { flash('info', 'Saved as draft: an administrator must publish your lessons.'); }
        if ($res['deactivated']) { flash('warning', "{$res['deactivated']} timeline question(s) already answered by students were deactivated instead of deleted."); }
        redirect("$prefix/lessons/{$res['id']}");
    }

    public function show(string $id): void
    {
        $l = $this->owned((int)$id);
        $cat = $l['category_id'] ? Database::fetchValue("SELECT name FROM lesson_categories WHERE id = ?", [$l['category_id']]) : null;
        $player = VideoService::playerConfig($l['video_provider'], $l['video_external_id'], $l['video_url']);
        if ($player['type'] === 'video' && VideoService::isProtected((string)$l['video_url'])) { $player['src'] = url(role_prefix() . '/lessons/' . (int)$l['id'] . '/stream'); }
        $this->view('shared/lessons/show', [
            'title' => 'Lesson Details', 'l' => $l, 'timeline' => LessonService::timeline((int)$l['id']), 'category' => $cat, 'prefix' => role_prefix(),
            'player' => $player,
            'videojs' => $player['type'] === 'video',
            'courses' => Database::fetchAll("SELECT c.id, c.title FROM course_lessons cl JOIN courses c ON c.id = cl.course_id WHERE cl.lesson_id = ?", [$l['id']]),
        ]);
    }

    public function delete(string $id): void
    {
        $l = $this->owned((int)$id);
        if ($n = (int)Database::fetchValue("SELECT COUNT(*) FROM course_lessons WHERE lesson_id = ?", [$l['id']])) {
            flash('danger', "This lesson is part of $n course(s). Remove it from those courses first.");
            redirect(role_prefix() . '/lessons');
        }
        Database::execute("UPDATE lessons SET deleted_at = NOW() WHERE id = ?", [$l['id']]);
        ActivityLog::log('lesson.delete', 'lesson', (int)$l['id'], $l['title']);
        flash('success', 'Lesson deleted.');
        redirect(role_prefix() . '/lessons');
    }

    public function bulk(): void
    {
        $action = $_POST['action'] ?? '';
        $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($i) => $i > 0));
        $back = role_prefix() . '/lessons';
        if (!$ids || !in_array($action, ['publish', 'draft', 'delete'], true)) { flash('warning', 'Select lessons and an action.'); redirect($back); }
        if ($action === 'publish' && $this->needsApproval()) { flash('danger', 'Your lessons must be published by an administrator.'); redirect($back); }
        $done = 0; $skipped = 0;
        foreach ($ids as $id) {
            $l = LessonService::find($id);
            if (!$l || ($this->isInstructor() && (int)$l['created_by'] !== Auth::id())) { $skipped++; continue; }
            if ($action === 'delete') {
                if (Database::fetchValue("SELECT 1 FROM course_lessons WHERE lesson_id = ? LIMIT 1", [$id])) { $skipped++; continue; }
                Database::execute("UPDATE lessons SET deleted_at = NOW() WHERE id = ?", [$id]);
            } else {
                Database::execute("UPDATE lessons SET status = ? WHERE id = ?", [$action === 'publish' ? 'published' : 'draft', $id]);
            }
            ActivityLog::log("lesson.bulk_$action", 'lesson', $id); $done++;
        }
        flash($done ? 'success' : 'warning', "$done lesson(s) updated" . ($skipped ? ", $skipped skipped (not allowed or used in a course)." : '.'));
        redirect($back);
    }

    /** Select2 AJAX source: published questions the current user may attach. */
    public function searchQuestions(): void
    {
        $term = trim((string)($_GET['q'] ?? '')); $page = max(1, (int)($_GET['page'] ?? 1)); $per = 20;
        $where = ["q.deleted_at IS NULL", "q.status = 'published'"]; $p = [];
        if ($this->isInstructor()) { $where[] = "(r.slug = 'admin' OR q.created_by = ?)"; $p[] = Auth::id(); }
        if ($term !== '') { $where[] = 'q.title LIKE ?'; $p[] = ListingService::like($term); }
        if (in_array($_GET['difficulty'] ?? '', ['low', 'medium', 'high', 'critical'], true)) { $where[] = 'q.difficulty = ?'; $p[] = $_GET['difficulty']; }
        $rows = Database::fetchAll(
            "SELECT q.id, q.title, q.difficulty, t.name AS type_name FROM questions q
             JOIN users u ON u.id = q.created_by JOIN roles r ON r.id = u.role_id JOIN question_types t ON t.id = q.type_id
             WHERE " . implode(' AND ', $where) . " ORDER BY q.title LIMIT " . ($per + 1) . " OFFSET " . (($page - 1) * $per), $p);
        $more = count($rows) > $per; $rows = array_slice($rows, 0, $per);
        json_response([
            'results' => array_map(fn($r) => ['id' => (int)$r['id'], 'text' => $r['title'], 'difficulty' => $r['difficulty'], 'type' => $r['type_name']], $rows),
            'pagination' => ['more' => $more],
        ]);
    }
}
