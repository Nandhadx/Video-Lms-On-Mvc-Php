<h1 class="h4 mb-3">Confirm subscription</h1>
<div class="card shadow-sm col-lg-6">
  <div class="card-body">
    <h2 class="h5"><?= e($plan['name']) ?></h2>
    <p class="mb-1"><?= e(number_format((float)$plan['price'], 2)) ?> <?= e($currency) ?> · <?= (int)$plan['duration_days'] ?> days</p>
    <?php if ($plan['description']): ?><p class="small text-muted"><?= e($plan['description']) ?></p><?php endif; ?>
    <ul class="small"><?php foreach ($features as $f): ?><li><?= e($f['feature_text']) ?></li><?php endforeach; ?></ul>
    <p class="small">Choose a payment provider. Your plan activates only after the provider confirms the payment.</p>
    <?php if ($paymentMode === 'test'): ?>
      <div class="alert alert-warning py-2 small" role="status">Test mode is enabled. No live payment will be taken.</div>
    <?php endif; ?>
    <form method="post" action="<?= e(url('student/subscriptions/'.$plan['id'].'/checkout')) ?>">
      <?= csrf_field() ?>
      <?php if ($gatewayOptions): ?>
      <div class="mb-3">
        <label class="form-label" for="payment-gateway">Payment method</label>
        <select class="form-select" id="payment-gateway" name="gateway" required>
          <?php foreach ($gatewayOptions as $gateway => $label): ?>
            <option value="<?= e($gateway) ?>"><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="mb-3">
        <label class="form-label" for="payment-note">Optional note for manual payments</label>
        <input class="form-control" id="payment-note" name="note" maxlength="250" placeholder="Bank reference or payment note">
      </div>
      <button class="btn btn-primary">Continue to payment</button>
      <?php else: ?>
        <div class="alert alert-warning">No payment provider is configured. Please contact the site administrator.</div>
      <?php endif; ?>
      <a class="btn btn-outline-secondary" href="<?= e(url('student/subscriptions')) ?>">Cancel</a>
    </form>
  </div>
</div>
