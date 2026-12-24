<?php
declare(strict_types=1);
namespace App\Services;

use Core\Database;

final class Settings
{
    /** Keys the admin UI may edit, with labels and types. */
    public const DEFINITIONS = [
        'site_name' => ['label' => 'Site name', 'type' => 'text', 'max' => 120],
        'currency' => ['label' => 'Currency code (ISO 4217)', 'type' => 'text', 'max' => 3],
        'instructor_courses_need_approval' => ['label' => 'Instructor courses need approval', 'type' => 'bool'],
        'instructor_lessons_need_approval' => ['label' => 'Instructor lessons need approval', 'type' => 'bool'],
        'instructor_questions_need_approval' => ['label' => 'Instructor questions need approval', 'type' => 'bool'],
        'allow_instructor_paid_courses' => ['label' => 'Allow instructors to create paid courses', 'type' => 'bool'],
        'allowed_video_providers' => ['label' => 'Allowed video providers (comma: youtube,vimeo,mp4)', 'type' => 'text', 'max' => 80],
        'contact_email' => ['label' => 'Public contact inbox email (display)', 'type' => 'text', 'max' => 190],
        'support_phone' => ['label' => 'Support phone (optional)', 'type' => 'text', 'max' => 40],
    ];

    public static function get(string $key, ?string $default = null): ?string
    {
        $v = Database::fetchValue("SELECT setting_value FROM admin_settings WHERE setting_key = ?", [$key]);
        return $v === false || $v === null ? $default : (string)$v;
    }

    public static function set(string $key, ?string $value): void
    {
        Database::execute(
            "INSERT INTO admin_settings (setting_key, setting_value) VALUES (?,?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
            [$key, $value]
        );
    }

    /** @return array<string,string|null> */
    public static function all(): array
    {
        $rows = Database::fetchAll("SELECT setting_key, setting_value FROM admin_settings");
        $out = [];
        foreach ($rows as $r) {
            $out[$r['setting_key']] = $r['setting_value'];
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $input
     * @return array{ok:bool,error?:string}
     */
    public static function saveAdmin(array $input): array
    {
        foreach (self::DEFINITIONS as $key => $meta) {
            if ($meta['type'] === 'bool') {
                $val = !empty($input[$key]) ? '1' : '0';
                self::set($key, $val);
                continue;
            }
            $raw = trim((string)($input[$key] ?? ''));
            $max = $meta['max'] ?? 255;
            if (mb_strlen($raw) > $max) {
                return ['ok' => false, 'error' => $meta['label'] . " is too long (max $max)."];
            }
            if ($key === 'currency' && $raw !== '' && !preg_match('/^[A-Za-z]{3}$/', $raw)) {
                return ['ok' => false, 'error' => 'Currency must be a 3-letter code (e.g. INR).'];
            }
            if ($key === 'allowed_video_providers' && $raw !== '') {
                $parts = array_map('trim', explode(',', strtolower($raw)));
                $allowed = ['youtube', 'vimeo', 'mp4'];
                foreach ($parts as $p) {
                    if ($p !== '' && !in_array($p, $allowed, true)) {
                        return ['ok' => false, 'error' => "Unknown video provider: $p"];
                    }
                }
                $raw = implode(',', array_values(array_filter($parts)));
            }
            if ($key === 'currency') {
                $raw = strtoupper($raw !== '' ? $raw : 'INR');
            }
            self::set($key, $raw !== '' ? $raw : null);
        }
        ActivityLog::log('settings.update', 'admin_settings', null, 'admin settings saved');
        return ['ok' => true];
    }
}
