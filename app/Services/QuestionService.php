<?php
declare(strict_types=1);
namespace App\Services;

use App\Services\Questions\QuestionTypeRegistry;
use Core\Database;

final class QuestionService
{
    public const DIFFICULTIES = ['low', 'medium', 'high', 'critical'];

    public static function find(int $id): ?array
    {
        return Database::fetchOne("SELECT q.*, t.slug AS type_slug, t.name AS type_name FROM questions q JOIN question_types t ON t.id = q.type_id WHERE q.id = ? AND q.deleted_at IS NULL", [$id]);
    }

    public static function implementedTypes(): array
    {
        $in = implode(',', array_fill(0, count(QuestionTypeRegistry::slugs()), '?'));
        return Database::fetchAll("SELECT id, slug, name FROM question_types WHERE is_active = 1 AND slug IN ($in) ORDER BY id", QuestionTypeRegistry::slugs());
    }

    /** @return array{ok:bool,errors:string[],id:?int,status_forced:bool} */
    public static function save(?int $id, array $in, array $files, array $user): array
    {
        $errors = [];
        $existing = $id ? self::find($id) : null;
        $title = trim((string)($in['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 500) { $errors[] = 'Question title is required (max 500 characters).'; }

        $type = Database::fetchOne("SELECT id, slug FROM question_types WHERE id = ? AND is_active = 1", [(int)($in['type_id'] ?? 0)]);
        $handler = $type ? QuestionTypeRegistry::for($type['slug']) : null;
        if (!$handler) { $errors[] = 'Select a valid question type.'; }

        $difficulty = (string)($in['difficulty'] ?? '');
        if (!in_array($difficulty, self::DIFFICULTIES, true)) { $errors[] = 'Select a difficulty level.'; }

        $categoryId = (int)($in['category_id'] ?? 0) ?: null;
        if ($categoryId && !Database::fetchValue("SELECT 1 FROM question_categories WHERE id = ?", [$categoryId])) { $errors[] = 'Invalid category.'; }

        $status = ($in['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
        $forced = false;
        if ($user['role'] === 'instructor' && $status === 'published' && Settings::get('instructor_questions_need_approval', '0') === '1') {
            $status = 'draft'; $forced = true;     // admin must publish
        }

        foreach (['description' => 5000, 'explanation' => 5000, 'learning_notes' => 5000, 'hint' => 500, 'success_message' => 500, 'failure_message' => 500] as $f => $max) {
            if (mb_strlen((string)($in[$f] ?? '')) > $max) { $errors[] = ucfirst(str_replace('_', ' ', $f)) . " is too long (max $max)."; }
        }

        $qFile = $files['question_image'] ?? null;
        if ($err = Uploader::validateImage($qFile, 'Question image')) { $errors[] = $err; }
        $removeQ = !empty($in['remove_question_image']);

        $result = ['errors' => [], 'payload' => null];
        if ($handler) {
            $caps = $handler->capabilities();
            $hasQImg = Uploader::hasFile($qFile) || ($existing && $existing['image'] && !$removeQ);
            if ($caps['question_image'] === 'required' && !$hasQImg) { $errors[] = 'This question type requires a question image.'; }
            $result = $handler->validate($in, $files, $existing);
        }
        $errors = array_merge($errors, $result['errors']);
        if ($errors) { return ['ok' => false, 'errors' => $errors, 'id' => $id, 'status_forced' => false]; }

        $newFiles = []; $oldFiles = [];
        try {
            $qid = Database::transaction(function () use ($id, $existing, $in, $user, $title, $type, $difficulty, $categoryId, $status, $qFile, $removeQ, $handler, $result, &$newFiles, &$oldFiles) {
                $image = $existing['image'] ?? null;
                if ($image && ($removeQ || Uploader::hasFile($qFile))) { $oldFiles[] = $image; $image = null; }
                if (Uploader::hasFile($qFile)) { $image = Uploader::storeImage($qFile, 'questions'); $newFiles[] = $image; }
                if ($handler->capabilities()['question_image'] === 'none' && $image) { $oldFiles[] = $image; $image = null; }

                $vals = [
                    $categoryId, $type['id'], $title, trim((string)$in['description']) ?: null, $difficulty, $image,
                    trim((string)$in['explanation']) ?: null, trim((string)$in['learning_notes']) ?: null, trim((string)$in['hint']) ?: null,
                    trim((string)$in['success_message']) ?: null, trim((string)$in['failure_message']) ?: null,
                    empty($in['allow_multiple_answers']) ? 0 : 1, $status,
                ];
                if ($existing) {
                    Database::execute("UPDATE questions SET category_id=?, type_id=?, title=?, description=?, difficulty=?, image=?, explanation=?, learning_notes=?, hint=?, success_message=?, failure_message=?, allow_multiple_answers=?, status=? WHERE id=?", [...$vals, $existing['id']]);
                    $qid = (int)$existing['id'];
                } else {
                    Database::execute("INSERT INTO questions (category_id, type_id, title, description, difficulty, image, explanation, learning_notes, hint, success_message, failure_message, allow_multiple_answers, status, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)", [...$vals, $user['id']]);
                    $qid = Database::lastId();
                }
                $handler->save($qid, $result['payload'], $newFiles, $oldFiles);
                // Drop type-specific rows that belong to a different type (type change on edit)
                $slug = $type['slug'];
                if ($slug !== 'hotspot') { Database::execute("DELETE FROM question_hotspots WHERE question_id = ?", [$qid]); }
                if ($slug !== 'puzzle')  { Database::execute("DELETE FROM question_puzzle_pieces WHERE question_id = ?", [$qid]); }
                if ($slug !== 'draw')    { Database::execute("DELETE FROM question_answers WHERE question_id = ?", [$qid]); }
                if (!in_array($slug, ['text_options','image_text_options','image_options','text_image_options'], true)) {
                    Database::execute("DELETE FROM question_options WHERE question_id = ?", [$qid]);
                }
                ActivityLog::log($existing ? 'question.update' : 'question.create', 'question', $qid, $title);
                return $qid;
            });
        } catch (\Throwable $e) {
            foreach ($newFiles as $f) { Uploader::delete($f); }
            throw $e;
        }
        foreach ($oldFiles as $f) { Uploader::delete($f); }   // only after commit
        return ['ok' => true, 'errors' => [], 'id' => $qid, 'status_forced' => $forced];
    }

    public static function inUse(int $id): int
    {
        return (int)Database::fetchValue("SELECT COUNT(*) FROM lesson_questions WHERE question_id = ?", [$id]);
    }
}
