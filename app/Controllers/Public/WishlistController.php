<?php
declare(strict_types=1);
namespace App\Controllers\Public;

use Core\{Controller, Database};

final class WishlistController extends Controller
{
    public function index(): void
    {
        $this->view('public/wishlist', [
            'title' => 'My wishlist',
            'meta_description' => 'Your saved video courses.',
            'canonical_url' => site_url('/wishlist'),
            'robots' => 'noindex, nofollow',
        ], 'layouts/public');
    }

    public function courses(): never
    {
        $rawIds = $_GET['ids'] ?? '';
        if (!is_string($rawIds)) {
            json_response(['success' => false, 'message' => 'Course IDs must be a comma-separated list.'], 422);
        }

        $tokens = $rawIds === '' ? [] : explode(',', $rawIds);
        if (count($tokens) > 100) {
            json_response(['success' => false, 'message' => 'Request at most 100 saved courses at a time.'], 422);
        }

        $ids = [];
        foreach ($tokens as $token) {
            if (!preg_match('/^[1-9][0-9]{0,9}$/D', $token)) {
                json_response(['success' => false, 'message' => 'One or more saved course IDs are invalid.'], 422);
            }
            $id = filter_var($token, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                json_response(['success' => false, 'message' => 'One or more saved course IDs are invalid.'], 422);
            }
            $ids[$id] = $id;
        }

        if (!$ids) {
            json_response(['courses' => []]);
        }

        $ids = array_values($ids);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::fetchAll(
            "SELECT c.id, c.title, c.slug, c.short_description, c.thumbnail, c.featured_image,
                    c.is_free, c.price, cat.name AS category_name,
                    CONCAT(pr.first_name, ' ', pr.last_name) AS instructor_name
             FROM courses c
             LEFT JOIN course_categories cat ON cat.id = c.category_id
             JOIN users u ON u.id = c.instructor_id
             LEFT JOIN user_profiles pr ON pr.user_id = u.id
             WHERE c.id IN ($placeholders)
               AND c.deleted_at IS NULL
               AND c.publish_status = 'published'
               AND c.approval_status = 'approved'",
            $ids
        );

        $courses = array_map(static function (array $course): array {
            $image = $course['thumbnail'] ?: $course['featured_image'];
            return [
                'id' => (int)$course['id'],
                'title' => (string)$course['title'],
                'description' => (string)($course['short_description'] ?? ''),
                'category' => (string)($course['category_name'] ?: 'Course'),
                'instructor' => trim((string)($course['instructor_name'] ?? '')) ?: 'Instructor',
                'price' => (int)$course['is_free'] === 1 ? 'Free' : money($course['price']),
                'url' => url('courses/' . rawurlencode((string)$course['slug'])),
                'image_url' => $image ? url('media/courses/' . rawurlencode(basename((string)$image))) : null,
            ];
        }, $rows);

        header('Cache-Control: no-store');
        json_response(['courses' => $courses]);
    }
}
