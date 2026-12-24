<div class="page-header">
  <div><h1 class="page-title">Subscription plans</h1><div class="page-subtitle">Configure access, pricing, features, and certificates.</div></div>
  <a class="btn btn-primary btn-sm" href="<?= e(url('admin/plans/create')) ?>">New plan</a>
</div>
<form class="row g-2 mb-3" method="get">
  <div class="col-auto"><input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Search"></div>
  <div class="col-auto">
    <select class="form-select form-select-sm" name="status">
      <option value="">All statuses</option>
      <?php foreach (['active','inactive'] as $st): ?>
        <option value="<?= $st ?>" <?= ($_GET['status'] ?? '')===$st?'selected':'' ?>><?= $st ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-auto"><button class="btn btn-sm btn-outline-secondary">Filter</button></div>
</form>
<div class="card shadow-sm"><div class="table-responsive">
<table class="table table-hover mb-0 align-middle">
  <thead class="table-light"><tr>
    <th>Name</th><th>Price</th><th>Period</th><th>Days</th><th>Access</th><th>Status</th><th></th>
  </tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td>
        <?= e($r['name']) ?>
        <?php if ($r['is_featured']): ?><span class="badge text-bg-warning">Featured</span><?php endif; ?>
        <div class="small text-muted"><?= e($r['slug']) ?></div>
      </td>
      <td><?= e(number_format((float)$r['price'], 2)) ?></td>
      <td><?= e($r['billing_period']) ?></td>
      <td><?= (int)$r['duration_days'] ?></td>
      <td><?= e($r['course_access_type']) ?></td>
      <td><span class="badge text-bg-<?= $r['status']==='active'?'success':'secondary' ?>"><?= e($r['status']) ?></span></td>
      <td class="text-end">
        <a class="btn btn-sm btn-outline-primary" href="<?= e(url('admin/plans/'.$r['id'].'/edit')) ?>">Edit</a>
        <form class="d-inline" method="post" action="<?= e(url('admin/plans/'.$r['id'].'/delete')) ?>" onsubmit="return confirm('Soft-delete this plan?')">
          <?= csrf_field() ?>
          <button class="btn btn-sm btn-outline-danger">Delete</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">No plans yet.</td></tr><?php endif; ?>
  </tbody>
</table>
</div></div>
<?php if (($pages ?? 1) > 1): ?>
<nav class="mt-3"><?php for ($i=1;$i<=$pages;$i++): ?>
  <a class="btn btn-sm <?= $i===$page?'btn-primary':'btn-outline-secondary' ?>" href="?page=<?= $i ?>&q=<?= e(urlencode($_GET['q']??'')) ?>&status=<?= e($_GET['status']??'') ?>"><?= $i ?></a>
<?php endfor; ?></nav>
<?php endif; ?>
