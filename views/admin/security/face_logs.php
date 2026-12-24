<?php /** @var array $rows $courses string $tab */
$tabs = ['logs' => 'All verifications', 'failed' => 'Failed attempts', 'suspicious' => 'Suspicious activity'];
$sb = ['success' => 'success', 'failed' => 'danger', 'uncertain' => 'warning', 'error' => 'secondary'];
$sev = ['info' => 'secondary', 'warning' => 'warning', 'high' => 'danger']; ?>
<div class="page-header"><div><h1 class="page-title">Face Verification Logs</h1><div class="page-subtitle">Results, failures and suspicious signals. Signals are indicators for review, not proof of cheating.</div></div>
  <?php if ($isAdmin): ?><a class="btn btn-outline-secondary" href="<?= e(url('admin/security/face-settings')) ?>">Security settings</a><?php else: ?><a class="btn btn-outline-secondary" href="<?= e(url('instructor/courses')) ?>">My courses</a><?php endif; ?></div>
<ul class="nav nav-tabs mb-3"><?php foreach ($tabs as $k => $label): ?><li class="nav-item"><a class="nav-link <?= $tab === $k ? 'active' : '' ?>" href="<?= e(url($basePath) . ($k === 'logs' ? '' : '?tab=' . $k)) ?>"><?= e($label) ?></a></li><?php endforeach; ?></ul>
<form class="card card-body shadow-sm mb-3" method="get"><input type="hidden" name="tab" value="<?= e($tab) ?>"><div class="row g-2 align-items-end">
  <div class="col-md-3"><label class="form-label small" for="fl-course">Course</label><select class="form-select form-select-sm" id="fl-course" name="course"><option value="">All</option><?php foreach ($courses as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)($_GET['course'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?></select></div>
  <?php if ($tab !== 'suspicious'): ?><div class="col-md-3"><label class="form-label small" for="fl-q">Student name or email</label><input class="form-control form-control-sm" id="fl-q" name="q" value="<?= e($_GET['q'] ?? '') ?>"></div>
  <div class="col-md-2"><label class="form-label small" for="fl-res">Result</label><select class="form-select form-select-sm" id="fl-res" name="result"><option value="">All</option><?php foreach (['success', 'failed', 'uncertain', 'error'] as $x): ?><option value="<?= $x ?>" <?= ($_GET['result'] ?? '') === $x ? 'selected' : '' ?>><?= ucfirst($x) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><div class="form-check mt-3"><input class="form-check-input" type="checkbox" id="fl-sus" name="suspicious" value="1" <?= ($_GET['suspicious'] ?? '') === '1' ? 'checked' : '' ?>><label class="form-check-label small" for="fl-sus">Suspicious activity</label></div></div>
  <?php else: ?><div class="col-md-2"><label class="form-label small" for="fl-sev">Severity</label><select class="form-select form-select-sm" id="fl-sev" name="severity"><option value="">All</option><?php foreach (['info', 'warning', 'high'] as $x): ?><option value="<?= $x ?>" <?= ($_GET['severity'] ?? '') === $x ? 'selected' : '' ?>><?= ucfirst($x) ?></option><?php endforeach; ?></select></div><?php endif; ?>
  <div class="col-md-2"><label class="form-label small" for="fl-from">From</label><input type="date" class="form-control form-control-sm" id="fl-from" name="from" value="<?= e($_GET['from'] ?? '') ?>"></div>
  <div class="col-md-2"><label class="form-label small" for="fl-to">To</label><input type="date" class="form-control form-control-sm" id="fl-to" name="to" value="<?= e($_GET['to'] ?? '') ?>"></div>
  <div class="col-md-2 d-flex gap-1"><button class="btn btn-sm btn-primary flex-fill">Filter</button><a class="btn btn-sm btn-outline-secondary" href="<?= e(url($basePath) . ($tab === 'logs' ? '' : '?tab=' . $tab)) ?>">Reset</a></div>
</div></form>
<div class="card shadow-sm"><div class="table-responsive"><table class="table table-hover align-middle mb-0 small">
<?php if ($tab === 'suspicious'): ?>
  <thead class="table-light"><tr><th>When</th><th>Student</th><th>Course</th><th>Lesson</th><th>Event</th><th>Severity</th></tr></thead><tbody>
  <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-muted py-5">No suspicious activity recorded.</td></tr><?php endif; ?>
  <?php foreach ($rows as $r): ?><tr><td class="text-nowrap"><?= e($r['created_at']) ?></td>
    <td><?php if ($isAdmin): ?><a href="<?= e(url('admin/security/face-logs/student/' . (int)$r['student_id'])) ?>"><?= e($r['student_name'] ?: '—') ?></a><?php else: ?><?= e($r['student_name'] ?: '—') ?><?php endif; ?><div class="text-muted"><?= e($r['email']) ?></div></td>
    <td><?= e($r['course_title']) ?></td><td><?= e($r['lesson_title'] ?? '—') ?></td><td><?= e(str_replace('_', ' ', $r['event_type'])) ?></td>
    <td><span class="badge text-bg-<?= $sev[$r['severity']] ?>"><?= e($r['severity']) ?></span></td></tr><?php endforeach; ?>
<?php else: ?>
  <thead class="table-light"><tr><th>When</th><th>Student</th><th>Course / lesson</th><th>Type</th><th>Result</th><th>Confidence</th><th>Failure reason</th><th>Try</th><th>Signals</th><th class="text-end">Review</th></tr></thead><tbody>
  <?php if (!$rows): ?><tr><td colspan="10" class="text-center text-muted py-5">No verification records found.</td></tr><?php endif; ?>
  <?php foreach ($rows as $r): ?><tr><td class="text-nowrap"><?= e($r['created_at']) ?></td>
    <td><?php if ($isAdmin): ?><a href="<?= e(url('admin/security/face-logs/student/' . (int)$r['student_id'])) ?>"><?= e($r['student_name'] ?: '—') ?></a><?php else: ?><?= e($r['student_name'] ?: '—') ?><?php endif; ?><div class="text-muted"><?= e($r['email']) ?></div></td>
    <td><?= e($r['course_title']) ?><div class="text-muted"><?= e($r['lesson_title'] ?? '—') ?></div></td><td><?= e($r['verification_type']) ?></td>
    <td><span class="badge text-bg-<?= $sb[$r['verification_status']] ?>"><?= e($r['verification_status']) ?></span></td>
    <td><?= $r['confidence_score'] !== null ? e(number_format((float)$r['confidence_score'], 1)) . '%' : '—' ?></td>
    <td><?= e($r['failure_reason'] ? str_replace('_', ' ', $r['failure_reason']) : '—') ?></td><td><?= (int)$r['attempt_no'] ?></td>
    <td><?= (int)$r['suspicious_count'] > 0 ? '<span class="badge text-bg-warning">' . (int)$r['suspicious_count'] . ' that day</span>' : '—' ?></td>
    <td class="text-end text-nowrap">
      <?php if ($r['review_status'] !== 'none'): ?><span class="badge text-bg-<?= $r['review_status'] === 'approved' ? 'success' : ($r['review_status'] === 'rejected' ? 'danger' : 'warning') ?>"><?= e($r['review_status']) ?></span><?php endif; ?>
      <?php if ($isAdmin && $r['verification_status'] !== 'success' && $r['review_status'] !== 'approved'): ?>
        <button type="button" class="btn btn-sm btn-outline-primary js-review" data-id="<?= (int)$r['id'] ?>" data-student="<?= e($r['student_name'] ?: $r['email']) ?>">Review</button><?php endif; ?>
    </td></tr><?php endforeach; ?>
<?php endif; ?>
</tbody></table></div></div>
<?php include ROOT_PATH . '/views/components/pagination.php'; ?>

<?php if ($isAdmin): ?><div class="modal fade" id="reviewModal" tabindex="-1" aria-labelledby="reviewTitle" aria-hidden="true"><div class="modal-dialog">
  <form class="modal-content" method="post" id="review-form"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e($basePath) ?>">
    <div class="modal-header"><h2 class="modal-title h5" id="reviewTitle">Manual review</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body"><p class="small" id="review-who"></p>
      <p class="small text-muted">Approving lets the student continue by opening a normal verification grant for the course. Both decisions are recorded in the audit log.</p>
      <div class="mb-3"><label class="form-label" for="review-decision">Decision</label><select class="form-select" name="decision" id="review-decision" required><option value="approved">Approve (identity confirmed)</option><option value="rejected">Reject (keep blocked)</option></select></div>
      <div><label class="form-label" for="review-note">Note (optional)</label><textarea class="form-control" name="note" id="review-note" rows="2" maxlength="500"></textarea></div></div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save review</button></div>
  </form></div></div>
<script>
document.querySelectorAll('.js-review').forEach(function (b) {
  b.addEventListener('click', function () {
    document.getElementById('review-form').action = <?= json_encode(url($basePath . '/')) ?> + b.dataset.id + '/review';
    document.getElementById('review-who').textContent = 'Student: ' + b.dataset.student;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('reviewModal')).show();
  });
});
</script>
<?php endif; ?>
