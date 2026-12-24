<h1 class="h4 mb-3">Payment <?= e($payment['invoice_no'] ?? ('#'.$payment['id'])) ?></h1>
<div class="row g-3">
  <div class="col-md-6">
    <div class="card shadow-sm"><div class="card-body">
      <dl class="row mb-0">
        <dt class="col-4">Student</dt><dd class="col-8"><?= e(trim(($student['first_name']??'').' '.($student['last_name']??''))) ?><br><span class="small text-muted"><?= e($student['email'] ?? '') ?></span></dd>
        <dt class="col-4"><?= $payment['payable_type'] === 'course' ? 'Course' : 'Plan' ?></dt>
        <dd class="col-8"><?= e($payment['payable_type'] === 'course' ? ($course['title'] ?? '—') : ($plan['name'] ?? '—')) ?></dd>
        <dt class="col-4">Amount</dt><dd class="col-8"><?= e(number_format((float)$payment['amount'], 2)) ?> <?= e($payment['currency']) ?></dd>
        <dt class="col-4">Gateway</dt><dd class="col-8"><?= e($payment['gateway']) ?></dd>
        <dt class="col-4">Status</dt><dd class="col-8"><span class="badge text-bg-<?= $payment['status']==='paid'?'success':'warning' ?>"><?= e($payment['status']) ?></span></dd>
        <dt class="col-4">Paid at</dt><dd class="col-8"><?= e($payment['paid_at'] ?? '—') ?></dd>
      </dl>
      <?php if ($payment['status'] === 'pending' && $payment['gateway'] === 'manual'): ?>
      <hr>
      <form method="post" action="<?= e(url('admin/payments/'.$payment['id'].'/confirm')) ?>" class="mb-2">
        <?= csrf_field() ?>
        <div class="mb-2"><input class="form-control form-control-sm" name="reference" placeholder="Reference (optional)"></div>
        <div class="mb-2"><input class="form-control form-control-sm" name="note" placeholder="Note (optional)"></div>
        <button class="btn btn-success btn-sm">Mark paid & grant access</button>
      </form>
      <?php elseif ($payment['status'] === 'pending'): ?>
      <hr>
      <p class="small text-body-secondary">Online payments are confirmed by the signed provider callback/webhook; do not mark them paid manually.</p>
      <?php endif; ?>
      <?php if ($payment['status'] === 'pending'): ?>
      <form method="post" action="<?= e(url('admin/payments/'.$payment['id'].'/fail')) ?>" onsubmit="return confirm('Mark failed?')">
        <?= csrf_field() ?>
        <button class="btn btn-outline-danger btn-sm">Mark failed</button>
      </form>
      <?php endif; ?>
    </div></div>
  </div>
  <div class="col-md-6">
    <div class="card shadow-sm"><div class="card-header">Transactions</div>
      <ul class="list-group list-group-flush">
        <?php foreach ($transactions as $t): ?>
          <li class="list-group-item small">
            <strong><?= e($t['event']) ?></strong> · <?= e($t['status']) ?>
            <div class="text-muted"><?= e($t['gateway_reference'] ?? '') ?> · <?= e($t['created_at']) ?></div>
          </li>
        <?php endforeach; ?>
        <?php if (!$transactions): ?><li class="list-group-item text-muted">None</li><?php endif; ?>
      </ul>
    </div>
  </div>
</div>
<a class="btn btn-outline-secondary btn-sm mt-3" href="<?= e(url('admin/payments')) ?>">← Back</a>
