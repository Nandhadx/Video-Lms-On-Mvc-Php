<div class="page-header"><div><h1 class="page-title"><?= e($title) ?></h1></div></div>
<div class="row g-3">
  <div class="col-lg-4"><div class="card shadow-sm"><div class="card-body">
    <h2 class="h6"><?= $edit ? 'Edit' : 'Add' ?> category</h2>
    <form method="post" action="<?= e(url('admin/' . $route . ($edit ? '/' . (int)$edit['id'] : ''))) ?>">
      <?= csrf_field() ?>
      <div class="mb-3"><label class="form-label" for="name">Name *</label>
        <input class="form-control" id="name" name="name" maxlength="150" required value="<?= $edit && !isset($_SESSION['_old']) ? e($edit['name']) : old('name') ?>"></div>
      <div class="mb-3"><label class="form-label" for="status">Status</label>
        <select class="form-select" id="status" name="status"><?php $cur = $edit['status'] ?? 'active'; foreach (['active','inactive'] as $s): ?><option value="<?= $s ?>" <?= $cur === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select></div>
      <button class="btn btn-primary"><?= $edit ? 'Update' : 'Add' ?></button>
      <?php if ($edit): ?><a class="btn btn-outline-secondary" href="<?= e(url('admin/' . $route)) ?>">Cancel</a><?php endif; ?>
    </form></div></div></div>
  <div class="col-lg-8">
    <form class="d-flex gap-2 mb-2" method="get">
      <input class="form-control form-control-sm" name="q" placeholder="Search…" value="<?= e($_GET['q'] ?? '') ?>">
      <select class="form-select form-select-sm w-auto" name="status"><option value="">All</option><option value="active" <?= ($_GET['status'] ?? '') === 'active' ? 'selected' : '' ?>>Active</option><option value="inactive" <?= ($_GET['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option></select>
      <button class="btn btn-sm btn-primary">Filter</button></form>
    <div class="card shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0">
      <thead class="table-light"><tr><th><?php $sortKey='name'; $sortLabel='Name'; include ROOT_PATH.'/views/components/sort_link.php'; ?></th><th>Slug</th><th><?php $sortKey='status'; $sortLabel='Status'; include ROOT_PATH.'/views/components/sort_link.php'; ?></th><th class="text-end">Actions</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?><tr><td colspan="4" class="text-center text-muted py-4">Nothing here yet.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): ?>
        <tr><td><?= e($r['name']) ?></td><td class="text-muted"><?= e($r['slug']) ?></td>
          <td><span class="badge text-bg-<?= $r['status'] === 'active' ? 'success' : 'secondary' ?>"><?= e($r['status']) ?></span></td>
          <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('admin/' . $route . '?edit=' . (int)$r['id'])) ?>">Edit</a>
            <button class="btn btn-sm btn-outline-danger js-delete" data-url="<?= e(url('admin/' . $route . '/' . (int)$r['id'] . '/delete')) ?>" data-name="<?= e($r['name']) ?>">Delete</button></td></tr>
      <?php endforeach; ?></tbody></table></div></div>
    <?php include ROOT_PATH . '/views/components/pagination.php'; ?>
  </div>
</div>
