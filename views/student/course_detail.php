<?php
$img = $c['featured_image'] ?: ($c['thumbnail'] ?? null);
$enrolled = !empty($enrolled);
$courseId = (int)($c['course_id'] ?? $c['id']);
?>
<div class="page-header">
  <div>
    <a class="small text-muted" href="<?= e(url($enrolled ? 'student/courses' : 'student/browse')) ?>">← Back</a>
    <h1 class="page-title mt-1"><?= e($c['title']) ?></h1>
  </div>
  <?php if (!$enrolled && !empty($c['is_free'])): ?>
    <form method="post" action="<?= e(url('student/courses/' . $courseId . '/enroll')) ?>">
      <?= csrf_field() ?>
      <button class="btn btn-primary">Enroll for free</button>
    </form>
  <?php endif; ?>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <?php if ($img): ?><img src="<?= e(url('media/' . $img)) ?>" class="img-fluid rounded border mb-3" alt=""><?php endif; ?>
    <?php if (!empty($c['short_description'])): ?><p class="lead"><?= e($c['short_description']) ?></p><?php endif; ?>
    <?php if (!empty($c['description'])): ?><div class="mb-4"><?= nl2br(e($c['description'])) ?></div><?php endif; ?>
    <?php if (!empty($c['learning_outcomes'])): ?>
      <h2 class="h6">Learning outcomes</h2>
      <div class="mb-4"><?= nl2br(e($c['learning_outcomes'])) ?></div>
    <?php endif; ?>

    <h2 class="h6">Curriculum</h2>
    <div class="accordion mb-4" id="curriculum">
      <?php
      $sections = [];
      foreach ($curriculum as $row) {
          $sec = $row['section_title'] ?: 'Lessons';
          $sections[$sec][] = $row;
      }
      $i = 0;
      foreach ($sections as $sec => $items):
        $i++;
      ?>
        <div class="accordion-item">
          <h3 class="accordion-header">
            <button class="accordion-button <?= $i>1?'collapsed':'' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#sec<?= $i ?>">
              <?= e($sec) ?> <span class="text-muted small ms-2">(<?= count($items) ?>)</span>
            </button>
          </h3>
          <div id="sec<?= $i ?>" class="accordion-collapse collapse <?= $i===1?'show':'' ?>" data-bs-parent="#curriculum">
            <div class="list-group list-group-flush">
              <?php foreach ($items as $les):
                $locked = !$enrolled && empty($les['is_free_preview']);
              ?>
                <div class="list-group-item d-flex justify-content-between align-items-center">
                  <div>
                    <?php if ($locked): ?><span class="text-muted">🔒</span><?php else: ?><span>✓</span><?php endif; ?>
                    <?= e($les['title']) ?>
                    <?php if (!empty($les['is_free_preview'])): ?><span class="badge text-bg-info ms-1">Preview</span><?php endif; ?>
                  </div>
                  <span class="small text-muted">
                    <?php if ($les['video_duration_seconds']): ?><?= e(\App\Services\TimeFormat::format((int)$les['video_duration_seconds'])) ?><?php endif; ?>
                  </span>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if (!$curriculum): ?><p class="text-muted small">No lessons yet.</p><?php endif; ?>
    </div>

    <?php if ($enrolled): ?>
    <div class="card shadow-sm mb-4"><div class="card-body">
      <h2 class="h6">Your review</h2>
      <form method="post" action="<?= e(url('student/courses/' . $courseId . '/review')) ?>">
        <?= csrf_field() ?>
        <div class="mb-2">
          <label class="form-label">Rating</label>
          <select class="form-select" name="rating" required>
            <?php for ($r=5;$r>=1;$r--): ?>
              <option value="<?= $r ?>" <?= ((int)($myReview['rating'] ?? 0)===$r)?'selected':'' ?>><?= $r ?> star<?= $r>1?'s':'' ?></option>
            <?php endfor; ?>
          </select>
        </div>
        <div class="mb-2">
          <label class="form-label">Review (optional)</label>
          <textarea class="form-control" name="review" rows="3" maxlength="2000"><?= e($myReview['review'] ?? '') ?></textarea>
        </div>
        <?php if ($myReview): ?><div class="form-text mb-2">Status: <?= e($myReview['status']) ?></div><?php endif; ?>
        <button class="btn btn-outline-primary"><?= $myReview ? 'Update review' : 'Submit review' ?></button>
      </form>
    </div></div>
    <?php endif; ?>

    <?php if ($reviews): ?>
    <h2 class="h6">Student reviews</h2>
    <?php foreach ($reviews as $rv): ?>
      <div class="border-bottom py-2">
        <div class="d-flex justify-content-between">
          <strong class="small"><?= e($rv['student'] ?: 'Student') ?></strong>
          <span class="text-warning small"><?= str_repeat('★', (int)$rv['rating']) ?><?= str_repeat('☆', 5-(int)$rv['rating']) ?></span>
        </div>
        <?php if ($rv['review']): ?><div class="small"><?= e($rv['review']) ?></div><?php endif; ?>
      </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <div class="col-lg-4">
    <div class="card shadow-sm mb-3"><div class="card-body">
      <?php if ($enrolled): ?>
        <div class="mb-2"><span class="badge text-bg-success">Enrolled</span>
          <span class="badge text-bg-light"><?= e(str_replace('_',' ', $c['progress_status'] ?? '')) ?></span></div>
        <div class="progress mb-2" style="height:10px">
          <div class="progress-bar" style="width:<?= (float)($c['progress'] ?? 0) ?>%"></div>
        </div>
        <div class="small text-muted mb-3"><?= (int)($c['completed_lessons'] ?? 0) ?>/<?= (int)($c['total_lessons'] ?? 0) ?> lessons · <?= number_format((float)($c['progress'] ?? 0), 0) ?>%</div>
        <?php
        $learningLabel = 'Start learning';
        if (($c['progress_status'] ?? 'not_started') === 'in_progress') { $learningLabel = 'Continue learning'; }
        if (($c['progress_status'] ?? 'not_started') === 'completed') { $learningLabel = 'Review course'; }
        ?>
        <?php $startLessonSlug = $start_lesson_slug ?? null; ?>
        <a class="btn btn-primary w-100 mb-2" href="<?= e($startLessonSlug ? url('student/learn/' . $c['slug'] . '/' . $startLessonSlug) : url('student/learn/' . $c['slug'])) ?>"><?= e($learningLabel) ?></a>
        <?php if (empty($c['is_free']) && ($c['source'] ?? '') === 'subscription'): ?>
          <a class="btn btn-outline-primary w-100" href="<?= e(url('student/courses/' . $courseId . '/buy')) ?>">Buy permanent access · <?= e(money((float)($c['discount_price'] ?? $c['price']))) ?></a>
        <?php endif; ?>
      <?php else: ?>
        <div class="mb-2"><?= !empty($c['is_free']) ? '<span class="badge text-bg-success">Free</span>' : '<span class="badge text-bg-warning">Paid</span>' ?></div>
        <?php if (!empty($c['is_free'])): ?>
          <p class="small text-muted">Enroll to unlock the full curriculum and track progress.</p>
        <?php else: ?>
          <p class="small text-muted">Buy once for ongoing access, or enroll through an eligible active subscription plan.</p>
          <a class="btn btn-primary w-100 mb-2" href="<?= e(url('student/courses/' . $courseId . '/buy')) ?>">Buy course · <?= e(money((float)($c['discount_price'] ?? $c['price']))) ?></a>
          <?php if (!empty($subscriptionAccess)): ?>
            <form method="post" action="<?= e(url('student/courses/' . $courseId . '/enroll')) ?>">
              <?= csrf_field() ?>
              <button class="btn btn-outline-primary w-100">Enroll with my plan</button>
            </form>
          <?php else: ?>
            <a class="btn btn-outline-secondary w-100" href="<?= e(url('student/subscriptions')) ?>">Explore subscription plans</a>
          <?php endif; ?>
        <?php endif; ?>
      <?php endif; ?>
      <hr>
      <dl class="row small mb-0">
        <dt class="col-5">Level</dt><dd class="col-7"><?= e(ucfirst($c['level'] ?? '')) ?></dd>
        <dt class="col-5">Duration</dt><dd class="col-7"><?= (int)($c['duration_minutes'] ?? 0) ?> min</dd>
        <dt class="col-5">Language</dt><dd class="col-7"><?= e($c['language'] ?? 'English') ?></dd>
        <dt class="col-5">Lessons</dt><dd class="col-7"><?= count($curriculum) ?></dd>
      </dl>
    </div></div>

    <?php if ($instructor): ?>
    <div class="card shadow-sm"><div class="card-body">
      <h2 class="h6">Instructor</h2>
      <div class="d-flex gap-2 align-items-center mb-2">
        <?php if (!empty($instructor['profile_image'])): ?>
          <img src="<?= e(url('media/' . $instructor['profile_image'])) ?>" class="rounded-circle" width="48" height="48" alt="">
        <?php endif; ?>
        <div>
          <div class="fw-semibold"><?= e($instructor['name'] ?: 'Instructor') ?></div>
          <?php if ($instructor['qualification']): ?><div class="small text-muted"><?= e($instructor['qualification']) ?></div><?php endif; ?>
        </div>
      </div>
      <?php if ($instructor['bio']): ?><p class="small mb-0"><?= e(mb_strimwidth($instructor['bio'], 0, 200, '…')) ?></p><?php endif; ?>
    </div></div>
    <?php endif; ?>
  </div>
</div>
