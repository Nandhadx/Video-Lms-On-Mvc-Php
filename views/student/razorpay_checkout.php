<div class="card col-lg-7">
  <div class="card-body">
    <h1 class="h4">Complete your payment</h1>
    <p class="mb-1"><?= e($payment['invoice_no']) ?></p>
    <p class="mb-3"><?= e(number_format((float)$payment['amount'], 2)) ?> <?= e($payment['currency']) ?></p>
    <p class="small text-body-secondary"><?= e($itemLabel ?? 'Subscription') ?> access is granted only after Razorpay confirms the payment.</p>
    <div class="alert d-none" id="razorpay-result" role="status" aria-live="polite"></div>
    <button class="btn btn-primary" type="button" id="razorpay-open">Open secure Razorpay checkout</button>
    <a class="btn btn-outline-secondary" href="<?= e($cancelUrl ?? url('student/subscriptions')) ?>">Cancel</a>
  </div>
</div>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
(() => {
  const options = <?= json_encode([
      'key' => $checkout['key_id'],
      'amount' => $checkout['amount'],
      'currency' => $checkout['currency'],
      'name' => config('app', 'name'),
      'description' => $checkout['description'],
      'order_id' => $checkout['order_id'],
      'handler' => null,
  ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const result = document.getElementById('razorpay-result');
  const button = document.getElementById('razorpay-open');
  options.handler = function (response) {
    button.disabled = true;
    result.className = 'alert alert-info';
    result.textContent = 'Verifying your payment...';
    fetch(<?= json_encode(url('payments/razorpay/callback'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
      },
      body: JSON.stringify(response)
    }).then(async (httpResponse) => {
      const body = await httpResponse.json();
      if (!httpResponse.ok || !body.ok) throw new Error(body.error || 'Payment verification failed.');
      window.location.assign(body.redirect || <?= json_encode($returnUrl ?? url('student/subscriptions'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
    }).catch((error) => {
      button.disabled = false;
      result.className = 'alert alert-danger';
      result.textContent = error.message || 'Payment verification failed.';
    });
  };
  options.modal = {
    ondismiss: function () {
      result.className = 'alert alert-warning';
      result.textContent = 'Checkout closed. You can try again or return to the previous page.';
    }
  };
  document.getElementById('razorpay-open').addEventListener('click', function () {
    const checkout = new Razorpay(options);
    checkout.on('payment.failed', function (event) {
      result.className = 'alert alert-danger';
      result.textContent = event.error.description || 'Razorpay could not complete this payment.';
    });
    checkout.open();
  });
})();
</script>
