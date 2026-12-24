<?php $sb = ['success' => 'success', 'failed' => 'danger', 'uncertain' => 'warning', 'error' => 'secondary']; ?>
<div class="page-header"><div><h1 class="page-title">Verification history</h1><div class="page-subtitle"><?= e($student['name'] ?: 'Student') ?> · <?= e($student['email']) ?></div></div>
  <a class="btn btn-outline-secondary" href="<?= e(url('admin/security/face-logs')) ?>">← Logs</a></div>
<div class="card shadow-sm mb-3"><div class="card-body small">
  <?php if ($profile): ?>Reference face registered <?= e($profile['updated_at']) ?> · consent <?= e($profile['consent_status']) ?> (notice v<?= e($profile['consent_text_version']) ?>)
  <?php else: ?>No reference face on file.<?php endif; ?></div></div>
<div class="card shadow-sm mb-3"><div class="card-header fw-semibold">Verifications (latest 200)</div><div class="table-responsive"><table class="table table-sm align-middle mb-0 small">
  <thead class="table-light"><tr><th>When</th><th>Course / lesson</th><th>Type</th><th>Result</th><th>Confidence</th><th>Reason</th><th>Try</th><th>Review</th></tr></thead><tbody>
  <?php if (!$logs): ?><tr><td colspan="8" class="text-center text-muted py-4">No records.</td></tr><?php endif; ?>
  <?php foreach ($logs as $r): ?><tr><td class="text-nowrap"><?= e($r['created_at']) ?></td><td><?= e($r['course_title']) ?><div class="text-muted"><?= e($r['lesson_title'] ?? '—') ?></div></td><td><?= e($r['verification_type']) ?></td>
    <td><span class="badge text-bg-<?= $sb[$r['verification_status']] ?>"><?= e($r['verification_status']) ?></span></td><td><?= $r['confidence_score'] !== null ? e(number_format((float)$r['confidence_score'], 1)) . '%' : '—' ?></td>
    <td><?= e($r['failure_reason'] ? str_replace('_', ' ', $r['failure_reason']) : '—') ?></td><td><?= (int)$r['attempt_no'] ?></td>
    <td><?= e($r['review_status']) ?><?= $r['review_note'] ? '<div class="text-muted">' . e($r['review_note']) . '</div>' : '' ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<div class="card shadow-sm"><div class="card-header fw-semibold">Suspicious signals (latest 200)</div><div class="table-responsive"><table class="table table-sm mb-0 small">
  <thead class="table-light"><tr><th>When</th><th>Course</th><th>Event</th><th>Severity</th></tr></thead><tbody>
  <?php if (!$events): ?><tr><td colspan="4" class="text-center text-muted py-4">No signals.</td></tr><?php endif; ?>
  <?php foreach ($events as $x): ?><tr><td class="text-nowrap"><?= e($x['created_at']) ?></td><td><?= e($x['course_title']) ?></td><td><?= e(str_replace('_', ' ', $x['event_type'])) ?></td><td><?= e($x['severity']) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
