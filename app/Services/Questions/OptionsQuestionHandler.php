<?php
declare(strict_types=1);
namespace App\Services\Questions;

use App\Services\Uploader;
use Core\Database;

/** Handles question types 1-4: text / image / text+image answer options, single or multiple correct. */
final class OptionsQuestionHandler implements QuestionTypeInterface
{
    /** @param array{question_image:string,option_text:string,option_image:string} $caps  values: none|optional|required */
    public function __construct(private string $slug, private array $caps) {}

    public function slug(): string { return $this->slug; }
    public function capabilities(): array { return $this->caps; }

    public function validate(array $input, array $files, ?array $existing): array
    {
        $errors = [];
        $rows = $input['options'] ?? [];
        if (!is_array($rows)) { $rows = []; }

        $current = [];
        if ($existing) {
            foreach (Database::fetchAll("SELECT id, option_image FROM question_options WHERE question_id = ?", [$existing['id']]) as $o) { $current[(int)$o['id']] = $o; }
        }

        $opts = []; $n = 0; $correct = 0;
        foreach ($rows as $i => $row) {
            if (!is_array($row)) { continue; }
            $n++;
            $text = trim((string)($row['text'] ?? ''));
            $isCorrect = !empty($row['correct']) ? 1 : 0;
            $id = (int)($row['id'] ?? 0);
            $id = isset($current[$id]) ? $id : 0;                  // never trust ids that aren't this question's
            $file = Uploader::at($files, 'option_images', $i);
            $remove = !empty($row['remove_image']);

            if ($err = Uploader::validateImage($file, "Option $n image")) { $errors[] = $err; }
            $hasImage = Uploader::hasFile($file) || ($id && !$remove && $current[$id]['option_image']);

            if ($this->caps['option_text'] === 'none') { $text = ''; }
            if ($this->caps['option_image'] === 'none') { $file = null; $hasImage = false; }
            if ($this->caps['option_text'] === 'required' && $text === '') { $errors[] = "Option $n needs text."; }
            if ($this->caps['option_image'] === 'required' && !$hasImage) { $errors[] = "Option $n needs an image."; }
            if ($this->caps['option_text'] === 'optional' && $this->caps['option_image'] === 'optional' && $text === '' && !$hasImage) {
                $errors[] = "Option $n needs text, an image, or both.";
            }
            if (mb_strlen($text) > 500) { $errors[] = "Option $n text is too long (max 500)."; }

            $correct += $isCorrect;
            $opts[] = ['id' => $id, 'text' => $text, 'correct' => $isCorrect, 'file' => $file, 'remove' => $remove];
        }

        if ($n < 2) { $errors[] = 'Add at least two answer options.'; }
        if ($correct < 1) { $errors[] = 'Mark at least one option as correct.'; }
        if (empty($input['allow_multiple_answers']) && $correct > 1) { $errors[] = 'Single-answer questions can have only one correct option.'; }
        if ($n > 12) { $errors[] = 'A question can have at most 12 options.'; }

        return ['errors' => array_values(array_unique($errors)), 'payload' => $opts];
    }

    public function save(int $questionId, mixed $payload, array &$newFiles, array &$oldFiles): void
    {
        $current = [];
        foreach (Database::fetchAll("SELECT id, option_image FROM question_options WHERE question_id = ?", [$questionId]) as $o) { $current[(int)$o['id']] = $o['option_image']; }

        $keep = [];
        foreach ($payload as $order => $o) {
            $image = $o['id'] ? $current[$o['id']] : null;
            if ($o['id'] && ($o['remove'] || Uploader::hasFile($o['file']))) { $oldFiles[] = $image; $image = null; }
            if (Uploader::hasFile($o['file'])) { $image = Uploader::storeImage($o['file'], 'questions'); $newFiles[] = $image; }
            if ($this->caps['option_image'] === 'none' && $image) { $oldFiles[] = $image; $image = null; }

            if ($o['id']) {
                Database::execute("UPDATE question_options SET option_text=?, option_image=?, is_correct=?, sort_order=? WHERE id=? AND question_id=?",
                    [$o['text'] ?: null, $image, $o['correct'], $order, $o['id'], $questionId]);
                $keep[] = $o['id'];
            } else {
                Database::execute("INSERT INTO question_options (question_id, option_text, option_image, is_correct, sort_order) VALUES (?,?,?,?,?)",
                    [$questionId, $o['text'] ?: null, $image, $o['correct'], $order]);
                $keep[] = Database::lastId();
            }
        }
        foreach ($current as $id => $img) {            // removed rows
            if (!in_array($id, $keep, true)) {
                Database::execute("DELETE FROM question_options WHERE id = ?", [$id]);
                $oldFiles[] = $img;
            }
        }
    }

    public function load(int $questionId): array
    {
        return ['options' => Database::fetchAll("SELECT id, option_text, option_image, is_correct, sort_order FROM question_options WHERE question_id = ? ORDER BY sort_order, id", [$questionId])];
    }

    public function publicPayload(int $questionId): array
    {
        $opts = Database::fetchAll("SELECT id, option_text, option_image FROM question_options WHERE question_id = ? ORDER BY sort_order, id", [$questionId]);
        $multi = (bool)Database::fetchValue("SELECT allow_multiple_answers FROM questions WHERE id = ?", [$questionId]);
        return ['options' => $opts, 'multiple' => $multi];
    }

    /** $response = ['option_ids' => int[]]; correct only if the chosen set equals the correct set exactly. */
    public function grade(int $questionId, array $response): array
    {
        $rows = Database::fetchAll("SELECT id FROM question_options WHERE question_id = ? AND is_correct = 1", [$questionId]);
        $correct = array_map('intval', array_column($rows, 'id'));
        $chosen = array_values(array_unique(array_map('intval', (array)($response['option_ids'] ?? []))));
        sort($correct); sort($chosen);
        $ok = $correct !== [] && $chosen === $correct;
        return ['is_correct' => $ok, 'needs_review' => false, 'score' => $ok ? 100.0 : 0.0];
    }
}
