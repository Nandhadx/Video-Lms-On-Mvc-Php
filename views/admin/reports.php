<div class="page-header">
  <div><h1 class="page-title">Reports</h1><div class="page-subtitle">Review platform activity and performance.</div></div>
  <form method="get" class="d-flex gap-2 align-items-center">
    <label class="small text-muted mb-0">Period</label>
    <select class="form-select form-select-sm" name="days" onchange="this.form.submit()">
      <?php foreach ([7,14,30,60,90] as $d): ?>
        <option value="<?= $d ?>" <?= $days===$d?'selected':'' ?>><?= $d ?> days</option>
      <?php endforeach; ?>
    </select>
  </form>
</div>
<div class="row g-3 mb-4">
  <?php
  $cards = [
    ['Active students', $summary['active_students']],
    ['Active subscriptions', $summary['active_subs']],
    ['Revenue (period)', money($summary['revenue_period'])],
    ['Certificates issued', $summary['certs']],
    ['New contact msgs', $summary['new_contacts']],
  ];
  foreach ($cards as [$lab, $val]): ?>
  <div class="col-md-4 col-lg">
    <div class="card shadow-sm h-100"><div class="card-body">
      <div class="text-muted small"><?= e($lab) ?></div>
      <div class="fs-4 fw-semibold"><?= e((string)$val) ?></div>
    </div></div>
  </div>
  <?php endforeach; ?>
</div>
<div class="row g-3">
  <div class="col-lg-8">
    <div class="card shadow-sm mb-3"><div class="card-header">Activity (last <?= (int)$days ?> days)</div>
      <div class="card-body"><canvas id="rptChart" height="120"></canvas></div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card shadow-sm"><div class="card-header">Top courses by enrollment</div>
      <ul class="list-group list-group-flush">
        <?php foreach ($topCourses as $tc): ?>
          <li class="list-group-item d-flex justify-content-between">
            <span class="small"><?= e($tc['title']) ?></span>
            <span class="badge text-bg-secondary"><?= (int)$tc['enrollments'] ?></span>
          </li>
        <?php endforeach; ?>
        <?php if (!$topCourses): ?><li class="list-group-item text-muted">No data</li><?php endif; ?>
      </ul>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function(){
  const enroll = <?= json_encode($enrollments) ?>;
  const pays = <?= json_encode($payments) ?>;
  const comps = <?= json_encode($completions) ?>;
  const labels = [...new Set([...enroll.map(r=>r.d), ...pays.map(r=>r.d), ...comps.map(r=>r.d)])].sort();
  const map = (rows, key) => labels.map(d => { const r = rows.find(x => x.d === d); return r ? Number(r[key]||0) : 0; });
  new Chart(document.getElementById('rptChart'), {
    type: 'line',
    data: {
      labels,
      datasets: [
        { label: 'Enrollments', data: map(enroll, 'c'), borderColor: '#0d6efd', tension: .2 },
        { label: 'Paid orders', data: map(pays, 'paid_count'), borderColor: '#198754', tension: .2 },
        { label: 'Course completions', data: map(comps, 'c'), borderColor: '#fd7e14', tension: .2 },
      ]
    },
    options: { responsive: true, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
  });
})();
</script>
