<div class="page-header"><div><h1 class="page-title">My certificates</h1><div class="page-subtitle">View and share completed course achievements.</div></div></div>
<div class="row g-3">
<?php foreach ($certificates as $c): ?>
  <div class="col-md-6">
    <div class="card shadow-sm">
      <div class="card-body">
        <h2 class="h6"><?= e($c['course_title']) ?></h2>
        <div class="small text-muted mb-2"><?= e($c['certificate_no']) ?> · <?= e(date('M j, Y', strtotime($c['issued_at']))) ?></div>
        <a class="btn btn-sm btn-outline-primary" href="<?= e(url('student/certificates/' . $c['id'])) ?>">View</a>
      </div>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$certificates): ?>
  <div class="col-12 text-muted">No certificates yet. Complete a course to earn one.</div>
<?php endif; ?>
</div>
