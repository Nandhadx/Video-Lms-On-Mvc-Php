<?php use App\Services\TimeFormat;
$isAdmin = $prefix === 'admin'; $ab = ['draft'=>'secondary','pending'=>'warning','approved'=>'success','rejected'=>'danger','changes_requested'=>'info'];
$sections = []; foreach ($curriculum as $r) { $sections[$r['section_title'] ?: 'Lessons'][] = $r; }
$totalSec = array_sum(array_column($curriculum, 'video_duration_seconds'));
$wf = fn(string $action, string $label, string $cls, ?string $ask = null) => '<button type="button" class="btn btn-sm ' . $cls . ' js-workflow" data-url="' . e(url("$prefix/courses/{$c['id']}/workflow")) . '" data-action="' . $action . '" data-ask="' . e((string)$ask) . '" data-label="' . e($label) . '">' . $label . '</button>';
?>
<div class="page-header">
  <div><h1 class="page-title"><?= e($c['title']) ?></h1>
    <span class="badge text-bg-<?= $ab[$c['approval_status']] ?>"><?= e(str_replace('_', ' ', $c['approval_status'])) ?></span>
    <span class="badge text-bg-<?= $c['publish_status'] === 'published' ? 'success' : 'secondary' ?>"><?= $c['publish_status'] === 'published' ? 'live' : 'unpublished' ?></span></div>
  <div class="d-flex flex-wrap gap-2"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url("$prefix/courses")) ?>">← Back</a><a class="btn btn-sm btn-primary" href="<?= e(url("$prefix/courses/{$c['id']}/edit")) ?>">Edit</a>
    <?php if (!$isAdmin && in_array($c['approval_status'], ['draft','changes_requested','rejected'], true)) echo $wf('submit', 'Submit for approval', 'btn-success'); ?>
    <?php if ($isAdmin) {
      if ($c['approval_status'] !== 'approved') echo $wf('approve', 'Approve', 'btn-success');
      if ($c['approval_status'] !== 'rejected') echo $wf('reject', 'Reject', 'btn-outline-danger', 'Reason for rejecting');
      echo $wf('request_changes', 'Request changes', 'btn-outline-warning', 'What should the instructor change?');
      echo $c['publish_status'] === 'published' ? $wf('unpublish', 'Unpublish', 'btn-outline-secondary') : $wf('publish', 'Publish', 'btn-info');
    } ?></div></div>
<?php if ($c['approval_note'] && in_array($c['approval_status'], ['rejected','changes_requested'], true)): ?><div class="alert alert-warning"><strong>Admin note:</strong> <?= e($c['approval_note']) ?></div><?php endif; ?>
<div class="row g-4"><div class="col-lg-8">
  <?php if ($c['featured_image']): ?><img class="img-fluid rounded border mb-3" style="max-height:280px" src="<?= e(url('media/' . $c['featured_image'])) ?>" alt=""><?php endif; ?>
  <?php if ($c['short_description']): ?><p class="lead"><?= e($c['short_description']) ?></p><?php endif; ?>
  <?php if ($c['description']): ?><div class="card shadow-sm mb-3"><div class="card-body"><?= nl2br(e($c['description'])) ?></div></div><?php endif; ?>
  <?php if ($c['learning_outcomes']): ?><div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">What you'll learn</h2><ul class="mb-0"><?php foreach (preg_split('/\R/', trim($c['learning_outcomes'])) as $o): if (trim($o) !== ''): ?><li><?= e($o) ?></li><?php endif; endforeach; ?></ul></div></div><?php endif; ?>
  <div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">Curriculum · <?= count($curriculum) ?> lessons · <?= e(TimeFormat::format((int)$totalSec)) ?></h2>
    <?php if (!$curriculum): ?><p class="text-muted mb-0">No lessons yet.</p><?php else: ?>
    <div class="accordion" id="curr-acc"><?php $n = 0; foreach ($sections as $name => $ls): $n++; ?>
      <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button <?= $n > 1 ? 'collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#sec<?= $n ?>"><?= e($name) ?> <span class="text-muted small ms-2">(<?= count($ls) ?>)</span></button></h3>
        <div id="sec<?= $n ?>" class="accordion-collapse collapse <?= $n === 1 ? 'show' : '' ?>"><div class="list-group list-group-flush">
          <?php foreach ($ls as $l): ?><a class="list-group-item d-flex justify-content-between align-items-center" href="<?= e(url("$prefix/lessons/{$l['lesson_id']}")) ?>"><span><?= e($l['title']) ?> <?= $l['is_free_preview'] ? '<span class="badge text-bg-info">free preview</span>' : '' ?> <?= $l['status'] !== 'published' ? '<span class="badge text-bg-secondary">draft</span>' : '' ?></span><span class="text-muted small"><?= e(TimeFormat::format((int)$l['video_duration_seconds'])) ?></span></a><?php endforeach; ?></div></div></div>
    <?php endforeach; ?></div><?php endif; ?></div></div>

  <div class="card shadow-sm"><div class="card-body"><h2 class="h6">Enrolled students (<?= (int)$enrollTotal ?>)</h2>
    <?php if ($c['publish_status'] === 'published' && $c['approval_status'] === 'approved'): ?>
    <form method="post" action="<?= e(url("$prefix/courses/{$c['id']}/enroll")) ?>" class="d-flex gap-2 mb-3" id="enroll-form" data-search-url="<?= e(url("$prefix/api/students/search")) ?>"><?= csrf_field() ?>
      <div class="flex-grow-1"><select name="student_id" id="student-search" style="width:100%" data-placeholder="Search a student to enroll…" required></select></div><button class="btn btn-primary">Enroll</button></form>
    <?php else: ?><p class="text-muted small">Publish the course to enroll students.</p><?php endif; ?>
    <?php if ($enrollments): ?><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Student</th><th>Source</th><th>Enrolled</th><th>Progress</th><th></th></tr></thead><tbody>
      <?php foreach ($enrollments as $e): ?><tr class="<?= $e['status'] !== 'active' ? 'text-muted' : '' ?>"><td><?= e($e['name']) ?><div class="small text-muted"><?= e($e['email']) ?></div></td><td><?= e($e['source']) ?></td><td><?= e(date('d M Y', strtotime($e['enrolled_at']))) ?></td><td><?= (int)$e['progress'] ?>%</td>
        <td class="text-end"><?php if ($e['status'] === 'active'): ?><button type="button" class="btn btn-sm btn-outline-danger js-confirm-post" data-url="<?= e(url("$prefix/courses/{$c['id']}/enrollments/{$e['id']}/cancel")) ?>" data-title="Cancel this enrollment?" data-confirm="Cancel enrollment">Cancel</button><?php else: ?><span class="badge text-bg-secondary"><?= e($e['status']) ?></span><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div>
    <?php else: ?><p class="text-muted mb-0">No students yet.</p><?php endif; ?></div></div>
</div>
<div class="col-lg-4"><div class="card shadow-sm"><div class="card-body small"><dl class="row mb-0">
  <dt class="col-5">Instructor</dt><dd class="col-7"><?= e($instructor['name'] ?? '—') ?></dd>
  <dt class="col-5">Category</dt><dd class="col-7"><?= e($category ?? '—') ?></dd>
  <dt class="col-5">Level</dt><dd class="col-7"><?= e(ucfirst($c['level'])) ?></dd>
  <dt class="col-5">Class</dt><dd class="col-7"><?= e($c['class_qualification'] ?? '—') ?></dd>
  <dt class="col-5">Language</dt><dd class="col-7"><?= e($c['language']) ?></dd>
  <dt class="col-5">Price</dt><dd class="col-7"><?= $c['is_free'] ? 'Free' : ($c['discount_price'] !== null ? '<s>' . e(money($c['price'])) . '</s> ' . e(money($c['discount_price'])) : e(money($c['price']))) ?></dd>
  <dt class="col-5">Duration</dt><dd class="col-7"><?= (int)$c['duration_minutes'] ?> min</dd>
  <dt class="col-5">Slug</dt><dd class="col-7 text-break"><?= e($c['slug']) ?></dd>
  <dt class="col-5">Featured</dt><dd class="col-7"><?= $c['is_featured'] ? 'Yes' : 'No' ?></dd></dl></div></div></div></div>
<script>
document.addEventListener('click', function (ev) {
  const b = ev.target.closest('.js-workflow'); if (!b) return;
  const go = (note) => { const f = document.createElement('form'); f.method = 'post'; f.action = b.dataset.url;
    [['_csrf', window.LMS.csrf], ['action', b.dataset.action], ['note', note || '']].forEach(([k, v]) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = v; f.appendChild(i); });
    document.body.appendChild(f); f.submit(); };
  if (b.dataset.ask) {
    window.LMS.dialog.prompt(b.dataset.label, '', b.dataset.ask, '', true).then(note => { if (note !== null) go(note); });
  } else {
    window.LMS.dialog.confirm(b.dataset.label + '?').then(confirmed => { if (confirmed) go(); });
  }
});
</script>
