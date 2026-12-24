<div class="card shadow-sm"><div class="card-body p-4">
  <h1 class="h4 mb-3">Log in</h1>
  <form method="post" action="<?= e(url('login')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="mb-3"><label class="form-label" for="email">Email</label>
      <input class="form-control" type="email" id="email" name="email" value="<?= old('email') ?>" required autofocus></div>
    <div class="mb-3"><label class="form-label" for="password">Password</label>
      <input class="form-control" type="password" id="password" name="password" required></div>
    <button class="btn btn-primary w-100">Log in</button>
  </form>
  <div class="text-center mt-2"><a class="small" href="<?= e(url('forgot-password')) ?>">Forgot password?</a></div>
  <div class="mt-3 small text-center">
    New student? <a href="<?= e(url('register')) ?>">Register</a> ·
    Teaching? <a href="<?= e(url('register/instructor')) ?>">Apply as instructor</a>
  </div>
</div></div>
