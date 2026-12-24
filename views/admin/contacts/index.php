<div class="page-header">
  <div><h1 class="page-title">Contact messages</h1><div class="page-subtitle">Respond to learner and platform inquiries.</div></div>
  <form method="get" class="d-flex gap-2">
    <select class="form-select form-select-sm" name="status" onchange="this.form.submit()">
      <option value="">All</option>
      <?php foreach (['new','read','replied'] as $st): ?>
        <option value="<?= $st ?>" <?= ($status??'')===$st?'selected':'' ?>><?= $st ?></option>
      <?php endforeach; ?>
    </select>
  </form>
</div>
<div class="card shadow-sm"><div class="table-responsive">
<table class="table table-hover mb-0 align-middle">
  <thead class="table-light"><tr><th>When</th><th>From</th><th>Subject</th><th>Status</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr class="<?= $r['status']==='new'?'table-warning':'' ?>">
      <td class="small"><?= e($r['created_at']) ?></td>
      <td><?= e($r['name']) ?><div class="small text-muted"><?= e($r['email']) ?></div></td>
      <td><?= e($r['subject']) ?></td>
      <td><span class="badge text-bg-secondary"><?= e($r['status']) ?></span></td>
      <td><a class="btn btn-sm btn-outline-primary" href="<?= e(url('admin/contacts/'.$r['id'])) ?>">Open</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="5" class="text-center text-muted py-4">No messages.</td></tr><?php endif; ?>
  </tbody>
</table>
</div></div>
