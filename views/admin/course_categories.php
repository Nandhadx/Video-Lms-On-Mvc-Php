<div class="page-header"><div><h1 class="page-title">Course categories</h1><div class="page-subtitle">Organize courses for browsing and discovery.</div></div></div>
<div class="row g-3">
  <div class="col-lg-4"><div class="card shadow-sm"><div class="card-body">
    <h2 class="h6"><?= $edit ? 'Edit' : 'Add' ?> category</h2>
    <form method="post" enctype="multipart/form-data" action="<?= e(url('admin/course-categories' . ($edit ? '/' . (int)$edit['id'] : ''))) ?>"><?= csrf_field() ?>
      <div class="mb-3"><label class="form-label" for="name">Name *</label><input class="form-control" id="name" name="name" maxlength="150" required value="<?= $edit && !isset($_SESSION['_old']) ? e($edit['name']) : old('name') ?>"></div>
      <div class="mb-3"><label class="form-label" for="parent_id">Parent category</label><select class="form-select" id="parent_id" name="parent_id"><option value="">— Top level —</option>
        <?php $cur = $edit['parent_id'] ?? ''; foreach ($parents as $pa): if ($edit && (int)$pa['id'] === (int)$edit['id']) continue; ?><option value="<?= (int)$pa['id'] ?>" <?= (string)$cur === (string)$pa['id'] ? 'selected' : '' ?>><?= e($pa['name']) ?></option><?php endforeach; ?></select></div>
      <div class="mb-3"><label class="form-label" for="description">Description</label><textarea class="form-control" id="description" name="description" rows="3" maxlength="2000"><?= $edit && !isset($_SESSION['_old']) ? e($edit['description'] ?? '') : old('description') ?></textarea></div>
      <div class="mb-3"><label class="form-label">Image</label>
        <?php if ($edit && $edit['image']): ?><div class="mb-2"><img src="<?= e(url('media/' . $edit['image'])) ?>" height="60" class="rounded border" alt=""> <label class="small ms-2"><input type="checkbox" name="remove_image" value="1"> remove</label></div><?php endif; ?>
        <input class="form-control" type="file" name="image" accept="image/*"></div>
      <div class="mb-3"><label class="form-label" for="status">Status</label><select class="form-select" id="status" name="status"><?php $st = $edit['status'] ?? 'active'; foreach (['active','inactive'] as $s): ?><option value="<?= $s ?>" <?= $st === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select></div>
      <button class="btn btn-primary"><?= $edit ? 'Update' : 'Add' ?></button><?php if ($edit): ?> <a class="btn btn-outline-secondary" href="<?= e(url('admin/course-categories')) ?>">Cancel</a><?php endif; ?>
    </form></div></div></div>
  <div class="col-lg-8">
    <form class="d-flex gap-2 mb-2" method="get"><input class="form-control form-control-sm" name="q" placeholder="Search…" value="<?= e($_GET['q'] ?? '') ?>">
      <select class="form-select form-select-sm w-auto" name="parent"><option value="">All parents</option><?php foreach ($parents as $pa): ?><option value="<?= (int)$pa['id'] ?>" <?= (int)($_GET['parent'] ?? 0) === (int)$pa['id'] ? 'selected' : '' ?>><?= e($pa['name']) ?></option><?php endforeach; ?></select>
      <select class="form-select form-select-sm w-auto" name="status"><option value="">All</option><option value="active" <?= ($_GET['status'] ?? '') === 'active' ? 'selected' : '' ?>>Active</option><option value="inactive" <?= ($_GET['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option></select>
      <button class="btn btn-sm btn-primary">Filter</button></form>
    <div class="card shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0">
      <thead class="table-light"><tr><th><?php $sortKey='name'; $sortLabel='Name'; include ROOT_PATH.'/views/components/sort_link.php'; ?></th><th>Parent</th><th>Courses</th><th><?php $sortKey='status'; $sortLabel='Status'; include ROOT_PATH.'/views/components/sort_link.php'; ?></th><th class="text-end">Actions</th></tr></thead><tbody>
      <?php if (!$rows): ?><tr><td colspan="5" class="text-center text-muted py-4">No categories yet.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): ?><tr><td><?php if ($r['image']): ?><img src="<?= e(url('media/' . $r['image'])) ?>" height="28" class="rounded me-2" alt=""><?php endif; ?><?= e($r['name']) ?><?= $r['child_count'] ? ' <span class="badge text-bg-light">' . (int)$r['child_count'] . ' sub</span>' : '' ?></td>
        <td class="text-muted"><?= e($r['parent_name'] ?? '—') ?></td><td><?= (int)$r['course_count'] ?></td>
        <td><span class="badge text-bg-<?= $r['status'] === 'active' ? 'success' : 'secondary' ?>"><?= e($r['status']) ?></span></td>
        <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('admin/course-categories?edit=' . (int)$r['id'])) ?>">Edit</a>
          <button class="btn btn-sm btn-outline-danger js-delete" data-url="<?= e(url('admin/course-categories/' . (int)$r['id'] . '/delete')) ?>" data-name="<?= e($r['name']) ?>">Delete</button></td></tr><?php endforeach; ?></tbody></table></div></div>
    <?php include ROOT_PATH . '/views/components/pagination.php'; ?></div>
</div>
