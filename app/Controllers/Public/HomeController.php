<?php
declare(strict_types=1);
namespace App\Controllers\Public;

use App\Services\PlanService;
use Core\{Controller, Database};

final class HomeController extends Controller
{
    public function index(): void
    {
        $featured = Database::fetchAll(
            "SELECT c.id, c.title, c.slug, c.short_description, c.thumbnail, c.featured_image, c.is_free,
                    c.price, c.level, c.duration_minutes, cat.name AS category_name,
                    CONCAT(pr.first_name,' ',pr.last_name) AS instructor_name
             FROM courses c
             LEFT JOIN course_categories cat ON cat.id = c.category_id
             JOIN users u ON u.id = c.instructor_id
             LEFT JOIN user_profiles pr ON pr.user_id = u.id
             WHERE c.deleted_at IS NULL AND c.publish_status = 'published' AND c.approval_status = 'approved'
             ORDER BY c.is_featured DESC, c.published_at DESC, c.id DESC
             LIMIT 6"
        );
        $stats = [
            'courses' => (int)Database::fetchValue(
                "SELECT COUNT(*) FROM courses WHERE deleted_at IS NULL AND publish_status='published' AND approval_status='approved'"
            ),
            'students' => (int)Database::fetchValue(
                "SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug='student' AND u.deleted_at IS NULL AND u.status='active'"
            ),
            'lessons' => (int)Database::fetchValue(
                "SELECT COUNT(*) FROM lessons WHERE deleted_at IS NULL AND status='published'"
            ),
        ];
        $plans = PlanService::catalog();
        $categories = Database::fetchAll(
            "SELECT cc.id, cc.name, cc.slug, COUNT(c.id) AS course_count
             FROM course_categories cc
             LEFT JOIN courses c ON c.category_id=cc.id
               AND c.deleted_at IS NULL
               AND c.publish_status='published'
               AND c.approval_status='approved'
             WHERE cc.status='active' AND cc.deleted_at IS NULL
             GROUP BY cc.id, cc.name, cc.slug
             HAVING COUNT(c.id) > 0
             ORDER BY cc.name LIMIT 8"
        );
        $testimonials = Database::fetchAll(
            "SELECT r.rating, r.review, CONCAT(p.first_name,' ',p.last_name) AS student_name,
                    p.profile_image, p.qualification
             FROM course_reviews r
             LEFT JOIN user_profiles p ON p.user_id=r.student_id
             WHERE r.status='approved' AND r.review IS NOT NULL AND TRIM(r.review) <> ''
             ORDER BY r.created_at DESC LIMIT 6"
        );
        $siteUrl = rtrim(site_url(), '/');
        $structuredData = [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => $siteUrl . '/#organization',
                    'name' => config('app', 'name'),
                    'url' => $siteUrl . '/',
                ],
                [
                    '@type' => 'WebSite',
                    '@id' => $siteUrl . '/#website',
                    'url' => $siteUrl . '/',
                    'name' => config('app', 'name'),
                    'publisher' => ['@id' => $siteUrl . '/#organization'],
                    'potentialAction' => [
                        '@type' => 'SearchAction',
                        'target' => $siteUrl . '/courses?q={search_term_string}',
                        'query-input' => 'required name=search_term_string',
                    ],
                ],
            ],
        ];
        $this->view('public/home', [
            'title' => 'Learn with interactive video',
            'meta_description' => 'Interactive video courses with timestamp quizzes, subscriptions, and certificates.',
            'canonical_url' => site_url('/'),
            'og_type' => 'website',
            'structured_data' => $structuredData,
            'featured' => $featured,
            'stats' => $stats,
            'plans' => array_slice($plans, 0, 3),
            'categories' => $categories,
            'testimonials' => $testimonials,
        ], 'layouts/public');
    }
}
