<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Services\{ListingService, PlanService};
use Core\{Controller, Database, Session};

final class PlanController extends Controller
{
    public function index(): void
    {
        $where = ['deleted_at IS NULL']; $p = [];
        if (($s = trim((string)($_GET['q'] ?? ''))) !== '') {
            $where[] = '(name LIKE ? OR slug LIKE ?)'; $p[] = ListingService::like($s); $p[] = ListingService::like($s);
        }
        if (in_array($_GET['status'] ?? '', ['active', 'inactive'], true)) {
            $where[] = 'status = ?'; $p[] = $_GET['status'];
        }
        $order = ListingService::orderBy(
            ['name' => 'name', 'price' => 'price', 'status' => 'status', 'created' => 'created_at'],
            $_GET['sort'] ?? null, $_GET['dir'] ?? null, 'name'
        );
        $list = ListingService::paginate(
            'id, name, slug, price, billing_period, duration_days, course_access_type, is_featured, status, created_at',
            'subscription_plans', $where, $p, $order, (int)($_GET['page'] ?? 1), 15
        );
        $this->view('admin/plans/index', $list + ['title' => 'Subscription plans']);
    }

    public function create(): void
    {
        $this->form(null);
    }

    public function edit(string $id): void
    {
        $plan = PlanService::find((int)$id);
        if (!$plan) { abort_request(404, 'Plan not found.'); }
        $this->form($plan);
    }

    private function form(?array $plan): void
    {
        $features = $plan ? PlanService::features((int)$plan['id']) : [];
        $courseIds = $plan ? PlanService::courseIds((int)$plan['id']) : [];
        $courses = Database::fetchAll(
            "SELECT id, title FROM courses WHERE deleted_at IS NULL AND publish_status = 'published' ORDER BY title LIMIT 500"
        );
        $this->view('admin/plans/form', [
            'title' => $plan ? 'Edit plan' : 'New plan',
            'plan' => $plan,
            'features' => $features,
            'course_ids' => $courseIds,
            'courses' => $courses,
        ]);
    }

    public function store(): void
    {
        $res = PlanService::save(null, $_POST);
        if (!$res['ok']) {
            flash('danger', $res['error']); Session::flashOld($_POST);
            redirect('admin/plans/create');
        }
        flash('success', 'Plan created.');
        redirect('admin/plans/' . $res['id'] . '/edit');
    }

    public function update(string $id): void
    {
        $res = PlanService::save((int)$id, $_POST);
        if (!$res['ok']) {
            flash('danger', $res['error']); Session::flashOld($_POST);
            redirect('admin/plans/' . $id . '/edit');
        }
        flash('success', 'Plan saved.');
        redirect('admin/plans/' . $id . '/edit');
    }

    public function delete(string $id): void
    {
        $res = PlanService::softDelete((int)$id);
        flash($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Plan deleted.' : ($res['error'] ?? 'Error'));
        redirect('admin/plans');
    }
}
