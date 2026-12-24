<div class="card shadow-sm mx-auto" style="max-width:420px">
  <div class="card-body p-4">
    <h1 class="h4 mb-3">Forgot password</h1>
    <p class="text-muted small">Enter the email on your account. If it exists, we will prepare a reset link.</p>
    <form method="post" action="<?= e(url('forgot-password')) ?>">
      <?= csrf_field() ?>
      <div class="mb-3">
        <label class="form-label" for="email">Email</label>
        <input class="form-control" type="email" id="email" name="email" required autocomplete="email" value="<?= old('email') ?>">
      </div>
      <button class="btn btn-primary w-100">Send reset link</button>
    </form>
    <?php
      $link = Core\Session::get('reset_dev_link');
      if ($link) { Core\Session::forget('reset_dev_link'); }
      if ($link):
    ?>
      <div class="alert alert-warning mt-3 small mb-0">
        <strong>Dev only:</strong> <a href="<?= e($link) ?>"><?= e($link) ?></a>
      </div>
    <?php endif; ?>
    <div class="text-center mt-3"><a href="<?= e(url('login')) ?>">← Back to login</a></div>
  </div>
</div>
