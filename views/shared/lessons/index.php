<div class="page-header"><div><h1 class="page-title">Lessons</h1><div class="page-subtitle">Build and organize lesson content.</div></div>
  <a class="btn btn-primary" href="<?= e(url("$prefix/lessons/create")) ?>">+ Add Lesson</a></div>
<form class="card card-body shadow-sm mb-3" method="get"><div class="row g-2 align-items-end">
  <div class="col-md-3"><label class="form-label small">Search</label><input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Title…"></div>
  <div class="col-md-2"><label class="form-label small">Category</label><select class="form-select form-select-sm" name="category"><option value="">All</option>
    <?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)($_GET['category'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label small">Level</label><select class="form-select form-select-sm" name="level"><option value="">All</option>
    <?php foreach (['beginner','intermediate','advanced'] as $x): ?><option value="<?= $x ?>" <?= ($_GET['level'] ?? '') === $x ? 'selected' : '' ?>><?= ucfirst($x) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label small">Status</label><select class="form-select form-select-sm" name="status"><option value="">All</option>
    <?php foreach (['draft','published'] as $x): ?><option value="<?= $x ?>" <?= ($_GET['status'] ?? '') === $x ? 'selected' : '' ?>><?= ucfirst($x) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label small">Video</label><select class="form-select form-select-sm" name="provider"><option value="">All</option>
    <?php foreach (['youtube','vimeo','mp4'] as $x): ?><option value="<?= $x ?>" <?= ($_GET['provider'] ?? '') === $x ? 'selected' : '' ?>><?= strtoupper($x) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label small">Created from</label><input type="date" class="form-control form-control-sm" name="from" value="<?= e($_GET['from'] ?? '') ?>"></div>
  <div class="col-md-2"><label class="form-label small">to</label><input type="date" class="form-control form-control-sm" name="to" value="<?= e($_GET['to'] ?? '') ?>"></div>
  <div class="col-md-2 d-flex gap-1"><button class="btn btn-sm btn-primary flex-fill">Filter</button><a class="btn btn-sm btn-outline-secondary" href="<?= e(url("$prefix/lessons")) ?>">Reset</a></div>
</div></form>

<form method="post" action="<?= e(url("$prefix/lessons/bulk")) ?>" id="bulk-form"><?= csrf_field() ?>
  <div class="d-flex gap-2 mb-2"><select name="action" class="form-select form-select-sm w-auto"><option value="">Bulk action…</option>
    <?php if ($canPublish): ?><option value="publish">Publish</option><?php endif; ?><option value="draft">Move to draft</option><option value="delete">Delete</option></select>
    <button class="btn btn-sm btn-outline-secondary" type="submit">Apply</button></div>
  <div class="card shadow-sm"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead class="table-light"><tr><th style="width:32px"><input type="checkbox" id="check-all" aria-label="Select all"></th>
      <th><?php $sortKey='title'; $sortLabel='Title'; include ROOT_PATH.'/views/components/sort_link.php'; ?></th><th>Video</th>
      <th><?php $sortKey='duration'; $sortLabel='Duration'; include ROOT_PATH.'/views/components/sort_link.php'; ?></th>
      <th><?php $sortKey='level'; $sortLabel='Level'; include ROOT_PATH.'/views/components/sort_link.php'; ?></th><th>Questions</th><th>Courses</th>
      <th><?php $sortKey='status'; $sortLabel='Status'; include ROOT_PATH.'/views/components/sort_link.php'; ?></th>
      <?php if ($prefix === 'admin'): ?><th>Created by</th><?php endif; ?><th class="text-end">Actions</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="10" class="text-center text-muted py-5">No lessons found.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): ?>
      <tr><td><input type="checkbox" class="row-check" name="ids[]" value="<?= (int)$r['id'] ?>"></td>
        <td><?= e(mb_strimwidth($r['title'], 0, 60, '…')) ?><?= $r['is_free_preview'] ? ' <span class="badge text-bg-info">free</span>' : '' ?><div class="small text-muted"><?= e($r['category_name'] ?? '') ?></div></td>
        <td><span class="badge text-bg-secondary"><?= e(strtoupper($r['video_provider'])) ?></span></td>
        <td><?= e(App\Services\TimeFormat::format((int)$r['video_duration_seconds'])) ?></td>
        <td><?= e(ucfirst($r['level'])) ?></td><td><?= (int)$r['question_count'] ?></td><td><?= (int)$r['course_count'] ?></td>
        <td><span class="badge text-bg-<?= $r['status'] === 'published' ? 'success' : 'secondary' ?>"><?= e($r['status']) ?></span></td>
        <?php if ($prefix === 'admin'): ?><td><?= e($r['creator'] ?? '—') ?></td><?php endif; ?>
        <td class="text-end text-nowrap">
          <a class="btn btn-sm btn-outline-secondary" href="<?= e(url("$prefix/lessons/{$r['id']}")) ?>">View</a>
          <a class="btn btn-sm btn-outline-primary" href="<?= e(url("$prefix/lessons/{$r['id']}/edit")) ?>">Edit</a>
          <button type="button" class="btn btn-sm btn-outline-danger js-delete" data-url="<?= e(url("$prefix/lessons/{$r['id']}/delete")) ?>" data-name="<?= e($r['title']) ?>">Delete</button></td></tr>
    <?php endforeach; ?></tbody></table></div></div>
</form>
<?php include ROOT_PATH . '/views/components/pagination.php'; ?>
