<?php
use App\Controllers\Public\{AuthController, HomeController};
use App\Controllers\Public\InstallerController;
use App\Controllers\Shared\MediaController;
use App\Controllers\Admin\DashboardController as AdminDash;
use App\Controllers\Instructor\DashboardController as InstructorDash;
use App\Controllers\Student\DashboardController as StudentDash;

/** @var Core\Router $router */
$router->get('/', [HomeController::class, 'index']);
$router->get('/install', [InstallerController::class, 'show']);
$router->post('/install', [InstallerController::class, 'install']);

use App\Controllers\Public\SeoController;
$router->get('/robots.txt', [SeoController::class, 'robots']);
$router->get('/sitemap.xml', [SeoController::class, 'sitemap']);

use App\Controllers\Public\CatalogController;
use App\Controllers\Public\WishlistController;
use App\Controllers\Public\CertificateController as PublicCert;
use App\Controllers\Student\CertificateController as StudentCert;

$router->get('/courses',           [CatalogController::class, 'courses']);
$router->get('/courses/{slug}',    [CatalogController::class, 'course']);
$router->get('/wishlist',          [WishlistController::class, 'index']);
$router->get('/api/wishlist/courses', [WishlistController::class, 'courses']);
$router->get('/pricing',           [CatalogController::class, 'pricing']);
$router->get('/verify-certificate',[PublicCert::class, 'verify']);
$router->post('/verify-certificate',[PublicCert::class, 'verify']);

$router->get('/student/certificates',       [StudentCert::class, 'index'], ['role:student']);
$router->get('/student/certificates/{id}',  [StudentCert::class, 'show'],  ['role:student']);


$router->get('/login',  [AuthController::class, 'showLogin'],  ['guest']);
$router->post('/login', [AuthController::class, 'login'],      ['guest']);
$router->post('/logout',[AuthController::class, 'logout'],     ['auth']);
$router->get('/register',            [AuthController::class, 'showRegisterStudent'],    ['guest']);
$router->post('/register',           [AuthController::class, 'registerStudent'],        ['guest']);
$router->get('/register/instructor', [AuthController::class, 'showRegisterInstructor'], ['guest']);
$router->post('/register/instructor',[AuthController::class, 'registerInstructor'],     ['guest']);

$router->get('/forgot-password',  [AuthController::class, 'showForgot'], ['guest']);
$router->post('/forgot-password', [AuthController::class, 'forgot'],     ['guest']);
$router->get('/reset-password',   [AuthController::class, 'showReset'],  ['guest']);
$router->post('/reset-password',  [AuthController::class, 'reset'],      ['guest']);

use App\Controllers\Shared\NotificationController;
$router->get('/api/notifications',              [NotificationController::class, 'index'],    ['auth']);
$router->post('/api/notifications/{id}/read',   [NotificationController::class, 'markRead'], ['auth']);
$router->post('/api/notifications/read-all',    [NotificationController::class, 'markAll'],  ['auth']);

use App\Controllers\Shared\PushController;
$router->get('/sw.js',                 [PushController::class, 'worker']);
$router->get('/manifest.webmanifest',  [PushController::class, 'manifest']);
$router->get('/api/push/key',          [PushController::class, 'key'],         ['auth']);
$router->post('/api/push/subscribe',   [PushController::class, 'subscribe'],   ['auth']);
$router->post('/api/push/unsubscribe', [PushController::class, 'unsubscribe'], ['auth']);

$router->get('/admin/dashboard',      [AdminDash::class, 'index'],      ['role:admin']);

use App\Controllers\Admin\SettingsController;
use App\Controllers\Admin\ContactController as AdminContact;
use App\Controllers\Admin\ReportController;
use App\Controllers\Public\ContactController as PublicContact;

$router->get('/admin/settings',  [SettingsController::class, 'index'], ['role:admin']);
$router->post('/admin/settings', [SettingsController::class, 'save'],  ['role:admin']);
$router->get('/admin/contacts',            [AdminContact::class, 'index'],  ['role:admin']);
$router->get('/admin/contacts/{id}',       [AdminContact::class, 'show'],   ['role:admin']);
$router->post('/admin/contacts/{id}/status',[AdminContact::class, 'status'],['role:admin']);
$router->get('/admin/reports', [ReportController::class, 'index'], ['role:admin']);
$router->get('/contact',  [PublicContact::class, 'show']);
$router->post('/contact', [PublicContact::class, 'submit']);

$router->get('/instructor/dashboard', [InstructorDash::class, 'index'], ['role:instructor']);
$router->get('/student/dashboard',    [StudentDash::class, 'index'],    ['role:student']);

use App\Controllers\Shared\ProfileController;
use App\Controllers\Student\CourseController as StudentCourse;
foreach (['admin', 'instructor', 'student'] as $profileRole) {
    $profileMiddleware = ["role:$profileRole"];
    $router->get("/$profileRole/profile", [ProfileController::class, 'show'], $profileMiddleware);
    $router->post("/$profileRole/profile", [ProfileController::class, 'update'], $profileMiddleware);
    $router->post("/$profileRole/profile/password", [ProfileController::class, 'password'], $profileMiddleware);
}
$router->post('/student/profile/preferences', [ProfileController::class, 'preferences'], ['role:student']);
$router->get('/student/courses',            [StudentCourse::class, 'index'],     ['role:student']);
$router->get('/student/browse',             [StudentCourse::class, 'browse'],    ['role:student']);
$router->get('/student/courses/{id}',       [StudentCourse::class, 'show'],      ['role:student']);
$router->get('/student/courses/{id}/buy',   [StudentCourse::class, 'buy'],       ['role:student']);
$router->post('/student/courses/{id}/checkout', [StudentCourse::class, 'checkout'], ['role:student']);
$router->post('/student/courses/{id}/enroll',[StudentCourse::class, 'enroll'],   ['role:student']);
$router->post('/student/courses/{id}/review',[StudentCourse::class, 'review'],   ['role:student']);

use App\Controllers\Admin\PlanController;
use App\Controllers\Admin\PaymentController;
use App\Controllers\Payments\CallbackController as PaymentCallback;
use App\Controllers\Student\SubscriptionController as StudentSub;

$router->get('/admin/plans',                 [PlanController::class, 'index'],  ['role:admin']);
$router->get('/admin/plans/create',          [PlanController::class, 'create'], ['role:admin']);
$router->post('/admin/plans',                [PlanController::class, 'store'],  ['role:admin']);
$router->get('/admin/plans/{id}/edit',       [PlanController::class, 'edit'],   ['role:admin']);
$router->post('/admin/plans/{id}',           [PlanController::class, 'update'], ['role:admin']);
$router->post('/admin/plans/{id}/delete',    [PlanController::class, 'delete'], ['role:admin']);

$router->get('/admin/payments',              [PaymentController::class, 'index'],   ['role:admin']);
$router->get('/admin/payments/{id}',         [PaymentController::class, 'show'],    ['role:admin']);
$router->post('/admin/payments/{id}/confirm',[PaymentController::class, 'confirm'], ['role:admin']);
$router->post('/admin/payments/{id}/fail',   [PaymentController::class, 'fail'],    ['role:admin']);
$router->post('/admin/subscriptions/assign', [PaymentController::class, 'assign'],  ['role:admin']);

$router->get('/student/subscriptions',              [StudentSub::class, 'index'],     ['role:student']);
$router->get('/student/subscriptions/{planId}/buy', [StudentSub::class, 'buy'],       ['role:student']);
$router->post('/student/subscriptions/{planId}/checkout', [StudentSub::class, 'checkout'], ['role:student']);

$router->post('/payments/razorpay/callback', [PaymentCallback::class, 'razorpayCallback']);
$router->post('/payments/razorpay/webhook',  [PaymentCallback::class, 'razorpayWebhook'], [], false);
$router->get('/payments/stripe/return',      [PaymentCallback::class, 'stripeReturn']);
$router->post('/payments/stripe/webhook',    [PaymentCallback::class, 'stripeWebhook'], [], false);
$router->get('/payments/paypal/return',      [PaymentCallback::class, 'paypalReturn']);
$router->post('/payments/paypal/webhook',    [PaymentCallback::class, 'paypalWebhook'], [], false);
$router->get('/payments/cancelled',          [PaymentCallback::class, 'cancelled']);


use App\Controllers\Student\LearnController as StudentLearn;
$router->get('/student/learn/{courseKey}',              [StudentLearn::class, 'courseEntry'], ['role:student']);
$router->get('/student/learn/{courseKey}/{lessonKey}',  [StudentLearn::class, 'show'],        ['role:student']);
$router->post('/student/learn/{courseKey}/{lessonKey}/progress', [StudentLearn::class, 'progress'], ['role:student']);
$router->post('/student/learn/{courseKey}/{lessonKey}/answer',   [StudentLearn::class, 'answer'],   ['role:student']);

use App\Controllers\Shared\{QuestionController};
use App\Controllers\Admin\{QuestionCategoryController, LessonCategoryController};

$router->get('/media/{folder}/{file}', [MediaController::class, 'show']);

// Question bank: identical screens for admin and instructor (ownership enforced in the controller)
foreach (['admin', 'instructor'] as $r) {
    $mw = ["role:$r"];
    $router->get("/$r/questions",              [QuestionController::class, 'index'],   $mw);
    $router->get("/$r/questions/create",       [QuestionController::class, 'create'],  $mw);
    $router->post("/$r/questions",             [QuestionController::class, 'store'],   $mw);
    $router->post("/$r/questions/bulk",        [QuestionController::class, 'bulk'],    $mw);
    $router->get("/$r/questions/{id}/edit",    [QuestionController::class, 'edit'],    $mw);
    $router->get("/$r/questions/{id}/preview", [QuestionController::class, 'preview'], $mw);
    $router->post("/$r/questions/{id}/delete", [QuestionController::class, 'delete'],  $mw);
    $router->post("/$r/questions/{id}",        [QuestionController::class, 'update'],  $mw);
}

foreach (['question-categories' => QuestionCategoryController::class, 'lesson-categories' => LessonCategoryController::class] as $slug => $cls) {
    $router->get("/admin/$slug",                [$cls, 'index'],  ['role:admin']);
    $router->post("/admin/$slug",               [$cls, 'store'],  ['role:admin']);
    $router->post("/admin/$slug/{id}/delete",   [$cls, 'delete'], ['role:admin']);
    $router->post("/admin/$slug/{id}",          [$cls, 'update'], ['role:admin']);
}

use App\Controllers\Shared\SubmissionController;
foreach (['admin', 'instructor'] as $r) {
    $mw = ["role:$r"];
    $router->get("/$r/submissions",              [SubmissionController::class, 'index'],  $mw);
    $router->get("/$r/submissions/{id}",         [SubmissionController::class, 'show'],   $mw);
    $router->post("/$r/submissions/{id}/review", [SubmissionController::class, 'review'], $mw);
}

use App\Controllers\Shared\LessonController;
foreach (['admin', 'instructor'] as $r) {
    $mw = ["role:$r"];
    $router->get("/$r/api/questions/search",  [LessonController::class, 'searchQuestions'], $mw);
    $router->get("/$r/lessons",               [LessonController::class, 'index'],  $mw);
    $router->get("/$r/lessons/create",        [LessonController::class, 'create'], $mw);
    $router->post("/$r/lessons",              [LessonController::class, 'store'],  $mw);
    $router->post("/$r/lessons/bulk",         [LessonController::class, 'bulk'],   $mw);
    $router->get("/$r/lessons/{id}/edit",     [LessonController::class, 'edit'],   $mw);
    $router->post("/$r/lessons/{id}/delete",  [LessonController::class, 'delete'], $mw);
    $router->get("/$r/lessons/{id}",          [LessonController::class, 'show'],   $mw);
    $router->post("/$r/lessons/{id}",         [LessonController::class, 'update'], $mw);
}

use App\Controllers\Admin\{InstructorController, StudentController as AdminStudentController};
use App\Controllers\Instructor\StudentController as InstructorStudentController;
use App\Controllers\Shared\DocumentController;

$router->get('/documents/{id}', [DocumentController::class, 'download'], ['auth']);

foreach ([['admin/instructors', InstructorController::class], ['admin/students', AdminStudentController::class]] as [$b, $c]) {
    $mw = ['role:admin'];
    $router->get("/$b",               [$c, 'index'],  $mw);
    $router->get("/$b/create",        [$c, 'create'], $mw);
    $router->post("/$b",              [$c, 'store'],  $mw);
    $router->post("/$b/bulk",         [$c, 'bulk'],   $mw);
    $router->get("/$b/{id}/edit",     [$c, 'edit'],   $mw);
    $router->post("/$b/{id}/status",  [$c, 'status'], $mw);
    $router->post("/$b/{id}/review",  [$c, 'review'], $mw);
    $router->post("/$b/{id}/delete",  [$c, 'delete'], $mw);
    $router->get("/$b/{id}",          [$c, 'show'],   $mw);
    $router->post("/$b/{id}",         [$c, 'update'], $mw);
}
$b = 'instructor/students'; $c = InstructorStudentController::class; $mw = ['role:instructor'];
$router->get("/$b",           [$c, 'index'],  $mw);
$router->get("/$b/create",    [$c, 'create'], $mw);
$router->post("/$b",          [$c, 'store'],  $mw);
$router->get("/$b/{id}/edit", [$c, 'edit'],   $mw);
$router->get("/$b/{id}",      [$c, 'show'],   $mw);
$router->post("/$b/{id}",     [$c, 'update'], $mw);

use App\Controllers\Admin\CourseCategoryController;
use App\Controllers\Shared\CourseController;
$router->get('/admin/course-categories',              [CourseCategoryController::class, 'index'],  ['role:admin']);
$router->post('/admin/course-categories',             [CourseCategoryController::class, 'store'],  ['role:admin']);
$router->post('/admin/course-categories/{id}/delete', [CourseCategoryController::class, 'delete'], ['role:admin']);
$router->post('/admin/course-categories/{id}',        [CourseCategoryController::class, 'update'], ['role:admin']);

foreach (['admin', 'instructor'] as $r) {
    $mw = ["role:$r"]; $c = CourseController::class;
    $router->get("/$r/api/lessons/search",        [$c, 'searchLessons'], $mw);
    $router->post("/$r/api/lessons/quick-create", [$c, 'quickLesson'],   $mw);
    $router->get("/$r/api/students/search",       [$c, 'searchStudents'], $mw);
    $router->get("/$r/courses",                   [$c, 'index'],  $mw);
    $router->get("/$r/courses/create",            [$c, 'create'], $mw);
    $router->post("/$r/courses",                  [$c, 'store'],  $mw);
    $router->post("/$r/courses/bulk",             [$c, 'bulk'],   $mw);
    $router->get("/$r/courses/{id}/edit",         [$c, 'edit'],   $mw);
    $router->post("/$r/courses/{id}/workflow",    [$c, 'workflow'], $mw);
    $router->post("/$r/courses/{id}/enroll",      [$c, 'enroll'], $mw);
    $router->post("/$r/courses/{id}/enrollments/{eid}/cancel", [$c, 'unenroll'], $mw);
    $router->post("/$r/courses/{id}/delete",      [$c, 'delete'], $mw);
    $router->get("/$r/courses/{id}",              [$c, 'show'],   $mw);
    $router->post("/$r/courses/{id}",             [$c, 'update'], $mw);
}


// ---- Face verification & anti-cheat ----
use App\Controllers\Student\FaceController as StudentFace;
use App\Controllers\Admin\FaceAdminController;
$router->get('/student/privacy/face',      [StudentFace::class, 'privacy'],  ['role:student']);
$router->post('/student/face/register',    [StudentFace::class, 'register'], ['role:student']);
$router->post('/student/face/consent',     [StudentFace::class, 'consent'],  ['role:student']);
$router->post('/student/face/session',     [StudentFace::class, 'session'],  ['role:student']);
$router->post('/student/face/verify',      [StudentFace::class, 'verify'],   ['role:student']);
$router->post('/student/face/event',       [StudentFace::class, 'event'],    ['role:student']);
$router->post('/student/face/delete',      [StudentFace::class, 'delete'],   ['role:student']);
$router->get('/admin/security/face-settings',  [FaceAdminController::class, 'settings'], ['role:admin']);
$router->post('/admin/security/face-settings', [FaceAdminController::class, 'save'],     ['role:admin']);
$router->get('/admin/security/face-logs',      [FaceAdminController::class, 'logs'],     ['role:admin']);
$router->get('/admin/security/face-logs/student/{id}', [FaceAdminController::class, 'history'], ['role:admin']);
$router->post('/admin/security/face-logs/{id}/review', [FaceAdminController::class, 'review'], ['role:admin']);
$router->get('/instructor/security/face-logs', [FaceAdminController::class, 'logs'], ['role:instructor']);

// ---- Gated local video streaming (files moved to storage/protected-videos) ----
use App\Controllers\Shared\StreamController;
$router->get('/student/stream/{courseId}/{lessonId}', [StreamController::class, 'student'], ['role:student']);
foreach (['admin', 'instructor'] as $r_) { $router->get("/$r_/lessons/{id}/stream", [StreamController::class, 'staff'], ["role:$r_"]); }
$router->get('/admin/security/face-diagnose', [App\Controllers\Admin\FaceAdminController::class, 'diagnose'], ['role:admin']);
