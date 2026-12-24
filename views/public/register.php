<?php $isInstr = $role === 'instructor'; ?>
<div class="card shadow-sm"><div class="card-body p-4">
  <h1 class="h4 mb-1"><?= $isInstr ? 'Instructor registration' : 'Create your student account' ?></h1>
  <?php if ($isInstr): ?><p class="text-muted small">Instructor accounts require admin approval before you can log in.</p><?php endif; ?>
  <form method="post" action="<?= e(url($isInstr ? 'register/instructor' : 'register')) ?>">
    <?= csrf_field() ?>
    <div class="row g-3">
      <div class="col-6"><label class="form-label" for="first_name">First name</label>
        <input class="form-control" id="first_name" name="first_name" value="<?= old('first_name') ?>" maxlength="100" required></div>
      <div class="col-6"><label class="form-label" for="last_name">Last name</label>
        <input class="form-control" id="last_name" name="last_name" value="<?= old('last_name') ?>" maxlength="100" required></div>
      <div class="col-12"><label class="form-label" for="email">Email</label>
        <input class="form-control" type="email" id="email" name="email" value="<?= old('email') ?>" required></div>
      <div class="col-12"><label class="form-label" for="phone">Phone (optional)</label>
        <input class="form-control" id="phone" name="phone" value="<?= old('phone') ?>"></div>
      <div class="col-6"><label class="form-label" for="password">Password</label>
        <input class="form-control" type="password" id="password" name="password" minlength="<?= (int)config('app','password_min_length') ?>" required autocomplete="new-password" data-password-strength></div>
      <div class="col-6"><label class="form-label" for="password_confirm">Confirm password</label>
        <input class="form-control" type="password" id="password_confirm" name="password_confirm" required></div>
    </div>
    <button class="btn btn-primary w-100 mt-4">Register</button>
  </form>
  <div class="mt-3 small text-center">Already registered? <a href="<?= e(url('login')) ?>">Log in</a></div>
</div></div>
