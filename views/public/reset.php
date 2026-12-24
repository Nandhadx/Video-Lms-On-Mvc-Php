<div class="card shadow-sm mx-auto" style="max-width:420px">
  <div class="card-body p-4">
    <h1 class="h4 mb-3">Reset password</h1>
    <form method="post" action="<?= e(url('reset-password')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <div class="mb-3">
        <label class="form-label" for="password">New password</label>
        <input class="form-control" type="password" id="password" name="password" required minlength="<?= (int)config('app','password_min_length') ?>" autocomplete="new-password" data-password-strength>
      </div>
      <div class="mb-3">
        <label class="form-label" for="password_confirm">Confirm password</label>
        <input class="form-control" type="password" id="password_confirm" name="password_confirm" required minlength="<?= (int)config('app','password_min_length') ?>" autocomplete="new-password">
      </div>
      <button class="btn btn-primary w-100">Update password</button>
    </form>
    <div class="text-center mt-3"><a href="<?= e(url('login')) ?>">← Back to login</a></div>
  </div>
</div>
