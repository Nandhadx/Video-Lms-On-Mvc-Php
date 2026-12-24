<?php
declare(strict_types=1);
namespace App\Services;

use Core\Database;

final class LessonService
{
    public const LEVELS = ['beginner', 'intermediate', 'advanced'];
    public const DISPLAY_MODES = ['popup', 'fullscreen', 'sidebar'];
    private const MAX_DURATION = 43200;   // 12 h
    private const MAX_TIMELINE = 50;

    public static function find(int $id): ?array
    {
        return Database::fetchOne("SELECT * FROM lessons WHERE id = ? AND deleted_at IS NULL", [$id]);
    }

    public static function timeline(int $lessonId): array
    {
        return Database::fetchAll(
            "SELECT lq.*, q.title AS question_title, q.status AS question_status, q.difficulty,
                    (SELECT COUNT(*) FROM student_question_attempts a WHERE a.lesson_question_id = lq.id) AS attempt_count
             FROM lesson_questions lq JOIN questions q ON q.id = lq.question_id
             WHERE lq.lesson_id = ? ORDER BY lq.timestamp_seconds, lq.id", [$lessonId]);
    }

    private static function questionAllowed(int $qid, array $user): bool
    {
        $sql = "SELECT 1 FROM questions q JOIN users u ON u.id = q.created_by JOIN roles r ON r.id = u.role_id
                WHERE q.id = ? AND q.deleted_at IS NULL AND q.status = 'published'";
        $p = [$qid];
        if ($user['role'] !== 'admin') { $sql .= " AND (r.slug = 'admin' OR q.created_by = ?)"; $p[] = $user['id']; }
        return (bool)Database::fetchValue($sql, $p);
    }

    /** @return array{errors:string[],items:array} */
    public static function validateTimeline(mixed $rows, int $duration, ?int $lessonId, array $user): array
    {
        $errors = []; $items = [];
        if (!is_array($rows)) { return ['errors' => [], 'items' => []]; }
        if (count($rows) > self::MAX_TIMELINE) { return ['errors' => ['A lesson can have at most ' . self::MAX_TIMELINE . ' timeline questions.'], 'items' => []]; }

        $mine = [];
        if ($lessonId) { foreach (Database::fetchAll("SELECT id, question_id FROM lesson_questions WHERE lesson_id = ?", [$lessonId]) as $r) { $mine[(int)$r['id']] = (int)$r['question_id']; } }

        $n = 0; $seenTs = [];
        foreach ($rows as $row) {
            if (!is_array($row)) { continue; }
            $n++;
            $id = (int)($row['id'] ?? 0); $id = isset($mine[$id]) ? $id : 0;
            $qid = (int)($row['question_id'] ?? 0);
            $label = "Timeline item $n";

            $unchanged = $id && $mine[$id] === $qid;
            if (!$qid || !($unchanged ? Database::fetchValue("SELECT 1 FROM questions WHERE id = ? AND deleted_at IS NULL", [$qid]) : self::questionAllowed($qid, $user))) {
                $errors[] = "$label: the selected question is unavailable (it must be published and accessible to you)."; continue;
            }
            $ts = TimeFormat::parse((string)($row['timestamp'] ?? ''));
            if ($ts === null) { $errors[] = "$label: enter a timestamp like 1:30."; continue; }
            if ($duration > 0 && $ts >= $duration) { $errors[] = "$label: timestamp " . TimeFormat::format($ts) . " must be before the video ends (" . TimeFormat::format($duration) . ")."; continue; }

            $active = !empty($row['is_active']) ? 1 : 0;
            if ($active) {
                if (isset($seenTs[$ts])) { $errors[] = "$label: another active question is already at " . TimeFormat::format($ts) . '.'; continue; }
                $seenTs[$ts] = true;
            }
            $mode = in_array($row['display_mode'] ?? '', self::DISPLAY_MODES, true) ? $row['display_mode'] : 'popup';
            $max = (int)($row['max_attempts'] ?? 3);
            if ($max < 0 || $max > 20) { $errors[] = "$label: maximum attempts must be between 0 (unlimited) and 20."; continue; }
            $allowRetry = !empty($row['allow_retry']) ? 1 : 0;
            if (!$allowRetry) { $max = 1; }
            $cf = trim((string)($row['correct_feedback'] ?? '')); $if = trim((string)($row['incorrect_feedback'] ?? ''));
            if (mb_strlen($cf) > 500 || mb_strlen($if) > 500) { $errors[] = "$label: feedback messages are limited to 500 characters."; continue; }

            $items[] = [
                'id' => $id, 'question_id' => $qid, 'ts' => $ts, 'mode' => $mode,
                'mandatory' => !empty($row['is_mandatory']) ? 1 : 0, 'pause' => !empty($row['pause_video']) ? 1 : 0,
                'resume' => !empty($row['resume_after_answer']) ? 1 : 0, 'explain' => !empty($row['show_explanation']) ? 1 : 0,
                'notes' => !empty($row['show_learning_notes']) ? 1 : 0, 'retry' => $allowRetry, 'max' => $max,
                'cf' => $cf ?: null, 'if' => $if ?: null, 'active' => $active,
            ];
        }
        return ['errors' => $errors, 'items' => $items];
    }

    /** @return array{ok:bool,errors:string[],id:?int,status_forced:bool,deactivated:int} */
    public static function save(?int $id, array $in, array $files, array $user): array
    {
        $errors = [];
        $existing = $id ? self::find($id) : null;
        $title = trim((string)($in['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 200) { $errors[] = 'Lesson title is required (max 200 characters).'; }

        $video = VideoService::parse((string)($in['video_url'] ?? ''));
        if (!$video['ok']) { $errors[] = $video['error']; }

        $duration = TimeFormat::parse((string)($in['duration'] ?? ''));
        if ($duration === null || $duration < 1 || $duration > self::MAX_DURATION) { $errors[] = 'Enter the video duration (e.g. 10:00); it must be between 0:01 and 12:00:00.'; }

        $level = in_array($in['level'] ?? '', self::LEVELS, true) ? $in['level'] : null;
        if (!$level) { $errors[] = 'Select a lesson level.'; }
        $categoryId = (int)($in['category_id'] ?? 0) ?: null;
        if ($categoryId && !Database::fetchValue("SELECT 1 FROM lesson_categories WHERE id = ?", [$categoryId])) { $errors[] = 'Invalid category.'; }

        $watch = filter_var($in['min_watch_percent'] ?? 90, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
        if ($watch === false) { $errors[] = 'Minimum watch percentage must be between 0 and 100.'; }

        foreach (['short_description' => 500, 'description' => 20000, 'learning_notes' => 20000] as $f => $max) {
            if (mb_strlen((string)($in[$f] ?? '')) > $max) { $errors[] = ucfirst(str_replace('_', ' ', $f)) . " is too long (max $max)."; }
        }

        $status = ($in['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
        $forced = false;
        if ($user['role'] === 'instructor' && $status === 'published' && Settings::get('instructor_lessons_need_approval', '0') === '1') { $status = 'draft'; $forced = true; }

        $img = $files['featured_image'] ?? null;
        if ($e = Uploader::validateImage($img, 'Featured image')) { $errors[] = $e; }
        $removeImg = !empty($in['remove_featured_image']);

        $tl = self::validateTimeline($in['timeline'] ?? [], (int)$duration, $existing['id'] ?? null, $user);
        $errors = array_merge($errors, $tl['errors']);
        if ($errors) { return ['ok' => false, 'errors' => $errors, 'id' => $id, 'status_forced' => false, 'deactivated' => 0]; }

        $newFiles = []; $oldFiles = []; $deactivated = 0;
        try {
            $lid = Database::transaction(function () use ($existing, $in, $user, $title, $video, $duration, $level, $categoryId, $watch, $status, $img, $removeImg, $tl, &$newFiles, &$oldFiles, &$deactivated) {
                $image = $existing['featured_image'] ?? null;
                if ($image && ($removeImg || Uploader::hasFile($img))) { $oldFiles[] = $image; $image = null; }
                if (Uploader::hasFile($img)) { $image = Uploader::storeImage($img, 'lessons'); $newFiles[] = $image; }

                $vals = [$categoryId, $title, trim((string)$in['short_description']) ?: null, trim((string)$in['description']) ?: null, $image,
                    $video['provider'], $video['url'], $video['external_id'], $duration, $level, trim((string)$in['learning_notes']) ?: null,
                    $watch, $status, empty($in['is_free_preview']) ? 0 : 1];
                if ($existing) {
                    Database::execute("UPDATE lessons SET category_id=?, title=?, short_description=?, description=?, featured_image=?, video_provider=?, video_url=?, video_external_id=?, video_duration_seconds=?, level=?, learning_notes=?, min_watch_percent=?, status=?, is_free_preview=? WHERE id=?", [...$vals, $existing['id']]);
                    $lid = (int)$existing['id'];
                } else {
                    $slug = $base = slugify($title); $i = 2;
                    while (Database::fetchValue("SELECT 1 FROM lessons WHERE slug = ?", [$slug])) { $slug = $base . '-' . $i++; }
                    Database::execute("INSERT INTO lessons (category_id, title, short_description, description, featured_image, video_provider, video_url, video_external_id, video_duration_seconds, level, learning_notes, min_watch_percent, status, is_free_preview, slug, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)", [...$vals, $slug, $user['id']]);
                    $lid = Database::lastId();
                }
                $deactivated = self::syncTimeline($lid, $tl['items']);
                ActivityLog::log($existing ? 'lesson.update' : 'lesson.create', 'lesson', $lid, $title);
                return $lid;
            });
        } catch (\Throwable $e) {
            foreach ($newFiles as $f) { Uploader::delete($f); }
            throw $e;
        }
        foreach ($oldFiles as $f) { Uploader::delete($f); }
        return ['ok' => true, 'errors' => [], 'id' => $lid, 'status_forced' => $forced, 'deactivated' => $deactivated];
    }

    /** Upserts timeline rows. Removed rows that students have already answered are deactivated, not deleted, to keep history. */
    private static function syncTimeline(int $lid, array $items): int
    {
        $current = array_column(Database::fetchAll("SELECT id FROM lesson_questions WHERE lesson_id = ?", [$lid]), 'id');
        $keep = [];
        // Move existing rows to unique temporary timestamps first so swapping two timestamps can't violate the unique key.
        foreach ($items as $it) {
            if ($it['id']) { Database::execute("UPDATE lesson_questions SET timestamp_seconds = timestamp_seconds + 1000000 WHERE id = ? AND lesson_id = ?", [$it['id'], $lid]); }
        }
        foreach ($items as $it) {
            $rowId = $it['id'];
            if (!$rowId) {
                $rowId = (int)Database::fetchValue("SELECT id FROM lesson_questions WHERE lesson_id=? AND question_id=? AND timestamp_seconds=?", [$lid, $it['question_id'], $it['ts']]);
            }
            $v = [$it['question_id'], $it['ts'], $it['mode'], $it['mandatory'], $it['pause'], $it['resume'], $it['explain'], $it['notes'], $it['retry'], $it['max'], $it['cf'], $it['if'], $it['active']];
            if ($rowId) {
                Database::execute("UPDATE lesson_questions SET question_id=?, timestamp_seconds=?, display_mode=?, is_mandatory=?, pause_video=?, resume_after_answer=?, show_explanation=?, show_learning_notes=?, allow_retry=?, max_attempts=?, correct_feedback=?, incorrect_feedback=?, is_active=? WHERE id=? AND lesson_id=?", [...$v, $rowId, $lid]);
            } else {
                Database::execute("INSERT INTO lesson_questions (question_id, timestamp_seconds, display_mode, is_mandatory, pause_video, resume_after_answer, show_explanation, show_learning_notes, allow_retry, max_attempts, correct_feedback, incorrect_feedback, is_active, lesson_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)", [...$v, $lid]);
                $rowId = Database::lastId();
            }
            $keep[] = $rowId;
        }
        $deactivated = 0;
        foreach ($current as $rid) {
            if (in_array((int)$rid, $keep, true)) { continue; }
            if (Database::fetchValue("SELECT 1 FROM student_question_attempts WHERE lesson_question_id = ? LIMIT 1", [$rid])) {
                Database::execute("UPDATE lesson_questions SET is_active = 0 WHERE id = ?", [$rid]); $deactivated++;
            } else {
                Database::execute("DELETE FROM lesson_questions WHERE id = ?", [$rid]);
            }
        }
        return $deactivated;
    }
}
