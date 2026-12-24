<?php $m = $message; ?>
<a class="small" href="<?= e(url('admin/contacts')) ?>">← Messages</a>
<h1 class="h4 mt-2"><?= e($m['subject']) ?></h1>
<div class="card shadow-sm"><div class="card-body">
  <dl class="row">
    <dt class="col-sm-3">From</dt><dd class="col-sm-9"><?= e($m['name']) ?> &lt;<?= e($m['email']) ?>&gt;</dd>
    <dt class="col-sm-3">Phone</dt><dd class="col-sm-9"><?= e($m['phone'] ?: '—') ?></dd>
    <dt class="col-sm-3">Status</dt><dd class="col-sm-9"><?= e($m['status']) ?></dd>
    <dt class="col-sm-3">Received</dt><dd class="col-sm-9"><?= e($m['created_at']) ?></dd>
  </dl>
  <hr>
  <div><?= nl2br(e($m['message'])) ?></div>
  <form method="post" action="<?= e(url('admin/contacts/'.$m['id'].'/status')) ?>" class="mt-3 d-flex gap-2 align-items-center">
    <?= csrf_field() ?>
    <select class="form-select form-select-sm w-auto" name="status">
      <?php foreach (['new','read','replied'] as $st): ?>
        <option value="<?= $st ?>" <?= $m['status']===$st?'selected':'' ?>><?= $st ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-sm btn-primary">Update status</button>
    <a class="btn btn-sm btn-outline-secondary" href="mailto:<?= e($m['email']) ?>?subject=Re:%20<?= e(rawurlencode($m['subject'])) ?>">Reply by email</a>
  </form>
</div></div>
