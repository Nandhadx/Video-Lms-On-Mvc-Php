<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found.\n");
}

$apply = in_array('--apply', $argv, true);
$root = dirname(__DIR__);
$videoPath = 'assets/videos/demo-black-screen-10min.mp4';
$videoFile = $root . '/public/' . $videoPath;
if (
    !is_file($videoFile)
    || filesize($videoFile) !== 10474592
    || hash_file('sha256', $videoFile) !== 'a5d6c3906b733e653cccd98395921649fdcaa7070f3b3b33b5245e4400272829'
) {
    fwrite(STDERR, "Required 10-minute demo MP4 is missing or does not match the supplied video.\n");
    exit(2);
}

$databaseConfig = require $root . '/config/database.php';
if (($databaseConfig['database'] ?? null) !== 'video_lms') {
    fwrite(STDERR, "Refusing to continue: configured database is not video_lms.\n");
    exit(2);
}

try {
    $pdo = new PDO(
        "mysql:host={$databaseConfig['host']};port={$databaseConfig['port']};dbname={$databaseConfig['database']};charset={$databaseConfig['charset']}",
        $databaseConfig['username'],
        $databaseConfig['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    if ((string)$pdo->query('SELECT DATABASE()')->fetchColumn() !== 'video_lms') {
        throw new RuntimeException('Active database connection is not video_lms.');
    }

    $pdo->beginTransaction();
    $lessons = $pdo->query(
        'SELECT id FROM lessons WHERE deleted_at IS NULL ORDER BY id'
    )->fetchAll(PDO::FETCH_COLUMN);
    if (!$lessons) {
        throw new RuntimeException('No active lessons were found.');
    }

    $schedule = [60, 150, 240, 330, 540];
    $timelineUpdate = $pdo->prepare(
        'UPDATE lesson_questions SET timestamp_seconds=? WHERE id=? AND lesson_id=?'
    );
    foreach ($lessons as $lessonId) {
        $questionQuery = $pdo->prepare(
            'SELECT id, question_id FROM lesson_questions
             WHERE lesson_id=? AND is_active=1
             ORDER BY timestamp_seconds, id'
        );
        $questionQuery->execute([(int)$lessonId]);
        $questions = $questionQuery->fetchAll();
        if (count($questions) !== count($schedule)
            || count(array_unique(array_column($questions, 'question_id'))) !== count($schedule)) {
            throw new RuntimeException("Lesson $lessonId must have five distinct active questions before retiming.");
        }
        foreach ($questions as $index => $question) {
            $timelineUpdate->execute([$schedule[$index], (int)$question['id'], (int)$lessonId]);
        }
    }

    $videoUpdate = $pdo->prepare(
        "UPDATE lessons
         SET video_provider='mp4', video_url=?, video_external_id=NULL, video_duration_seconds=600
         WHERE deleted_at IS NULL"
    );
    $videoUpdate->execute([$videoPath]);

    $pdo->exec(
        "UPDATE courses
         SET description=REPLACE(
             description,
             'Sintel by Blender Foundation, licensed under CC BY 3.0. Film details: https://durian.blender.org/about/ ; license: https://creativecommons.org/licenses/by/3.0/ .',
             'The supplied black-screen demo video is used for timed lesson checkpoint testing.'
         )
         WHERE description LIKE '%Sintel by Blender Foundation%'"
    );
    $pdo->exec(
        "UPDATE lessons
         SET description=CONCAT(
             'Lesson focus: ', title,
             '. The supplied black-screen demo video is used for timed lesson checkpoint testing.'
         )
         WHERE description LIKE '%Sintel by Blender Foundation%'
            OR description LIKE 'Learn to % in the context of %'"
    );
    $pdo->exec(
        "UPDATE questions
         SET description='Timed checkpoint practice for the supplied 10-minute demo video. Use the lesson notes to answer.'
         WHERE description LIKE '%14:48 demo video%'"
    );

    $pdo->exec(
        "INSERT INTO admin_settings (setting_key, setting_value)
         VALUES ('allowed_video_providers','mp4')
         ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)"
    );
    $pdo->exec(
        'UPDATE courses c
         SET duration_minutes=CEIL((
             SELECT COALESCE(SUM(l.video_duration_seconds),0)
             FROM course_lessons cl
             JOIN lessons l ON l.id=cl.lesson_id AND l.deleted_at IS NULL
             WHERE cl.course_id=c.id
         )/60)
         WHERE c.deleted_at IS NULL'
    );

    $progressRows = $pdo->query(
        "SELECT slp.student_id, slp.lesson_id, slp.status, slp.last_position_seconds,
                slp.watched_seconds
         FROM student_lesson_progress slp
         JOIN lessons l ON l.id=slp.lesson_id AND l.deleted_at IS NULL"
    )->fetchAll();
    $pendingGateQuery = $pdo->prepare(
        "SELECT lq.timestamp_seconds,
                EXISTS(
                    SELECT 1 FROM student_question_attempts a
                    WHERE a.student_id=? AND a.lesson_question_id=lq.id
                      AND (a.is_correct=1 OR (qt.slug='draw' AND a.needs_review=1))
                ) AS passed
         FROM lesson_questions lq
         JOIN questions q ON q.id=lq.question_id
         JOIN question_types qt ON qt.id=q.type_id
         WHERE lq.lesson_id=? AND lq.is_active=1 AND lq.is_mandatory=1
         ORDER BY lq.timestamp_seconds, lq.id"
    );
    $progressUpdate = $pdo->prepare(
        'UPDATE student_lesson_progress
         SET last_position_seconds=?, watched_seconds=?, max_permitted_seconds=?
         WHERE student_id=? AND lesson_id=?'
    );
    foreach ($progressRows as $progress) {
        $pendingGateQuery->execute([(int)$progress['student_id'], (int)$progress['lesson_id']]);
        $maxPermitted = 600;
        if ($progress['status'] !== 'completed') {
            foreach ($pendingGateQuery->fetchAll() as $gate) {
                if (!(int)$gate['passed']) {
                    $maxPermitted = (int)$gate['timestamp_seconds'];
                    break;
                }
            }
        } else {
            $pendingGateQuery->fetchAll();
        }
        $progressUpdate->execute([
            min(600, $maxPermitted, (int)$progress['last_position_seconds']),
            min(600, (int)$progress['watched_seconds']),
            $maxPermitted,
            (int)$progress['student_id'],
            (int)$progress['lesson_id'],
        ]);
    }

    $wrongVideos = (int)$pdo->query(
        "SELECT COUNT(*) FROM lessons
         WHERE deleted_at IS NULL
           AND (video_provider<>'mp4' OR video_url<>'assets/videos/demo-black-screen-10min.mp4'
                OR video_external_id IS NOT NULL OR video_duration_seconds<>600)"
    )->fetchColumn();
    $invalidTimelines = (int)$pdo->query(
        "SELECT COUNT(*) FROM (
            SELECT l.id FROM lessons l
            LEFT JOIN lesson_questions lq ON lq.lesson_id=l.id AND lq.is_active=1
            WHERE l.deleted_at IS NULL
            GROUP BY l.id
            HAVING COUNT(lq.id)<>5 OR MAX(lq.timestamp_seconds)>=600
                OR MIN(lq.timestamp_seconds)<1
        ) invalid_lessons"
    )->fetchColumn();
    if ($wrongVideos !== 0 || $invalidTimelines !== 0) {
        throw new RuntimeException('Post-update checks failed; updates were rolled back.');
    }

    if ($apply) {
        $pdo->commit();
        echo "Updated " . count($lessons) . " lessons to the supplied 10-minute MP4; five checkpoints now run at 1:00, 2:30, 4:00, 5:30, and 9:00.\n";
        echo "Existing enrollments and completion statuses were preserved; progress positions and anti-skip limits were adjusted safely.\n";
    } else {
        $pdo->rollBack();
        echo "Preflight passed for " . count($lessons) . " lessons. No database rows were changed. Re-run with --apply to apply the update.\n";
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "MP4 migration failed; database transaction was rolled back: {$e->getMessage()}\n");
    exit(1);
}
