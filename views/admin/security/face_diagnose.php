<div class="page-header"><div><h1 class="page-title">Face verification diagnostics</h1><div class="page-subtitle">Shows why the verification popup does or does not appear.</div></div>
  <a class="btn btn-outline-secondary" href="<?= e(url('admin/security/face-settings')) ?>">Security settings</a></div>
<form class="card card-body shadow-sm mb-3" method="get"><div class="row g-2 align-items-end">
  <div class="col-md-5"><label class="form-label small" for="dc">Course</label><select class="form-select form-select-sm" id="dc" name="course"><option value="">Choose…</option><?php foreach ($courses as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $courseId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-5"><label class="form-label small" for="ds">Student (optional)</label><select class="form-select form-select-sm" id="ds" name="student"><option value="">—</option><?php foreach ($students as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (int)($_GET['student'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['email']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Check</button></div></div></form>
<div class="card shadow-sm"><ul class="list-group list-group-flush">
<?php foreach ($checks as [$label, $ok, $detail]): ?>
  <li class="list-group-item d-flex gap-2"><span class="badge text-bg-<?= $ok ? 'success' : 'danger' ?>" style="height:fit-content"><?= $ok ? 'OK' : 'FIX' ?></span><div><?= e($label) ?><?= $detail !== '' ? '<div class="small text-muted">' . e($detail) . '</div>' : '' ?></div></li>
<?php endforeach; ?></ul></div>
<p class="small text-muted mt-3">Remember: the popup only appears for an <strong>enrolled student</strong> opening a lesson of the course. Admin and instructor accounts are never prompted. After a successful check the student is not asked again until the interval passes.</p>
