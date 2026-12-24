<?php
$cards = [
  ['Total Courses', $stats['total_courses'], 'primary', url('admin/courses')],
  ['Published', $stats['published_courses'], 'success', url('admin/courses?status=published')],
  ['Instructors', $stats['total_instructors'], 'info', url('admin/instructors')],
  ['Active Instructors', $stats['active_instructors'], 'info', url('admin/instructors?status=active')],
  ['Students', $stats['total_students'], 'secondary', url('admin/students')],
  ['Active Students', $stats['active_students'], 'secondary', url('admin/students?status=active')],
  ['Enrollments', $stats['total_enrollments'], 'dark', null],
  ['Total Revenue', money($stats['total_revenue']), 'success', null],
  ["Today's Revenue", money($stats['today_revenue']), 'success', null],
  ["Today's Students", $stats['today_students'], 'warning', null],
  ['Pending Instructors', $stats['pending_instructors'], 'warning', url('admin/instructors?approval=pending')],
  ['Pending Courses', $stats['pending_courses'], 'warning', url('admin/courses?approval=pending')],
];
?>
<div class="page-header">
  <div><h1 class="page-title"><?= e($title) ?></h1><div class="page-subtitle">Monitor platform performance and recent activity.</div></div>
</div>

<div class="row g-3 mb-4">
<?php foreach ($cards as [$label, $value, $color, $href]): ?>
  <div class="col-6 col-md-4 col-xl-3">
    <div class="card h-100">
      <div class="card-body py-3">
        <div class="metric-label"><?= e($label) ?></div>
        <div class="metric-value">
          <?php if ($href): ?><a class="text-decoration-none text-body" href="<?= e($href) ?>"><?= e((string)$value) ?></a>
          <?php else: ?><?= e((string)$value) ?><?php endif; ?>
        </div>
      </div>
    </div>
  </div>
<?php endforeach; ?>
</div>

<div class="row g-4 mb-4">
  <div class="col-lg-4"><div class="card shadow-sm h-100"><div class="card-body">
    <h2 class="h6">Student registrations</h2>
    <canvas id="chart-reg" height="180"></canvas>
  </div></div></div>
  <div class="col-lg-4"><div class="card shadow-sm h-100"><div class="card-body">
    <h2 class="h6">Monthly revenue</h2>
    <canvas id="chart-rev" height="180"></canvas>
  </div></div></div>
  <div class="col-lg-4"><div class="card shadow-sm h-100"><div class="card-body">
    <h2 class="h6">Enrollments</h2>
    <canvas id="chart-enr" height="180"></canvas>
  </div></div></div>
</div>

<div class="row g-4 mb-4">
  <div class="col-md-4"><div class="card shadow-sm h-100"><div class="card-body">
    <h2 class="h6">Free vs paid courses</h2>
    <canvas id="chart-fp" height="160"></canvas>
  </div></div></div>
  <div class="col-md-4"><div class="card shadow-sm h-100"><div class="card-body">
    <h2 class="h6">Top instructors</h2>
    <ul class="list-group list-group-flush">
      <?php if (!$topInstructors): ?><li class="list-group-item text-muted small">No data yet.</li><?php endif; ?>
      <?php foreach ($topInstructors as $t): ?>
        <li class="list-group-item d-flex justify-content-between align-items-start px-0">
          <div><a href="<?= e(url('admin/instructors/' . $t['id'])) ?>"><?= e($t['name'] ?: '—') ?></a>
            <div class="small text-muted"><?= (int)$t['courses'] ?> courses</div></div>
          <span class="badge text-bg-light"><?= (int)$t['enrollments'] ?> enr.</span>
        </li>
      <?php endforeach; ?>
    </ul>
  </div></div></div>
  <div class="col-md-4"><div class="card shadow-sm h-100"><div class="card-body">
    <h2 class="h6">Popular courses</h2>
    <ul class="list-group list-group-flush">
      <?php if (!$popularCourses): ?><li class="list-group-item text-muted small">No data yet.</li><?php endif; ?>
      <?php foreach ($popularCourses as $c): ?>
        <li class="list-group-item d-flex justify-content-between px-0">
          <a href="<?= e(url('admin/courses/' . $c['id'])) ?>"><?= e($c['title']) ?></a>
          <span class="badge text-bg-light"><?= (int)$c['enrollments'] ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
  </div></div></div>
</div>

<div class="row g-4">
  <div class="col-lg-6"><div class="card shadow-sm h-100"><div class="card-body">
    <h2 class="h6">Recent student registrations</h2>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
      <thead><tr><th>Name</th><th>Email</th><th>Joined</th></tr></thead>
      <tbody>
      <?php foreach ($recentStudents as $s): ?>
        <tr><td><a href="<?= e(url('admin/students/' . $s['id'])) ?>"><?= e($s['name'] ?: '—') ?></a></td>
            <td class="small"><?= e($s['email']) ?></td>
            <td class="small text-muted"><?= e(date('M j, Y', strtotime($s['created_at']))) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$recentStudents): ?><tr><td colspan="3" class="text-muted">None yet.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div></div></div>
  <div class="col-lg-6"><div class="card shadow-sm h-100"><div class="card-body">
    <h2 class="h6">Recent enrollments</h2>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
      <thead><tr><th>Student</th><th>Course</th><th>When</th></tr></thead>
      <tbody>
      <?php foreach ($recentEnrollments as $e): ?>
        <tr><td><?= e($e['student'] ?: '—') ?></td><td><?= e($e['course']) ?></td>
            <td class="small text-muted"><?= e(date('M j, Y', strtotime($e['enrolled_at']))) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$recentEnrollments): ?><tr><td colspan="3" class="text-muted">None yet.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div></div></div>
  <div class="col-lg-6"><div class="card shadow-sm h-100"><div class="card-body">
    <h2 class="h6">Recent payments</h2>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
      <thead><tr><th>Student</th><th>Amount</th><th>Status</th><th>When</th></tr></thead>
      <tbody>
      <?php foreach ($recentPayments as $p): ?>
        <tr><td><?= e($p['student'] ?: '—') ?></td>
            <td><?= e(money($p['amount'])) ?></td>
            <td><span class="badge text-bg-<?= $p['status']==='paid'?'success':'secondary' ?>"><?= e($p['status']) ?></span></td>
            <td class="small text-muted"><?= e(date('M j, Y', strtotime($p['created_at']))) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$recentPayments): ?><tr><td colspan="4" class="text-muted">None yet.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div></div></div>
  <div class="col-lg-6"><div class="card shadow-sm h-100"><div class="card-body">
    <h2 class="h6">Recent activity</h2>
    <ul class="list-group list-group-flush">
      <?php foreach ($recentActivity as $a): ?>
        <li class="list-group-item px-0 py-2">
          <div class="small"><strong><?= e($a['actor'] ?: 'System') ?></strong> · <?= e($a['action']) ?>
            <?php if ($a['entity_type']): ?><span class="text-muted">(<?= e($a['entity_type']) ?> #<?= (int)$a['entity_id'] ?>)</span><?php endif; ?>
          </div>
          <div class="text-muted" style="font-size:.75rem"><?= e(date('M j, Y H:i', strtotime($a['created_at']))) ?></div>
        </li>
      <?php endforeach; ?>
      <?php if (!$recentActivity): ?><li class="list-group-item text-muted small">No activity logged.</li><?php endif; ?>
    </ul>
  </div></div></div>
</div>

<script>
window.DASH_CHARTS = <?= json_encode($charts, JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php $scripts = array_merge($scripts ?? [], ['js/dashboard-charts.js']); ?>
