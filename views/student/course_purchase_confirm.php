<div class="page-header">
  <div>
    <a class="small text-muted" href="<?= e(url('student/courses/' . $course['id'])) ?>">← Back to course</a>
    <h1 class="page-title mt-1">Buy course</h1>
    <div class="page-subtitle"><?= e($course['title']) ?></div>
  </div>
</div>

<div class="card col-lg-7">
  <div class="card-body">
    <h2 class="h5"><?= e($course['title']) ?></h2>
    <p class="h4"><?= e(number_format($amount, 2)) ?> <?= e($currency) ?></p>
    <?php if ($course['discount_price'] !== null): ?>
      <p class="small text-body-secondary"><del><?= e(number_format((float)$course['price'], 2)) ?> <?= e($currency) ?></del> Promotional price</p>
    <?php endif; ?>
    <p class="small">This is a one-time course purchase. Access is added to My Learning after payment is confirmed.</p>
    <?php if ($paymentMode === 'test'): ?>
      <div class="alert alert-warning py-2 small" role="status">Test mode is enabled. No live payment will be taken.</div>
    <?php endif; ?>
    <?php if ($gatewayOptions): ?>
      <form method="post" action="<?= e(url('student/courses/' . $course['id'] . '/checkout')) ?>">
        <?= csrf_field() ?>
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
        <button class="btn btn-primary" type="submit">Continue to payment</button>
        <a class="btn btn-outline-secondary" href="<?= e(url('student/courses/' . $course['id'])) ?>">Cancel</a>
      </form>
    <?php else: ?>
      <div class="alert alert-warning">No payment provider is configured. Please contact the site administrator.</div>
      <a class="btn btn-outline-secondary" href="<?= e(url('student/courses/' . $course['id'])) ?>">Back to course</a>
    <?php endif; ?>
  </div>
</div>
