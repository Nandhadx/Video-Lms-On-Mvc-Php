<div class="page-header">
  <div><h1 class="page-title">Submissions</h1><div class="page-subtitle">Student answers. Pending ones are listed oldest first.</div></div>
</div>

<form class="card card-body shadow-sm mb-3" method="get">
  <div class="row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small" for="f-q">Student</label><input class="form-control form-control-sm" id="f-q" name="q" value="<?= e($filters['q'] ?? '') ?>" placeholder="Name or email"></div>
    <div class="col-md-2"><label class="form-label small" for="f-status">Status</label>
      <select class="form-select form-select-sm" id="f-status" name="status">
      <?php foreach (['pending' => 'Pending review', 'correct' => 'Correct', 'incorrect' => 'Incorrect', 'all' => 'All'] as $v => $label): ?><option value="<?= $v ?>" <?= $filters['status'] === $v ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label small" for="f-course">Course</label>
      <select class="form-select form-select-sm" id="f-course" name="course"><option value="">All</option>
      <?php foreach ($courses as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)($filters['course'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label small" for="f-type">Type</label>
      <select class="form-select form-select-sm" id="f-type" name="type"><option value="">All</option>
      <?php foreach ($typeSlugs as $s): ?><option value="<?= e($s) ?>" <?= ($filters['type'] ?? '') === $s ? 'selected' : '' ?>><?= e(ucfirst(str_replace(['_', '-'], ' ', $s))) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2 d-flex gap-1"><button class="btn btn-sm btn-primary flex-fill">Filter</button><a class="btn btn-sm btn-outline-secondary" href="<?= e(url("$prefix/submissions")) ?>">Reset</a></div>
  </div>
</form>

<div class="card shadow-sm"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
  <thead class="table-light"><tr><th>Student</th><th>Course and lesson</th><th>Question</th><th>Submitted</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
  <tbody>
  <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-muted py-5"><?= $filters['status'] === 'pending' ? 'Nothing is waiting for review.' : 'No submissions match these filters.' ?></td></tr><?php endif; ?>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= e($r['student_name']) ?><div class="small text-muted"><?= e($r['student_email']) ?></div></td>
      <td><?= e($r['course_title'] ?? 'Course not recorded') ?><div class="small text-muted"><?= e($r['lesson_title']) ?></div></td>
      <td><?= e(mb_strimwidth($r['question_title'], 0, 60, '…')) ?><div class="small text-muted"><?= e($r['type_name']) ?>, attempt <?= (int)$r['attempt_no'] ?></div></td>
      <td class="text-nowrap small"><?= e($r['attempted_at']) ?></td>
      <td><?php if ((int)$r['needs_review']): ?><span class="badge text-bg-warning">Pending review</span><?php elseif ((int)$r['is_correct']): ?><span class="badge text-bg-success">Correct</span><?php else: ?><span class="badge text-bg-danger">Incorrect</span><?php endif; ?></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e(url("$prefix/submissions/{$r['id']}")) ?>"><?= (int)$r['needs_review'] ? 'Review' : 'View' ?></a></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div></div>
<?php include ROOT_PATH . '/views/components/pagination.php'; ?>
