<?php
declare(strict_types=1);
namespace App\Services\Questions;

use Core\Database;

/**
 * Type 7 – Draw. Student draws on a canvas; the response is stored as an image path.
 * Grading always requires instructor/admin review (needs_review = true). The optional
 * answer_text field is a private rubric shown only to reviewers.
 */
final class DrawQuestionHandler implements QuestionTypeInterface
{
    public function slug(): string { return 'draw'; }

    public function capabilities(): array
    {
        return [
            'question_image' => 'optional',   // background / reference image for the canvas
            'option_text'    => 'none',
            'option_image'   => 'none',
            'panel'          => 'draw',
        ];
    }

    public function validate(array $input, array $files, ?array $existing): array
    {
        $errors = [];
        $rubric = trim((string)($input['answer_text'] ?? ''));
        if (mb_strlen($rubric) > 5000) { $errors[] = 'Review rubric is too long (max 5000 characters).'; }

        // Canvas size hints (optional, stored in answer row as text metadata for the player)
        $canvasW = (int)($input['canvas_width'] ?? 800);
        $canvasH = (int)($input['canvas_height'] ?? 500);
        if ($canvasW < 200 || $canvasW > 2000) { $errors[] = 'Canvas width must be between 200 and 2000.'; }
        if ($canvasH < 150 || $canvasH > 1500) { $errors[] = 'Canvas height must be between 150 and 1500.'; }

        return [
            'errors'  => $errors,
            'payload' => [
                'answer_text' => $rubric !== '' ? $rubric : null,
                'canvas_width'  => $canvasW,
                'canvas_height' => $canvasH,
            ],
        ];
    }

    public function save(int $questionId, mixed $payload, array &$newFiles, array &$oldFiles): void
    {
        $text = $payload['answer_text'] ?? null;
        // Encode canvas size into the rubric text with a structured prefix so we don't need a schema change.
        // Format: <!--canvas:W,H-->optional rubric
        $meta = '<!--canvas:' . (int)$payload['canvas_width'] . ',' . (int)$payload['canvas_height'] . '-->';
        $stored = $meta . ($text ?? '');

        $exists = Database::fetchValue("SELECT 1 FROM question_answers WHERE question_id = ?", [$questionId]);
        if ($exists) {
            Database::execute(
                "UPDATE question_answers SET answer_text = ?, requires_manual_review = 1 WHERE question_id = ?",
                [$stored, $questionId]
            );
        } else {
            Database::execute(
                "INSERT INTO question_answers (question_id, answer_text, requires_manual_review) VALUES (?,?,1)",
                [$questionId, $stored]
            );
        }
        Database::execute("UPDATE questions SET allow_multiple_answers = 0 WHERE id = ?", [$questionId]);
    }

    public function load(int $questionId): array
    {
        $row = Database::fetchOne("SELECT answer_text, requires_manual_review FROM question_answers WHERE question_id = ?", [$questionId]);
        $w = 800; $h = 500; $rubric = '';
        if ($row && preg_match('/^<!--canvas:(\d+),(\d+)-->(.*)$/s', (string)$row['answer_text'], $m)) {
            $w = (int)$m[1];
            $h = (int)$m[2];
            $rubric = $m[3];
        } elseif ($row) {
            $rubric = (string)$row['answer_text'];
        }
        return [
            'draw' => [
                'answer_text'   => $rubric,
                'canvas_width'  => $w,
                'canvas_height' => $h,
                'requires_manual_review' => 1,
            ],
            'options' => [],
        ];
    }

    public function publicPayload(int $questionId): array
    {
        $data = $this->load($questionId);
        return [
            'mode'           => 'draw',
            'canvas_width'   => $data['draw']['canvas_width'],
            'canvas_height'  => $data['draw']['canvas_height'],
            // rubric never sent to student
        ];
    }

    /**
     * LearningService validates and stores the submitted drawing before grading.
     * Always needs review; score is null until reviewed.
     */
    public function grade(int $questionId, array $response): array
    {
        $path = trim((string)($response['drawing_path'] ?? ''));
        $ok = $path !== '' && preg_match('#^questions/[a-f0-9]{32}\.(png|jpg|jpeg|webp)$#', $path);
        return [
            'is_correct'   => false,   // unknown until reviewed
            'needs_review' => true,
            'score'        => null,
            'drawing_path' => $ok ? $path : null,
        ];
    }
}
