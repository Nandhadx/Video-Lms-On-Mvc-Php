<?php
declare(strict_types=1);
namespace App\Services;

use Core\Database;

final class PlanService
{
    public static function find(int $id, bool $withTrashed = false): ?array
    {
        $sql = "SELECT * FROM subscription_plans WHERE id = ?";
        if (!$withTrashed) { $sql .= " AND deleted_at IS NULL"; }
        return Database::fetchOne($sql, [$id]) ?: null;
    }

    public static function features(int $planId): array
    {
        return Database::fetchAll(
            "SELECT * FROM subscription_features WHERE plan_id = ? ORDER BY sort_order, id",
            [$planId]
        );
    }

    public static function courseIds(int $planId): array
    {
        return array_map('intval', array_column(
            Database::fetchAll("SELECT course_id FROM subscription_plan_courses WHERE plan_id = ?", [$planId]),
            'course_id'
        ));
    }

    public static function catalog(): array
    {
        $plans = Database::fetchAll(
            "SELECT * FROM subscription_plans WHERE deleted_at IS NULL AND status = 'active' ORDER BY is_featured DESC, price ASC, id"
        );
        foreach ($plans as &$p) {
            $p['features'] = self::features((int)$p['id']);
            $p['course_ids'] = self::courseIds((int)$p['id']);
        }
        return $plans;
    }

    /** @return array{ok:bool,error?:string,id?:int} */
    public static function save(?int $id, array $in): array
    {
        $name = trim((string)($in['name'] ?? ''));
        $description = trim((string)($in['description'] ?? ''));
        $price = (float)($in['price'] ?? 0);
        $billing = (string)($in['billing_period'] ?? 'monthly');
        $days = (int)($in['duration_days'] ?? 30);
        $accessType = (string)($in['course_access_type'] ?? 'unlimited');
        $accessLimit = isset($in['course_access_limit']) && $in['course_access_limit'] !== ''
            ? (int)$in['course_access_limit'] : null;
        $status = ($in['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $featured = !empty($in['is_featured']) ? 1 : 0;
        $allowPremium = !empty($in['allow_premium_courses']) ? 1 : 0;
        $allowFree = array_key_exists('allow_free_courses', $in) ? (!empty($in['allow_free_courses']) ? 1 : 0) : 1;
        $allowDl = !empty($in['allow_downloads']) ? 1 : 0;
        $allowCert = array_key_exists('allow_certificates', $in) ? (!empty($in['allow_certificates']) ? 1 : 0) : 1;

        if ($name === '' || mb_strlen($name) > 120) {
            return ['ok' => false, 'error' => 'Name is required (max 120 characters).'];
        }
        if (!in_array($billing, ['monthly', 'yearly', 'custom'], true)) {
            return ['ok' => false, 'error' => 'Invalid billing period.'];
        }
        if ($days < 1 || $days > 3650) {
            return ['ok' => false, 'error' => 'Duration must be between 1 and 3650 days.'];
        }
        if ($price < 0 || $price > 999999.99) {
            return ['ok' => false, 'error' => 'Invalid price.'];
        }
        if (!in_array($accessType, ['unlimited', 'selected', 'limited'], true)) {
            return ['ok' => false, 'error' => 'Invalid course access type.'];
        }
        if ($accessType === 'limited' && ($accessLimit === null || $accessLimit < 1)) {
            return ['ok' => false, 'error' => 'Limited plans need a course access limit ≥ 1.'];
        }
        if ($accessType !== 'limited') { $accessLimit = null; }

        $slug = slugify($name);
        $base = $slug; $i = 2;
        while (Database::fetchValue(
            "SELECT 1 FROM subscription_plans WHERE slug = ? AND id <> ? AND deleted_at IS NULL",
            [$slug, $id ?? 0]
        )) {
            $slug = $base . '-' . $i++;
        }

        $features = [];
        if (!empty($in['features']) && is_array($in['features'])) {
            foreach ($in['features'] as $ft) {
                $ft = trim((string)$ft);
                if ($ft !== '' && mb_strlen($ft) <= 255) { $features[] = $ft; }
            }
        }
        if (count($features) > 30) {
            return ['ok' => false, 'error' => 'At most 30 feature lines.'];
        }

        $courseIds = [];
        if ($accessType === 'selected' && !empty($in['course_ids']) && is_array($in['course_ids'])) {
            foreach ($in['course_ids'] as $cid) {
                $cid = (int)$cid;
                if ($cid > 0) { $courseIds[] = $cid; }
            }
            $courseIds = array_values(array_unique($courseIds));
            if ($courseIds === []) {
                return ['ok' => false, 'error' => 'Selected-access plans need at least one course.'];
            }
            foreach ($courseIds as $cid) {
                if (!Database::fetchValue("SELECT 1 FROM courses WHERE id = ? AND deleted_at IS NULL", [$cid])) {
                    return ['ok' => false, 'error' => "Course #$cid not found."];
                }
            }
        }

        $params = [
            $name, $slug, $description ?: null, $price, $billing, $days, $accessType, $accessLimit,
            $allowPremium, $allowFree, $allowDl, $allowCert, $featured, $status,
        ];
        $idOut = $id;

        Database::transaction(function () use ($id, $params, $features, $courseIds, $accessType, &$idOut) {
            if ($id) {
                if (!PlanService::find($id)) { throw new \RuntimeException('Plan not found.'); }
                Database::execute(
                    "UPDATE subscription_plans SET name=?, slug=?, description=?, price=?, billing_period=?, duration_days=?,
                     course_access_type=?, course_access_limit=?, allow_premium_courses=?, allow_free_courses=?,
                     allow_downloads=?, allow_certificates=?, is_featured=?, status=? WHERE id=?",
                    [...$params, $id]
                );
                $idOut = $id;
            } else {
                Database::execute(
                    "INSERT INTO subscription_plans
                     (name, slug, description, price, billing_period, duration_days, course_access_type, course_access_limit,
                      allow_premium_courses, allow_free_courses, allow_downloads, allow_certificates, is_featured, status)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                    $params
                );
                $idOut = (int)Database::lastId();
            }

            Database::execute("DELETE FROM subscription_features WHERE plan_id = ?", [$idOut]);
            $ord = 0;
            foreach ($features as $ft) {
                Database::execute(
                    "INSERT INTO subscription_features (plan_id, feature_text, sort_order) VALUES (?,?,?)",
                    [$idOut, $ft, $ord++]
                );
            }

            Database::execute("DELETE FROM subscription_plan_courses WHERE plan_id = ?", [$idOut]);
            if ($accessType === 'selected') {
                foreach ($courseIds as $cid) {
                    Database::execute(
                        "INSERT INTO subscription_plan_courses (plan_id, course_id) VALUES (?,?)",
                        [$idOut, $cid]
                    );
                }
            }
        });

        ActivityLog::log($id ? 'plan.update' : 'plan.create', 'subscription_plan', $idOut);
        return ['ok' => true, 'id' => $idOut];
    }

    public static function softDelete(int $id): array
    {
        if (!self::find($id)) { return ['ok' => false, 'error' => 'Plan not found.']; }
        Database::execute("UPDATE subscription_plans SET deleted_at = NOW(), status = 'inactive' WHERE id = ?", [$id]);
        ActivityLog::log('plan.delete', 'subscription_plan', $id);
        return ['ok' => true];
    }
}
