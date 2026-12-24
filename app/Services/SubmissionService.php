<?php
declare(strict_types=1);
namespace App\Services;

use App\Services\Questions\QuestionTypeRegistry;
use Core\Database;

/**
 * Staff view of student attempts. A non-null $instructorId limits every read and write
 * to attempts made through that instructor's courses; null means admin (everything).
 */
final class SubmissionService
{
    public const STATUSES = [
        'pending'   => 'a.needs_review = 1',
        'correct'   => 'a.needs_review = 0 AND a.is_correct = 1',
        'incorrect' => 'a.needs_review = 0 AND a.is_correct = 0',
    ];
    public const MAX_FEEDBACK = 400;

    private const FROM = "student_question_attempts a
        JOIN lesson_questions lq ON lq.id = a.lesson_question_id
        JOIN lessons l ON l.id = lq.lesson_id
        JOIN questions q ON q.id = lq.question_id
        JOIN question_types t ON t.id = q.type_id
        JOIN users u ON u.id = a.student_id
        LEFT JOIN user_profiles p ON p.user_id = u.id
        LEFT JOIN courses c ON c.id = a.course_id";

    private const SELECT = "a.*, lq.lesson_id, lq.question_id, lq.allow_retry, lq.max_attempts,
        l.title AS lesson_title, l.slug AS lesson_slug, q.title AS question_title, q.description AS question_description,
        q.image AS question_image, t.slug AS type_slug, t.name AS type_name, c.title AS course_title, c.slug AS course_slug,
        CONCAT(p.first_name,' ',p.last_name) AS student_name, u.email AS student_email";

    /** @return array{0:list<string>,1:list<int>} */
    private static function scope(?int $instructorId): array
    {
        return $instructorId === null
            ? [[], []]
            : [['c.instructor_id = ?', 'c.deleted_at IS NULL'], [$instructorId]];
    }

    public static function listing(?int $instructorId, array $filters): array
    {
        [$where, $params] = self::scope($instructorId);
        $status = (string)($filters['status'] ?? 'pending');
        if (isset(self::STATUSES[$status])) { $where[] = self::STATUSES[$status]; }
        if (($cid = (int)($filters['course'] ?? 0)) > 0) { $where[] = 'a.course_id = ?'; $params[] = $cid; }
        if (($type = (string)($filters['type'] ?? '')) !== '') { $where[] = 't.slug = ?'; $params[] = $type; }
        if (($s = trim((string)($filters['q'] ?? ''))) !== '') {
            $where[] = "(CONCAT(p.first_name,' ',p.last_name) LIKE ? OR u.email LIKE ?)";
            $params[] = ListingService::like($s); $params[] = ListingService::like($s);
        }
        // Review queue is first-in, first-out; history shows newest first.
        $order = $status === 'pending' ? 'a.attempted_at, a.id' : 'a.attempted_at DESC, a.id DESC';
        return ListingService::paginate(self::SELECT, self::FROM, $where, $params, $order, (int)($filters['page'] ?? 1), 15);
    }

    public static function courses(?int $instructorId): array
    {
        return $instructorId === null
            ? Database::fetchAll('SELECT id, title FROM courses ORDER BY title')
            : Database::fetchAll('SELECT id, title FROM courses WHERE instructor_id = ? AND deleted_at IS NULL ORDER BY title', [$instructorId]);
    }

    public static function pendingCount(?int $instructorId): int
    {
        [$where, $params] = self::scope($instructorId);
        $where[] = self::STATUSES['pending'];
        return (int)Database::fetchValue(
            'SELECT COUNT(*) FROM student_question_attempts a LEFT JOIN courses c ON c.id = a.course_id WHERE ' . implode(' AND ', $where),
            $params
        );
    }

    public static function find(int $id, ?int $instructorId): ?array
    {
        [$where, $params] = self::scope($instructorId);
        $where[] = 'a.id = ?'; $params[] = $id;
        return Database::fetchOne('SELECT ' . self::SELECT . ' FROM ' . self::FROM . ' WHERE ' . implode(' AND ', $where), $params);
    }

    /** The stored response plus the question's answer key (as it is today, not as it was when submitted). */
    public static function detail(array $attempt): array
    {
        $handler = QuestionTypeRegistry::for($attempt['type_slug']);
        return [
            'responses' => Database::fetchAll('SELECT * FROM student_question_responses WHERE attempt_id = ? ORDER BY id', [$attempt['id']]),
            'key' => $handler ? $handler->load((int)$attempt['question_id']) : [],
        ];
    }

    /** Whether marking this attempt incorrect would let the student submit again. */
    public static function canRetry(array $attempt): bool
    {
        if (!(int)$attempt['allow_retry']) { return false; }
        if ((int)$attempt['max_attempts'] === 0) { return true; }
        $used = (int)Database::fetchValue(
            'SELECT COUNT(*) FROM student_question_attempts WHERE student_id = ? AND lesson_question_id = ?',
            [$attempt['student_id'], $attempt['lesson_question_id']]
        );
        return $used < (int)$attempt['max_attempts'];
    }

    /** @return array{ok:bool,error?:string} */
    public static function review(int $id, ?int $instructorId, int $reviewerId, string $decision, string $score, string $feedback): array
    {
        $attempt = self::find($id, $instructorId);
        if (!$attempt) { return ['ok' => false, 'error' => 'Submission not found.']; }
        if (!in_array($decision, ['correct', 'incorrect'], true)) { return ['ok' => false, 'error' => 'Choose correct or incorrect.']; }
        $correct = $decision === 'correct';
        if ($score === '') { $score = $correct ? '100' : '0'; }
        if (!is_numeric($score) || (float)$score < 0 || (float)$score > 100) { return ['ok' => false, 'error' => 'Score must be a number from 0 to 100.']; }
        if (mb_strlen($feedback) > self::MAX_FEEDBACK) { return ['ok' => false, 'error' => 'Feedback must be 400 characters or fewer.']; }

        // The needs_review guard stops two reviewers from grading the same attempt.
        $changed = Database::execute(
            'UPDATE student_question_attempts
             SET needs_review = 0, is_correct = ?, score = ?, review_feedback = ?, reviewed_by = ?, reviewed_at = NOW(), attempted_at = attempted_at
             WHERE id = ? AND needs_review = 1',
            [$correct ? 1 : 0, round((float)$score, 2), $feedback !== '' ? $feedback : null, $reviewerId, $id]
        );
        if ($changed !== 1) { return ['ok' => false, 'error' => 'This submission has already been reviewed.']; }

        $link = $attempt['course_slug'] ? 'student/learn/' . $attempt['course_slug'] . '/' . $attempt['lesson_slug'] : null;
        NotificationService::create(
            (int)$attempt['student_id'],
            'answer_reviewed',
            mb_strimwidth(($correct ? 'Answer approved: ' : 'Answer not accepted: ') . $attempt['question_title'], 0, 200, '…'),
            $feedback !== '' ? $feedback : ($correct ? 'Your answer was marked correct.' : 'Your answer was marked incorrect.'),
            $link !== null && strlen($link) <= 255 ? $link : null
        );
        ActivityLog::log('submission.review', 'question_attempt', $id, "$decision, score $score");
        return ['ok' => true];
    }
}
