<?php
declare(strict_types=1);
namespace App\Controllers\Shared;

use App\Services\SubmissionService;
use App\Services\Questions\QuestionTypeRegistry;
use Core\{Auth, Controller, Session};

/** Used by both /admin/submissions and /instructor/submissions. */
final class SubmissionController extends Controller
{
    private function instructorId(): ?int { return Auth::role() === 'instructor' ? (int)Auth::id() : null; }

    public function index(): void
    {
        $filters = array_filter($_GET, 'is_string') + ['status' => 'pending'];
        $this->view('shared/submissions/index', SubmissionService::listing($this->instructorId(), $filters) + [
            'title' => 'Submissions', 'prefix' => role_prefix(), 'filters' => $filters,
            'courses' => SubmissionService::courses($this->instructorId()), 'typeSlugs' => QuestionTypeRegistry::slugs(),
        ]);
    }

    public function show(string $id): void
    {
        $a = SubmissionService::find((int)$id, $this->instructorId());
        if (!$a) { abort_request(404, 'Submission not found.'); }
        $this->view('shared/submissions/show', SubmissionService::detail($a) + [
            'title' => 'Review submission', 'prefix' => role_prefix(), 'a' => $a, 'canRetry' => SubmissionService::canRetry($a),
        ]);
    }

    public function review(string $id): void
    {
        $prefix = role_prefix();
        $res = SubmissionService::review((int)$id, $this->instructorId(), (int)Auth::id(),
            $this->input('decision'), $this->input('score'), $this->input('feedback'));
        if (!$res['ok']) {
            flash('danger', $res['error']);
            Session::flashOld($_POST);
            redirect("$prefix/submissions/" . (int)$id);
        }
        flash('success', 'Review saved. The student has been notified.');
        redirect("$prefix/submissions");
    }
}
