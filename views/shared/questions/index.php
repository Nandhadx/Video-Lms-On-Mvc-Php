<?php $diffBadge = ['low'=>'success','medium'=>'info','high'=>'warning','critical'=>'danger']; ?>
<div class="page-header">
  <div><h1 class="page-title">Question Bank</h1><div class="page-subtitle">Create interactive assessments for lessons.</div></div>
  <a class="btn btn-primary" href="<?= e(url("$prefix/questions/create")) ?>">+ Add Question</a>
</div>

<form class="card card-body shadow-sm mb-3" method="get">
  <div class="row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small">Search</label><input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Title…"></div>
    <div class="col-md-2"><label class="form-label small">Difficulty</label>
      <select class="form-select form-select-sm" name="difficulty"><option value="">All</option>
      <?php foreach (['low','medium','high','critical'] as $d): ?><option value="<?= $d ?>" <?= ($_GET['difficulty'] ?? '') === $d ? 'selected' : '' ?>><?= ucfirst($d) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label small">Type</label>
      <select class="form-select form-select-sm" name="type"><option value="">All</option>
      <?php foreach ($types as $t): ?><option value="<?= (int)$t['id'] ?>" <?= (int)($_GET['type'] ?? 0) === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label small">Category</label>
      <select class="form-select form-select-sm" name="category"><option value="">All</option>
      <?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)($_GET['category'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-1"><label class="form-label small">Status</label>
      <select class="form-select form-select-sm" name="status"><option value="">All</option>
      <option value="draft" <?= ($_GET['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draft</option>
      <option value="published" <?= ($_GET['status'] ?? '') === 'published' ? 'selected' : '' ?>>Published</option></select></div>
    <div class="col-md-2 d-flex gap-1"><button class="btn btn-sm btn-primary flex-fill">Filter</button><a class="btn btn-sm btn-outline-secondary" href="<?= e(url("$prefix/questions")) ?>">Reset</a></div>
  </div>
</form>

<form method="post" action="<?= e(url("$prefix/questions/bulk")) ?>" id="bulk-form">
  <?= csrf_field() ?>
  <div class="d-flex gap-2 mb-2">
    <select name="action" class="form-select form-select-sm w-auto">
      <option value="">Bulk action…</option>
      <?php if ($canPublish): ?><option value="publish">Publish</option><?php endif; ?>
      <option value="draft">Move to draft</option><option value="delete">Delete</option>
    </select>
    <button class="btn btn-sm btn-outline-secondary" id="bulk-apply" type="submit">Apply</button>
  </div>
  <div class="card shadow-sm"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead class="table-light"><tr>
      <th style="width:32px"><input type="checkbox" id="check-all" aria-label="Select all"></th>
      <th><?php $sortKey='title'; $sortLabel='Title'; include ROOT_PATH.'/views/components/sort_link.php'; ?></th>
      <th><?php $sortKey='type'; $sortLabel='Type'; include ROOT_PATH.'/views/components/sort_link.php'; ?></th>
      <th><?php $sortKey='difficulty'; $sortLabel='Difficulty'; include ROOT_PATH.'/views/components/sort_link.php'; ?></th>
      <th>Category</th>
      <th><?php $sortKey='status'; $sortLabel='Status'; include ROOT_PATH.'/views/components/sort_link.php'; ?></th>
      <th>Used</th>
      <?php if ($prefix === 'admin'): ?><th>Created by</th><?php endif; ?>
      <th class="text-end">Actions</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="9" class="text-center text-muted py-5">No questions found.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><input type="checkbox" class="row-check" name="ids[]" value="<?= (int)$r['id'] ?>"></td>
        <td><?= e(mb_strimwidth($r['title'], 0, 70, '…')) ?></td>
        <td><?= e($r['type_name']) ?></td>
        <td><span class="badge text-bg-<?= $diffBadge[$r['difficulty']] ?>"><?= e(ucfirst($r['difficulty'])) ?></span></td>
        <td><?= e($r['category_name'] ?? '—') ?></td>
        <td><span class="badge text-bg-<?= $r['status'] === 'published' ? 'success' : 'secondary' ?>"><?= e($r['status']) ?></span></td>
        <td><?= (int)$r['usage_count'] ?></td>
        <?php if ($prefix === 'admin'): ?><td><?= e($r['creator'] ?? '—') ?></td><?php endif; ?>
        <td class="text-end text-nowrap">
          <a class="btn btn-sm btn-outline-secondary" href="<?= e(url("$prefix/questions/{$r['id']}/preview")) ?>">View</a>
          <a class="btn btn-sm btn-outline-primary" href="<?= e(url("$prefix/questions/{$r['id']}/edit")) ?>">Edit</a>
          <button type="button" class="btn btn-sm btn-outline-danger js-delete" data-url="<?= e(url("$prefix/questions/{$r['id']}/delete")) ?>" data-name="<?= e($r['title']) ?>">Delete</button>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
</form>
<?php include ROOT_PATH . '/views/components/pagination.php'; ?>
