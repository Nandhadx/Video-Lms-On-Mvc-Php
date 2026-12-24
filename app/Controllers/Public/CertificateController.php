<?php
declare(strict_types=1);
namespace App\Controllers\Public;

use App\Services\CertificateService;
use Core\Controller;

final class CertificateController extends Controller
{
    public function verifyForm(): void
    {
        $this->view('public/verify_certificate', [
            'title' => 'Verify certificate',
            'meta_description' => 'Verify a Video LMS certificate number.',
            'result' => null,
            'query' => '',
        ], 'layouts/public');
    }

    public function verify(): void
    {
        $no = trim((string)($_GET['no'] ?? $_POST['no'] ?? ''));
        $audit = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        $result = $no !== '' ? CertificateService::findByNo($no, $audit) : null;
        $this->view('public/verify_certificate', [
            'title' => 'Verify certificate',
            'result' => $result,
            'query' => $no,
            'searched' => $no !== '',
        ], 'layouts/public');
    }
}
