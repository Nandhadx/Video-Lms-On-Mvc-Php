<div class="container py-5">
  <div class="text-center mb-5">
    <h1 class="h3">Pricing plans</h1>
    <p class="text-muted">Choose a plan to unlock paid interactive courses and certificates.</p>
  </div>
  <div class="row g-4 justify-content-center">
    <?php foreach ($plans as $pl): ?>
    <div class="col-md-4">
      <article class="card h-100 shadow-sm <?= !empty($pl['is_featured'])?'border-primary':'' ?>">
        <div class="card-body d-flex flex-column">
          <h2 class="h5"><?= e($pl['name']) ?>
            <?php if (!empty($pl['is_featured'])): ?><span class="badge text-bg-primary">Popular</span><?php endif; ?>
          </h2>
          <div class="display-6 fs-2 mb-2"><?= e(number_format((float)$pl['price'], 2)) ?> <span class="fs-6 text-muted"><?= e($currency) ?></span></div>
          <p class="small text-muted"><?= (int)$pl['duration_days'] ?> days · <?= e($pl['billing_period']) ?> · <?= e($pl['course_access_type']) ?></p>
          <?php if ($pl['description']): ?><p class="small"><?= e($pl['description']) ?></p><?php endif; ?>
          <ul class="small flex-grow-1">
            <?php foreach ($pl['features'] as $f): ?><li><?= e($f['feature_text']) ?></li><?php endforeach; ?>
          </ul>
          <?php if (auth_user() && auth_user()['role'] === 'student'): ?>
            <a class="btn btn-primary" href="<?= e(url('student/subscriptions/' . $pl['id'] . '/buy')) ?>">Get started</a>
          <?php else: ?>
            <a class="btn btn-primary" href="<?= e(url('register')) ?>">Sign up</a>
          <?php endif; ?>
          </div>
        </article>
    </div>
    <?php endforeach; ?>
    <?php if (!$plans): ?>
      <div class="col-12 text-center text-muted">No plans available yet.</div>
    <?php endif; ?>
  </div>
</div>
