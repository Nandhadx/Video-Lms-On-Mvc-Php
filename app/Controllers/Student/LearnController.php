<?php
declare(strict_types=1);
namespace App\Controllers\Student;

use App\Services\{CourseService, FaceService, LearningService, StudentPreferences, VideoService};
use Core\{Auth, Controller, Database, Session};

final class LearnController extends Controller
{
    /** Player page: /student/learn/{courseSlug}/{lessonSlug} */
    public function show(string $courseKey, string $lessonKey): void
    {
        $courseRoute = $this->findCourseRoute($courseKey);
        $lessonRoute = $courseRoute
            ? $this->findLessonRoute((int)$courseRoute['id'], $lessonKey)
            : null;
        if (!$courseRoute || !$lessonRoute) {
            flash('danger', 'Lesson not available in this course.');
            redirect('student/courses');
        }
        if ($courseKey !== $courseRoute['slug'] || $lessonKey !== $lessonRoute['slug']) {
            redirect('student/learn/' . $courseRoute['slug'] . '/' . $lessonRoute['slug']);
        }

        $sid = Auth::id();
        $cid = (int)$courseRoute['id'];
        $lid = (int)$lessonRoute['id'];
        $studentPreferences = StudentPreferences::get($sid);
        $access = LearningService::access($sid, $cid, $lid);
        if (!$access['ok']) {
            flash('danger', $access['error']);
            redirect('student/courses');
        }

        $lesson = $access['lesson'];
        $course = $access['course'];
        $progress = LearningService::ensureProgress($sid, $lid);
        $gates = LearningService::gates($lid, $sid);
        $curriculum = LearningService::curriculumState($cid, $sid);
        $nextLesson = null;
        foreach ($curriculum as $index => $curriculumLesson) {
            if ((int)$curriculumLesson['lesson_id'] === $lid && isset($curriculum[$index + 1])) {
                $nextLesson = $curriculum[$index + 1];
                break;
            }
        }
        $player = VideoService::playerConfig(
            $lesson['video_provider'],
            $lesson['video_external_id'],
            $lesson['video_url']
        );

        // Face verification (only for courses that enabled it; otherwise $faceGate['required'] is false and nothing below changes).
        Session::set(self::faceLoadKey($cid, $lid), time());
        $faceGate = FaceService::gate($sid, $cid, $lid, (int)Session::get(self::faceLoadKey($cid, $lid)), (int)$progress['last_position_seconds']);
        $faceLocked = !empty($faceGate['required']);
        if ($player['type'] === 'video' && VideoService::isProtected((string)$lesson['video_url'])) { $player['src'] = url("student/stream/$cid/$lid"); }

        // First open: mark in progress / activity
        if ($progress['status'] === 'not_started' && !$faceLocked) {
            Database::execute(
                "UPDATE student_lesson_progress SET status='in_progress' WHERE student_id=? AND lesson_id=?",
                [$sid, $lid]
            );
            Database::execute(
                "INSERT INTO student_learning_activity (student_id, course_id, lesson_id, activity) VALUES (?,?,?, 'lesson_started')",
                [$sid, $cid, $lid]
            );
            LearningService::refreshCourseProgress($sid, $cid);
            $progress = LearningService::ensureProgress($sid, $lid);
        }

        $nextGate = LearningService::nextMandatoryGateTs($gates);
        $duration = (int)$lesson['video_duration_seconds'];
        $maxPermitted = (int)$progress['max_permitted_seconds'];
        if ($maxPermitted === 0) {
            $maxPermitted = $nextGate !== null ? $nextGate : ($duration > 0 ? $duration : 0);
            Database::execute(
                "UPDATE student_lesson_progress SET max_permitted_seconds=? WHERE student_id=? AND lesson_id=?",
                [$maxPermitted, $sid, $lid]
            );
        }

        $faceBootstrap = null;
        if (!empty($faceGate['policy'])) {
            $fp = $faceGate['policy'];
            $faceBootstrap = [
                'courseId' => $cid, 'lessonId' => $lid,
                'locked' => $faceLocked, 'type' => $faceGate['type'] ?? null, 'reason' => $faceGate['reason'] ?? null,
                'lockedUntil' => $faceGate['locked_until'] ?? null,
                'policy' => [
                    'matching' => $fp['matching'], 'periodic' => $fp['periodic'], 'intervalMinutes' => $fp['interval'],
                    'multiFace' => $fp['multi_face'], 'absence' => $fp['absence'], 'absenceSeconds' => $fp['absence_seconds'],
                    'failPause' => $fp['fail_pause'], 'failPopup' => $fp['fail_popup'], 'failRetry' => $fp['fail_retry'],
                    'maxAttempts' => $fp['max_attempts'], 'reviewContact' => FaceService::globalSettings()['review_contact'],
                ],
                'endpoints' => [
                    'register' => url('student/face/register'), 'consent' => url('student/face/consent'),
                    'session' => url('student/face/session'), 'verify' => url('student/face/verify'),
                    'event' => url('student/face/event'), 'privacy' => url('student/privacy/face'),
                ],
                'assets' => asset('vendor/face-api'),
            ];
        }

        $this->view('student/learn', [
            'title' => $lesson['title'],
            'course' => $course,
            'lesson' => $lesson,
            'progress' => $progress,
            'gates' => $gates,
            'curriculum' => $curriculum,
            'next_lesson' => $nextLesson,
            'player' => $player,
            'videojs' => $player['type'] === 'video',
            'max_permitted' => $maxPermitted,
            'face_locked' => $faceLocked,
            'face_enabled' => $faceBootstrap !== null,
            'bootstrap' => ($faceBootstrap !== null ? ['face' => $faceBootstrap] : []) + [
                'courseId' => $cid,
                'lessonId' => $lid,
                'provider' => $lesson['video_provider'],
                'duration' => $duration,
                'startAt' => min((int)$progress['last_position_seconds'], $maxPermitted),
                'maxPermitted' => $maxPermitted,
                'gates' => array_map(static function ($g) {
                    // Strip server-only fields from client bootstrap where needed; explanation only after answer
                    return [
                        'lesson_question_id' => $g['lesson_question_id'],
                        'timestamp' => $g['timestamp'],
                        'is_mandatory' => $g['is_mandatory'],
                        'pause_video' => $g['pause_video'],
                        'resume_after_answer' => $g['resume_after_answer'],
                        'show_explanation' => $g['show_explanation'],
                        'show_learning_notes' => $g['show_learning_notes'],
                        'allow_retry' => $g['allow_retry'],
                        'max_attempts' => $g['max_attempts'],
                        'title' => $g['title'],
                        'description' => $g['description'],
                        'difficulty' => $g['difficulty'],
                        'image' => $g['image'],
                        'hint' => $g['hint'],
                        'type_slug' => $g['type_slug'],
                        'allow_multiple' => $g['allow_multiple'],
                        'payload' => $g['payload'],
                        'passed' => $g['passed'],
                        'attempt_count' => $g['attempt_count'],
                        'attempts_remaining' => $g['attempts_remaining'],
                        'correct_feedback' => $g['correct_feedback'],
                        'incorrect_feedback' => $g['incorrect_feedback'],
                    ];
                }, $gates),
                'endpoints' => [
                    'progress' => url('student/learn/' . $course['slug'] . '/' . $lesson['slug'] . '/progress'),
                    'answer' => url('student/learn/' . $course['slug'] . '/' . $lesson['slug'] . '/answer'),
                ],
                'csrf' => csrf_token(),
                'mediaBase' => url('media'),
                'preferences' => [
                    'readQuestionsAloud' => (bool)$studentPreferences['read_questions_aloud'],
                    'questionPopupSound' => (bool)$studentPreferences['question_popup_sound'],
                ],
            ],
        ]);
    }

    /** Convenience: /student/learn/{courseSlug} → first incomplete lesson */
    public function courseEntry(string $courseKey): void
    {
        $course = $this->findCourseRoute($courseKey);
        if (!$course) {
            flash('danger', 'Course not found.');
            redirect('student/courses');
        }

        $sid = Auth::id();
        $cid = (int)$course['id'];
        $enrolled = Database::fetchValue(
            "SELECT 1 FROM course_enrollments WHERE student_id=? AND course_id=? AND status='active'",
            [$sid, $cid]
        );
        if (!$enrolled) {
            $courseAccess = Database::fetchOne(
                "SELECT id, is_free, publish_status, approval_status
                 FROM courses
                 WHERE id=? AND deleted_at IS NULL",
                [$cid]
            );
            if (
                $courseAccess
                && (int)$courseAccess['is_free'] === 1
                && $courseAccess['publish_status'] === 'published'
                && $courseAccess['approval_status'] === 'approved'
            ) {
                CourseService::selfEnrollFree($cid, $sid);
                $enrolled = Database::fetchValue(
                    "SELECT 1 FROM course_enrollments WHERE student_id=? AND course_id=? AND status='active'",
                    [$sid, $cid]
                );
            }
        }
        if (!$enrolled) {
            flash('danger', 'You are not enrolled in this course.');
            redirect('student/courses');
        }
        LearningService::refreshCourseProgress($sid, $cid);
        $lessons = CourseService::curriculum($cid);
        $target = null;
        foreach ($lessons as $row) {
            if (($row['status'] ?? '') !== 'published' && isset($row['status'])) {
                // curriculum joins lesson status as status from lessons - CourseService uses l.status
            }
            $st = Database::fetchValue(
                "SELECT status FROM student_lesson_progress WHERE student_id=? AND lesson_id=?",
                [$sid, $row['lesson_id']]
            );
            if ($st !== 'completed') {
                $target = $row;
                break;
            }
        }
        if (!$target && $lessons) {
            $target = $lessons[0];
        }
        if (!$target) {
            flash('info', 'This course has no lessons yet.');
            redirect('student/courses');
        }
        redirect('student/learn/' . $course['slug'] . '/' . $target['slug']);
    }

    public function progress(string $courseKey, string $lessonKey): void
    {
        $ids = $this->resolveLearningIds($courseKey, $lessonKey);
        if (!$ids) {
            json_response(['ok' => false, 'error' => 'Lesson not found.'], 404);
        }
        $this->enforceFaceGate($ids);
        $body = $this->jsonBody();
        $position = (int)($body['position'] ?? $_POST['position'] ?? 0);
        $delta = (int)($body['delta_spent'] ?? $_POST['delta_spent'] ?? 0);
        $res = LearningService::reportProgress(Auth::id(), $ids['course_id'], $ids['lesson_id'], $position, $delta);
        json_response($res, $res['ok'] ? 200 : 400);
    }

    public function answer(string $courseKey, string $lessonKey): void
    {
        $ids = $this->resolveLearningIds($courseKey, $lessonKey);
        if (!$ids) {
            json_response(['ok' => false, 'error' => 'Lesson not found.'], 404);
        }
        $this->enforceFaceGate($ids);
        $body = $this->jsonBody();
        $lqid = (int)($body['lesson_question_id'] ?? $_POST['lesson_question_id'] ?? 0);
        $response = $body['response'] ?? [];
        if (!is_array($response)) { $response = []; }
        // Also accept flat option_ids from form-style posts
        if (isset($body['option_ids'])) { $response['option_ids'] = $body['option_ids']; }
        if (isset($body['x'])) { $response['x'] = $body['x']; $response['y'] = $body['y'] ?? null; }
        if (isset($body['order'])) { $response['order'] = $body['order']; }

        $res = LearningService::submitAnswer(Auth::id(), $ids['course_id'], $ids['lesson_id'], $lqid, $response);
        json_response($res, $res['ok'] ? 200 : 400);
    }

    private static function faceLoadKey(int $cid, int $lid): string { return "face_load_{$cid}_{$lid}"; }

    /** Server-side playback authorisation for progress and answer requests (no-op for courses without face verification). */
    private function enforceFaceGate(array $ids): void
    {
        $load = Session::get(self::faceLoadKey($ids['course_id'], $ids['lesson_id']));
        $gate = FaceService::gate((int)Auth::id(), $ids['course_id'], $ids['lesson_id'], $load !== null ? (int)$load : null, 0);
        if (!empty($gate['required'])) {
            if (!empty($gate['policy']['fail_record'])) {
                FaceService::recordEvent((int)Auth::id(), $ids['course_id'], $ids['lesson_id'], 'playback_blocked', 'info', ['reason' => (string)($gate['reason'] ?? '')]);
            }
            json_response(['ok' => false, 'face_required' => true, 'face_type' => $gate['type'] ?? 'start', 'face_reason' => $gate['reason'] ?? null,
                           'error' => 'Identity verification is required to continue.'], 403);
        }
    }

    private function findCourseRoute(string $key): ?array
    {
        $course = Database::fetchOne(
            'SELECT id, slug FROM courses WHERE slug=? AND deleted_at IS NULL',
            [$key]
        );
        if ($course || !ctype_digit($key)) {
            return $course;
        }
        return Database::fetchOne(
            'SELECT id, slug FROM courses WHERE id=? AND deleted_at IS NULL',
            [(int)$key]
        );
    }

    private function findLessonRoute(int $courseId, string $key): ?array
    {
        $lesson = Database::fetchOne(
            'SELECT l.id, l.slug FROM course_lessons cl
             JOIN lessons l ON l.id=cl.lesson_id AND l.deleted_at IS NULL
             WHERE cl.course_id=? AND l.slug=?',
            [$courseId, $key]
        );
        if ($lesson || !ctype_digit($key)) {
            return $lesson;
        }
        return Database::fetchOne(
            'SELECT l.id, l.slug FROM course_lessons cl
             JOIN lessons l ON l.id=cl.lesson_id AND l.deleted_at IS NULL
             WHERE cl.course_id=? AND l.id=?',
            [$courseId, (int)$key]
        );
    }

    private function resolveLearningIds(string $courseKey, string $lessonKey): ?array
    {
        $course = $this->findCourseRoute($courseKey);
        if (!$course) {
            return null;
        }
        $lesson = $this->findLessonRoute((int)$course['id'], $lessonKey);
        if (!$lesson) {
            return null;
        }
        return ['course_id' => (int)$course['id'], 'lesson_id' => (int)$lesson['id']];
    }

    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $trimmed = trim($raw);
        if ($trimmed !== '') {
            $data = json_decode($trimmed, true);
            if (is_array($data)) {
                return $data;
            }
        }
        return $_POST;
    }
}
