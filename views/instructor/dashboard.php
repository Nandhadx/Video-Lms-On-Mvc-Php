<?php
$cards = [
  ['My Courses', $stats['my_courses'], 'primary'],
  ['Published', $stats['published_courses'], 'success'],
  ['Drafts', $stats['draft_courses'], 'secondary'],
  ['Pending approval', $stats['pending_approval'], 'warning'],
  ['My Students', $stats['my_students'], 'info'],
  ['Enrollments', $stats['total_enrollments'], 'dark'],
  ['Completed courses', $stats['completed_courses'], 'success'],
];
?>
<div class="page-header">
  <div><h1 class="page-title"><?= e($title) ?></h1><div class="page-subtitle">Manage courses, students, and teaching performance.</div></div>
  <a class="btn btn-primary" href="<?= e(url('instructor/courses/create')) ?>"><i data-lucide="plus" style="width:16px"></i> New course</a>
</div>

<div class="row g-3 mb-4">
<?php foreach ($cards as [$label, $value, $color]): ?>
  <div class="col-6 col-md-4 col-xl-3">
    <div class="card h-100">
      <div class="card-body py-3">
        <div class="metric-label"><?= e($label) ?></div>
        <div class="metric-value"><?= e((string)$value) ?></div>
      </div>
    </div>
  </div>
<?php endforeach; ?>
</div>

<div class="row g-4 mb-4">
  <div class="col-lg-6"><div class="card shadow-sm h-100"><div class="card-body">
    <h2 class="h6">Enrollment trend</h2>
    <canvas id="chart-enr" height="180"></canvas>
  </div></div></div>
  <div class="col-lg-6"><div class="card shadow-sm h-100"><div class="card-body">
    <h2 class="h6">Top courses</h2>
    <ul class="list-group list-group-flush">
      <?php if (!$topCourses): ?><li class="list-group-item text-muted small">No courses yet.</li><?php endif; ?>
      <?php foreach ($topCourses as $c): ?>
        <li class="list-group-item d-flex justify-content-between align-items-center px-0">
          <div>
            <a href="<?= e(url('instructor/courses/' . $c['id'])) ?>"><?= e($c['title']) ?></a>
            <div class="small text-muted">Avg progress <?= number_format((float)$c['avg_progress'], 0) ?>%</div>
          </div>
          <span class="badge text-bg-light"><?= (int)$c['enrollments'] ?> enr.</span>
        </li>
      <?php endforeach; ?>
    </ul>
  </div></div></div>
</div>

<div class="row g-4">
  <div class="col-lg-7"><div class="card shadow-sm h-100"><div class="card-body">
    <h2 class="h6">Recent students</h2>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
      <thead><tr><th>Student</th><th>Course</th><th>Enrolled</th></tr></thead>
      <tbody>
      <?php foreach ($recentStudents as $s): ?>
        <tr><td><?= e($s['student'] ?: $s['email']) ?></td><td><?= e($s['course']) ?></td>
            <td class="small text-muted"><?= e(date('M j, Y', strtotime($s['enrolled_at']))) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$recentStudents): ?><tr><td colspan="3" class="text-muted">None yet.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div></div></div>
  <div class="col-lg-5"><div class="card shadow-sm h-100"><div class="card-body">
    <h2 class="h6">Recent reviews</h2>
    <?php if (!$recentReviews): ?><p class="text-muted small mb-0">No reviews yet.</p><?php endif; ?>
    <?php foreach ($recentReviews as $r): ?>
      <div class="border-bottom py-2">
        <div class="d-flex justify-content-between">
          <strong class="small"><?= e($r['student'] ?: 'Student') ?></strong>
          <span class="text-warning small"><?= str_repeat('★', (int)$r['rating']) ?><?= str_repeat('☆', 5 - (int)$r['rating']) ?></span>
        </div>
        <div class="small text-muted"><?= e($r['course']) ?></div>
        <?php if ($r['comment']): ?><div class="small"><?= e(mb_strimwidth((string)$r['comment'], 0, 120, '…')) ?></div><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div></div></div>
</div>

<script>
window.DASH_CHARTS = <?= json_encode($charts, JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php $scripts = array_merge($scripts ?? [], ['js/dashboard-charts.js']); ?>
