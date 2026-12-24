<?php
declare(strict_types=1);
namespace App\Controllers\Shared;

use App\Services\{ActivityLog, ListingService, QuestionService, Settings, Uploader};
use App\Services\Questions\QuestionTypeRegistry;
use Core\{Auth, Controller, Database, Session};

/** Used by both /admin/questions and /instructor/questions. Instructors only ever see/modify their own rows. */
final class QuestionController extends Controller
{
    private function isInstructor(): bool { return Auth::role() === 'instructor'; }

    private function owned(int $id): array
    {
        $q = QuestionService::find($id);
        if (!$q || ($this->isInstructor() && (int)$q['created_by'] !== Auth::id())) { abort_request(404, 'Question not found.'); }
        return $q;
    }

    public function index(): void
    {
        $where = ['q.deleted_at IS NULL']; $p = [];
        if ($this->isInstructor()) { $where[] = 'q.created_by = ?'; $p[] = Auth::id(); }
        if (($s = trim((string)($_GET['q'] ?? ''))) !== '') { $where[] = 'q.title LIKE ?'; $p[] = ListingService::like($s); }
        if (in_array($_GET['difficulty'] ?? '', QuestionService::DIFFICULTIES, true)) { $where[] = 'q.difficulty = ?'; $p[] = $_GET['difficulty']; }
        if (in_array($_GET['status'] ?? '', ['draft', 'published'], true)) { $where[] = 'q.status = ?'; $p[] = $_GET['status']; }
        if ((int)($_GET['type'] ?? 0) > 0)     { $where[] = 'q.type_id = ?';     $p[] = (int)$_GET['type']; }
        if ((int)($_GET['category'] ?? 0) > 0) { $where[] = 'q.category_id = ?'; $p[] = (int)$_GET['category']; }

        $order = ListingService::orderBy([
            'title' => 'q.title', 'difficulty' => "FIELD(q.difficulty,'low','medium','high','critical')",
            'status' => 'q.status', 'type' => 't.name', 'created' => 'q.created_at',
        ], $_GET['sort'] ?? null, $_GET['dir'] ?? null, 'created');

        $list = ListingService::paginate(
            "q.id, q.title, q.difficulty, q.status, q.created_at, t.name AS type_name, c.name AS category_name,
             CONCAT(pr.first_name,' ',pr.last_name) AS creator, (SELECT COUNT(*) FROM lesson_questions lq WHERE lq.question_id = q.id) AS usage_count",
            "questions q JOIN question_types t ON t.id = q.type_id LEFT JOIN question_categories c ON c.id = q.category_id LEFT JOIN user_profiles pr ON pr.user_id = q.created_by",
            $where, $p, $order . ', q.id DESC', (int)($_GET['page'] ?? 1), 10);

        $this->view('shared/questions/index', $list + [
            'title' => 'Question Bank', 'types' => QuestionService::implementedTypes(),
            'categories' => Database::fetchAll("SELECT id, name FROM question_categories WHERE status='active' ORDER BY name"),
            'prefix' => role_prefix(), 'canPublish' => !($this->isInstructor() && Settings::get('instructor_questions_need_approval', '0') === '1'),
        ]);
    }

    private function formData(?array $q, array $extra = []): array
    {
        $caps = [];
        foreach (QuestionTypeRegistry::slugs() as $slug) { $caps[$slug] = QuestionTypeRegistry::for($slug)->capabilities(); }
        $load = $q ? QuestionTypeRegistry::for($q['type_slug'])->load((int)$q['id']) : ['options' => [], 'hotspots' => [], 'pieces' => [], 'draw' => null];
        return $extra + [
            'q' => $q,
            'options'  => $load['options']  ?? [],
            'hotspots' => $load['hotspots'] ?? [],
            'pieces'   => $load['pieces']   ?? [],
            'draw'     => $load['draw']     ?? null,
            'types' => QuestionService::implementedTypes(),
            'caps'  => $caps,
            'categories' => Database::fetchAll("SELECT id, name FROM question_categories WHERE status='active' ORDER BY name"),
            'prefix' => role_prefix(),
            'title'  => $q ? 'Edit Question' : 'Add Question',
        ];
    }

    public function create(): void { $this->view('shared/questions/form', $this->formData(null)); }

    public function edit(string $id): void { $this->view('shared/questions/form', $this->formData($this->owned((int)$id))); }

    public function store(): void { $this->persist(null); }

    public function update(string $id): void { $this->owned((int)$id); $this->persist((int)$id); }

    private function persist(?int $id): void
    {
        $res = QuestionService::save($id, $_POST, $_FILES, auth_user());
        $prefix = role_prefix();
        if (!$res['ok']) {
            foreach ($res['errors'] as $e) { flash('danger', $e); }
            Session::flashOld($_POST);
            redirect($id ? "$prefix/questions/$id/edit" : "$prefix/questions/create");
        }
        flash('success', $id ? 'Question updated.' : 'Question created.');
        if ($res['status_forced']) { flash('info', 'Saved as draft: an administrator must publish your questions.'); }
        redirect("$prefix/questions");
    }

    public function preview(string $id): void
    {
        $q = $this->owned((int)$id);
        $data = QuestionTypeRegistry::for($q['type_slug'])->load((int)$q['id']);
        $this->view('shared/questions/preview', [
            'title'    => 'Question Preview',
            'q'        => $q,
            'options'  => $data['options']  ?? [],
            'hotspots' => $data['hotspots'] ?? [],
            'pieces'   => $data['pieces']   ?? [],
            'draw'     => $data['draw']     ?? null,
            'prefix'   => role_prefix(),
        ]);
    }

    public function delete(string $id): void
    {
        $q = $this->owned((int)$id);
        if ($n = QuestionService::inUse((int)$q['id'])) {
            flash('danger', "This question is used in $n lesson timeline(s). Remove it from those lessons first.");
            redirect(role_prefix() . '/questions');
        }
        Database::execute("UPDATE questions SET deleted_at = NOW() WHERE id = ?", [$q['id']]);
        ActivityLog::log('question.delete', 'question', (int)$q['id'], $q['title']);
        flash('success', 'Question deleted.');
        redirect(role_prefix() . '/questions');
    }

    public function bulk(): void
    {
        $action = $_POST['action'] ?? '';
        $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($i) => $i > 0));
        if (!$ids || !in_array($action, ['publish', 'draft', 'delete'], true)) { flash('warning', 'Select questions and an action.'); redirect(role_prefix() . '/questions'); }
        if ($action === 'publish' && $this->isInstructor() && Settings::get('instructor_questions_need_approval', '0') === '1') {
            flash('danger', 'Your questions must be published by an administrator.'); redirect(role_prefix() . '/questions');
        }

        $done = 0; $skipped = 0;
        foreach ($ids as $id) {
            $q = QuestionService::find($id);
            if (!$q || ($this->isInstructor() && (int)$q['created_by'] !== Auth::id())) { $skipped++; continue; }
            if ($action === 'delete') {
                if (QuestionService::inUse($id)) { $skipped++; continue; }
                Database::execute("UPDATE questions SET deleted_at = NOW() WHERE id = ?", [$id]);
            } else {
                Database::execute("UPDATE questions SET status = ? WHERE id = ?", [$action === 'publish' ? 'published' : 'draft', $id]);
            }
            ActivityLog::log("question.bulk_$action", 'question', $id);
            $done++;
        }
        flash($done ? 'success' : 'warning', "$done question(s) updated" . ($skipped ? ", $skipped skipped (not allowed or in use)." : '.'));
        redirect(role_prefix() . '/questions');
    }
}
