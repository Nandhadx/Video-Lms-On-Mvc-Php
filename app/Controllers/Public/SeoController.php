<?php
declare(strict_types=1);
namespace App\Controllers\Public;

use Core\Database;

final class SeoController
{
    public function robots(): never
    {
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\n";
        echo "Allow: /\n";
        echo "Disallow: /admin/\n";
        echo "Disallow: /instructor/\n";
        echo "Disallow: /student/\n";
        echo "Disallow: /login\n";
        echo "Disallow: /register\n";
        echo "Disallow: /forgot-password\n";
        echo "Disallow: /reset-password\n";
        echo "Sitemap: " . rtrim(site_url(), '/') . "/sitemap.xml\n";
        exit;
    }

    public function sitemap(): never
    {
        $urls = [
            ['loc' => site_url('/'), 'changefreq' => 'daily', 'priority' => '1.0'],
            ['loc' => site_url('/courses'), 'changefreq' => 'daily', 'priority' => '0.9'],
            ['loc' => site_url('/pricing'), 'changefreq' => 'weekly', 'priority' => '0.7'],
            ['loc' => site_url('/verify-certificate'), 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['loc' => site_url('/contact'), 'changefreq' => 'monthly', 'priority' => '0.5'],
        ];

        $courses = Database::fetchAll(
            "SELECT slug, COALESCE(updated_at, published_at, created_at) AS lastmod
             FROM courses
             WHERE deleted_at IS NULL AND publish_status='published' AND approval_status='approved'
             ORDER BY updated_at DESC"
        );
        foreach ($courses as $course) {
            $lastmod = $course['lastmod'] ? date('Y-m-d', strtotime((string)$course['lastmod'])) : null;
            $urls[] = [
                'loc' => site_url('/courses/' . rawurlencode((string)$course['slug'])),
                'changefreq' => 'weekly',
                'priority' => '0.8',
                'lastmod' => $lastmod,
            ];
        }

        header('Content-Type: application/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $url) {
            echo '  <url>' . "\n";
            echo '    <loc>' . htmlspecialchars($url['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>' . "\n";
            if (!empty($url['lastmod'])) {
                echo '    <lastmod>' . e($url['lastmod']) . '</lastmod>' . "\n";
            }
            echo '    <changefreq>' . e($url['changefreq']) . '</changefreq>' . "\n";
            echo '    <priority>' . e($url['priority']) . '</priority>' . "\n";
            echo '  </url>' . "\n";
        }
        echo '</urlset>';
        exit;
    }
}
