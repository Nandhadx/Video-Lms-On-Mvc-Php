<?php
declare(strict_types=1);
namespace App\Services\Questions;

use Core\Database;

/**
 * Type 5 – Hotspot. Student clicks a point on the question image.
 * Coordinates are stored as percentages (0–100) of the rendered image size so they scale.
 * Multiple hotspots allowed; at least one must be marked correct. Click is correct if it
 * lands inside any correct shape (rect or circle).
 */
final class HotspotQuestionHandler implements QuestionTypeInterface
{
    public function slug(): string { return 'hotspot'; }

    public function capabilities(): array
    {
        return [
            'question_image' => 'required',
            'option_text'    => 'none',
            'option_image'   => 'none',
            'panel'          => 'hotspot',
        ];
    }

    public function validate(array $input, array $files, ?array $existing): array
    {
        $errors = [];
        $rows = $input['hotspots'] ?? [];
        if (!is_array($rows)) { $rows = []; }

        $spots = [];
        $correct = 0;
        $n = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) { continue; }
            $n++;
            $shape = ($row['shape'] ?? 'rect') === 'circle' ? 'circle' : 'rect';
            $x = $this->pct($row['x'] ?? null);
            $y = $this->pct($row['y'] ?? null);
            $label = trim((string)($row['label'] ?? ''));
            if (mb_strlen($label) > 150) { $errors[] = "Hotspot $n label is too long (max 150)."; }

            if ($x === null || $y === null) {
                $errors[] = "Hotspot $n needs valid x and y coordinates (0–100).";
                continue;
            }

            $w = $h = $r = null;
            if ($shape === 'rect') {
                $w = $this->pct($row['width'] ?? null);
                $h = $this->pct($row['height'] ?? null);
                if ($w === null || $h === null || $w <= 0 || $h <= 0) {
                    $errors[] = "Hotspot $n (rect) needs positive width and height.";
                    continue;
                }
                if ($x + $w > 100.001 || $y + $h > 100.001) {
                    $errors[] = "Hotspot $n is outside the image bounds.";
                }
            } else {
                $r = $this->pct($row['radius'] ?? null);
                if ($r === null || $r <= 0) {
                    $errors[] = "Hotspot $n (circle) needs a positive radius.";
                    continue;
                }
                if ($x - $r < -0.001 || $x + $r > 100.001 || $y - $r < -0.001 || $y + $r > 100.001) {
                    $errors[] = "Hotspot $n is outside the image bounds.";
                }
            }

            $isCorrect = !empty($row['correct']) ? 1 : 0;
            if ($isCorrect) { $correct++; }
            $spots[] = [
                'label'   => $label ?: null,
                'shape'   => $shape,
                'x'       => $x,
                'y'       => $y,
                'width'   => $w,
                'height'  => $h,
                'radius'  => $r,
                'correct' => $isCorrect,
            ];
        }

        if ($n < 1) { $errors[] = 'Add at least one hotspot.'; }
        if ($correct < 1) { $errors[] = 'Mark at least one hotspot as correct.'; }
        if ($n > 20) { $errors[] = 'Maximum 20 hotspots per question.'; }

        return ['errors' => $errors, 'payload' => $spots];
    }

    public function save(int $questionId, mixed $payload, array &$newFiles, array &$oldFiles): void
    {
        Database::execute("DELETE FROM question_hotspots WHERE question_id = ?", [$questionId]);
        foreach ((array)$payload as $s) {
            Database::execute(
                "INSERT INTO question_hotspots (question_id, label, shape, x, y, width, height, radius, is_correct) VALUES (?,?,?,?,?,?,?,?,?)",
                [
                    $questionId,
                    $s['label'],
                    $s['shape'],
                    $s['x'],
                    $s['y'],
                    $s['width'],
                    $s['height'],
                    $s['radius'],
                    $s['correct'],
                ]
            );
        }
        // Hotspot type never uses multiple-answer flag
        Database::execute("UPDATE questions SET allow_multiple_answers = 0 WHERE id = ?", [$questionId]);
    }

    public function load(int $questionId): array
    {
        $rows = Database::fetchAll(
            "SELECT id, label, shape, x, y, width, height, radius, is_correct
             FROM question_hotspots WHERE question_id = ? ORDER BY id",
            [$questionId]
        );
        return ['hotspots' => $rows, 'options' => []];
    }

    public function publicPayload(int $questionId): array
    {
        // Students only need the base image (already on the question row) and that this is a hotspot.
        // Shape data is intentionally withheld so the answer cannot be reverse-engineered from the payload.
        return ['mode' => 'hotspot'];
    }

    /** $response = ['x' => float, 'y' => float] percentages of the image. */
    public function grade(int $questionId, array $response): array
    {
        $x = $this->pct($response['x'] ?? null);
        $y = $this->pct($response['y'] ?? null);
        if ($x === null || $y === null) {
            return ['is_correct' => false, 'needs_review' => false, 'score' => 0.0];
        }

        $spots = Database::fetchAll(
            "SELECT shape, x, y, width, height, radius FROM question_hotspots WHERE question_id = ? AND is_correct = 1",
            [$questionId]
        );
        foreach ($spots as $s) {
            if ($this->hit($x, $y, $s)) {
                return ['is_correct' => true, 'needs_review' => false, 'score' => 100.0];
            }
        }
        return ['is_correct' => false, 'needs_review' => false, 'score' => 0.0];
    }

    private function pct(mixed $v): ?float
    {
        if ($v === null || $v === '') { return null; }
        if (!is_numeric($v)) { return null; }
        $f = (float)$v;
        if ($f < 0 || $f > 100) { return null; }
        return round($f, 3);
    }

    private function hit(float $px, float $py, array $s): bool
    {
        if ($s['shape'] === 'circle') {
            $dx = $px - (float)$s['x'];
            $dy = $py - (float)$s['y'];
            $r  = (float)$s['radius'];
            return ($dx * $dx + $dy * $dy) <= ($r * $r);
        }
        $x = (float)$s['x']; $y = (float)$s['y'];
        $w = (float)$s['width']; $h = (float)$s['height'];
        return $px >= $x && $px <= $x + $w && $py >= $y && $py <= $y + $h;
    }
}
