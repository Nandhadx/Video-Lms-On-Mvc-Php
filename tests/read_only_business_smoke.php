<?php
declare(strict_types=1);

require dirname(__DIR__) . '/core/bootstrap.php';

use App\Services\CertificateService;
use App\Services\CourseService;
use App\Services\LearningService;
use App\Services\PaymentService;
use App\Services\PlanService;
use App\Services\Questions\QuestionTypeRegistry;
use App\Services\SubscriptionService;
use App\Services\Uploader;
use App\Services\VideoService;
use Core\Database;

if (Database::fetchValue('SELECT DATABASE()') !== 'video_lms') {
    fwrite(STDERR, "Refusing to run outside the video_lms demo database.\n");
    exit(2);
}

$passed = 0;
$failed = 0;

$check = static function (string $name, bool $result) use (&$passed, &$failed): void {
    if ($result) {
        $passed++;
        echo "ok   $name\n";
    } else {
        $failed++;
        echo "FAIL $name\n";
    }
};

$check('15 active courses', (int)Database::fetchValue("SELECT COUNT(*) FROM courses WHERE deleted_at IS NULL") === 15);
$check('75 published lessons', (int)Database::fetchValue("SELECT COUNT(*) FROM lessons WHERE deleted_at IS NULL AND status='published'") === 75);
$check('375 active timeline questions', (int)Database::fetchValue("SELECT COUNT(*) FROM lesson_questions WHERE is_active=1") === 375);
$check(
    'every course has five lessons',
    (int)Database::fetchValue(
        'SELECT COUNT(*) FROM (
            SELECT c.id FROM courses c
            LEFT JOIN course_lessons cl ON cl.course_id=c.id
            GROUP BY c.id HAVING COUNT(cl.id) <> 5
        ) invalid_courses'
    ) === 0
);
$check(
    'every lesson has five active questions',
    (int)Database::fetchValue(
        'SELECT COUNT(*) FROM (
            SELECT l.id FROM lessons l
            LEFT JOIN lesson_questions lq ON lq.lesson_id=l.id AND lq.is_active=1
            GROUP BY l.id HAVING COUNT(lq.id) <> 5
        ) invalid_lessons'
    ) === 0
);
$check(
    'three demo lessons use the supplied YouTube videos',
    (int)Database::fetchValue("SELECT COUNT(*) FROM lessons WHERE video_provider='youtube'") === 3
        && (int)Database::fetchValue(
            "SELECT COUNT(*) FROM lessons
             WHERE video_provider='youtube' AND (
                 (video_external_id='zSwZzC-7B5I' AND video_duration_seconds=376 AND video_url='https://youtu.be/zSwZzC-7B5I?si=GhboGiarEOjEGM1k')
                 OR (video_external_id='ROI30KN7Mig' AND video_duration_seconds=239 AND video_url='https://www.youtube.com/live/ROI30KN7Mig?si=laWxAzsISMRT1jRW')
                 OR (video_external_id='C7oebqj3PCY' AND video_duration_seconds=1022 AND video_url='https://youtu.be/C7oebqj3PCY?si=_z7CZ-1Fw7drJg-o')
             )"
        ) === 3
);
$check(
    'remaining demo lessons use the supplied 10-minute local MP4',
    (int)Database::fetchValue(
        "SELECT COUNT(*) FROM lessons
         WHERE video_provider='mp4' AND video_url=? AND video_external_id IS NULL AND video_duration_seconds=600",
        ['assets/videos/demo-black-screen-10min.mp4']
    ) === 72
);
$check(
    'local MP4 lessons use the five-checkpoint schedule',
    (int)Database::fetchValue(
        "SELECT COUNT(*) FROM (
            SELECT l.id, GROUP_CONCAT(lq.timestamp_seconds ORDER BY lq.timestamp_seconds, lq.id SEPARATOR ',') AS schedule
            FROM lessons l
            LEFT JOIN lesson_questions lq ON lq.lesson_id=l.id AND lq.is_active=1
            WHERE l.deleted_at IS NULL AND l.video_provider='mp4'
            GROUP BY l.id
            HAVING schedule <> '60,150,240,330,540'
        ) invalid_lessons"
    ) === 0
);
$youtubeSchedules = [
    'zSwZzC-7B5I' => '38,94,150,207,338',
    'ROI30KN7Mig' => '24,60,96,132,215',
    'C7oebqj3PCY' => '102,255,409,562,920',
];
$youtubeSchedulesMatch = true;
foreach ($youtubeSchedules as $videoId => $schedule) {
    $actualSchedule = Database::fetchValue(
        "SELECT GROUP_CONCAT(lq.timestamp_seconds ORDER BY lq.timestamp_seconds, lq.id SEPARATOR ',')
         FROM lessons l JOIN lesson_questions lq ON lq.lesson_id=l.id AND lq.is_active=1
         WHERE l.video_provider='youtube' AND l.video_external_id=?",
        [$videoId]
    );
    if ($actualSchedule !== $schedule) {
        $youtubeSchedulesMatch = false;
        break;
    }
}
$check('YouTube checkpoint schedules fit each video length', $youtubeSchedulesMatch);
$check(
    'demo checkpoint questions allow unlimited retries',
    (int)Database::fetchValue(
        "SELECT COUNT(*) FROM lesson_questions lq
         JOIN lessons l ON l.id=lq.lesson_id
         WHERE l.deleted_at IS NULL
           AND lq.is_active=1
           AND (lq.allow_retry=0 OR lq.max_attempts<>0)"
    ) === 0
);
$check(
    'demo descriptions contain no retired video credits or durations',
    (int)Database::fetchValue(
        "SELECT
            (SELECT COUNT(*) FROM courses WHERE description LIKE '%Sintel%' OR description LIKE '%14:48%')
            + (SELECT COUNT(*) FROM lessons WHERE description LIKE '%Sintel%' OR description LIKE '%14:48%')
            + (SELECT COUNT(*) FROM questions WHERE description LIKE '%14:48%' OR description LIKE '%shared%demo video%')"
    ) === 0
);
$latestGate = (int)Database::fetchValue('SELECT MAX(timestamp_seconds) FROM lesson_questions');
$check(
    'every active checkpoint occurs before its video ends',
    (int)Database::fetchValue(
        'SELECT COUNT(*) FROM lesson_questions lq
         JOIN lessons l ON l.id=lq.lesson_id
         WHERE lq.is_active=1 AND lq.timestamp_seconds >= l.video_duration_seconds'
    ) === 0 && $latestGate === 920
);
$videoFile = dirname(__DIR__) . '/public/assets/videos/demo-black-screen-10min.mp4';
$check('supplied demo MP4 asset is present and unchanged', is_file($videoFile)
    && filesize($videoFile) === 10474592
    && hash_file('sha256', $videoFile) === 'a5d6c3906b733e653cccd98395921649fdcaa7070f3b3b33b5245e4400272829');

$expectedEmails = [
    'admin@demolms.test',
    'instructor1@demolms.test',
    'instructor2@demolms.test',
    'student1@demolms.test',
    'student2@demolms.test',
    'student3@demolms.test',
];
$accountStatement = Database::query(
    'SELECT email, password_hash FROM users WHERE email IN (?, ?, ?, ?, ?, ?)',
    $expectedEmails
);
$accounts = $accountStatement->fetchAll();
$verifiedEmails = [];
foreach ($accounts as $account) {
    if (password_verify('Demo@123', $account['password_hash'])) {
        $verifiedEmails[] = $account['email'];
    }
}
$check('all six demo accounts authenticate with the shared password', count($verifiedEmails) === 6);
$check('all seven question types are registered and seeded', count(QuestionTypeRegistry::slugs()) === 7
    && (int)Database::fetchValue('SELECT COUNT(*) FROM question_types WHERE is_active=1') === 7);
$check(
    'demo completion activity has no duplicate course events',
    (int)Database::fetchValue(
        'SELECT COUNT(*) FROM (
            SELECT student_id, course_id FROM student_learning_activity
            WHERE activity="course_completed"
            GROUP BY student_id, course_id HAVING COUNT(*) > 1
        ) duplicate_events'
    ) === 0
);
$check('currency and subscription plan catalog are available', PaymentService::currency() !== ''
    && count(PlanService::catalog()) === 3);

foreach (QuestionTypeRegistry::slugs() as $slug) {
    $question = Database::fetchOne(
        'SELECT q.id, q.image, q.type_id FROM questions q
         JOIN question_types qt ON qt.id=q.type_id
         WHERE qt.slug=? AND q.status="published" AND q.deleted_at IS NULL
         LIMIT 1',
        [$slug]
    );
    $handler = QuestionTypeRegistry::for($slug);
    $valid = $question !== null && $handler !== null;

    if ($valid && in_array($slug, ['text_options', 'image_text_options', 'image_options', 'text_image_options'], true)) {
        $options = $handler->load((int)$question['id'])['options'];
        $correctIds = [];
        $wrongIds = [];
        foreach ($options as $option) {
            if ((int)$option['is_correct'] === 1) {
                $correctIds[] = (int)$option['id'];
            } else {
                $wrongIds[] = (int)$option['id'];
            }
        }
        $valid = $correctIds !== []
            && $handler->grade((int)$question['id'], ['option_ids' => $correctIds])['is_correct']
            && ($wrongIds === [] || !$handler->grade((int)$question['id'], ['option_ids' => [$wrongIds[0]]])['is_correct'])
            && !array_key_exists('is_correct', $handler->publicPayload((int)$question['id'])['options'][0]);

        if ($slug === 'image_text_options') {
            $valid = $valid && !empty($question['image']);
        } elseif ($slug === 'image_options' || $slug === 'text_image_options') {
            foreach ($options as $option) {
                if (!empty($option['option_image'])) {
                    $valid = $valid && is_file(dirname(__DIR__) . '/uploads/' . $option['option_image']);
                }
            }
        }
    } elseif ($valid && $slug === 'hotspot') {
        $spot = Database::fetchOne(
            'SELECT * FROM question_hotspots WHERE question_id=? AND is_correct=1 LIMIT 1',
            [(int)$question['id']]
        );
        $valid = $spot !== null && !empty($question['image']);
        if ($valid) {
            $point = $spot['shape'] === 'circle'
                ? ['x' => (float)$spot['x'], 'y' => (float)$spot['y']]
                : [
                    'x' => (float)$spot['x'] + (float)$spot['width'] / 2,
                    'y' => (float)$spot['y'] + (float)$spot['height'] / 2,
                ];
            $valid = $handler->grade((int)$question['id'], $point)['is_correct']
                && !$handler->grade((int)$question['id'], ['x' => 99, 'y' => 99])['is_correct'];
        }
    } elseif ($valid && $slug === 'puzzle') {
        $pieces = Database::fetchAll(
            'SELECT id FROM question_puzzle_pieces WHERE question_id=? ORDER BY correct_position',
            [(int)$question['id']]
        );
        $order = array_map('intval', array_column($pieces, 'id'));
        $valid = count($order) >= 2
            && $handler->grade((int)$question['id'], ['order' => $order])['is_correct']
            && !$handler->grade((int)$question['id'], ['order' => array_reverse($order)])['is_correct'];
    } elseif ($valid && $slug === 'draw') {
        $result = $handler->grade(
            (int)$question['id'],
            ['drawing_path' => 'questions/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.png']
        );
        $valid = !empty($result['needs_review']) && $result['score'] === null;
    }

    $check("$slug handler grades seeded sample correctly", $valid);
}

$drawingPath = null;
$drawingStored = false;
try {
    $drawingPath = Uploader::storePngDataUrl(
        'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC',
        'questions'
    );
    $drawingStored = (bool)preg_match('#^questions/[a-f0-9]{32}\.png$#', $drawingPath)
        && is_file(dirname(__DIR__) . '/uploads/' . $drawingPath);
} finally {
    if ($drawingPath !== null) {
        Uploader::delete($drawingPath);
    }
}
$drawingRemoved = $drawingPath === null || !is_file(dirname(__DIR__) . '/uploads/' . $drawingPath);
$invalidDrawingRejected = false;
try {
    Uploader::storePngDataUrl('data:image/png;base64,not-a-png', 'questions');
} catch (InvalidArgumentException $e) {
    $invalidDrawingRejected = true;
}
$check(
    'draw submissions are safely stored, cleaned up, and invalid image data is rejected',
    $drawingStored && $drawingRemoved && $invalidDrawingRejected
);

$drawGate = Database::fetchOne(
    'SELECT lq.id, lq.lesson_id FROM lesson_questions lq
     JOIN questions q ON q.id=lq.question_id
     JOIN question_types qt ON qt.id=q.type_id
     WHERE qt.slug="draw" AND lq.is_active=1 AND q.status="published" AND q.deleted_at IS NULL
     LIMIT 1'
);
$pendingDrawClearsGate = false;
if ($drawGate) {
    $drawStudentId = (int)Database::fetchValue(
        'SELECT id FROM users WHERE email=?',
        ['student1@demolms.test']
    );
    $pdo = Database::pdo();
    $pdo->beginTransaction();
    try {
        $nextAttempt = (int)Database::fetchValue(
            'SELECT COALESCE(MAX(attempt_no),0)+1 FROM student_question_attempts
             WHERE student_id=? AND lesson_question_id=?',
            [$drawStudentId, (int)$drawGate['id']]
        );
        Database::execute(
            'INSERT INTO student_question_attempts
             (student_id, lesson_question_id, attempt_no, is_correct, needs_review, score)
             VALUES (?,?,?,0,1,NULL)',
            [$drawStudentId, (int)$drawGate['id'], $nextAttempt]
        );
        foreach (LearningService::gates((int)$drawGate['lesson_id'], $drawStudentId) as $gate) {
            if ((int)$gate['lesson_question_id'] === (int)$drawGate['id']) {
                $pendingDrawClearsGate = !empty($gate['passed']);
                break;
            }
        }
        $pdo->rollBack();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
$check('pending draw submission clears its timeline gate', $pendingDrawClearsGate);

$studentId = (int)Database::fetchValue(
    'SELECT id FROM users WHERE email=?',
    ['student1@demolms.test']
);
$course = Database::fetchOne(
    'SELECT * FROM courses WHERE is_free=1 AND deleted_at IS NULL ORDER BY id LIMIT 1'
);
$otherCourse = Database::fetchOne(
    'SELECT id FROM courses WHERE is_free=0 AND deleted_at IS NULL ORDER BY id LIMIT 1'
);
$curriculum = $course ? CourseService::curriculum((int)$course['id']) : [];
$access = $course && $curriculum
    ? LearningService::access($studentId, (int)$course['id'], (int)$curriculum[0]['lesson_id'])
    : ['ok' => false];
$crossCourseAccess = $course && $otherCourse && $curriculum
    ? LearningService::access($studentId, (int)$otherCourse['id'], (int)$curriculum[0]['lesson_id'])
    : ['ok' => true];
$check('enrolled student can open a lesson in the course curriculum', !empty($access['ok']));
$check('lesson from another course is rejected', empty($crossCourseAccess['ok']));
$check('free course access and paid-course subscription gate work', $course
    && !empty(SubscriptionService::canAccessCourse($studentId, $course)['ok'])
    && $otherCourse
    && empty(SubscriptionService::canAccessCourse(
        $studentId,
        CourseService::find((int)$otherCourse['id'])
    )['ok']));
$check('active student lesson exposes all five timeline gates', $curriculum
    && count(LearningService::gates((int)$curriculum[0]['lesson_id'], $studentId)) === 5);

$progressCandidate = Database::fetchOne(
    "SELECT e.course_id, cl.lesson_id, l.video_duration_seconds, l.min_watch_percent
     FROM course_enrollments e
     JOIN course_lessons cl ON cl.course_id=e.course_id AND cl.is_required=1
     JOIN lessons l ON l.id=cl.lesson_id AND l.deleted_at IS NULL AND l.status='published'
     LEFT JOIN student_lesson_progress slp ON slp.student_id=e.student_id AND slp.lesson_id=l.id
     WHERE e.student_id=? AND e.status='active'
       AND (slp.lesson_id IS NULL OR slp.status='not_started')
     ORDER BY e.course_id, cl.sort_order LIMIT 1",
    [$studentId]
);
$heartbeatWorks = false;
if ($progressCandidate) {
    $firstGate = Database::fetchValue(
        'SELECT timestamp_seconds FROM lesson_questions
         WHERE lesson_id=? AND is_active=1 AND is_mandatory=1
         ORDER BY timestamp_seconds, id LIMIT 1',
        [(int)$progressCandidate['lesson_id']]
    );
    if ($firstGate !== false) {
        $position = max(1, min(10, (int)$firstGate));
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $heartbeat = LearningService::reportProgress(
                $studentId,
                (int)$progressCandidate['course_id'],
                (int)$progressCandidate['lesson_id'],
                $position,
                5
            );
            $courseStatus = Database::fetchValue(
                'SELECT status FROM student_course_progress WHERE student_id=? AND course_id=?',
                [$studentId, (int)$progressCandidate['course_id']]
            );
            $heartbeatWorks = !empty($heartbeat['ok'])
                && (int)$heartbeat['last_position'] === $position
                && $heartbeat['status'] === 'in_progress'
                && $courseStatus === 'in_progress';
            $pdo->rollBack();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
$check('first progress heartbeat starts the lesson and course', $heartbeatWorks);

$completionWorks = false;
if ($progressCandidate) {
    $courseId = (int)$progressCandidate['course_id'];
    $lessonId = (int)$progressCandidate['lesson_id'];
    $totalRequired = (int)Database::fetchValue(
        "SELECT COUNT(*) FROM course_lessons cl
         JOIN lessons l ON l.id=cl.lesson_id AND l.deleted_at IS NULL AND l.status='published'
         WHERE cl.course_id=? AND cl.is_required=1",
        [$courseId]
    );
    $doneBefore = (int)Database::fetchValue(
        "SELECT COUNT(*) FROM course_lessons cl
         JOIN lessons l ON l.id=cl.lesson_id AND l.deleted_at IS NULL AND l.status='published'
         JOIN student_lesson_progress slp ON slp.lesson_id=cl.lesson_id AND slp.student_id=? AND slp.status='completed'
         WHERE cl.course_id=? AND cl.is_required=1",
        [$studentId, $courseId]
    );
    $accessForCompletion = LearningService::access($studentId, $courseId, $lessonId);
    $lesson = $accessForCompletion['lesson'] ?? null;
    $pdo = Database::pdo();
    $pdo->beginTransaction();
    try {
        if ($lesson && $totalRequired > 0) {
            foreach (LearningService::gates($lessonId, $studentId) as $gate) {
                if (!empty($gate['passed'])) {
                    continue;
                }
                $attemptNo = (int)Database::fetchValue(
                    'SELECT COALESCE(MAX(attempt_no),0)+1 FROM student_question_attempts
                     WHERE student_id=? AND lesson_question_id=?',
                    [$studentId, (int)$gate['lesson_question_id']]
                );
                Database::execute(
                    'INSERT INTO student_question_attempts
                     (student_id, lesson_question_id, attempt_no, is_correct, needs_review, score)
                     VALUES (?,?,?,1,0,100)',
                    [$studentId, (int)$gate['lesson_question_id'], $attemptNo]
                );
            }

            $duration = (int)$lesson['video_duration_seconds'];
            $requiredWatch = max(1, (int)ceil($duration * (int)$lesson['min_watch_percent'] / 100));
            LearningService::ensureProgress($studentId, $lessonId);
            Database::execute(
                "UPDATE student_lesson_progress SET status='in_progress', watched_seconds=?
                 WHERE student_id=? AND lesson_id=?",
                [max(0, $requiredWatch - 1), $studentId, $lessonId]
            );
            $incompleteBeforeThreshold = !LearningService::tryCompleteLesson(
                $studentId,
                $courseId,
                $lessonId,
                $lesson,
                LearningService::gates($lessonId, $studentId)
            );
            Database::execute(
                'UPDATE student_lesson_progress SET watched_seconds=? WHERE student_id=? AND lesson_id=?',
                [$requiredWatch, $studentId, $lessonId]
            );
            $completed = LearningService::tryCompleteLesson(
                $studentId,
                $courseId,
                $lessonId,
                $lesson,
                LearningService::gates($lessonId, $studentId)
            );
            $lessonStatus = Database::fetchValue(
                'SELECT status FROM student_lesson_progress WHERE student_id=? AND lesson_id=?',
                [$studentId, $lessonId]
            );
            $courseProgress = Database::fetchOne(
                'SELECT completed_lessons, total_lessons, progress_percent, status
                 FROM student_course_progress WHERE student_id=? AND course_id=?',
                [$studentId, $courseId]
            );
            $expectedDone = $doneBefore + 1;
            $expectedPercent = round(100 * $expectedDone / $totalRequired, 2);
            $expectedStatus = $expectedDone >= $totalRequired ? 'completed' : 'in_progress';
            $completionWorks = $incompleteBeforeThreshold
                && $completed
                && $lessonStatus === 'completed'
                && $courseProgress
                && (int)$courseProgress['completed_lessons'] === $expectedDone
                && (int)$courseProgress['total_lessons'] === $totalRequired
                && (float)$courseProgress['progress_percent'] === $expectedPercent
                && $courseProgress['status'] === $expectedStatus;
        }
        $pdo->rollBack();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
$check('lesson completion enforces watch threshold and updates course progress', $completionWorks);

$courseCompletionWorks = false;
$courseToComplete = Database::fetchValue(
    "SELECT e.course_id FROM course_enrollments e
     JOIN course_lessons cl ON cl.course_id=e.course_id AND cl.is_required=1
     WHERE e.student_id=? AND e.status='active' LIMIT 1",
    [$studentId]
);
if ($courseToComplete) {
    $courseId = (int)$courseToComplete;
    $requiredLessons = Database::fetchAll(
        "SELECT cl.lesson_id FROM course_lessons cl
         JOIN lessons l ON l.id=cl.lesson_id AND l.deleted_at IS NULL AND l.status='published'
         WHERE cl.course_id=? AND cl.is_required=1",
        [$courseId]
    );
    $pdo = Database::pdo();
    $pdo->beginTransaction();
    try {
        foreach ($requiredLessons as $requiredLesson) {
            Database::execute(
                "INSERT INTO student_lesson_progress (student_id, lesson_id, status, completed_at)
                 VALUES (?,?,'completed',NOW())
                 ON DUPLICATE KEY UPDATE status='completed', completed_at=COALESCE(completed_at,NOW())",
                [$studentId, (int)$requiredLesson['lesson_id']]
            );
        }
        LearningService::refreshCourseProgress($studentId, $courseId);
        $completedCourseProgress = Database::fetchOne(
            'SELECT completed_lessons, total_lessons, progress_percent, status
             FROM student_course_progress WHERE student_id=? AND course_id=?',
            [$studentId, $courseId]
        );
        $courseCompletionWorks = count($requiredLessons) > 0
            && $completedCourseProgress
            && (int)$completedCourseProgress['completed_lessons'] === count($requiredLessons)
            && (int)$completedCourseProgress['total_lessons'] === count($requiredLessons)
            && (float)$completedCourseProgress['progress_percent'] === 100.0
            && $completedCourseProgress['status'] === 'completed';
        $pdo->rollBack();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
$check('completing all required lessons marks the course 100% complete', $courseCompletionWorks);

$completedCourse = Database::fetchOne(
    'SELECT scp.student_id, scp.course_id FROM student_course_progress scp
     JOIN certificates c ON c.student_id=scp.student_id AND c.course_id=scp.course_id
     WHERE scp.status="completed" LIMIT 1'
);
$completionEventsStayStable = false;
if ($completedCourse) {
    $eventCountBefore = (int)Database::fetchValue(
        'SELECT COUNT(*) FROM student_learning_activity
         WHERE student_id=? AND course_id=? AND activity="course_completed"',
        [(int)$completedCourse['student_id'], (int)$completedCourse['course_id']]
    );
    $pdo = Database::pdo();
    $pdo->beginTransaction();
    try {
        LearningService::refreshCourseProgress((int)$completedCourse['student_id'], (int)$completedCourse['course_id']);
        LearningService::refreshCourseProgress((int)$completedCourse['student_id'], (int)$completedCourse['course_id']);
        $eventCountAfter = (int)Database::fetchValue(
            'SELECT COUNT(*) FROM student_learning_activity
             WHERE student_id=? AND course_id=? AND activity="course_completed"',
            [(int)$completedCourse['student_id'], (int)$completedCourse['course_id']]
        );
        $completionEventsStayStable = $eventCountAfter === $eventCountBefore;
        $pdo->rollBack();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
$check('refreshing a completed course does not duplicate completion activity', $completionEventsStayStable);

$certificate = Database::fetchOne('SELECT student_id, course_id FROM certificates ORDER BY id LIMIT 1');
$certificateCheck = $certificate
    ? CertificateService::issueIfEligible((int)$certificate['student_id'], (int)$certificate['course_id'])
    : ['ok' => false, 'created' => true];
$check('certificate issuance is idempotent for an existing certificate', !empty($certificateCheck['ok'])
    && empty($certificateCheck['created']));

$parsedVideo = VideoService::parse('assets/videos/demo-black-screen-10min.mp4');
$player = $parsedVideo['ok']
    ? VideoService::playerConfig($parsedVideo['provider'], $parsedVideo['external_id'], $parsedVideo['url'])
    : [];
$check('local MP4 URL parses and builds a browser-playable source', !empty($parsedVideo['ok'])
    && $parsedVideo['provider'] === 'mp4'
    && $parsedVideo['external_id'] === null
    && $player['type'] === 'video'
    && $player['src'] === url('assets/videos/demo-black-screen-10min.mp4'));

$youtube = VideoService::parse('https://youtu.be/dQw4w9WgXcQ');
$youtubePlayer = $youtube['ok']
    ? VideoService::playerConfig($youtube['provider'], $youtube['external_id'], $youtube['url'])
    : [];
$check('YouTube short URLs parse to a playable privacy-enhanced embed', !empty($youtube['ok'])
    && $youtube['provider'] === 'youtube'
    && $youtube['external_id'] === 'dQw4w9WgXcQ'
    && $youtubePlayer['src'] === 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0&enablejsapi=1');

$providedYoutubeVideos = [
    ['url' => 'https://youtu.be/zSwZzC-7B5I?si=GhboGiarEOjEGM1k', 'id' => 'zSwZzC-7B5I'],
    ['url' => 'https://www.youtube.com/live/ROI30KN7Mig?si=laWxAzsISMRT1jRW', 'id' => 'ROI30KN7Mig'],
    ['url' => 'https://youtu.be/C7oebqj3PCY?si=_z7CZ-1Fw7drJg-o', 'id' => 'C7oebqj3PCY'],
];
$providedYoutubeVideosWork = true;
foreach ($providedYoutubeVideos as $providedVideo) {
    $parsed = VideoService::parse($providedVideo['url']);
    $config = !empty($parsed['ok'])
        ? VideoService::playerConfig($parsed['provider'], $parsed['external_id'], $parsed['url'])
        : [];
    if (
        empty($parsed['ok'])
        || $parsed['provider'] !== 'youtube'
        || $parsed['external_id'] !== $providedVideo['id']
        || $config['type'] !== 'iframe'
        || $config['src'] !== 'https://www.youtube-nocookie.com/embed/' . $providedVideo['id'] . '?rel=0&enablejsapi=1'
    ) {
        $providedYoutubeVideosWork = false;
        break;
    }
}
$check('all supplied YouTube URLs build playable embeds', $providedYoutubeVideosWork);

$vimeoUrl = 'https://vimeo.com/123456789/abcDEF1234?share=copy';
$vimeo = VideoService::parse($vimeoUrl);
$vimeoPlayer = $vimeo['ok']
    ? VideoService::playerConfig($vimeo['provider'], $vimeo['external_id'], $vimeo['url'])
    : [];
$check('unlisted Vimeo share links preserve their privacy hash in the embed URL', !empty($vimeo['ok'])
    && $vimeo['provider'] === 'vimeo'
    && $vimeo['external_id'] === '123456789'
    && $vimeoPlayer['src'] === 'https://player.vimeo.com/video/123456789?h=abcDEF1234');

$s3Url = 'https://video-bucket.s3.us-east-1.amazonaws.com/courses/lesson.mp4?X-Amz-Signature=' . str_repeat('a', 600);
$s3Video = VideoService::parse($s3Url);
$s3Player = $s3Video['ok']
    ? VideoService::playerConfig($s3Video['provider'], $s3Video['external_id'], $s3Video['url'])
    : [];
$check('long S3 MP4 URLs parse and remain intact for native video playback', strlen($s3Url) > 500
    && !empty($s3Video['ok'])
    && $s3Video['provider'] === 'mp4'
    && $s3Player['type'] === 'video'
    && $s3Player['src'] === $s3Url);

echo "RESULT: $passed passed, $failed failed (read-only checks).\n";
exit($failed === 0 ? 0 : 1);
