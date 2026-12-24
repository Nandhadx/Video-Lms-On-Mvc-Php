<div class="page-header">
  <div><h1 class="page-title">Payments</h1><div class="page-subtitle">Review transactions and payment status.</div></div>
</div>
<form class="row g-2 mb-3" method="get">
  <div class="col-auto"><input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Invoice, email, name"></div>
  <div class="col-auto">
    <select class="form-select form-select-sm" name="status">
      <option value="">All</option>
      <?php foreach (['pending','paid','failed','refunded'] as $st): ?>
        <option value="<?= $st ?>" <?= ($_GET['status'] ?? '')===$st?'selected':'' ?>><?= $st ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-auto"><button class="btn btn-sm btn-outline-secondary">Filter</button></div>
</form>
<div class="card shadow-sm"><div class="table-responsive">
<table class="table table-hover mb-0 align-middle">
  <thead class="table-light"><tr>
    <th>Invoice</th><th>Student</th><th>Item</th><th>Amount</th><th>Gateway</th><th>Status</th><th>Created</th><th></th>
  </tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= e($r['invoice_no'] ?? ('#'.$r['id'])) ?></td>
      <td><?= e(trim(($r['student_name'] ?? '').'') ?: $r['email']) ?><div class="small text-muted"><?= e($r['email']) ?></div></td>
      <td><?= e($r['payable_type'] === 'course' ? ($r['course_name'] ?? 'Course') : ($r['plan_name'] ?? 'Plan')) ?></td>
      <td><?= e(number_format((float)$r['amount'], 2)) ?> <?= e($r['currency']) ?></td>
      <td><?= e($r['gateway']) ?></td>
      <td><span class="badge text-bg-<?= $r['status']==='paid'?'success':($r['status']==='pending'?'warning':'secondary') ?>"><?= e($r['status']) ?></span></td>
      <td class="small"><?= e($r['created_at']) ?></td>
      <td><a class="btn btn-sm btn-outline-primary" href="<?= e(url('admin/payments/'.$r['id'])) ?>">Open</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted py-4">No payments.</td></tr><?php endif; ?>
  </tbody>
</table>
</div></div>
