<div class="page-header">
  <div><h1 class="page-title"><?= e($title) ?></h1><div class="page-subtitle">Browse available courses, buy individually, or use an eligible subscription plan.</div></div>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('student/courses')) ?>">My courses</a>
</div>
<form class="row g-2 mb-4" method="get" action="<?= e(url('student/browse')) ?>">
  <div class="col-md-8"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search courses…"></div>
  <div class="col-md-4"><button class="btn btn-primary w-100">Search</button></div>
</form>
<div class="row g-3">
  <?php if (!$courses): ?><div class="col-12"><div class="alert alert-light border">No courses available right now.</div></div><?php endif; ?>
  <?php foreach ($courses as $c):
    $img = $c['thumbnail'] ?: $c['featured_image'];
  ?>
    <div class="col-md-6 col-xl-4">
      <div class="card h-100">
        <?php if ($img): ?><div class="ratio ratio-16x9"><img src="<?= e(url('media/' . $img)) ?>" class="object-fit-cover" alt="<?= e($c['title']) ?>"></div><?php else: ?><div class="ratio ratio-16x9 bg-body-secondary"><span class="d-flex align-items-center justify-content-center display-5 text-body-secondary" aria-hidden="true"><?= e(strtoupper(substr($c['title'], 0, 1))) ?></span></div><?php endif; ?>
        <div class="card-body d-flex flex-column">
          <h2 class="h6"><?= e($c['title']) ?></h2>
          <div class="small text-muted mb-2"><?= e($c['instructor'] ?: '') ?><?php if ($c['category']): ?> · <?= e($c['category']) ?><?php endif; ?></div>
          <?php if ($c['short_description']): ?><p class="small flex-grow-1"><?= e(mb_strimwidth($c['short_description'], 0, 120, '…')) ?></p><?php endif; ?>
          <p class="fw-semibold"><?= (int)$c['is_free'] ? 'Free' : e(money((float)($c['discount_price'] ?? $c['price']))) ?></p>
          <div class="d-flex gap-2 mt-auto">
            <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('student/courses/' . $c['id'])) ?>">Details</a>
            <?php if ((int)$c['is_free']): ?>
              <form method="post" action="<?= e(url('student/courses/' . $c['id'] . '/enroll')) ?>" class="d-inline">
                <?= csrf_field() ?>
                <button class="btn btn-primary btn-sm">Enroll free</button>
              </form>
            <?php else: ?>
              <a class="btn btn-primary btn-sm" href="<?= e(url('student/courses/' . $c['id'] . '/buy')) ?>">Buy course</a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
