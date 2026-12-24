<?php
declare(strict_types=1);
namespace App\Controllers\Student;

use App\Services\FaceService;
use Core\{Auth, Controller};

/** JSON endpoints used by public/assets/js/face-verify.js plus the student's biometric privacy page. */
final class FaceController extends Controller
{
    private function body(): array
    {
        $raw = trim((string)file_get_contents('php://input'));
        $d = $raw !== '' ? json_decode($raw, true) : null;
        return is_array($d) ? $d : $_POST;
    }

    /** Course must have face verification active and the student must be enrolled; otherwise 403. */
    private function protectedCourse(int $courseId): array
    {
        $sid = (int)Auth::id();
        $policy = $courseId > 0 ? FaceService::effective($courseId) : null;
        if (!$policy || !FaceService::enrolled($sid, $courseId)) {
            json_response(['ok' => false, 'error' => 'Face verification is not available for this course.'], 403);
        }
        return [$sid, $policy];
    }

    public function privacy(): void
    {
        $sid = (int)Auth::id();
        $this->view('student/face_privacy', [
            'title' => 'Biometric privacy',
            'profile' => FaceService::profileSummary($sid),
            'settings' => FaceService::globalSettings(),
            'scripts' => ['js/face-verify.js'],
            'faceBootstrap' => ['mode' => 'register-only', 'csrf' => csrf_token(), 'base' => url('student/face'), 'assets' => asset('vendor/face-api')],
        ]);
    }

    public function register(): void
    {
        $b = $this->body();
        $sid = (int)Auth::id();
        $courseId = (int)($b['course_id'] ?? 0);
        if ($courseId > 0) { $this->protectedCourse($courseId); }
        elseif (!FaceService::globalSettings()['enabled']) { json_response(['ok' => false, 'error' => 'Face verification is not enabled.'], 403); }
        $res = FaceService::registerReference($sid, $b['descriptor'] ?? null, ($b['consent'] ?? false) === true, $courseId ?: null);
        json_response($res, $res['ok'] ? 200 : 422);
    }

    public function consent(): void
    {
        $b = $this->body();
        [$sid] = $this->protectedCourse((int)($b['course_id'] ?? 0));
        if (!FaceService::hasReference($sid)) { json_response(['ok' => false, 'error' => 'Register your reference face first.', 'code' => 'no_reference'], 409); }
        if (($b['consent'] ?? false) !== true) { json_response(['ok' => false, 'error' => 'Consent is required.'], 422); }
        FaceService::recordConsent($sid, (int)$b['course_id'], 'granted');
        json_response(['ok' => true]);
    }

    public function session(): void
    {
        $b = $this->body();
        $courseId = (int)($b['course_id'] ?? 0);
        $this->protectedCourse($courseId);
        $lesson = (int)($b['lesson_id'] ?? 0) ?: null;
        $res = FaceService::startSession((int)Auth::id(), $courseId, $lesson, (string)($b['type'] ?? 'start'));
        json_response($res, $res['ok'] ? 200 : (int)($res['status'] ?? (isset($res['code']) ? 409 : 422)));
    }

    public function verify(): void
    {
        $b = $this->body();
        $res = FaceService::submit(
            (int)Auth::id(), (string)($b['token'] ?? ''), $b['descriptor'] ?? null,
            max(0, min(10, (int)($b['face_count'] ?? 0))), is_array($b['meta'] ?? null) ? $b['meta'] : []);
        json_response($res, 200);   // verification outcomes are data, not HTTP errors
    }

    public function event(): void
    {
        $b = $this->body();
        $courseId = (int)($b['course_id'] ?? 0);
        [$sid] = $this->protectedCourse($courseId);
        $lesson = (int)($b['lesson_id'] ?? 0);
        if ($lesson < 1 || !\App\Services\LearningService::access($sid, $courseId, $lesson)['ok']) { json_response(['ok' => false], 403); }
        json_response(FaceService::recordClientEvent($sid, $courseId, $lesson, (string)($b['type'] ?? ''), is_array($b['meta'] ?? null) ? $b['meta'] : []));
    }

    public function delete(): void
    {
        FaceService::deleteReference((int)Auth::id());
        flash('success', 'Your reference face and all consents have been deleted. Courses that require face verification will ask you to register again.');
        redirect('student/privacy/face');
    }
}
