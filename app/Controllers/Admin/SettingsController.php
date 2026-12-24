<?php
declare(strict_types=1);
namespace App\Controllers\Admin;

use App\Services\Settings;
use Core\Controller;

final class SettingsController extends Controller
{
    public function index(): void
    {
        $stored = Settings::all();
        $values = [];
        foreach (Settings::DEFINITIONS as $key => $_) {
            $values[$key] = $stored[$key] ?? Settings::get($key, '');
        }
        $this->view('admin/settings', [
            'title' => 'Settings',
            'definitions' => Settings::DEFINITIONS,
            'values' => $values,
        ]);
    }

    public function save(): void
    {
        $res = Settings::saveAdmin($_POST);
        flash($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Settings saved.' : ($res['error'] ?? 'Error'));
        redirect('admin/settings');
    }
}
