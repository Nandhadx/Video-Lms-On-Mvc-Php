<?php
declare(strict_types=1);
namespace App\Controllers\Shared;

use App\Services\{ActivityLog, CourseService, FaceService, LessonService, ListingService, Settings, TimeFormat, UserService};
use Core\{Auth, Controller, Database, Session};

/** /admin/courses and /instructor/courses. Instructors only touch their own courses. */
final class CourseController extends Controller
{
    private function isInstructor(): bool { return Auth::role() === 'instructor'; }

    private function owned(int $id): array
    {
        $c = CourseService::find($id);
        if (!$c || ($this->isInstructor() && (int)$c['instructor_id'] !== Auth::id())) { abort_request(404, 'Course not found.'); }
        return $c;
    }

    public function index(): void
    {
        $where = ['c.deleted_at IS NULL']; $p = [];
        if ($this->isInstructor()) { $where[] = 'c.instructor_id = ?'; $p[] = Auth::id(); }
        elseif ((int)($_GET['instructor'] ?? 0) > 0) { $where[] = 'c.instructor_id = ?'; $p[] = (int)$_GET['instructor']; }
        if (($s = trim((string)($_GET['q'] ?? ''))) !== '') { $where[] = '(c.title LIKE ? OR c.slug LIKE ?)'; $l = ListingService::like($s); array_push($p, $l, $l); }
        if ((int)($_GET['category'] ?? 0) > 0) { $where[] = '(c.category_id = ? OR c.category_id IN (SELECT id FROM course_categories WHERE parent_id = ?))'; array_push($p, (int)$_GET['category'], (int)$_GET['category']); }
        if (in_array($_GET['level'] ?? '', CourseService::LEVELS, true)) { $where[] = 'c.level = ?'; $p[] = $_GET['level']; }
        if (in_array($_GET['price'] ?? '', ['free', 'paid'], true)) { $where[] = 'c.is_free = ?'; $p[] = $_GET['price'] === 'free' ? 1 : 0; }
        if (in_array($_GET['approval'] ?? '', ['draft', 'pending', 'approved', 'rejected', 'changes_requested'], true)) { $where[] = 'c.approval_status = ?'; $p[] = $_GET['approval']; }
        if (in_array($_GET['publish'] ?? '', ['published', 'unpublished'], true)) { $where[] = 'c.publish_status = ?'; $p[] = $_GET['publish']; }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '')) { $where[] = 'DATE(c.created_at) >= ?'; $p[] = $_GET['from']; }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? ''))   { $where[] = 'DATE(c.created_at) <= ?'; $p[] = $_GET['to']; }
        $order = ListingService::orderBy(['title' => 'c.title', 'price' => 'c.price', 'approval' => 'c.approval_status', 'publish' => 'c.publish_status', 'created' => 'c.created_at'], $_GET['sort'] ?? null, $_GET['dir'] ?? null, 'created');
        $list = ListingService::paginate(
            "c.id, c.title, c.slug, c.level, c.is_free, c.price, c.discount_price, c.approval_status, c.publish_status, c.is_featured, c.created_at, c.featured_image,
             cat.name AS category_name, CONCAT(pr.first_name,' ',pr.last_name) AS instructor_name,
             (SELECT COUNT(*) FROM course_lessons cl WHERE cl.course_id = c.id) AS lesson_count,
             (SELECT COUNT(*) FROM course_enrollments e WHERE e.course_id = c.id AND e.status='active') AS enrollment_count",
            "courses c LEFT JOIN course_categories cat ON cat.id = c.category_id LEFT JOIN user_profiles pr ON pr.user_id = c.instructor_id",
            $where, $p, $order . ', c.id DESC', (int)($_GET['page'] ?? 1), 10);
        $this->view('shared/courses/index', $list + [
            'title' => 'Courses', 'prefix' => role_prefix(), 'categories' => CourseService::categoryOptions(),
            'instructors' => $this->isInstructor() ? [] : Database::fetchAll("SELECT u.id, CONCAT(p.first_name,' ',p.last_name) AS name FROM users u JOIN roles r ON r.id=u.role_id JOIN user_profiles p ON p.user_id=u.id WHERE r.slug='instructor' AND u.deleted_at IS NULL ORDER BY p.first_name"),
        ]);
    }

    private function formData(?array $c): array
    {
        $isAdmin = Auth::role() === 'admin';
        return [
            'c' => $c, 'curriculum' => $c ? CourseService::curriculum((int)$c['id']) : [], 'categories' => CourseService::categoryOptions(),
            'prefix' => role_prefix(), 'title' => $c ? 'Edit Course' : 'Add Course', 'select2' => true, 'scripts' => ['js/course-form.js'],
            'instructors' => $isAdmin ? Database::fetchAll("SELECT u.id, CONCAT(p.first_name,' ',p.last_name) AS name FROM users u JOIN roles r ON r.id=u.role_id JOIN user_profiles p ON p.user_id=u.id WHERE r.slug='instructor' AND u.approval_status='approved' AND u.status='active' AND u.deleted_at IS NULL ORDER BY p.first_name") : [],
            'face' => ($isAdmin && $c) ? FaceService::courseSettings((int)$c['id']) : null,
            'faceGlobal' => $isAdmin ? FaceService::globalSettings() : null,
            'paidAllowed' => $isAdmin || Settings::get('allow_instructor_paid_courses', '1') === '1',
        ];
    }

    public function create(): void { $this->view('shared/courses/form', $this->formData(null)); }
    public function edit(string $id): void { $this->view('shared/courses/form', $this->formData($this->owned((int)$id))); }
    public function store(): void { $this->persist(null); }
    public function update(string $id): void { $this->owned((int)$id); $this->persist((int)$id); }

    private function persist(?int $id): void
    {
        $res = CourseService::save($id, $_POST, $_FILES, auth_user());
        $prefix = role_prefix();
        if (!$res['ok']) {
            foreach ($res['errors'] as $e) { flash('danger', $e); }
            Session::flashOld($_POST);
            redirect($id ? "$prefix/courses/$id/edit" : "$prefix/courses/create");
        }
        if (Auth::role() === 'admin' && isset($_POST['face_form'])) {
            try {
                $faceErrors = FaceService::saveCourseSettings((int)$res['id'], $_POST);
            } catch (\Throwable $e) {
                error_log('Face settings save failed: ' . $e->getMessage());
                $faceErrors = ['Face verification settings could not be saved. Has migration 005_face_verification.sql been applied?'];
            }
            foreach ($faceErrors as $fe) { flash('warning', 'Face verification: ' . $fe); }
        }
        flash('success', $id ? 'Course saved.' : 'Course created.');
        if ($res['notice']) { flash('info', $res['notice']); }
        redirect("$prefix/courses/{$res['id']}");
    }

    public function show(string $id): void
    {
        $c = $this->owned((int)$id);
        $instr = Database::fetchOne("SELECT CONCAT(first_name,' ',last_name) AS name, qualification, bio FROM user_profiles WHERE user_id = ?", [$c['instructor_id']]);
        $cat = $c['category_id'] ? Database::fetchValue("SELECT name FROM course_categories WHERE id = ?", [$c['category_id']]) : null;
        $enrollments = Database::fetchAll(
            "SELECT e.id, e.status, e.source, e.enrolled_at, CONCAT(p.first_name,' ',p.last_name) AS name, u.email, COALESCE(sp.progress_percent,0) AS progress
             FROM course_enrollments e JOIN users u ON u.id = e.student_id JOIN user_profiles p ON p.user_id = u.id
             LEFT JOIN student_course_progress sp ON sp.student_id = e.student_id AND sp.course_id = e.course_id
             WHERE e.course_id = ? ORDER BY e.enrolled_at DESC LIMIT 15", [$c['id']]);
        $this->view('shared/courses/show', [
            'title' => 'Course Details', 'c' => $c, 'curriculum' => CourseService::curriculum((int)$c['id']), 'instructor' => $instr, 'category' => $cat,
            'prefix' => role_prefix(), 'enrollments' => $enrollments, 'select2' => true, 'scripts' => ['js/course-enroll.js'],
            'enrollTotal' => (int)Database::fetchValue("SELECT COUNT(*) FROM course_enrollments WHERE course_id = ? AND status='active'", [$c['id']]),
        ]);
    }

    public function workflow(string $id): void
    {
        $c = $this->owned((int)$id);
        $res = CourseService::transition((int)$c['id'], (string)($_POST['action'] ?? ''), auth_user(), $_POST['note'] ?? null);
        flash($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Course updated.' : $res['error']);
        redirect(role_prefix() . "/courses/{$c['id']}");
    }

    public function delete(string $id): void
    {
        $c = $this->owned((int)$id);
        if ($n = (int)Database::fetchValue("SELECT COUNT(*) FROM course_enrollments WHERE course_id = ?", [$c['id']])) {
            flash('danger', "This course has $n enrollment(s) and can't be deleted. Unpublish it instead."); redirect(role_prefix() . '/courses');
        }
        if ($n = (int)Database::fetchValue("SELECT COUNT(*) FROM payments WHERE course_id = ? AND status = 'pending'", [$c['id']])) {
            flash('danger', "This course has $n pending purchase(s). Resolve them before deleting it."); redirect(role_prefix() . '/courses');
        }
        Database::execute("UPDATE courses SET deleted_at = NOW(), publish_status = 'unpublished' WHERE id = ?", [$c['id']]);
        ActivityLog::log('course.delete', 'course', (int)$c['id'], $c['title']);
        flash('success', 'Course deleted.'); redirect(role_prefix() . '/courses');
    }

    public function bulk(): void
    {
        $action = $_POST['action'] ?? '';
        $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($i) => $i > 0));
        $back = role_prefix() . '/courses';
        $allowed = $this->isInstructor() ? ['delete'] : ['publish', 'unpublish', 'delete'];
        if (!$ids || !in_array($action, $allowed, true)) { flash('warning', 'Select courses and an action.'); redirect($back); }
        $done = 0; $skipped = 0;
        foreach ($ids as $id) {
            $c = CourseService::find($id);
            if (!$c || ($this->isInstructor() && (int)$c['instructor_id'] !== Auth::id())) { $skipped++; continue; }
            if ($action === 'delete') {
                if (Database::fetchValue("SELECT 1 FROM course_enrollments WHERE course_id = ? LIMIT 1", [$id])
                    || Database::fetchValue("SELECT 1 FROM payments WHERE course_id = ? AND status = 'pending' LIMIT 1", [$id])) {
                    $skipped++; continue;
                }
                Database::execute("UPDATE courses SET deleted_at = NOW(), publish_status='unpublished' WHERE id = ?", [$id]); ActivityLog::log('course.delete', 'course', $id, $c['title']); $done++;
            } else {
                $r = CourseService::transition($id, $action, auth_user()); $r['ok'] ? $done++ : $skipped++;
            }
        }
        flash($done ? 'success' : 'warning', "$done course(s) updated" . ($skipped ? ", $skipped skipped (not allowed, not approved, or has enrollments)." : '.'));
        redirect($back);
    }

    // ---------------- AJAX ----------------
    public function searchLessons(): void
    {
        $term = trim((string)($_GET['q'] ?? '')); $page = max(1, (int)($_GET['page'] ?? 1)); $per = 20;
        $where = ['l.deleted_at IS NULL']; $p = [];
        if ($this->isInstructor()) { $where[] = "(l.created_by = ? OR (r.slug = 'admin' AND l.status = 'published'))"; $p[] = Auth::id(); }
        if ($term !== '') { $where[] = 'l.title LIKE ?'; $p[] = ListingService::like($term); }
        $rows = Database::fetchAll("SELECT l.id, l.title, l.status, l.video_duration_seconds FROM lessons l JOIN users u ON u.id = l.created_by JOIN roles r ON r.id = u.role_id
            WHERE " . implode(' AND ', $where) . " ORDER BY l.title LIMIT " . ($per + 1) . " OFFSET " . (($page - 1) * $per), $p);
        $more = count($rows) > $per; $rows = array_slice($rows, 0, $per);
        json_response(['results' => array_map(fn($r) => ['id' => (int)$r['id'], 'text' => $r['title'], 'status' => $r['status'], 'duration' => TimeFormat::format((int)$r['video_duration_seconds'])], $rows), 'pagination' => ['more' => $more]]);
    }

    /** Create a draft lesson without leaving the course page. */
    public function quickLesson(): void
    {
        $in = ['title' => $_POST['title'] ?? '', 'video_url' => $_POST['video_url'] ?? '', 'duration' => $_POST['duration'] ?? '', 'level' => 'beginner', 'status' => 'draft',
               'short_description' => '', 'description' => '', 'learning_notes' => '', 'min_watch_percent' => 90, 'timeline' => []];
        $res = LessonService::save(null, $in, [], auth_user());
        if (!$res['ok']) { json_response(['success' => false, 'errors' => $res['errors']], 422); }
        $l = LessonService::find((int)$res['id']);
        json_response(['success' => true, 'lesson' => ['id' => (int)$l['id'], 'title' => $l['title'], 'status' => $l['status'], 'duration' => TimeFormat::format((int)$l['video_duration_seconds'])]]);
    }

    public function searchStudents(): void
    {
        $term = trim((string)($_GET['q'] ?? '')); $page = max(1, (int)($_GET['page'] ?? 1)); $per = 20;
        $where = ["r.slug = 'student'", "u.status = 'active'", 'u.deleted_at IS NULL']; $p = [];
        if ($this->isInstructor()) { $where[] = UserService::instructorScope((int)Auth::id(), $p); }
        if ($term !== '') { $where[] = "(CONCAT(pr.first_name,' ',pr.last_name) LIKE ? OR u.email LIKE ?)"; $l = ListingService::like($term); array_push($p, $l, $l); }
        $rows = Database::fetchAll("SELECT u.id, CONCAT(pr.first_name,' ',pr.last_name) AS name, u.email FROM users u JOIN roles r ON r.id = u.role_id JOIN user_profiles pr ON pr.user_id = u.id
            WHERE " . implode(' AND ', $where) . " ORDER BY pr.first_name LIMIT " . ($per + 1) . " OFFSET " . (($page - 1) * $per), $p);
        $more = count($rows) > $per; $rows = array_slice($rows, 0, $per);
        json_response(['results' => array_map(fn($r) => ['id' => (int)$r['id'], 'text' => $r['name'] . ' (' . $r['email'] . ')'], $rows), 'pagination' => ['more' => $more]]);
    }

    public function enroll(string $id): void
    {
        $c = $this->owned((int)$id);
        $res = CourseService::enroll((int)$c['id'], (int)($_POST['student_id'] ?? 0), auth_user());
        flash($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Student enrolled.' : $res['error']);
        redirect(role_prefix() . "/courses/{$c['id']}");
    }

    public function unenroll(string $id, string $enrollmentId): void
    {
        $c = $this->owned((int)$id);
        $n = Database::execute("UPDATE course_enrollments SET status = 'cancelled' WHERE id = ? AND course_id = ? AND status = 'active'", [(int)$enrollmentId, $c['id']]);
        if ($n) { ActivityLog::log('course.unenroll', 'course', (int)$c['id'], "enrollment $enrollmentId"); }
        flash($n ? 'success' : 'warning', $n ? 'Enrollment cancelled.' : 'Nothing to cancel.');
        redirect(role_prefix() . "/courses/{$c['id']}");
    }
}
