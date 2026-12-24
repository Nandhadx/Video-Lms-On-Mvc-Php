<section class="container py-4 py-lg-5" data-home-hero>
  <div class="row align-items-center g-4">
    <div class="col-lg-7">
      <p class="text-uppercase text-body-secondary mb-2" data-hero-item>Learn · Practice · Grow</p>
      <h1 class="display-4" data-hero-item>Learn with interactive video courses</h1>
      <p class="lead" data-hero-item>Build practical skills with expert-led lessons, timestamp-based quizzes, progress tracking, and certificates.</p>
      <div class="d-flex flex-wrap gap-2" data-hero-item>
        <a class="btn btn-primary btn-lg" href="<?= e(url('courses')) ?>">Browse courses</a>
        <a class="btn btn-outline-primary btn-lg" href="<?= e(url('pricing')) ?>">View plans</a>
      </div>
    </div>
    <div class="col-lg-5" data-hero-card>
      <div class="card">
        <div class="card-header">Learning that moves with you</div>
        <ul class="list-group list-group-flush">
          <li class="list-group-item d-flex gap-3"><i data-lucide="play-circle"></i><span>Watch focused video lessons</span></li>
          <li class="list-group-item d-flex gap-3"><i data-lucide="circle-help"></i><span>Practice with in-video questions</span></li>
          <li class="list-group-item d-flex gap-3"><i data-lucide="chart-no-axes-column-increasing"></i><span>Track progress as you learn</span></li>
          <li class="list-group-item d-flex gap-3"><i data-lucide="award"></i><span>Earn a certificate on completion</span></li>
        </ul>
      </div>
    </div>
  </div>
</section>

<section class="container pb-4" aria-label="Platform statistics" data-scroll-reveal>
  <div class="row g-3">
    <div class="col-sm-6" data-reveal-item>
      <div class="card h-100"><div class="card-body">
        <div class="h2 mb-1"><?= number_format((int)$stats['students']) ?>+</div>
        <div class="text-body-secondary">Active learners</div>
      </div></div>
    </div>
    <div class="col-sm-6" data-reveal-item>
      <div class="card h-100"><div class="card-body">
        <div class="h2 mb-1"><?= number_format((int)$stats['courses']) ?>+</div>
        <div class="text-body-secondary">Available courses</div>
      </div></div>
    </div>
  </div>
</section>

<section class="container py-4 py-lg-5" data-scroll-reveal>
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3" data-reveal-item>
    <div><p class="text-body-secondary mb-1">Popular learning</p><h2 class="mb-0">Featured courses</h2></div>
    <a href="<?= e(url('courses')) ?>">View all courses</a>
  </div>
  <?php if ($featured): ?>
    <div class="swiper home-swiper" data-home-swiper data-desktop-slides="4" role="region" aria-roledescription="carousel" aria-label="Featured courses">
      <div class="swiper-wrapper">
        <?php foreach (array_slice($featured, 0, 4) as $c): ?>
          <?php $img = $c['thumbnail'] ?: $c['featured_image']; ?>
          <div class="swiper-slide" data-reveal-item>
            <article class="card h-100">
              <a href="<?= e(url('courses/' . $c['slug'])) ?>" class="ratio ratio-16x9 bg-body-secondary d-flex align-items-center justify-content-center">
                <?php if ($img): ?><img src="<?= e(url('media/courses/' . basename($img))) ?>" class="object-fit-cover" alt="<?= e($c['title']) ?>" loading="lazy"><?php else: ?><span class="d-flex align-items-center justify-content-center display-5 text-body-secondary" aria-hidden="true"><?= e(strtoupper(substr($c['title'], 0, 1))) ?></span><?php endif; ?>
              </a>
              <div class="card-body d-flex flex-column">
                <span class="badge text-bg-secondary align-self-start mb-2"><?= e($c['category_name'] ?: 'Course') ?></span>
                <h3 class="h5"><a class="link-body-emphasis" href="<?= e(url('courses/' . $c['slug'])) ?>"><?= e($c['title']) ?></a></h3>
                <p class="text-body-secondary"><?= e(mb_strimwidth((string)$c['short_description'], 0, 92, '…')) ?></p>
                <div class="mt-auto d-flex justify-content-between gap-2">
                  <span class="small"><?= e($c['instructor_name'] ?: 'Instructor') ?></span>
                  <strong><?= (int)$c['is_free'] ? 'Free' : money($c['price']) ?></strong>
                </div>
              </div>
            </article>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="d-flex justify-content-center align-items-center gap-3 mt-3">
        <button class="btn btn-outline-primary btn-sm" type="button" data-swiper-prev aria-label="Previous featured courses">Previous</button>
        <div class="swiper-pagination position-static w-auto" aria-label="Featured courses pages"></div>
        <button class="btn btn-outline-primary btn-sm" type="button" data-swiper-next aria-label="Next featured courses">Next</button>
      </div>
    </div>
  <?php else: ?>
    <div class="alert alert-info mb-0">No published courses yet.</div>
  <?php endif; ?>
</section>

<section class="container py-4 py-lg-5" data-scroll-reveal>
  <div class="mb-3" data-reveal-item><p class="text-body-secondary mb-1">Find your path</p><h2>Course categories</h2></div>
  <?php if ($categories): ?>
    <div class="swiper home-swiper" data-home-swiper data-desktop-slides="4" role="region" aria-roledescription="carousel" aria-label="Course categories">
      <div class="swiper-wrapper">
        <?php foreach ($categories as $cat): ?>
          <div class="swiper-slide" data-reveal-item>
            <a class="card card-body h-100 text-decoration-none" href="<?= e(url('courses?category=' . (int)$cat['id'])) ?>">
              <span class="fw-semibold"><?= e($cat['name']) ?></span>
              <span class="small text-body-secondary"><?= (int)$cat['course_count'] ?> courses</span>
            </a>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="d-flex justify-content-center align-items-center gap-3 mt-3">
        <button class="btn btn-outline-primary btn-sm" type="button" data-swiper-prev aria-label="Previous course categories">Previous</button>
        <div class="swiper-pagination position-static w-auto" aria-label="Course category pages"></div>
        <button class="btn btn-outline-primary btn-sm" type="button" data-swiper-next aria-label="Next course categories">Next</button>
      </div>
    </div>
  <?php else: ?>
    <p class="text-body-secondary">Course categories will appear here.</p>
  <?php endif; ?>
</section>

<section class="container py-4 py-lg-5" data-scroll-reveal>
  <div class="mb-3" data-reveal-item><p class="text-body-secondary mb-1">Designed for progress</p><h2>Why learn with us?</h2></div>
  <div class="swiper home-swiper" data-home-swiper data-desktop-slides="3" role="region" aria-roledescription="carousel" aria-label="Learning features">
    <div class="swiper-wrapper">
      <?php
      $features = [
        ['monitor-play', 'Interactive video lessons', 'Learn with focused, expert-led video lessons.'],
        ['list-checks', 'Timestamp quizzes', 'Answer questions at the point where they matter.'],
        ['chart-line', 'Progress tracking', 'See completed lessons and continue where you left off.'],
        ['award', 'Completion certificates', 'Earn a certificate when you meet course requirements.'],
        ['clock-3', 'Flexible learning', 'Learn at your own pace from supported devices.'],
        ['chart-pie', 'Learning analytics', 'Review your progress and identify what to practice.'],
      ];
      foreach ($features as [$icon, $heading, $text]): ?>
        <div class="swiper-slide" data-reveal-item><article class="card h-100"><div class="card-body">
          <i data-lucide="<?= e($icon) ?>" aria-hidden="true"></i>
          <h3 class="h5 mt-3"><?= e($heading) ?></h3>
          <p class="mb-0"><?= e($text) ?></p>
        </div></article></div>
      <?php endforeach; ?>
    </div>
    <div class="d-flex justify-content-center align-items-center gap-3 mt-3">
      <button class="btn btn-outline-primary btn-sm" type="button" data-swiper-prev aria-label="Previous learning features">Previous</button>
      <div class="swiper-pagination position-static w-auto" aria-label="Learning feature pages"></div>
      <button class="btn btn-outline-primary btn-sm" type="button" data-swiper-next aria-label="Next learning features">Next</button>
    </div>
  </div>
</section>

<section class="container py-4 py-lg-5" data-scroll-reveal>
  <div class="mb-3" data-reveal-item><p class="text-body-secondary mb-1">Simple learning process</p><h2>How it works</h2></div>
  <div class="swiper home-swiper" data-home-swiper data-desktop-slides="3" role="region" aria-roledescription="carousel" aria-label="How it works">
    <div class="swiper-wrapper">
      <?php foreach ([['1', 'Browse and enroll', 'Find a course that fits your goals.'], ['2', 'Watch and practice', 'Learn through video lessons and quizzes.'], ['3', 'Complete and earn', 'Finish the course and earn your certificate.']] as [$number, $heading, $text]): ?>
        <div class="swiper-slide" data-reveal-item><article class="card h-100"><div class="card-body">
          <span class="badge text-bg-primary"><?= e($number) ?></span>
          <h3 class="h5 mt-3"><?= e($heading) ?></h3>
          <p class="mb-0"><?= e($text) ?></p>
        </div></article></div>
      <?php endforeach; ?>
    </div>
    <div class="d-flex justify-content-center align-items-center gap-3 mt-3">
      <button class="btn btn-outline-primary btn-sm" type="button" data-swiper-prev aria-label="Previous learning step">Previous</button>
      <div class="swiper-pagination position-static w-auto" aria-label="Learning step pages"></div>
      <button class="btn btn-outline-primary btn-sm" type="button" data-swiper-next aria-label="Next learning step">Next</button>
    </div>
  </div>
</section>

<?php if ($plans): ?>
<section class="container py-4 py-lg-5" data-scroll-reveal>
  <div class="mb-3" data-reveal-item><p class="text-body-secondary mb-1">Flexible plans</p><h2>Choose your learning plan</h2></div>
  <div class="swiper home-swiper" data-home-swiper data-desktop-slides="3" role="region" aria-roledescription="carousel" aria-label="Subscription plans">
    <div class="swiper-wrapper">
      <?php foreach ($plans as $pl): ?>
        <div class="swiper-slide" data-reveal-item><article class="card h-100">
          <div class="card-body d-flex flex-column">
            <h3 class="h5"><?= e($pl['name']) ?><?php if (!empty($pl['is_featured'])): ?> <span class="badge text-bg-primary">Popular</span><?php endif; ?></h3>
            <p class="display-6"><?= money($pl['price']) ?></p>
            <p class="text-body-secondary"><?= (int)$pl['duration_days'] ?> days · <?= e($pl['course_access_type']) ?> access</p>
            <div class="mt-auto"><a class="btn btn-primary w-100" href="<?= e(url('pricing')) ?>">View plan</a></div>
          </div>
        </article></div>
      <?php endforeach; ?>
    </div>
    <div class="d-flex justify-content-center align-items-center gap-3 mt-3">
      <button class="btn btn-outline-primary btn-sm" type="button" data-swiper-prev aria-label="Previous subscription plans">Previous</button>
      <div class="swiper-pagination position-static w-auto" aria-label="Subscription plan pages"></div>
      <button class="btn btn-outline-primary btn-sm" type="button" data-swiper-next aria-label="Next subscription plans">Next</button>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($testimonials): ?>
<section class="container py-4 py-lg-5" data-scroll-reveal>
  <div class="mb-3" data-reveal-item><p class="text-body-secondary mb-1">Learner stories</p><h2>What learners say</h2></div>
  <div class="swiper home-swiper" data-home-swiper data-desktop-slides="3" role="region" aria-roledescription="carousel" aria-label="Learner testimonials">
    <div class="swiper-wrapper">
      <?php foreach ($testimonials as $t): ?>
        <div class="swiper-slide" data-reveal-item><figure class="card h-100"><div class="card-body">
          <p class="text-warning mb-2" aria-label="<?= (int)$t['rating'] ?> out of 5 stars"><?= str_repeat('★', (int)$t['rating']) ?><?= str_repeat('☆', 5 - (int)$t['rating']) ?></p>
          <blockquote class="blockquote mb-3"><p><?= e(mb_strimwidth($t['review'], 0, 180, '…')) ?></p></blockquote>
          <figcaption class="blockquote-footer mb-0"><?= e($t['student_name'] ?: 'Student') ?><?php if ($t['qualification']): ?>, <?= e($t['qualification']) ?><?php endif; ?></figcaption>
        </div></figure></div>
      <?php endforeach; ?>
    </div>
    <div class="d-flex justify-content-center align-items-center gap-3 mt-3">
      <button class="btn btn-outline-primary btn-sm" type="button" data-swiper-prev aria-label="Previous testimonials">Previous</button>
      <div class="swiper-pagination position-static w-auto" aria-label="Testimonial pages"></div>
      <button class="btn btn-outline-primary btn-sm" type="button" data-swiper-next aria-label="Next testimonials">Next</button>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="container py-4 py-lg-5" data-scroll-reveal>
  <div class="card"><div class="card-body">
    <div class="row align-items-center g-3" data-reveal-item>
      <div class="col-lg-6"><h2 class="h3 mb-1">Get learning updates</h2><p class="mb-0">Sign up to receive course news and learning tips.</p></div>
      <div class="col-lg-6">
        <form method="post" action="#" class="input-group">
          <label class="visually-hidden" for="newsletter-email">Email address</label>
          <input class="form-control" id="newsletter-email" type="email" name="email" placeholder="Email address" required>
          <button class="btn btn-primary" type="submit">Subscribe</button>
        </form>
      </div>
    </div>
  </div></div>
</section>
