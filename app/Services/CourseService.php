<?php
declare(strict_types=1);
namespace App\Services;

use Core\Database;

final class CourseService
{
    public const LEVELS = ['beginner', 'intermediate', 'advanced'];

    public static function find(int $id): ?array
    {
        return Database::fetchOne("SELECT * FROM courses WHERE id = ? AND deleted_at IS NULL", [$id]);
    }

    public static function curriculum(int $courseId): array
    {
        return Database::fetchAll(
            "SELECT cl.id AS cl_id, cl.lesson_id, cl.section_title, cl.sort_order, cl.is_free_preview, cl.is_required,
                    l.title, l.slug, l.status, l.video_duration_seconds, l.video_provider
             FROM course_lessons cl JOIN lessons l ON l.id = cl.lesson_id
             WHERE cl.course_id = ? AND l.deleted_at IS NULL ORDER BY cl.sort_order, cl.id", [$courseId]);
    }

    /** Categories as "Parent › Child" options (two levels max). */
    public static function categoryOptions(): array
    {
        $out = [];
        $rows = Database::fetchAll("SELECT c.id, c.name, p.name AS parent_name FROM course_categories c LEFT JOIN course_categories p ON p.id = c.parent_id WHERE c.status = 'active' ORDER BY COALESCE(p.name, c.name), c.parent_id IS NOT NULL, c.name");
        foreach ($rows as $r) { $out[] = ['id' => (int)$r['id'], 'label' => $r['parent_name'] ? $r['parent_name'] . ' › ' . $r['name'] : $r['name']]; }
        return $out;
    }

    /** Lessons a user may put in a curriculum: admin = all; instructor = own + admin-created published lessons. */
    public static function lessonAllowed(int $lessonId, array $user): bool
    {
        $sql = "SELECT 1 FROM lessons l JOIN users u ON u.id = l.created_by JOIN roles r ON r.id = u.role_id WHERE l.id = ? AND l.deleted_at IS NULL";
        $p = [$lessonId];
        if ($user['role'] !== 'admin') { $sql .= " AND (l.created_by = ? OR (r.slug = 'admin' AND l.status = 'published'))"; $p[] = $user['id']; }
        return (bool)Database::fetchValue($sql, $p);
    }

    /** @return array{ok:bool,errors:string[],id:?int,notice:?string} */
    public static function save(?int $id, array $in, array $files, array $user): array
    {
        $errors = []; $isAdmin = $user['role'] === 'admin';
        $existing = $id ? self::find($id) : null;

        $title = trim((string)($in['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 200) { $errors[] = 'Course title is required (max 200 characters).'; }

        $slug = strtolower(trim((string)($in['slug'] ?? '')));
        if ($slug === '') { $slug = slugify($title); }
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || strlen($slug) > 200) { $errors[] = 'Slug may contain only lowercase letters, numbers and hyphens.'; }
        elseif (Database::fetchValue("SELECT 1 FROM courses WHERE slug = ? AND id <> ?", [$slug, $id ?? 0])) {
            if (trim((string)($in['slug'] ?? '')) !== '' || $existing) { $errors[] = 'That slug is already used by another course.'; }
            else { $b = $slug; $i = 2; while (Database::fetchValue("SELECT 1 FROM courses WHERE slug = ?", [$slug])) { $slug = $b . '-' . $i++; } }
        }

        $categoryId = (int)($in['category_id'] ?? 0) ?: null;
        if ($categoryId && !Database::fetchValue("SELECT 1 FROM course_categories WHERE id = ? AND status = 'active'", [$categoryId])) { $errors[] = 'Select a valid category.'; }

        if ($isAdmin) {
            $instructorId = (int)($in['instructor_id'] ?? 0);
            $okOwner = $instructorId === (int)$user['id'] || Database::fetchValue(
                "SELECT 1 FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.slug = 'instructor' AND u.approval_status = 'approved' AND u.status = 'active' AND u.deleted_at IS NULL", [$instructorId]);
            if (!$okOwner) { $errors[] = 'Select an approved, active instructor.'; }
        } else { $instructorId = (int)($existing['instructor_id'] ?? $user['id']); }

        $level = in_array($in['level'] ?? '', self::LEVELS, true) ? $in['level'] : null;
        if (!$level) { $errors[] = 'Select a course level.'; }

        $isFree = !empty($in['is_free']) ? 1 : 0;
        $price = 0.0; $discount = null;
        if (!$isFree) {
            if (!$isAdmin && Settings::get('allow_instructor_paid_courses', '1') !== '1') { $errors[] = 'Instructors may only create free courses at the moment.'; }
            $price = filter_var($in['price'] ?? '', FILTER_VALIDATE_FLOAT);
            if ($price === false || $price <= 0 || $price > 9999999.99) { $errors[] = 'Enter a price greater than zero for a paid course.'; $price = 0.0; }
            $d = trim((string)($in['discount_price'] ?? ''));
            if ($d !== '') {
                $discount = filter_var($d, FILTER_VALIDATE_FLOAT);
                if ($discount === false || $discount <= 0 || ($price > 0 && $discount >= $price)) { $errors[] = 'Discount price must be greater than zero and less than the price.'; $discount = null; }
            }
        }

        foreach (['short_description' => 500, 'description' => 30000, 'learning_outcomes' => 5000, 'class_qualification' => 150, 'language' => 40, 'seo_title' => 200, 'seo_description' => 320] as $f => $max) {
            if (mb_strlen((string)($in[$f] ?? '')) > $max) { $errors[] = ucfirst(str_replace('_', ' ', $f)) . " is too long (max $max)."; }
        }

        $feat = $files['featured_image'] ?? null; $thumb = $files['thumbnail'] ?? null;
        if ($e = Uploader::validateImage($feat, 'Featured image')) { $errors[] = $e; }
        if ($e = Uploader::validateImage($thumb, 'Thumbnail')) { $errors[] = $e; }

        // curriculum
        $items = []; $seen = [];
        $rows = $in['curriculum'] ?? [];
        if (is_array($rows)) {
            if (count($rows) > 200) { $errors[] = 'A course can have at most 200 lessons.'; $rows = []; }
            foreach ($rows as $row) {
                if (!is_array($row)) { continue; }
                $lid = (int)($row['lesson_id'] ?? 0);
                if (!$lid || isset($seen[$lid])) { if ($lid) { $errors[] = 'A lesson appears twice in the curriculum.'; } continue; }
                $seen[$lid] = true;
                $attached = $existing && Database::fetchValue("SELECT 1 FROM course_lessons WHERE course_id = ? AND lesson_id = ?", [$existing['id'], $lid]);
                if (!$attached && !self::lessonAllowed($lid, $user)) { $errors[] = 'One of the selected lessons is unavailable to you.'; continue; }
                $sec = trim((string)($row['section_title'] ?? ''));
                if (mb_strlen($sec) > 150) { $errors[] = 'Section titles are limited to 150 characters.'; continue; }
                $items[] = ['lesson_id' => $lid, 'section' => $sec ?: null, 'free' => !empty($row['is_free_preview']) ? 1 : 0, 'req' => !empty($row['is_required']) ? 1 : 0];
            }
        }
        $submit = !empty($in['submit_for_approval']) && !$isAdmin;
        if ($submit && !$items) { $errors[] = 'Add at least one lesson before submitting for approval.'; }
        if ($errors) { return ['ok' => false, 'errors' => $errors, 'id' => $id, 'notice' => null]; }

        $newFiles = []; $oldFiles = [];
        try {
            $cid = Database::transaction(function () use ($existing, $in, $user, $isAdmin, $title, $slug, $categoryId, $instructorId, $level, $isFree, $price, $discount, $feat, $thumb, $items, $submit, &$newFiles, &$oldFiles) {
                $fi = $existing['featured_image'] ?? null; $th = $existing['thumbnail'] ?? null;
                if ($fi && (!empty($in['remove_featured_image']) || Uploader::hasFile($feat))) { $oldFiles[] = $fi; $fi = null; }
                if ($th && (!empty($in['remove_thumbnail']) || Uploader::hasFile($thumb))) { $oldFiles[] = $th; $th = null; }
                if (Uploader::hasFile($feat))  { $fi = Uploader::storeImage($feat, 'courses');  $newFiles[] = $fi; }
                if (Uploader::hasFile($thumb)) { $th = Uploader::storeImage($thumb, 'courses'); $newFiles[] = $th; }
                $featured = $isAdmin ? (empty($in['is_featured']) ? 0 : 1) : (int)($existing['is_featured'] ?? 0);
                $v = [$instructorId, $categoryId, $title, $slug, trim((string)$in['short_description']) ?: null, trim((string)$in['description']) ?: null, $fi, $th, $level,
                      trim((string)$in['class_qualification']) ?: null, $isFree, $price, $discount, trim((string)$in['language']) ?: 'English', $featured,
                      trim((string)$in['learning_outcomes']) ?: null, trim((string)$in['seo_title']) ?: null, trim((string)$in['seo_description']) ?: null];
                if ($existing) {
                    Database::execute("UPDATE courses SET instructor_id=?, category_id=?, title=?, slug=?, short_description=?, description=?, featured_image=?, thumbnail=?, level=?, class_qualification=?, is_free=?, price=?, discount_price=?, language=?, is_featured=?, learning_outcomes=?, seo_title=?, seo_description=? WHERE id=?", [...$v, $existing['id']]);
                    $cid = (int)$existing['id'];
                } else {
                    Database::execute("INSERT INTO courses (instructor_id, category_id, title, slug, short_description, description, featured_image, thumbnail, level, class_qualification, is_free, price, discount_price, language, is_featured, learning_outcomes, seo_title, seo_description, approval_status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)", [...$v, $isAdmin ? 'approved' : 'draft']);
                    $cid = Database::lastId();
                }
                self::syncCurriculum($cid, $items);
                if ($submit) { self::setApproval($cid, 'pending', null); }
                ActivityLog::log($existing ? 'course.update' : 'course.create', 'course', $cid, $title);
                return $cid;
            });
        } catch (\Throwable $e) { foreach ($newFiles as $f) { Uploader::delete($f); } throw $e; }
        foreach ($oldFiles as $f) { Uploader::delete($f); }
        if ($submit) { self::notifyAdmins($cid, $title, $user); }
        return ['ok' => true, 'errors' => [], 'id' => $cid, 'notice' => $submit ? 'Submitted for approval.' : null];
    }

    private static function syncCurriculum(int $cid, array $items): void
    {
        Database::execute("UPDATE course_lessons SET sort_order = sort_order + 100000 WHERE course_id = ?", [$cid]);   // avoid transient clashes
        $keep = [];
        foreach ($items as $i => $it) {
            Database::execute("INSERT INTO course_lessons (course_id, lesson_id, section_title, sort_order, is_free_preview, is_required) VALUES (?,?,?,?,?,?)
                               ON DUPLICATE KEY UPDATE section_title = VALUES(section_title), sort_order = VALUES(sort_order), is_free_preview = VALUES(is_free_preview), is_required = VALUES(is_required)",
                [$cid, $it['lesson_id'], $it['section'], $i + 1, $it['free'], $it['req']]);
            $keep[] = $it['lesson_id'];
        }
        if ($keep) { Database::execute("DELETE FROM course_lessons WHERE course_id = ? AND lesson_id NOT IN (" . implode(',', array_fill(0, count($keep), '?')) . ")", [$cid, ...$keep]); }
        else { Database::execute("DELETE FROM course_lessons WHERE course_id = ?", [$cid]); }
        Database::execute("UPDATE courses SET duration_minutes = CEIL(COALESCE((SELECT SUM(l.video_duration_seconds) FROM course_lessons cl JOIN lessons l ON l.id = cl.lesson_id WHERE cl.course_id = ?), 0) / 60) WHERE id = ?", [$cid, $cid]);
        // keep enrolled students' totals correct
        Database::execute("UPDATE student_course_progress SET total_lessons = (SELECT COUNT(*) FROM course_lessons cl JOIN lessons l ON l.id = cl.lesson_id WHERE cl.course_id = ? AND l.status = 'published' AND cl.is_required = 1) WHERE course_id = ?", [$cid, $cid]);
    }

    private static function setApproval(int $cid, string $status, ?string $note): void
    {
        Database::execute("UPDATE courses SET approval_status = ?, approval_note = ? WHERE id = ?", [$status, $note, $cid]);
    }

    private static function notifyAdmins(int $cid, string $title, array $actor): void
    {
        foreach (Database::fetchAll("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'admin' AND u.deleted_at IS NULL") as $a) {
            Database::execute("INSERT INTO notifications (user_id, type, title, body, link) VALUES (?,?,?,?,?)", [$a['id'], 'course_pending', 'Course awaiting approval', $title, "admin/courses/$cid"]);
        }
    }

    /** Workflow transitions. @return array{ok:bool,error?:string} */
    public static function transition(int $id, string $action, array $user, ?string $note = null): array
    {
        $c = self::find($id);
        if (!$c) { return ['ok' => false, 'error' => 'Course not found.']; }
        $isAdmin = $user['role'] === 'admin'; $note = trim((string)$note) ?: null;
        $count = fn(string $extra = '') => (int)Database::fetchValue("SELECT COUNT(*) FROM course_lessons cl JOIN lessons l ON l.id = cl.lesson_id WHERE cl.course_id = ? AND l.deleted_at IS NULL $extra", [$id]);
        $notify = function (string $type, string $msg) use ($c) {
            Database::execute("INSERT INTO notifications (user_id, type, title, body, link) VALUES (?,?,?,?,?)", [$c['instructor_id'], $type, $msg, $c['title'], "instructor/courses/{$c['id']}"]);
        };

        switch ($action) {
            case 'submit':
                if (!$isAdmin && (int)$c['instructor_id'] !== (int)$user['id']) { return ['ok' => false, 'error' => 'Not allowed.']; }
                if (!in_array($c['approval_status'], ['draft', 'changes_requested', 'rejected'], true)) { return ['ok' => false, 'error' => 'This course cannot be submitted from its current state.']; }
                if ($count() < 1) { return ['ok' => false, 'error' => 'Add at least one lesson before submitting.']; }
                self::setApproval($id, 'pending', null); self::notifyAdmins($id, $c['title'], $user); break;
            case 'approve':
                if (!$isAdmin) { return ['ok' => false, 'error' => 'Not allowed.']; }
                if ($c['approval_status'] === 'approved') { return ['ok' => false, 'error' => 'Already approved.']; }
                self::setApproval($id, 'approved', null); $notify('course_approved', 'Your course was approved'); break;
            case 'reject': case 'request_changes':
                if (!$isAdmin) { return ['ok' => false, 'error' => 'Not allowed.']; }
                if ($note === null) { return ['ok' => false, 'error' => 'Please add a note for the instructor.']; }
                self::setApproval($id, $action === 'reject' ? 'rejected' : 'changes_requested', mb_substr($note, 0, 500));
                Database::execute("UPDATE courses SET publish_status = 'unpublished' WHERE id = ?", [$id]);
                $notify($action === 'reject' ? 'course_rejected' : 'course_changes', $action === 'reject' ? 'Your course was rejected' : 'Changes requested on your course'); break;
            case 'publish':
                if (!$isAdmin) { return ['ok' => false, 'error' => 'Not allowed.']; }
                if ($c['approval_status'] !== 'approved') { return ['ok' => false, 'error' => 'Only approved courses can be published.']; }
                if ($count("AND l.status = 'published'") < 1) { return ['ok' => false, 'error' => 'Publish at least one lesson in the curriculum first.']; }
                Database::execute("UPDATE courses SET publish_status = 'published', published_at = COALESCE(published_at, NOW()) WHERE id = ?", [$id]); $notify('course_published', 'Your course is now published'); break;
            case 'unpublish':
                if (!$isAdmin) { return ['ok' => false, 'error' => 'Not allowed.']; }
                Database::execute("UPDATE courses SET publish_status = 'unpublished' WHERE id = ?", [$id]); break;
            default: return ['ok' => false, 'error' => 'Unknown action.'];
        }
        ActivityLog::log("course.$action", 'course', $id, $c['title']);
        return ['ok' => true];
    }

    /** Assign a student to a course (admin: any; instructor: own course + students in scope). */
    public static function enroll(int $courseId, int $studentId, array $actor): array
    {
        $c = self::find($courseId);
        if (!$c || $c['publish_status'] !== 'published' || $c['approval_status'] !== 'approved') { return ['ok' => false, 'error' => 'Students can only be assigned to published courses.']; }
        if ($actor['role'] !== 'admin' && (int)$c['instructor_id'] !== (int)$actor['id']) { return ['ok' => false, 'error' => 'Not your course.']; }
        $st = Database::fetchOne("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.slug = 'student' AND u.status = 'active' AND u.deleted_at IS NULL", [$studentId]);
        if (!$st) { return ['ok' => false, 'error' => 'Student not found or inactive.']; }
        if ($actor['role'] !== 'admin' && !UserService::instructorCanView((int)$actor['id'], $studentId)) { return ['ok' => false, 'error' => 'That student is outside your scope.']; }

        $row = Database::fetchOne("SELECT id, status FROM course_enrollments WHERE student_id = ? AND course_id = ?", [$studentId, $courseId]);
        if ($row && $row['status'] === 'active') { return ['ok' => false, 'error' => 'Student is already enrolled.']; }
        Database::transaction(function () use ($row, $studentId, $courseId, $actor, $c) {
            if ($row) { Database::execute("UPDATE course_enrollments SET status='active', source=?, assigned_by=? WHERE id=?", [$actor['role'], $actor['id'], $row['id']]); }
            else { Database::execute("INSERT INTO course_enrollments (student_id, course_id, source, assigned_by) VALUES (?,?,?,?)", [$studentId, $courseId, $actor['role'], $actor['id']]); }
            Database::execute("INSERT INTO student_course_progress (student_id, course_id, total_lessons) VALUES (?,?,(SELECT COUNT(*) FROM course_lessons cl JOIN lessons l ON l.id = cl.lesson_id WHERE cl.course_id = ? AND l.status='published' AND cl.is_required = 1))
                               ON DUPLICATE KEY UPDATE total_lessons = VALUES(total_lessons)", [$studentId, $courseId, $courseId]);
            Database::execute("INSERT INTO student_learning_activity (student_id, course_id, activity) VALUES (?,?, 'enrolled')", [$studentId, $courseId]);
            Database::execute("INSERT INTO notifications (user_id, type, title, body, link) VALUES (?,?,?,?,?)", [$studentId, 'enrolled', 'You were enrolled in a course', $c['title'], 'student/courses']);
            ActivityLog::log('course.enroll', 'course', $courseId, "student $studentId");
        });
        return ['ok' => true];
    }

    /**
     * Student self-enrollment for published free courses only.
     * Paid courses must go through payments (Phase 7).
     */
    public static function selfEnrollFree(int $courseId, int $studentId): array
    {
        $c = self::find($courseId);
        if (!$c || $c['publish_status'] !== 'published' || $c['approval_status'] !== 'approved') {
            return ['ok' => false, 'error' => 'Course is not available for enrollment.'];
        }
        if (!(int)$c['is_free']) {
            return ['ok' => false, 'error' => 'This course requires a purchase or subscription.'];
        }
        $row = Database::fetchOne(
            "SELECT id, status FROM course_enrollments WHERE student_id = ? AND course_id = ?",
            [$studentId, $courseId]
        );
        if ($row && $row['status'] === 'active') {
            return ['ok' => false, 'error' => 'You are already enrolled in this course.'];
        }
        Database::transaction(function () use ($row, $studentId, $courseId, $c) {
            if ($row) {
                Database::execute(
                    "UPDATE course_enrollments SET status='active', source='free', assigned_by=NULL WHERE id=?",
                    [$row['id']]
                );
            } else {
                Database::execute(
                    "INSERT INTO course_enrollments (student_id, course_id, source) VALUES (?,?, 'free')",
                    [$studentId, $courseId]
                );
            }
            Database::execute(
                "INSERT INTO student_course_progress (student_id, course_id, total_lessons) VALUES (?,?,(SELECT COUNT(*) FROM course_lessons cl JOIN lessons l ON l.id = cl.lesson_id WHERE cl.course_id = ? AND l.status='published' AND cl.is_required = 1))
                 ON DUPLICATE KEY UPDATE total_lessons = VALUES(total_lessons)",
                [$studentId, $courseId, $courseId]
            );
            Database::execute(
                "INSERT INTO student_learning_activity (student_id, course_id, activity) VALUES (?,?, 'enrolled')",
                [$studentId, $courseId]
            );
            ActivityLog::log('course.self_enroll', 'course', $courseId, "student $studentId");
        });
        return ['ok' => true];
    }
}
