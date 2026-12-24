<?php
$filters = [
  'all' => 'All',
  'in_progress' => 'In progress',
  'completed' => 'Completed',
  'not_started' => 'Not started',
];
?>
<div class="page-header">
  <div><h1 class="page-title"><?= e($title) ?></h1><div class="page-subtitle">Continue your enrolled learning journeys.</div></div>
  <a class="btn btn-primary btn-sm" href="<?= e(url('courses')) ?>">Explore courses</a>
</div>

<form class="row g-2 align-items-end mb-4" method="get" action="<?= e(url('student/courses')) ?>">
  <input type="hidden" name="filter" value="<?= e($filter) ?>">
  <div class="col-sm-8 col-lg-5">
    <label class="form-label" for="my-learning-search">Search your courses</label>
    <input class="form-control" type="search" id="my-learning-search" name="q" value="<?= e($q) ?>" placeholder="Course title or description">
  </div>
  <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Search</button></div>
  <?php if ($q !== ''): ?><div class="col-auto"><a class="btn btn-outline-secondary" href="<?= e(url('student/courses?filter=' . rawurlencode($filter))) ?>">Clear search</a></div><?php endif; ?>
</form>

<ul class="nav nav-pills gap-2 mb-4">
  <?php foreach ($filters as $k => $label): ?>
    <li class="nav-item">
      <a class="nav-link <?= $filter === $k ? 'active' : '' ?>" href="<?= e(url('student/courses?' . http_build_query(['filter' => $k, 'q' => $q]))) ?>">
        <?= e($label) ?> <span class="badge text-bg-light"><?= (int)($counts[$k] ?? 0) ?></span>
      </a>
    </li>
  <?php endforeach; ?>
</ul>

<div class="row g-3">
  <?php if (!$courses): ?>
    <div class="col-12"><div class="alert alert-light border">No courses in this filter. <a href="<?= e(url('student/browse')) ?>">Browse courses</a>.</div></div>
  <?php endif; ?>
  <?php foreach ($courses as $c):
    $img = $c['thumbnail'] ?: $c['featured_image'];
    $statusLabel = str_replace('_', ' ', $c['progress_status']);
  ?>
    <div class="col-md-6 col-xl-4">
      <div class="card h-100">
        <?php if ($img): ?><div class="ratio ratio-16x9"><img src="<?= e(url('media/' . $img)) ?>" class="object-fit-cover" alt="<?= e($c['title']) ?>"></div><?php else: ?><div class="ratio ratio-16x9 bg-body-secondary"><span class="d-flex align-items-center justify-content-center display-5 text-body-secondary" aria-hidden="true"><?= e(strtoupper(substr($c['title'], 0, 1))) ?></span></div><?php endif; ?>
        <div class="card-body d-flex flex-column">
          <h2 class="h6"><a class="text-decoration-none" href="<?= e(url('student/courses/' . $c['id'])) ?>"><?= e($c['title']) ?></a></h2>
          <div class="small text-muted mb-2"><?= e($c['instructor'] ?: 'Instructor') ?> · <?= e(ucfirst($c['level'])) ?></div>
          <div class="progress mb-1" style="height:8px">
            <div class="progress-bar bg-<?= $c['progress_status']==='completed'?'success':($c['progress_status']==='in_progress'?'info':'secondary') ?>"
                 style="width:<?= (float)$c['progress'] ?>%"></div>
          </div>
          <div class="small text-muted mb-3">
            <?= (int)$c['completed_lessons'] ?>/<?= (int)$c['total_lessons'] ?> lessons ·
            <?= number_format((float)$c['progress'], 0) ?>% · <?= e($statusLabel) ?>
          </div>
          <div class="mt-auto d-flex justify-content-between align-items-center">
            <span class="small text-muted">Enrolled <?= e(date('M j, Y', strtotime($c['enrolled_at']))) ?></span>
            <a class="btn btn-sm btn-primary" href="<?= e(url('student/learn/' . $c['slug'])) ?>">
              <?= $c['progress_status'] === 'completed' ? 'Review course' : ($c['progress_status'] === 'not_started' ? 'Start' : 'Continue') ?>
            </a>
          </div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
