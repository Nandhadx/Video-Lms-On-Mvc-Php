<div class="page-header"><div><h1 class="page-title">Subscriptions</h1><div class="page-subtitle">Manage plan access and billing.</div></div></div>

<?php if ($active): ?>
<div class="alert alert-success">
  <strong><?= e($active['plan_name']) ?></strong> is active until
  <strong><?= e(date('M j, Y', strtotime($active['expires_at']))) ?></strong>
  · access: <?= e($active['course_access_type']) ?>
</div>
<?php else: ?>
<div class="alert alert-secondary">No active subscription. Choose a plan below or enroll in free courses.</div>
<?php endif; ?>

<h2 class="h6 mt-4">Available plans</h2>
<div class="row g-3 mb-4">
<?php foreach ($plans as $pl): ?>
  <div class="col-md-4">
    <div class="card shadow-sm h-100 <?= !empty($pl['is_featured'])?'border-primary':'' ?>">
      <div class="card-body d-flex flex-column">
        <h3 class="h5"><?= e($pl['name']) ?>
          <?php if (!empty($pl['is_featured'])): ?><span class="badge text-bg-primary">Popular</span><?php endif; ?>
        </h3>
        <div class="display-6 fs-3 mb-2"><?= e(number_format((float)$pl['price'], 2)) ?> <small class="fs-6 text-muted"><?= e($currency) ?></small></div>
        <div class="small text-muted mb-2"><?= (int)$pl['duration_days'] ?> days · <?= e($pl['billing_period']) ?> · <?= e($pl['course_access_type']) ?> access</div>
        <?php if ($pl['description']): ?><p class="small"><?= e($pl['description']) ?></p><?php endif; ?>
        <ul class="small">
          <?php foreach ($pl['features'] as $f): ?><li><?= e($f['feature_text']) ?></li><?php endforeach; ?>
        </ul>
        <a class="btn btn-primary mt-auto" href="<?= e(url('student/subscriptions/'.$pl['id'].'/buy')) ?>">
          <?= ((float)$pl['price'] <= 0) ? 'Activate' : 'Subscribe' ?>
        </a>
      </div>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$plans): ?><div class="col-12 text-muted">No plans published yet.</div><?php endif; ?>
</div>

<div class="row g-3">
  <div class="col-md-6">
    <div class="card shadow-sm"><div class="card-header">Subscription history</div>
      <div class="table-responsive"><table class="table table-sm mb-0">
        <thead><tr><th>Plan</th><th>Period</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($history as $h): ?>
          <tr>
            <td><?= e($h['plan_name']) ?></td>
            <td class="small"><?= e(date('Y-m-d', strtotime($h['starts_at']))) ?> → <?= e(date('Y-m-d', strtotime($h['expires_at']))) ?></td>
            <td><?= e($h['status']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$history): ?><tr><td colspan="3" class="text-muted">None</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div>
  </div>
  <div class="col-md-6">
    <div class="card shadow-sm"><div class="card-header">Payment history</div>
      <div class="table-responsive"><table class="table table-sm mb-0">
        <thead><tr><th>Invoice</th><th>Amount</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($payments as $pay): ?>
          <tr>
            <td><?= e($pay['invoice_no'] ?? '#'.$pay['id']) ?><div class="small text-muted"><?= e($pay['payable_type'] === 'course' ? ($pay['course_name'] ?? 'Course') : ($pay['plan_name'] ?? 'Plan')) ?></div></td>
            <td><?= e(number_format((float)$pay['amount'], 2)) ?> <?= e($pay['currency']) ?></td>
            <td><?= e($pay['status']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$payments): ?><tr><td colspan="3" class="text-muted">None</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div>
  </div>
</div>
