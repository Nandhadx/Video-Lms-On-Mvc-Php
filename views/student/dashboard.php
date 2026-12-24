<?php $student = auth_user(); ?>
<div class="page-header">
  <div>
    <h1 class="page-title">Welcome back, <?= e($student['first_name']) ?></h1>
    <div class="page-subtitle">Continue a course or explore something new.</div>
  </div>
  <a class="btn btn-primary" href="<?= e(url('courses')) ?>">Explore courses</a>
</div>

<?php if ($plan): ?>
<div class="alert alert-info d-flex justify-content-between align-items-center">
  <div><strong>Active plan:</strong> <?= e($plan['name']) ?>
    <span class="text-muted small ms-2">until <?= e(date('M j, Y', strtotime($plan['expires_at']))) ?></span>
  </div>
  <a class="btn btn-sm btn-outline-primary" href="<?= e(url('student/subscriptions')) ?>">Manage plan</a>
</div>
<?php endif; ?>

<section class="mb-4" aria-labelledby="student-courses-heading">
  <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
    <h2 class="h4 mb-0" id="student-courses-heading">Your courses</h2>
    <a href="<?= e(url('student/courses')) ?>">View all</a>
  </div>
  <div class="row g-3">
    <?php if (!$courses): ?>
      <div class="col-12">
        <div class="alert alert-light border mb-0">
          You have not enrolled in a course yet. <a href="<?= e(url('courses')) ?>">Explore available courses</a>.
        </div>
      </div>
    <?php endif; ?>
    <?php foreach ($courses as $c):
      $img = $c['thumbnail'] ?: $c['featured_image'];
      $status = $c['progress_status'];
      $completed = $status === 'completed';
      $statusLabel = $completed ? 'Completed' : ($status === 'in_progress' ? 'In progress' : 'Not started');
      $statusClass = $completed ? 'success' : ($status === 'in_progress' ? 'primary' : 'secondary');
    ?>
      <div class="col-sm-6 col-xl-4">
        <article class="card h-100">
          <?php if ($img): ?>
            <div class="ratio ratio-16x9">
              <img src="<?= e(url('media/' . $img)) ?>" class="object-fit-cover" alt="<?= e($c['title']) ?>">
            </div>
          <?php endif; ?>
          <div class="card-body d-flex flex-column">
            <div class="d-flex justify-content-between align-items-start gap-2">
              <h3 class="h5"><a class="text-decoration-none" href="<?= e(url('student/courses/' . $c['id'])) ?>"><?= e($c['title']) ?></a></h3>
              <span class="badge text-bg-<?= e($statusClass) ?>"><?= e($statusLabel) ?></span>
            </div>
            <div class="progress mb-2" role="progressbar" aria-label="<?= e($c['title'] . ' progress') ?>" aria-valuenow="<?= (int)$c['progress'] ?>" aria-valuemin="0" aria-valuemax="100">
              <div class="progress-bar" style="width:<?= (float)$c['progress'] ?>%"></div>
            </div>
            <p class="small text-body-secondary mb-3"><?= (int)$c['completed_lessons'] ?> of <?= (int)$c['total_lessons'] ?> lessons · <?= number_format((float)$c['progress'], 0) ?>% complete</p>
            <a class="btn btn-primary mt-auto" href="<?= e(url('student/learn/' . $c['slug'])) ?>"><?= $completed ? 'Review course' : ($c['progress_status'] === 'not_started' ? 'Start learning' : 'Continue learning') ?></a>
          </div>
        </article>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<section class="card" aria-labelledby="recent-activity-heading">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
      <h2 class="h4 mb-0" id="recent-activity-heading">Recently accessed</h2>
      <a href="<?= e(url('student/courses')) ?>">My learning</a>
    </div>
    <ul class="list-group list-group-flush">
      <?php if (!$activity): ?><li class="list-group-item px-0 text-body-secondary">Your recent lessons and learning activity will appear here.</li><?php endif; ?>
      <?php foreach ($activity as $a): ?>
        <li class="list-group-item px-0 d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <span class="fw-semibold"><?= e(ucfirst(str_replace('_', ' ', $a['activity']))) ?></span>
            <?php if ($a['course_id'] && $a['course_title']): ?>
              <span class="text-body-secondary">· <?= e($a['course_title']) ?></span>
            <?php endif; ?>
            <?php if ($a['lesson_title']): ?><div class="small text-body-secondary"><?= e($a['lesson_title']) ?></div><?php endif; ?>
          </div>
          <time class="small text-body-secondary" datetime="<?= e(date(DATE_ATOM, strtotime($a['created_at']))) ?>"><?= e(date('M j, Y H:i', strtotime($a['created_at']))) ?></time>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>
