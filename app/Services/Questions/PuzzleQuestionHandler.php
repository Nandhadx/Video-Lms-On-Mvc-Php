<?php
declare(strict_types=1);
namespace App\Services\Questions;

use App\Services\Uploader;
use Core\Database;

/**
 * Type 6 – Puzzle / ordering. Pieces are stored with a correct_position (1..n).
 * Student submits an ordered list of piece ids; grade succeeds when the order
 * matches the stored correct_position sequence exactly.
 */
final class PuzzleQuestionHandler implements QuestionTypeInterface
{
    public function slug(): string { return 'puzzle'; }

    public function capabilities(): array
    {
        return [
            'question_image' => 'optional',
            'option_text'    => 'none',
            'option_image'   => 'none',
            'panel'          => 'puzzle',
        ];
    }

    public function validate(array $input, array $files, ?array $existing): array
    {
        $errors = [];
        $rows = $input['pieces'] ?? [];
        if (!is_array($rows)) { $rows = []; }

        $current = [];
        if ($existing) {
            foreach (Database::fetchAll("SELECT id, piece_image FROM question_puzzle_pieces WHERE question_id = ?", [$existing['id']]) as $p) {
                $current[(int)$p['id']] = $p['piece_image'];
            }
        }

        $pieces = [];
        $n = 0;
        $seenPos = [];
        foreach ($rows as $i => $row) {
            if (!is_array($row)) { continue; }
            $n++;
            $text = trim((string)($row['text'] ?? ''));
            $id = (int)($row['id'] ?? 0);
            $id = isset($current[$id]) ? $id : 0;
            $file = Uploader::at($files, 'piece_images', $i);
            $remove = !empty($row['remove_image']);

            if ($err = Uploader::validateImage($file, "Piece $n image")) { $errors[] = $err; }
            $hasImage = Uploader::hasFile($file) || ($id && !$remove && $current[$id]);

            if ($text === '' && !$hasImage) {
                $errors[] = "Piece $n needs text, an image, or both.";
            }
            if (mb_strlen($text) > 300) { $errors[] = "Piece $n text is too long (max 300)."; }

            // correct_position is derived from list order (1-based)
            $pos = $n;
            if (isset($seenPos[$pos])) { $errors[] = "Duplicate piece position $pos."; }
            $seenPos[$pos] = true;

            $pieces[] = [
                'id'       => $id,
                'text'     => $text,
                'file'     => $file,
                'remove'   => $remove,
                'position' => $pos,
                'old_img'  => $id ? $current[$id] : null,
            ];
        }

        if ($n < 2) { $errors[] = 'A puzzle needs at least two pieces.'; }
        if ($n > 12) { $errors[] = 'Maximum 12 puzzle pieces.'; }

        return ['errors' => $errors, 'payload' => $pieces];
    }

    public function save(int $questionId, mixed $payload, array &$newFiles, array &$oldFiles): void
    {
        $current = [];
        foreach (Database::fetchAll("SELECT id, piece_image FROM question_puzzle_pieces WHERE question_id = ?", [$questionId]) as $p) {
            $current[(int)$p['id']] = $p['piece_image'];
        }

        $keep = [];
        $order = 0;
        foreach ((array)$payload as $p) {
            $order++;
            $image = $p['old_img'] ?? null;
            if ($image && ($p['remove'] || Uploader::hasFile($p['file']))) {
                $oldFiles[] = $image;
                $image = null;
            }
            if (Uploader::hasFile($p['file'])) {
                $image = Uploader::storeImage($p['file'], 'questions');
                $newFiles[] = $image;
            }

            if ($p['id']) {
                Database::execute(
                    "UPDATE question_puzzle_pieces SET piece_text=?, piece_image=?, correct_position=? WHERE id=? AND question_id=?",
                    [$p['text'] ?: null, $image, $order, $p['id'], $questionId]
                );
                $keep[] = $p['id'];
            } else {
                Database::execute(
                    "INSERT INTO question_puzzle_pieces (question_id, piece_text, piece_image, correct_position) VALUES (?,?,?,?)",
                    [$questionId, $p['text'] ?: null, $image, $order]
                );
                $keep[] = Database::lastId();
            }
        }

        foreach ($current as $id => $img) {
            if (!in_array($id, $keep, true)) {
                Database::execute("DELETE FROM question_puzzle_pieces WHERE id = ?", [$id]);
                if ($img) { $oldFiles[] = $img; }
            }
        }

        Database::execute("UPDATE questions SET allow_multiple_answers = 0 WHERE id = ?", [$questionId]);
    }

    public function load(int $questionId): array
    {
        $rows = Database::fetchAll(
            "SELECT id, piece_text, piece_image, correct_position
             FROM question_puzzle_pieces WHERE question_id = ? ORDER BY correct_position, id",
            [$questionId]
        );
        return ['pieces' => $rows, 'options' => []];
    }

    public function publicPayload(int $questionId): array
    {
        // Shuffle order for the student; never send correct_position.
        $rows = Database::fetchAll(
            "SELECT id, piece_text, piece_image FROM question_puzzle_pieces WHERE question_id = ?",
            [$questionId]
        );
        shuffle($rows);
        return ['pieces' => $rows, 'mode' => 'puzzle'];
    }

    /** $response = ['order' => int[]] piece ids in the order the student arranged them. */
    public function grade(int $questionId, array $response): array
    {
        $correct = Database::fetchAll(
            "SELECT id FROM question_puzzle_pieces WHERE question_id = ? ORDER BY correct_position, id",
            [$questionId]
        );
        $expected = array_map('intval', array_column($correct, 'id'));
        $given = array_values(array_map('intval', (array)($response['order'] ?? [])));

        // Reject unknown ids or wrong count
        if (count($given) !== count($expected) || array_diff($given, $expected) !== []) {
            return ['is_correct' => false, 'needs_review' => false, 'score' => 0.0];
        }
        $ok = $given === $expected;
        return ['is_correct' => $ok, 'needs_review' => false, 'score' => $ok ? 100.0 : 0.0];
    }
}
