<?php
declare(strict_types=1);
namespace App\Services;

use App\Services\Questions\QuestionTypeRegistry;
use Core\Database;

/**
 * Server-side learning progress, anti-skip ceiling, question grading, lesson/course completion.
 * Client UI is advisory; max_permitted_seconds and attempts are authoritative.
 */
final class LearningService
{
    /** Max seconds the client may jump forward past the last accepted position in one heartbeat. */
    public const MAX_JUMP = 20;

    /** @return array{ok:bool,error?:string,course?:array,lesson?:array,enrollment?:array} */
    public static function access(int $studentId, int $courseId, int $lessonId): array
    {
        $enrollment = Database::fetchOne(
            "SELECT e.* FROM course_enrollments e
             JOIN courses c ON c.id = e.course_id AND c.deleted_at IS NULL
             WHERE e.student_id = ? AND e.course_id = ? AND e.status = 'active'",
            [$studentId, $courseId]
        );
        if (!$enrollment) {
            $course = Database::fetchOne(
                "SELECT id, is_free, publish_status, approval_status
                 FROM courses
                 WHERE id = ? AND deleted_at IS NULL",
                [$courseId]
            );
            if (
                $course
                && (int)$course['is_free'] === 1
                && $course['publish_status'] === 'published'
                && $course['approval_status'] === 'approved'
            ) {
                CourseService::selfEnrollFree($courseId, $studentId);
                $enrollment = Database::fetchOne(
                    "SELECT e.* FROM course_enrollments e
                     WHERE e.student_id = ? AND e.course_id = ? AND e.status = 'active'",
                    [$studentId, $courseId]
                );
            }
        }
        if (!$enrollment) {
            return ['ok' => false, 'error' => 'You are not enrolled in this course.'];
        }

        $inCurriculum = Database::fetchOne(
            "SELECT cl.*, l.title, l.slug, l.short_description, l.description, l.learning_notes,
                    l.video_provider, l.video_url, l.video_external_id, l.video_duration_seconds,
                    l.min_watch_percent, l.status AS lesson_status, l.is_free_preview
             FROM course_lessons cl
             JOIN lessons l ON l.id = cl.lesson_id AND l.deleted_at IS NULL
             WHERE cl.course_id = ? AND cl.lesson_id = ?",
            [$courseId, $lessonId]
        );
        if (!$inCurriculum || $inCurriculum['lesson_status'] !== 'published') {
            return ['ok' => false, 'error' => 'Lesson not available in this course.'];
        }

        $course = Database::fetchOne(
            "SELECT id, title, slug, instructor_id FROM courses WHERE id = ? AND deleted_at IS NULL",
            [$courseId]
        );

        return ['ok' => true, 'course' => $course, 'lesson' => $inCurriculum, 'enrollment' => $enrollment];
    }

    /** Ensure progress row exists; return it. */
    public static function ensureProgress(int $studentId, int $lessonId): array
    {
        $row = Database::fetchOne(
            "SELECT * FROM student_lesson_progress WHERE student_id = ? AND lesson_id = ?",
            [$studentId, $lessonId]
        );
        if ($row) { return $row; }
        Database::execute(
            "INSERT INTO student_lesson_progress (student_id, lesson_id, status) VALUES (?,?,'not_started')",
            [$studentId, $lessonId]
        );
        return Database::fetchOne(
            "SELECT * FROM student_lesson_progress WHERE student_id = ? AND lesson_id = ?",
            [$studentId, $lessonId]
        );
    }

    /**
     * Active timeline gates for the player (published questions only).
     * Includes student attempt summary for each gate.
     */
    public static function gates(int $lessonId, int $studentId): array
    {
        $rows = Database::fetchAll(
            "SELECT lq.id AS lesson_question_id, lq.question_id, lq.timestamp_seconds, lq.display_mode,
                    lq.is_mandatory, lq.pause_video, lq.resume_after_answer, lq.show_explanation,
                    lq.show_learning_notes, lq.allow_retry, lq.max_attempts,
                    lq.correct_feedback, lq.incorrect_feedback,
                    q.title, q.description, q.difficulty, q.image, q.explanation, q.learning_notes,
                    q.hint, q.success_message, q.failure_message, q.allow_multiple_answers,
                    t.slug AS type_slug
             FROM lesson_questions lq
             JOIN questions q ON q.id = lq.question_id AND q.deleted_at IS NULL AND q.status = 'published'
             JOIN question_types t ON t.id = q.type_id
             WHERE lq.lesson_id = ? AND lq.is_active = 1
             ORDER BY lq.timestamp_seconds, lq.id",
            [$lessonId]
        );

        $out = [];
        foreach ($rows as $r) {
            $attempts = Database::fetchAll(
                "SELECT attempt_no, is_correct, needs_review, score, attempted_at
                 FROM student_question_attempts
                 WHERE student_id = ? AND lesson_question_id = ?
                 ORDER BY attempt_no",
                [$studentId, $r['lesson_question_id']]
            );
            $passed = false;
            $attemptCount = count($attempts);
            foreach ($attempts as $a) {
                if (
                    (int)$a['is_correct'] === 1
                    || ($r['type_slug'] === 'draw' && (int)$a['needs_review'] === 1)
                ) {
                    $passed = true;
                    break;
                }
            }
            // A rejected drawing with no retries left must not leave the player stuck on this gate.
            if (!$passed && $r['type_slug'] === 'draw'
                && self::attemptsRemaining((int)$r['max_attempts'], (bool)$r['allow_retry'], $attemptCount, false) === 0) {
                $passed = true;
            }
            $handler = QuestionTypeRegistry::for($r['type_slug']);
            $payload = $handler ? $handler->publicPayload((int)$r['question_id']) : [];

            $out[] = [
                'lesson_question_id' => (int)$r['lesson_question_id'],
                'question_id' => (int)$r['question_id'],
                'timestamp' => (int)$r['timestamp_seconds'],
                'display_mode' => $r['display_mode'],
                'is_mandatory' => (bool)$r['is_mandatory'],
                'pause_video' => (bool)$r['pause_video'],
                'resume_after_answer' => (bool)$r['resume_after_answer'],
                'show_explanation' => (bool)$r['show_explanation'],
                'show_learning_notes' => (bool)$r['show_learning_notes'],
                'allow_retry' => (bool)$r['allow_retry'],
                'max_attempts' => (int)$r['max_attempts'],
                'correct_feedback' => $r['correct_feedback'] ?: $r['success_message'],
                'incorrect_feedback' => $r['incorrect_feedback'] ?: $r['failure_message'],
                'title' => $r['title'],
                'description' => $r['description'],
                'difficulty' => $r['difficulty'],
                'image' => $r['image'],
                'hint' => $r['hint'],
                'type_slug' => $r['type_slug'],
                'allow_multiple' => (bool)$r['allow_multiple_answers'],
                'explanation' => $r['explanation'],
                'learning_notes' => $r['learning_notes'],
                'payload' => $payload,
                'passed' => $passed,
                'attempt_count' => $attemptCount,
                'attempts_remaining' => self::attemptsRemaining((int)$r['max_attempts'], (bool)$r['allow_retry'], $attemptCount, $passed),
            ];
        }
        return $out;
    }

    private static function attemptsRemaining(int $max, bool $allowRetry, int $used, bool $passed): ?int
    {
        if ($passed) { return 0; }
        if (!$allowRetry && $used >= 1) { return 0; }
        if ($max === 0) { return null; } // unlimited
        return max(0, $max - $used);
    }

    /** Next mandatory unanswered gate timestamp, or null. */
    public static function nextMandatoryGateTs(array $gates): ?int
    {
        foreach ($gates as $g) {
            if ($g['is_mandatory'] && !$g['passed']) {
                return (int)$g['timestamp'];
            }
        }
        return null;
    }

    /**
     * Heartbeat / progress update.
     * @return array{ok:bool,error?:string,max_permitted:int,last_position:int,status:string,lesson_completed:bool}
     */
    public static function reportProgress(int $studentId, int $courseId, int $lessonId, int $position, int $deltaSpent = 0): array
    {
        $access = self::access($studentId, $courseId, $lessonId);
        if (!$access['ok']) { return ['ok' => false, 'error' => $access['error'], 'max_permitted' => 0, 'last_position' => 0, 'status' => 'not_started', 'lesson_completed' => false]; }

        $lesson = $access['lesson'];
        $duration = (int)$lesson['video_duration_seconds'];
        $progress = self::ensureProgress($studentId, $lessonId);
        $gates = self::gates($lessonId, $studentId);
        $nextGate = self::nextMandatoryGateTs($gates);

        $position = max(0, $position);
        if ($duration > 0) { $position = min($position, $duration); }

        $currentMax = (int)$progress['max_permitted_seconds'];
        $lastPos = (int)$progress['last_position_seconds'];

        // Initial max: can watch up to first mandatory gate (or full duration)
        if ($currentMax === 0 && (int)$progress['status'] === 0) {
            // status is string enum
        }
        if ((int)$progress['max_permitted_seconds'] === 0 && $progress['status'] === 'not_started') {
            $currentMax = $nextGate !== null ? max(0, $nextGate) : ($duration > 0 ? $duration : PHP_INT_MAX);
            // Allow reaching the gate timestamp so the question can fire
            if ($nextGate !== null) { $currentMax = $nextGate; }
        }

        // Recompute ceiling from gates every time
        $ceiling = self::computeCeiling($gates, $duration, $currentMax);

        // Reject large forward jumps (anti time-warp)
        if ($position > $lastPos + self::MAX_JUMP && $position > $ceiling) {
            $position = min($position, max($lastPos, $ceiling));
        }
        if ($position > $ceiling) {
            $position = $ceiling;
        }

        $newMax = $currentMax;
        if ($position <= $ceiling) {
            $newMax = max($currentMax, $position);
            $newMax = min($newMax, $ceiling);
        }

        $deltaSpent = max(0, min(30, $deltaSpent)); // clamp heartbeat delta
        $status = $progress['status'];
        $startingLesson = $status === 'not_started' && $position > 0;
        if ($status === 'not_started' && $position > 0) { $status = 'in_progress'; }

        Database::execute(
            "UPDATE student_lesson_progress SET
                last_position_seconds = ?,
                max_permitted_seconds = GREATEST(max_permitted_seconds, ?),
                watched_seconds = GREATEST(watched_seconds, ?),
                time_spent_seconds = time_spent_seconds + ?,
                status = IF(status = 'completed', 'completed', ?),
                updated_at = NOW()
             WHERE student_id = ? AND lesson_id = ?",
            [$position, $newMax, $position, $deltaSpent, $status, $studentId, $lessonId]
        );

        $lessonCompleted = self::tryCompleteLesson($studentId, $courseId, $lessonId, $lesson, $gates);
        if ($startingLesson && !$lessonCompleted) {
            self::refreshCourseProgress($studentId, $courseId);
        }

        $fresh = self::ensureProgress($studentId, $lessonId);
        return [
            'ok' => true,
            'max_permitted' => (int)$fresh['max_permitted_seconds'],
            'last_position' => (int)$fresh['last_position_seconds'],
            'status' => $fresh['status'],
            'lesson_completed' => $lessonCompleted,
            'next_gate' => self::nextMandatoryGateTs(self::gates($lessonId, $studentId)),
        ];
    }

    private static function computeCeiling(array $gates, int $duration, int $currentMax): int
    {
        $next = self::nextMandatoryGateTs($gates);
        if ($next === null) {
            return $duration > 0 ? $duration : max($currentMax, 86400);
        }
        // May reach the gate second so the popup can trigger
        return $next;
    }

    /**
     * Grade a student answer for a lesson_question.
     * @return array{ok:bool,error?:string,is_correct?:bool,needs_review?:bool,score?:?float,attempts_remaining?:?int,max_permitted?:int,feedback?:string,explanation?:?string,learning_notes?:?string,passed?:bool}
     */
    public static function submitAnswer(int $studentId, int $courseId, int $lessonId, int $lessonQuestionId, array $response): array
    {
        $access = self::access($studentId, $courseId, $lessonId);
        if (!$access['ok']) { return ['ok' => false, 'error' => $access['error']]; }

        $lq = Database::fetchOne(
            "SELECT lq.*, q.id AS qid, t.slug AS type_slug, q.explanation, q.learning_notes, q.success_message, q.failure_message
             FROM lesson_questions lq
             JOIN questions q ON q.id = lq.question_id AND q.deleted_at IS NULL AND q.status = 'published'
             JOIN question_types t ON t.id = q.type_id
             WHERE lq.id = ? AND lq.lesson_id = ? AND lq.is_active = 1",
            [$lessonQuestionId, $lessonId]
        );
        if (!$lq) { return ['ok' => false, 'error' => 'Question not found on this lesson.']; }

        $used = (int)Database::fetchValue(
            "SELECT COUNT(*) FROM student_question_attempts WHERE student_id = ? AND lesson_question_id = ?",
            [$studentId, $lessonQuestionId]
        );
        $alreadyPassed = (bool)Database::fetchValue(
            "SELECT 1 FROM student_question_attempts WHERE student_id = ? AND lesson_question_id = ? AND is_correct = 1",
            [$studentId, $lessonQuestionId]
        );
        if ($alreadyPassed) {
            return ['ok' => true, 'is_correct' => true, 'needs_review' => false, 'score' => 100.0, 'passed' => true, 'attempts_remaining' => 0, 'feedback' => 'Already completed.'];
        }

        $max = (int)$lq['max_attempts'];
        $allowRetry = (bool)$lq['allow_retry'];
        if (!$allowRetry && $used >= 1) {
            return ['ok' => false, 'error' => 'No retries left for this question.'];
        }
        if ($max > 0 && $used >= $max) {
            return ['ok' => false, 'error' => 'Maximum attempts reached.'];
        }

        $handler = QuestionTypeRegistry::for($lq['type_slug']);
        if (!$handler) { return ['ok' => false, 'error' => 'Unsupported question type.']; }

        unset($response['drawing_path']); // set by the server only
        $drawingPath = null;
        if ($lq['type_slug'] === 'draw') {
            try {
                $drawingPath = Uploader::storePngDataUrl((string)($response['drawing_data_url'] ?? ''), 'questions');
            } catch (\InvalidArgumentException $e) {
                return ['ok' => false, 'error' => $e->getMessage()];
            }
            $response['drawing_path'] = $drawingPath;
        }

        $grade = $handler->grade((int)$lq['qid'], $response);
        $attemptNo = $used + 1;
        $isCorrect = !empty($grade['is_correct']);
        $needsReview = !empty($grade['needs_review']);
        $score = $grade['score'] ?? ($isCorrect ? 100.0 : 0.0);

        try {
            Database::transaction(function () use ($studentId, $courseId, $lessonId, $lessonQuestionId, $attemptNo, $isCorrect, $needsReview, $score, $response) {
                Database::execute(
                    "INSERT INTO student_question_attempts (student_id, lesson_question_id, course_id, attempt_no, is_correct, needs_review, score)
                     VALUES (?,?,?,?,?,?,?)",
                    [$studentId, $lessonQuestionId, $courseId, $attemptNo, $isCorrect ? 1 : 0, $needsReview ? 1 : 0, $score]
                );
                $aid = Database::lastId();
                $responseText = null;
                if (!empty($response['drawing_path'])) {
                    Database::execute(
                        "INSERT INTO student_question_responses (attempt_id, drawing_path) VALUES (?,?)",
                        [$aid, $response['drawing_path']]
                    );
                } elseif (!empty($response['option_ids']) && is_array($response['option_ids'])) {
                    foreach ($response['option_ids'] as $oid) {
                        Database::execute(
                            "INSERT INTO student_question_responses (attempt_id, option_id) VALUES (?,?)",
                            [$aid, (int)$oid]
                        );
                    }
                } elseif (isset($response['x'], $response['y'])) {
                    $responseText = json_encode(['x' => $response['x'], 'y' => $response['y']]);
                    Database::execute(
                        "INSERT INTO student_question_responses (attempt_id, response_text) VALUES (?,?)",
                        [$aid, $responseText]
                    );
                } elseif (!empty($response['order']) && is_array($response['order'])) {
                    $puzzleOrder = implode(',', array_map('intval', $response['order']));
                    Database::execute(
                        "INSERT INTO student_question_responses (attempt_id, puzzle_order) VALUES (?,?)",
                        [$aid, $puzzleOrder]
                    );
                }
                Database::execute(
                    "INSERT INTO student_learning_activity (student_id, course_id, lesson_id, activity) VALUES (?,?,?, 'question_answered')",
                    [$studentId, $courseId, $lessonId]
                );
            });
        } catch (\Throwable $e) {
            if ($drawingPath !== null) {
                Uploader::delete($drawingPath);
            }
            throw $e;
        }

        if ($needsReview && !empty($access['course']['instructor_id'])) {
            NotificationService::create((int)$access['course']['instructor_id'], 'review_pending', 'Drawing waiting for review',
                mb_substr((string)$access['lesson']['title'], 0, 200), 'instructor/submissions');
        }

        // Raise ceiling after pass
        $gates = self::gates($lessonId, $studentId);
        $duration = (int)$access['lesson']['video_duration_seconds'];
        $newCeiling = self::computeCeiling($gates, $duration, 0);
        if ($isCorrect || $needsReview) {
            // needs_review still blocks mandatory until reviewed? For draw, treat as not unlocking auto-complete but allow continue past gate if policy says so.
            // Spec: draw needs review — unlock playback past gate but not lesson completion credit for that gate as "correct".
            if ($isCorrect || ($needsReview && (bool)$lq['is_mandatory'])) {
                // For draw mandatory: allow moving past so they aren't stuck forever
                if ($needsReview) {
                    $newCeiling = self::computeCeilingAfterDraw($gates, $duration, (int)$lq['timestamp_seconds']);
                }
                Database::execute(
                    "UPDATE student_lesson_progress SET max_permitted_seconds = GREATEST(max_permitted_seconds, ?) WHERE student_id = ? AND lesson_id = ?",
                    [$newCeiling, $studentId, $lessonId]
                );
            }
        }

        $progress = self::ensureProgress($studentId, $lessonId);
        $remaining = self::attemptsRemaining((int)$lq['max_attempts'], (bool)$lq['allow_retry'], $attemptNo, $isCorrect);

        $feedback = $needsReview
            ? 'Submitted for review.'
            : ($isCorrect
                ? ($lq['correct_feedback'] ?: $lq['success_message'] ?: 'Correct!')
                : ($lq['incorrect_feedback'] ?: $lq['failure_message'] ?: 'Not quite.'));

        $showExp = (bool)$lq['show_explanation'];
        $showNotes = (bool)$lq['show_learning_notes'];

        $lessonCompleted = false;
        if ($isCorrect || $needsReview) {
            $lessonCompleted = self::tryCompleteLesson($studentId, $courseId, $lessonId, $access['lesson'], self::gates($lessonId, $studentId));
        }

        return [
            'ok' => true,
            'is_correct' => $isCorrect,
            'needs_review' => $needsReview,
            'score' => $score,
            'passed' => $isCorrect || $alreadyPassed,
            'attempts_remaining' => $remaining,
            'max_permitted' => (int)$progress['max_permitted_seconds'],
            'feedback' => $feedback,
            'explanation' => ($showExp && ($isCorrect || !$lq['allow_retry'] || $remaining === 0)) ? $lq['explanation'] : null,
            'learning_notes' => ($showNotes && !$isCorrect) ? $lq['learning_notes'] : null,
            'resume' => (bool)$lq['resume_after_answer'] && ($isCorrect || $needsReview || $remaining === 0),
            'lesson_completed' => $lessonCompleted,
        ];
    }

    private static function computeCeilingAfterDraw(array $gates, int $duration, int $drawTs): int
    {
        // Treat this draw gate as cleared for playback purposes
        $next = null;
        foreach ($gates as $g) {
            if ($g['timestamp'] <= $drawTs) { continue; }
            if ($g['is_mandatory'] && !$g['passed']) { $next = $g['timestamp']; break; }
        }
        return $next ?? ($duration > 0 ? $duration : 86400);
    }

    public static function tryCompleteLesson(int $studentId, int $courseId, int $lessonId, array $lesson, array $gates): bool
    {
        $progress = self::ensureProgress($studentId, $lessonId);
        if ($progress['status'] === 'completed') { return true; }

        $duration = (int)$lesson['video_duration_seconds'];
        $minPct = max(1, min(100, (int)$lesson['min_watch_percent']));
        $watched = (int)$progress['watched_seconds'];
        $watchOk = $duration <= 0 || ($watched * 100 / $duration) >= $minPct;

        foreach ($gates as $g) {
            if ($g['is_mandatory'] && !$g['passed']) {
                // Draw with needs_review: check if any attempt exists
                if ($g['type_slug'] === 'draw' && $g['attempt_count'] > 0) {
                    continue;
                }
                return false;
            }
        }
        if (!$watchOk) { return false; }

        Database::execute(
            "UPDATE student_lesson_progress SET status = 'completed', completed_at = COALESCE(completed_at, NOW()),
                max_permitted_seconds = GREATEST(max_permitted_seconds, ?)
             WHERE student_id = ? AND lesson_id = ?",
            [$duration, $studentId, $lessonId]
        );
        Database::execute(
            "INSERT INTO student_learning_activity (student_id, course_id, lesson_id, activity) VALUES (?,?,?, 'lesson_completed')",
            [$studentId, $courseId, $lessonId]
        );

        self::refreshCourseProgress($studentId, $courseId);
        return true;
    }

    public static function refreshCourseProgress(int $studentId, int $courseId): void
    {
        $pdo = Database::pdo();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }

        try {
            Database::execute(
                'INSERT IGNORE INTO student_course_progress (student_id, course_id) VALUES (?,?)',
                [$studentId, $courseId]
            );
            $previousStatus = Database::fetchValue(
                'SELECT status FROM student_course_progress WHERE student_id=? AND course_id=? FOR UPDATE',
                [$studentId, $courseId]
            );

            $total = (int)Database::fetchValue(
                "SELECT COUNT(*) FROM course_lessons cl
                 JOIN lessons l ON l.id = cl.lesson_id AND l.deleted_at IS NULL AND l.status = 'published'
                 WHERE cl.course_id = ? AND cl.is_required = 1",
                [$courseId]
            );
            $done = (int)Database::fetchValue(
                "SELECT COUNT(*) FROM course_lessons cl
                 JOIN lessons l ON l.id = cl.lesson_id AND l.deleted_at IS NULL AND l.status = 'published'
                 JOIN student_lesson_progress slp ON slp.lesson_id = cl.lesson_id AND slp.student_id = ? AND slp.status = 'completed'
                 WHERE cl.course_id = ? AND cl.is_required = 1",
                [$studentId, $courseId]
            );
            $started = $done > 0 ? 1 : (int)Database::fetchValue(
                "SELECT 1 FROM course_lessons cl
                 JOIN lessons l ON l.id = cl.lesson_id AND l.deleted_at IS NULL AND l.status = 'published'
                 JOIN student_lesson_progress slp ON slp.lesson_id = cl.lesson_id AND slp.student_id = ?
                 WHERE cl.course_id = ? AND cl.is_required = 1 AND slp.status = 'in_progress'
                 LIMIT 1",
                [$studentId, $courseId]
            );
            $pct = $total > 0 ? round(100 * $done / $total, 2) : 0;
            $status = $total > 0 && $done >= $total
                ? 'completed'
                : ($done > 0 || $started ? 'in_progress' : 'not_started');

            Database::execute(
                "INSERT INTO student_course_progress (student_id, course_id, completed_lessons, total_lessons, progress_percent, status, completed_at)
                 VALUES (?,?,?,?,?,?, IF(?='completed', NOW(), NULL))
                 ON DUPLICATE KEY UPDATE completed_lessons=VALUES(completed_lessons), total_lessons=VALUES(total_lessons),
                   progress_percent=VALUES(progress_percent), status=VALUES(status),
                   completed_at=IF(VALUES(status)='completed', COALESCE(completed_at, NOW()), completed_at)",
                [$studentId, $courseId, $done, $total, $pct, $status, $status]
            );

            if ($status === 'completed') {
                if ($previousStatus !== 'completed') {
                    Database::execute(
                        "INSERT INTO student_learning_activity (student_id, course_id, activity) VALUES (?,?, 'course_completed')",
                        [$studentId, $courseId]
                    );
                }
                CertificateService::tryIssueOnCourseComplete($studentId, $courseId);
            }

            if ($ownsTransaction) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function curriculumState(int $courseId, int $studentId): array
    {
        $rows = CourseService::curriculum($courseId);
        $out = [];
        foreach ($rows as $r) {
            $p = Database::fetchOne(
                "SELECT status FROM student_lesson_progress WHERE student_id=? AND lesson_id=?",
                [$studentId, $r['lesson_id']]
            );
            $out[] = $r + [
                'progress_status' => $p['status'] ?? 'not_started',
                'completed' => ($p['status'] ?? '') === 'completed',
            ];
        }
        return $out;
    }
}
