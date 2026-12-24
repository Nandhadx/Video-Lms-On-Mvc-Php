<?php
declare(strict_types=1);
namespace App\Controllers\Student;

use App\Services\{ActivityLog, CourseService, LearningService, ListingService, PaymentService, SubscriptionService};
use App\Services\Payments\{GatewayFactory, PaymentConfig};
use Core\{Auth, Controller, Database, Session};

final class CourseController extends Controller
{
    public function index(): void
    {
        $id = Auth::id();
        $activeEnrollments = Database::fetchAll(
            "SELECT course_id FROM course_enrollments
             WHERE student_id=? AND status='active'",
            [$id]
        );
        foreach ($activeEnrollments as $enrollment) {
            LearningService::refreshCourseProgress($id, (int)$enrollment['course_id']);
        }
        $filter = $_GET['filter'] ?? 'all';
        if (!in_array($filter, ['all', 'in_progress', 'completed', 'not_started'], true)) {
            $filter = 'all';
        }
        $q = trim((string)($_GET['q'] ?? ''));

        $where = "e.student_id = ? AND e.status = 'active' AND c.deleted_at IS NULL";
        $params = [$id];
        if ($filter === 'in_progress') {
            $where .= " AND COALESCE(scp.status,'not_started') = 'in_progress'";
        } elseif ($filter === 'completed') {
            $where .= " AND COALESCE(scp.status,'not_started') = 'completed'";
        } elseif ($filter === 'not_started') {
            $where .= " AND COALESCE(scp.status,'not_started') = 'not_started'";
        }
        if ($q !== '') {
            $where .= " AND (c.title LIKE ? OR c.short_description LIKE ?)";
            $like = ListingService::like($q);
            $params[] = $like;
            $params[] = $like;
        }

        $courses = Database::fetchAll(
            "SELECT c.id, c.title, c.slug, c.thumbnail, c.featured_image, c.level, c.is_free, c.duration_minutes,
                    CONCAT(p.first_name,' ',p.last_name) AS instructor,
                    e.enrolled_at, e.source,
                    COALESCE(scp.progress_percent,0) AS progress,
                    COALESCE(scp.status,'not_started') AS progress_status,
                    COALESCE(scp.completed_lessons,0) AS completed_lessons,
                    COALESCE(scp.total_lessons,0) AS total_lessons
             FROM course_enrollments e
             JOIN courses c ON c.id = e.course_id
             LEFT JOIN user_profiles p ON p.user_id = c.instructor_id
             LEFT JOIN student_course_progress scp ON scp.student_id = e.student_id AND scp.course_id = c.id
             WHERE $where
             ORDER BY e.enrolled_at DESC",
            $params
        );

        $counts = [
            'all' => (int)Database::fetchValue("SELECT COUNT(*) FROM course_enrollments WHERE student_id=? AND status='active'", [$id]),
            'in_progress' => (int)Database::fetchValue(
                "SELECT COUNT(*) FROM course_enrollments e JOIN student_course_progress scp ON scp.student_id=e.student_id AND scp.course_id=e.course_id
                 WHERE e.student_id=? AND e.status='active' AND scp.status='in_progress'", [$id]),
            'completed' => (int)Database::fetchValue(
                "SELECT COUNT(*) FROM course_enrollments e JOIN student_course_progress scp ON scp.student_id=e.student_id AND scp.course_id=e.course_id
                 WHERE e.student_id=? AND e.status='active' AND scp.status='completed'", [$id]),
            'not_started' => (int)Database::fetchValue(
                "SELECT COUNT(*) FROM course_enrollments e
                 LEFT JOIN student_course_progress scp ON scp.student_id=e.student_id AND scp.course_id=e.course_id
                 WHERE e.student_id=? AND e.status='active' AND COALESCE(scp.status,'not_started')='not_started'", [$id]),
        ];

        $this->view('student/courses', [
            'title' => 'My Courses',
            'courses' => $courses,
            'filter' => $filter,
            'counts' => $counts,
            'q' => $q,
        ]);
    }

    public function browse(): void
    {
        $id = Auth::id();
        $q = trim((string)($_GET['q'] ?? ''));
        $where = "c.deleted_at IS NULL AND c.publish_status='published' AND c.approval_status='approved'
                  AND NOT EXISTS (SELECT 1 FROM course_enrollments e WHERE e.course_id=c.id AND e.student_id=? AND e.status='active')";
        $params = [$id];
        if ($q !== '') {
            $where .= " AND (c.title LIKE ? OR c.short_description LIKE ?)";
            $params[] = '%' . $q . '%';
            $params[] = '%' . $q . '%';
        }
        $courses = Database::fetchAll(
            "SELECT c.id, c.title, c.slug, c.short_description, c.thumbnail, c.featured_image, c.level, c.duration_minutes,
                    c.is_free, c.price, c.discount_price,
                    CONCAT(p.first_name,' ',p.last_name) AS instructor,
                    cat.name AS category
             FROM courses c
             LEFT JOIN user_profiles p ON p.user_id=c.instructor_id
             LEFT JOIN course_categories cat ON cat.id=c.category_id
             WHERE $where
             ORDER BY c.is_featured DESC, c.published_at DESC, c.id DESC
             LIMIT 48",
            $params
        );
        $this->view('student/browse', [
            'title' => 'Browse courses',
            'courses' => $courses,
            'q' => $q,
        ]);
    }

    public function enroll(string $id): void
    {
        $cid = (int)$id;
        $res = CourseService::selfEnrollFree($cid, Auth::id());
        if (!$res['ok'] && ($res['error'] ?? '') === 'This course requires a purchase or subscription.') {
            $res = SubscriptionService::enrollWithSubscription($cid, Auth::id());
        }
        flash($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'You are enrolled. Start learning!' : $res['error']);
        redirect('student/courses/' . $cid);
    }

    public function buy(string $id): void
    {
        $course = CourseService::find((int)$id);
        if (!$course || $course['publish_status'] !== 'published' || $course['approval_status'] !== 'approved') {
            abort_request(404, 'Course not found.');
        }
        if ((int)$course['is_free'] === 1) {
            flash('info', 'This course is free. Enroll to start learning.');
            redirect('student/courses/' . (int)$course['id']);
        }
        $enrollment = Database::fetchOne(
            "SELECT source FROM course_enrollments WHERE student_id = ? AND course_id = ? AND status = 'active'",
            [Auth::id(), (int)$course['id']]
        );
        if ($enrollment && $enrollment['source'] !== 'subscription') {
            flash('info', 'You already have access to this course.');
            redirect('student/courses/' . (int)$course['id']);
        }
        $this->view('student/course_purchase_confirm', [
            'title' => 'Buy course · ' . $course['title'],
            'course' => $course,
            'amount' => (float)($course['discount_price'] ?? $course['price']),
            'currency' => PaymentService::currency(),
            'paymentMode' => PaymentConfig::mode(),
            'gatewayOptions' => GatewayFactory::options(),
        ]);
    }

    public function checkout(string $id): void
    {
        $courseId = (int)$id;
        $gateway = strtolower(trim((string)($_POST['gateway'] ?? '')));
        $note = trim((string)($_POST['note'] ?? ''));
        $res = PaymentService::createCoursePayment(Auth::id(), $courseId, $gateway, $note);
        if (!$res['ok']) {
            flash('danger', $res['error'] ?? 'Could not create course payment.');
            redirect('student/courses/' . $courseId . '/buy');
        }

        if ($gateway === 'razorpay') {
            $course = CourseService::find($courseId);
            $this->view('student/razorpay_checkout', [
                'title' => 'Complete Razorpay payment',
                'payment' => $res['payment'],
                'checkout' => $res['gateway'],
                'itemLabel' => (string)($course['title'] ?? 'Course'),
                'returnUrl' => url('student/courses/' . $courseId),
                'cancelUrl' => url('student/courses/' . $courseId),
            ]);
            return;
        }
        if (in_array($gateway, ['stripe', 'paypal'], true)) {
            $redirectUrl = (string)($res['gateway']['redirect_url'] ?? '');
            if ($redirectUrl === '') {
                flash('danger', 'The payment provider did not return a checkout URL.');
                redirect('student/courses/' . $courseId);
            }
            redirect($redirectUrl);
        }

        flash('success', $res['gateway']['message'] ?? 'Order placed. Access will be granted after administrator confirmation.');
        redirect('student/courses/' . $courseId);
    }

    public function show(string $id): void
    {
        $sid = Auth::id();
        $cid = (int)$id;
        $enrollment = Database::fetchOne(
            "SELECT e.*, c.title, c.slug, c.description, c.short_description, c.featured_image, c.thumbnail,
                    c.id AS course_id, c.level, c.duration_minutes, c.language, c.learning_outcomes, c.is_free, c.price, c.discount_price, c.instructor_id,
                    COALESCE(scp.progress_percent,0) AS progress, COALESCE(scp.status,'not_started') AS progress_status,
                    COALESCE(scp.completed_lessons,0) AS completed_lessons, COALESCE(scp.total_lessons,0) AS total_lessons
             FROM course_enrollments e
             JOIN courses c ON c.id=e.course_id AND c.deleted_at IS NULL
             LEFT JOIN student_course_progress scp ON scp.student_id=e.student_id AND scp.course_id=c.id
             WHERE e.student_id=? AND e.course_id=? AND e.status='active'",
            [$sid, $cid]
        );
        if (!$enrollment) {
            // allow preview of published free course for enrollment
            $c = Database::fetchOne(
                "SELECT * FROM courses WHERE id=? AND deleted_at IS NULL AND publish_status='published' AND approval_status='approved'",
                [$cid]
            );
            if (!$c) { abort_request(404, 'Course not found.'); }
            $curriculum = CourseService::curriculum($cid);
            $instructor = Database::fetchOne(
                "SELECT u.id, CONCAT(p.first_name,' ',p.last_name) AS name, p.bio, p.profile_image, p.qualification
                 FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id WHERE u.id=?",
                [$c['instructor_id']]
            );
            $subscriptionAccess = SubscriptionService::canAccessCourse($sid, $c);
            $this->view('student/course_detail', [
                'title' => $c['title'],
                'c' => $c,
                'enrolled' => false,
                'curriculum' => $curriculum,
                'instructor' => $instructor,
                'myReview' => null,
                'reviews' => $this->approvedReviews($cid),
                'subscriptionAccess' => !empty($subscriptionAccess['ok']) && ($subscriptionAccess['via'] ?? '') === 'subscription',
            ]);
            return;
        }

        LearningService::refreshCourseProgress($sid, $cid);
        $enrollment = Database::fetchOne(
            "SELECT e.*, c.title, c.slug, c.description, c.short_description, c.featured_image, c.thumbnail,
                    c.level, c.duration_minutes, c.language, c.learning_outcomes, c.is_free, c.price, c.discount_price, c.instructor_id,
                    COALESCE(scp.progress_percent,0) AS progress, COALESCE(scp.status,'not_started') AS progress_status,
                    COALESCE(scp.completed_lessons,0) AS completed_lessons, COALESCE(scp.total_lessons,0) AS total_lessons
             FROM course_enrollments e
             JOIN courses c ON c.id=e.course_id AND c.deleted_at IS NULL
             LEFT JOIN student_course_progress scp ON scp.student_id=e.student_id AND scp.course_id=c.id
             WHERE e.student_id=? AND e.course_id=? AND e.status='active'",
            [$sid, $cid]
        );

        $curriculum = LearningService::curriculumState($cid, $sid);
        $startLessonSlug = null;
        foreach ($curriculum as $lessonRow) {
            if (($lessonRow['progress_status'] ?? 'not_started') !== 'completed') {
                $startLessonSlug = (string)$lessonRow['slug'];
                break;
            }
        }
        if (!$startLessonSlug && $curriculum) {
            $startLessonSlug = (string)$curriculum[0]['slug'];
        }
        $instructor = Database::fetchOne(
            "SELECT u.id, CONCAT(p.first_name,' ',p.last_name) AS name, p.bio, p.profile_image, p.qualification
             FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id WHERE u.id=?",
            [$enrollment['instructor_id']]
        );
        $myReview = Database::fetchOne(
            "SELECT * FROM course_reviews WHERE course_id=? AND student_id=?",
            [$cid, $sid]
        );

        $this->view('student/course_detail', [
            'title' => $enrollment['title'],
            'c' => $enrollment,
            'enrolled' => true,
            'curriculum' => $curriculum,
            'start_lesson_slug' => $startLessonSlug,
            'instructor' => $instructor,
            'myReview' => $myReview,
            'reviews' => $this->approvedReviews($cid),
            'subscriptionAccess' => false,
        ]);
    }

    public function review(string $id): void
    {
        $sid = Auth::id();
        $cid = (int)$id;
        $enrolled = Database::fetchValue(
            "SELECT 1 FROM course_enrollments WHERE student_id=? AND course_id=? AND status='active'",
            [$sid, $cid]
        );
        if (!$enrolled) {
            flash('danger', 'You must be enrolled to review this course.');
            redirect('student/courses');
        }

        $rating = (int)($_POST['rating'] ?? 0);
        $text = trim((string)($_POST['review'] ?? ''));
        if ($rating < 1 || $rating > 5) {
            flash('danger', 'Choose a rating from 1 to 5.');
            redirect("student/courses/$cid");
        }
        if (mb_strlen($text) > 2000) {
            flash('danger', 'Review is too long (max 2000 characters).');
            redirect("student/courses/$cid");
        }

        $existing = Database::fetchValue("SELECT id FROM course_reviews WHERE course_id=? AND student_id=?", [$cid, $sid]);
        if ($existing) {
            Database::execute(
                "UPDATE course_reviews SET rating=?, review=?, status='pending' WHERE id=?",
                [$rating, $text ?: null, $existing]
            );
            flash('success', 'Your review was updated and is pending moderation.');
        } else {
            Database::execute(
                "INSERT INTO course_reviews (course_id, student_id, rating, review, status) VALUES (?,?,?,?,'pending')",
                [$cid, $sid, $rating, $text ?: null]
            );
            flash('success', 'Thank you! Your review is pending moderation.');
        }
        ActivityLog::log('course.review', 'course', $cid, "rating $rating");
        redirect("student/courses/$cid");
    }

    private function approvedReviews(int $courseId): array
    {
        return Database::fetchAll(
            "SELECT r.rating, r.review, r.created_at, CONCAT(p.first_name,' ',p.last_name) AS student
             FROM course_reviews r
             JOIN users u ON u.id=r.student_id
             LEFT JOIN user_profiles p ON p.user_id=u.id
             WHERE r.course_id=? AND r.status='approved'
             ORDER BY r.created_at DESC LIMIT 20",
            [$courseId]
        );
    }
}
