<?php
declare(strict_types=1);
namespace App\Controllers\Student;

use App\Services\CertificateService;
use Core\{Auth, Controller};

final class CertificateController extends Controller
{
    public function index(): void
    {
        $list = CertificateService::forStudent(Auth::id());
        $this->view('student/certificates', [
            'title' => 'My certificates',
            'certificates' => $list,
        ]);
    }

    public function show(string $id): void
    {
        $cert = CertificateService::find((int)$id);
        if (!$cert || (int)$cert['student_id'] !== Auth::id()) {
            abort_request(404, 'Certificate not found.');
        }
        $full = CertificateService::findByNo($cert['certificate_no']);
        $this->view('student/certificate_view', [
            'title' => 'Certificate',
            'cert' => $full,
        ], 'layouts/auth');
    }
}
