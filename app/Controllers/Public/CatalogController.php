<?php
declare(strict_types=1);
namespace App\Controllers\Public;

use App\Services\{CourseService, ListingService, PlanService, SubscriptionService, VideoService};
use Core\{Auth, Controller, Database};

final class CatalogController extends Controller
{
    public function courses(): void
    {
        $where = [
            "c.deleted_at IS NULL",
            "c.publish_status = 'published'",
            "c.approval_status = 'approved'",
        ];
        $p = [];
        $q = trim((string)($_GET['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(c.title LIKE ? OR c.short_description LIKE ?)';
            $like = ListingService::like($q);
            $p[] = $like; $p[] = $like;
        }
        if (isset($_GET['free']) && $_GET['free'] === '1') {
            $where[] = 'c.is_free = 1';
        }
        if (isset($_GET['free']) && $_GET['free'] === '0') {
            $where[] = 'c.is_free = 0';
        }
        if (($level = $_GET['level'] ?? '') && in_array($level, ['beginner','intermediate','advanced'], true)) {
            $where[] = 'c.level = ?'; $p[] = $level;
        }
        if (($cat = (int)($_GET['category'] ?? 0)) > 0) {
            $where[] = 'c.category_id = ?'; $p[] = $cat;
        }
        if (($price = $_GET['price'] ?? '') && in_array($price, ['free','under500','500to999','1000plus'], true)) {
            if ($price === 'free') { $where[] = 'c.is_free = 1'; }
            if ($price === 'under500') { $where[] = 'c.is_free = 0 AND c.price < 500'; }
            if ($price === '500to999') { $where[] = 'c.is_free = 0 AND c.price BETWEEN 500 AND 999'; }
            if ($price === '1000plus') { $where[] = 'c.is_free = 0 AND c.price >= 1000'; }
        }
        if (($rating = (float)($_GET['rating'] ?? 0)) > 0) {
            $where[] = 'COALESCE((SELECT AVG(r.rating) FROM course_reviews r WHERE r.course_id=c.id AND r.status="approved"),0) >= ?';
            $p[] = $rating;
        }
        $w = implode(' AND ', $where);
        $page = max(1, (int)($_GET['page'] ?? 1));
        $per = 12;
        $total = (int)Database::fetchValue("SELECT COUNT(*) FROM courses c WHERE $w", $p);
        $pages = max(1, (int)ceil($total / $per));
        $page = min($page, $pages);
        $sort = $_GET['sort'] ?? 'popular';
        $orderBy = match ($sort) {
            'latest' => 'c.published_at DESC, c.id DESC',
            'rating' => 'COALESCE((SELECT AVG(r.rating) FROM course_reviews r WHERE r.course_id=c.id AND r.status="approved"),0) DESC',
            'price_low' => 'c.is_free DESC, c.price ASC',
            'price_high' => 'c.is_free ASC, c.price DESC',
            default => 'c.is_featured DESC, c.published_at DESC, c.id DESC',
        };
        $rows = Database::fetchAll(
            "SELECT c.id, c.title, c.slug, c.short_description, c.thumbnail, c.featured_image, c.is_free,
                    c.price, c.discount_price, c.level, c.duration_minutes, c.language,
                    cat.name AS category_name,
                    CONCAT(pr.first_name,' ',pr.last_name) AS instructor_name,
                    pr.profile_image AS instructor_image,
                    COALESCE((SELECT AVG(r.rating) FROM course_reviews r WHERE r.course_id=c.id AND r.status='approved'),0) AS average_rating,
                    (SELECT COUNT(*) FROM course_reviews r WHERE r.course_id=c.id AND r.status='approved') AS review_count,
                    (SELECT COUNT(*) FROM course_enrollments e WHERE e.course_id=c.id AND e.status='active') AS enrolled_count
             FROM courses c
             LEFT JOIN course_categories cat ON cat.id = c.category_id
             JOIN users u ON u.id = c.instructor_id
             LEFT JOIN user_profiles pr ON pr.user_id = u.id
             WHERE $w
             ORDER BY $orderBy
             LIMIT $per OFFSET " . (($page - 1) * $per),
            $p
        );
        $categories = Database::fetchAll(
            "SELECT cc.id, cc.name, COUNT(c.id) AS course_count
             FROM course_categories cc
             LEFT JOIN courses c ON c.category_id=cc.id
               AND c.deleted_at IS NULL AND c.publish_status='published' AND c.approval_status='approved'
             WHERE cc.status='active' AND cc.deleted_at IS NULL
             GROUP BY cc.id, cc.name
             HAVING COUNT(c.id)>0
             ORDER BY cc.name"
        );
        $this->view('public/courses', [
            'title' => 'Courses',
            'meta_description' => 'Browse interactive video courses.',
            'canonical_url' => site_url('/courses'),
            'og_type' => 'website',
            'structured_data' => [
                '@context' => 'https://schema.org',
                '@type' => 'CollectionPage',
                'name' => 'Video courses',
                'description' => 'Browse interactive video courses.',
                'url' => site_url('/courses'),
            ],
            'courses' => $rows,
            'categories' => $categories,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'filters' => [
                'q' => $q,
                'free' => $_GET['free'] ?? '',
                'level' => $level ?? '',
                'category' => $cat ?? 0,
                'price' => $price ?? '',
                'rating' => (float)($rating ?? 0),
                'sort' => $sort,
            ],
        ], 'layouts/public');
    }

    public function course(string $slug): void
    {
        $c = Database::fetchOne(
            "SELECT c.*, cat.name AS category_name,
                    CONCAT(pr.first_name,' ',pr.last_name) AS instructor_name, u.email AS instructor_email
             FROM courses c
             LEFT JOIN course_categories cat ON cat.id = c.category_id
             JOIN users u ON u.id = c.instructor_id
             LEFT JOIN user_profiles pr ON pr.user_id = u.id
             WHERE c.slug = ? AND c.deleted_at IS NULL
               AND c.publish_status = 'published' AND c.approval_status = 'approved'",
            [$slug]
        );
        if (!$c) { abort_request(404, 'Course not found.'); }

        $curriculum = CourseService::curriculum((int)$c['id']);
        $previewLesson = Database::fetchOne(
            "SELECT l.video_url, l.video_provider, l.video_external_id
             FROM course_lessons cl
             JOIN lessons l ON l.id=cl.lesson_id
             WHERE cl.course_id=? AND cl.is_free_preview=1
               AND l.status='published' AND l.deleted_at IS NULL
             ORDER BY cl.sort_order, cl.id
             LIMIT 1",
            [$c['id']]
        );
        $previewPlayer = null;
        if ($previewLesson) {
            $video = VideoService::parse((string)$previewLesson['video_url']);
            if ($video['ok']) {
                $previewPlayer = VideoService::playerConfig($video['provider'], $video['external_id'], $video['url']);
            }
        }
        $reviews = Database::fetchAll(
            "SELECT r.rating, r.review, r.created_at, CONCAT(p.first_name,' ',p.last_name) AS student_name, p.profile_image
             FROM course_reviews r
             LEFT JOIN user_profiles p ON p.user_id=r.student_id
             WHERE r.course_id=? AND r.status='approved'
             ORDER BY r.created_at DESC LIMIT 20",
            [$c['id']]
        );
        $reviewSummary = Database::fetchOne(
            "SELECT COALESCE(AVG(rating),0) AS average_rating, COUNT(*) AS review_count
             FROM course_reviews WHERE course_id=? AND status='approved'",
            [$c['id']]
        );
        $enrolledCount = (int)Database::fetchValue(
            "SELECT COUNT(*) FROM course_enrollments WHERE course_id=? AND status='active'",
            [$c['id']]
        );
        $quizCount = (int)Database::fetchValue(
            "SELECT COUNT(*) FROM lesson_questions lq JOIN course_lessons cl ON cl.lesson_id=lq.lesson_id
             WHERE cl.course_id=?",
            [$c['id']]
        );
        $resourceCount = (int)Database::fetchValue(
            "SELECT COUNT(*) FROM lesson_resources lr JOIN course_lessons cl ON cl.lesson_id=lr.lesson_id
             WHERE cl.course_id=?",
            [$c['id']]
        );
        $instructor = Database::fetchOne(
            "SELECT u.id, CONCAT(p.first_name,' ',p.last_name) AS name, p.profile_image,
                    p.qualification, p.bio
             FROM users u LEFT JOIN user_profiles p ON p.user_id=u.id
             WHERE u.id=?",
            [$c['instructor_id']]
        );
        $instructorStats = [
            'courses' => (int)Database::fetchValue(
                "SELECT COUNT(*) FROM courses WHERE instructor_id=? AND deleted_at IS NULL AND publish_status='published' AND approval_status='approved'",
                [$c['instructor_id']]
            ),
            'students' => (int)Database::fetchValue(
                "SELECT COUNT(DISTINCT e.student_id) FROM course_enrollments e JOIN courses co ON co.id=e.course_id
                 WHERE co.instructor_id=? AND e.status='active'",
                [$c['instructor_id']]
            ),
        ];
        $related = Database::fetchAll(
            "SELECT c.id, c.title, c.slug, c.short_description, c.thumbnail, c.featured_image, c.is_free,
                    c.price, c.level, cat.name AS category_name,
                    CONCAT(pr.first_name,' ',pr.last_name) AS instructor_name,
                    pr.profile_image AS instructor_image,
                    COALESCE((SELECT AVG(r.rating) FROM course_reviews r WHERE r.course_id=c.id AND r.status='approved'),0) AS average_rating,
                    (SELECT COUNT(*) FROM course_reviews r WHERE r.course_id=c.id AND r.status='approved') AS review_count
             FROM courses c
             LEFT JOIN course_categories cat ON cat.id=c.category_id
             JOIN users u ON u.id=c.instructor_id
             LEFT JOIN user_profiles pr ON pr.user_id=u.id
             WHERE c.deleted_at IS NULL AND c.publish_status='published' AND c.approval_status='approved'
               AND c.id<>? AND (c.category_id=? OR c.instructor_id=?)
             ORDER BY c.is_featured DESC, c.published_at DESC LIMIT 4",
            [$c['id'], $c['category_id'], $c['instructor_id']]
        );
        // Hide non-preview lesson details lightly — still show structure
        $enrolled = false;
        $subscriptionAccess = false;
        if (Auth::check() && Auth::user()['role'] === 'student') {
            $enrolled = (bool)Database::fetchValue(
                "SELECT 1 FROM course_enrollments WHERE student_id=? AND course_id=? AND status='active'",
                [Auth::id(), $c['id']]
            );
            $access = SubscriptionService::canAccessCourse(Auth::id(), $c);
            $subscriptionAccess = !$enrolled && !empty($access['ok']) && ($access['via'] ?? '') === 'subscription';
        }

        $this->view('public/course', [
            'title' => $c['seo_title'] ?: $c['title'],
            'meta_description' => $c['seo_description'] ?: ($c['short_description'] ?: ''),
            'canonical_url' => site_url('/courses/' . rawurlencode($c['slug'])),
            'og_type' => 'article',
            'og_image' => ($c['featured_image'] || $c['thumbnail'])
                ? site_url('/media/courses/' . basename($c['featured_image'] ?: $c['thumbnail']))
                : null,
            'structured_data' => [
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'Course',
                        'name' => $c['title'],
                        'description' => $c['seo_description'] ?: ($c['short_description'] ?: ''),
                        'url' => site_url('/courses/' . rawurlencode($c['slug'])),
                        'provider' => [
                            '@type' => 'Organization',
                            'name' => config('app', 'name'),
                            'url' => site_url('/'),
                        ],
                        'offers' => [
                            '@type' => 'Offer',
                            'price' => (float)$c['price'],
                            'priceCurrency' => \App\Services\PaymentService::currency(),
                            'availability' => 'https://schema.org/InStock',
                            'category' => (int)$c['is_free'] === 1 ? 'Free' : 'Paid',
                        ],
                    ],
                    [
                        '@type' => 'BreadcrumbList',
                        'itemListElement' => [
                            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => site_url('/')],
                            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Courses', 'item' => site_url('/courses')],
                            ['@type' => 'ListItem', 'position' => 3, 'name' => $c['title'], 'item' => site_url('/courses/' . rawurlencode($c['slug']))],
                        ],
                    ],
                ],
            ],
            'course' => $c,
            'curriculum' => $curriculum,
            'preview_player' => $previewPlayer,
            'videojs' => $previewPlayer !== null && $previewPlayer['type'] === 'video',
            'enrolled' => $enrolled,
            'subscription_access' => $subscriptionAccess,
            'reviews' => $reviews,
            'review_summary' => $reviewSummary,
            'enrolled_count' => $enrolledCount,
            'quiz_count' => $quizCount,
            'resource_count' => $resourceCount,
            'instructor' => $instructor,
            'instructor_stats' => $instructorStats,
            'related' => $related,
        ], 'layouts/public');
    }

    public function pricing(): void
    {
        $plans = PlanService::catalog();
        $this->view('public/pricing', [
            'title' => 'Pricing',
            'meta_description' => 'Subscription plans for interactive video learning.',
            'canonical_url' => site_url('/pricing'),
            'og_type' => 'website',
            'structured_data' => [
                '@context' => 'https://schema.org',
                '@type' => 'CollectionPage',
                'name' => 'Subscription pricing',
                'description' => 'Subscription plans for interactive video learning.',
                'url' => site_url('/pricing'),
            ],
            'plans' => $plans,
            'currency' => \App\Services\PaymentService::currency(),
        ], 'layouts/public');
    }
}
