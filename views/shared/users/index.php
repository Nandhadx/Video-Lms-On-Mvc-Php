<?php $isInstr = $role === 'instructor'; $one = rtrim($label, 's');
$badge = ['active'=>'success','inactive'=>'secondary','suspended'=>'danger','pending'=>'warning','approved'=>'success','rejected'=>'danger']; ?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 mb-0"><?= e($label) ?> <?php if (!empty($pending)): ?><a class="badge text-bg-warning text-decoration-none" href="<?= e(url("$base?approval=pending")) ?>"><?= (int)$pending ?> pending approval</a><?php endif; ?></h1>
  <a class="btn btn-primary" href="<?= e(url("$base/create")) ?>">+ Add <?= e($one) ?></a>
</div>
<form class="card card-body shadow-sm mb-3" method="get"><div class="row g-2 align-items-end">
  <div class="col-md-3"><label class="form-label small">Search</label><input class="form-control form-control-sm" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Name, email, phone…"></div>
  <div class="col-md-2"><label class="form-label small">Qualification / class</label><input class="form-control form-control-sm" name="qualification" value="<?= e($_GET['qualification'] ?? '') ?>"></div>
  <div class="col-md-2"><label class="form-label small">Status</label><select class="form-select form-select-sm" name="status"><option value="">All</option>
    <?php foreach (['active','inactive','suspended'] as $x): ?><option value="<?= $x ?>" <?= ($_GET['status'] ?? '') === $x ? 'selected' : '' ?>><?= ucfirst($x) ?></option><?php endforeach; ?></select></div>
  <?php if ($isInstr): ?><div class="col-md-2"><label class="form-label small">Approval</label><select class="form-select form-select-sm" name="approval"><option value="">All</option>
    <?php foreach (['pending','approved','rejected'] as $x): ?><option value="<?= $x ?>" <?= ($_GET['approval'] ?? '') === $x ? 'selected' : '' ?>><?= ucfirst($x) ?></option><?php endforeach; ?></select></div><?php endif; ?>
  <div class="col-md-2"><label class="form-label small">Registered from</label><input type="date" class="form-control form-control-sm" name="from" value="<?= e($_GET['from'] ?? '') ?>"></div>
  <div class="col-md-2"><label class="form-label small">to</label><input type="date" class="form-control form-control-sm" name="to" value="<?= e($_GET['to'] ?? '') ?>"></div>
  <div class="col-md-2 d-flex gap-1"><button class="btn btn-sm btn-primary flex-fill">Filter</button><a class="btn btn-sm btn-outline-secondary" href="<?= e(url($base)) ?>">Reset</a></div>
</div></form>

<form method="post" action="<?= e(url("$base/bulk")) ?>" id="bulk-form"><?= csrf_field() ?>
<?php if ($admin): ?>
  <div class="d-flex gap-2 mb-2"><select name="action" class="form-select form-select-sm w-auto"><option value="">Bulk action…</option>
    <option value="activate">Activate</option><option value="deactivate">Deactivate</option>
    <?php if ($isInstr): ?><option value="approve">Approve</option><option value="reject">Reject</option><?php endif; ?><option value="delete">Delete</option></select>
    <button class="btn btn-sm btn-outline-secondary" type="submit">Apply</button></div>
<?php endif; ?>
  <div class="card shadow-sm"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead class="table-light"><tr><?php if ($admin): ?><th style="width:32px"><input type="checkbox" id="check-all" aria-label="Select all"></th><?php endif; ?>
      <th><?php $sortKey='name'; $sortLabel='Name'; include ROOT_PATH.'/views/components/sort_link.php'; ?></th>
      <th><?php $sortKey='email'; $sortLabel='Email'; include ROOT_PATH.'/views/components/sort_link.php'; ?></th><th>Qualification</th>
      <?php if ($isInstr): ?><th><?php $sortKey='approval'; $sortLabel='Approval'; include ROOT_PATH.'/views/components/sort_link.php'; ?></th><?php endif; ?>
      <th><?php $sortKey='status'; $sortLabel='Status'; include ROOT_PATH.'/views/components/sort_link.php'; ?></th>
      <th><?= $isInstr ? 'Courses' : 'Enrollments' ?></th>
      <th><?php $sortKey='created'; $sortLabel='Registered'; include ROOT_PATH.'/views/components/sort_link.php'; ?></th><th class="text-end">Actions</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="10" class="text-center text-muted py-5">No <?= e(strtolower($label)) ?> found.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): $name = trim($r['first_name'] . ' ' . $r['last_name']); ?>
      <tr><?php if ($admin): ?><td><input type="checkbox" class="row-check" name="ids[]" value="<?= (int)$r['id'] ?>"></td><?php endif; ?>
        <td><div class="d-flex align-items-center gap-2">
          <?php if ($r['profile_image']): ?><img src="<?= e(url('media/' . $r['profile_image'])) ?>" width="32" height="32" class="rounded-circle border object-fit-cover" alt="">
          <?php else: ?><span class="rounded-circle bg-secondary-subtle d-inline-flex align-items-center justify-content-center" style="width:32px;height:32px"><?= e(mb_strtoupper(mb_substr($r['first_name'], 0, 1))) ?></span><?php endif; ?>
          <?= e($name) ?></div></td>
        <td><?= e($r['email']) ?></td><td><?= e($r['qualification'] ?? '—') ?></td>
        <?php if ($isInstr): ?><td><span class="badge text-bg-<?= $badge[$r['approval_status']] ?>"><?= e($r['approval_status']) ?></span></td><?php endif; ?>
        <td><span class="badge text-bg-<?= $badge[$r['status']] ?>"><?= e($r['status']) ?></span></td>
        <td><?= (int)$r['item_count'] ?></td><td><?= e(date('d M Y', strtotime($r['created_at']))) ?></td>
        <td class="text-end text-nowrap">
          <?php if ($admin && $isInstr && $r['approval_status'] === 'pending'): ?>
            <button type="button" class="btn btn-sm btn-success js-confirm-post" data-url="<?= e(url("$base/{$r['id']}/review")) ?>" data-fields='{"decision":"approved"}' data-title="Approve <?= e($name) ?>?" data-confirm="Approve">Approve</button>
            <button type="button" class="btn btn-sm btn-outline-danger js-confirm-post" data-url="<?= e(url("$base/{$r['id']}/review")) ?>" data-fields='{"decision":"rejected"}' data-title="Reject <?= e($name) ?>?" data-confirm="Reject">Reject</button>
          <?php endif; ?>
          <a class="btn btn-sm btn-outline-secondary" href="<?= e(url("$base/{$r['id']}")) ?>">View</a>
          <?php if ($self->canEditPublic($r)): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url("$base/{$r['id']}/edit")) ?>">Edit</a><?php endif; ?>
          <?php if ($admin && (int)$r['id'] !== $me): ?><button type="button" class="btn btn-sm btn-outline-danger js-delete" data-url="<?= e(url("$base/{$r['id']}/delete")) ?>" data-name="<?= e($name) ?>">Delete</button><?php endif; ?>
        </td></tr>
    <?php endforeach; ?></tbody></table></div></div>
</form>
<?php include ROOT_PATH . '/views/components/pagination.php'; ?>
