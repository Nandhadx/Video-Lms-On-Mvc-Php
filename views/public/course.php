<?php
$c = $course;
$img = $c['featured_image'] ?: $c['thumbnail'];
$avg = (float)($review_summary['average_rating'] ?? 0);
$reviewsCount = (int)($review_summary['review_count'] ?? 0);
$original = $c['discount_price'] !== null ? (float)$c['price'] : null;
$display = $c['discount_price'] !== null ? (float)$c['discount_price'] : ((int)$c['is_free'] ? 0 : (float)$c['price']);
$discount = $c['discount_price'] !== null && $original > 0 ? round((($original - $display) / $original) * 100) : 0;
$shareUrl = canonical_url();
?>
<section class="container py-4">
  <div class="row g-4 align-items-start">
    <div class="col-lg-7">
      <?php if ($preview_player): ?>
        <div class="card">
          <div class="card-header d-flex justify-content-between align-items-center">
            <h2 class="h5 mb-0">Course preview</h2>
            <span class="badge text-bg-info">Free lesson</span>
          </div>
          <div class="card-body p-2">
            <div class="<?= $preview_player['type'] === 'video' ? '' : 'ratio ratio-16x9' ?>">
              <?php if ($preview_player['type'] === 'iframe'): ?>
                <iframe src="<?= e($preview_player['src']) ?>" title="<?= e('Course preview: ' . $c['title']) ?>" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen loading="lazy"></iframe>
              <?php else: ?>
                <video class="video-js vjs-fluid vjs-16-9 vjs-big-play-centered" controls playsinline
                       controlsList="nodownload" disablePictureInPicture preload="metadata"
                       title="<?= e('Course preview: ' . $c['title']) ?>"
                       <?php if ($img): ?>poster="<?= e(url('media/courses/' . basename($img))) ?>"<?php endif; ?>>
                  <source src="<?= e($preview_player['src']) ?>" type="video/mp4">
                  Your browser does not support HTML video.
                </video>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php elseif ($img): ?>
        <img src="<?= e(url('media/courses/' . basename($img))) ?>" class="img-fluid rounded border w-100" alt="<?= e($c['title']) ?>">
      <?php else: ?>
        <div class="ratio ratio-16x9 bg-body-secondary border rounded d-flex align-items-center justify-content-center">
          <span class="d-flex align-items-center justify-content-center display-1 text-body-secondary" aria-hidden="true"><?= e(strtoupper(substr($c['title'], 0, 1))) ?></span>
        </div>
      <?php endif; ?>
    </div>
    <div class="col-lg-5">
      <span class="badge text-bg-secondary"><?= e($c['category_name'] ?: 'Course') ?></span>
      <?php if ($c['is_featured']): ?><span class="badge text-bg-primary">Featured</span><?php endif; ?>
      <h1 class="mt-2"><?= e($c['title']) ?></h1>
      <p class="lead"><?= e($c['short_description'] ?: 'Explore this professionally structured video course.') ?></p>
      <p class="mb-2">
        <strong><?= $avg ? number_format($avg, 1) : 'New' ?></strong>
        <span class="text-warning" aria-label="<?= $avg ? number_format($avg, 1) . ' out of 5 stars' : 'Not yet rated' ?>"><?= $avg ? str_repeat('★', (int)round($avg)) : '☆☆☆☆☆' ?></span>
        <span class="text-body-secondary">(<?= $reviewsCount ?> reviews)</span>
      </p>
      <ul class="list-inline text-body-secondary">
        <li class="list-inline-item"><?= (int)$enrolled_count ?> learners</li>
        <li class="list-inline-item"><?= (int)$c['duration_minutes'] ?> min</li>
        <li class="list-inline-item"><?= e(ucfirst($c['level'])) ?></li>
      </ul>
      <p>Instructor: <strong><?= e($instructor['name'] ?? 'Instructor') ?></strong></p>
      <p class="h3 mb-3">
        <?= (int)$c['is_free'] ? 'Free' : money($display) ?>
        <?php if ($original): ?><del class="fs-5 text-body-secondary"><?= money($original) ?></del> <span class="badge text-bg-danger"><?= $discount ?>% off</span><?php endif; ?>
      </p>
      <?php if ($enrolled): ?>
        <a class="btn btn-primary w-100" href="<?= e(url('student/learn/' . $c['slug'])) ?>">Continue learning</a>
      <?php elseif (auth_user() && auth_user()['role'] === 'student'): ?>
        <?php if ((int)$c['is_free']): ?>
          <form method="post" action="<?= e(url('student/courses/' . $c['id'] . '/enroll')) ?>">
            <?= csrf_field() ?><button class="btn btn-primary w-100" type="submit">Enroll for free</button>
          </form>
        <?php else: ?>
          <a class="btn btn-primary w-100 mb-2" href="<?= e(url('student/courses/' . $c['id'] . '/buy')) ?>">Buy course · <?= e(money($display)) ?></a>
          <?php if (!empty($subscription_access)): ?>
            <form method="post" action="<?= e(url('student/courses/' . $c['id'] . '/enroll')) ?>">
              <?= csrf_field() ?><button class="btn btn-outline-primary w-100" type="submit">Enroll with my plan</button>
            </form>
          <?php else: ?>
            <a class="btn btn-outline-secondary w-100" href="<?= e(url('student/subscriptions')) ?>">Explore subscription plans</a>
          <?php endif; ?>
        <?php endif; ?>
      <?php else: ?>
        <a class="btn btn-primary w-100" href="<?= e(url('register')) ?>">Sign up to enroll</a>
      <?php endif; ?>
      <div class="d-flex gap-2 mt-2">
        <button type="button" class="btn btn-outline-primary lms-wishlist" data-course="<?= (int)$c['id'] ?>" aria-pressed="false"><i data-lucide="heart" aria-hidden="true"></i> <span data-wishlist-label>Add to wishlist</span></button>
        <button type="button" class="btn btn-outline-secondary lms-share" data-share="<?= e($shareUrl) ?>"><i data-lucide="share-2" aria-hidden="true"></i> Share</button>
      </div>
      <div class="alert alert-success py-2 mt-2 mb-0 d-none" data-course-action-feedback role="status" aria-live="polite"></div>
      <div class="input-group mt-2 d-none" data-share-fallback>
        <input class="form-control" type="url" readonly data-share-url aria-label="Course share link">
        <button class="btn btn-outline-secondary" type="button" data-copy-share>Copy link</button>
      </div>
    </div>
  </div>
</section>

<section class="container py-4">
  <ul class="nav nav-tabs flex-nowrap overflow-auto" id="courseTabs" role="tablist">
    <?php foreach (['overview' => 'Overview', 'curriculum' => 'Curriculum', 'reviews' => 'Reviews', 'instructor' => 'Instructor', 'faqs' => 'FAQs'] as $tab => $label): ?>
      <li class="nav-item" role="presentation">
        <button class="nav-link <?= $tab === 'overview' ? 'active' : '' ?>" id="<?= e($tab) ?>-tab" data-bs-toggle="tab" data-bs-target="#<?= e($tab) ?>" type="button" role="tab" aria-controls="<?= e($tab) ?>" aria-selected="<?= $tab === 'overview' ? 'true' : 'false' ?>"><?= e($label) ?></button>
      </li>
    <?php endforeach; ?>
  </ul>
  <div class="tab-content border border-top-0 p-3 p-md-4" id="courseTabContent">
    <div class="tab-pane fade show active" id="overview" role="tabpanel" aria-labelledby="overview-tab" tabindex="0">
      <?php if ($c['description']): ?><section class="mb-4"><h2 class="h4">About this course</h2><div><?= nl2br(e($c['description'])) ?></div></section><?php endif; ?>
      <?php if ($c['learning_outcomes']): ?>
        <section class="mb-4"><h2 class="h4">What you will learn</h2>
          <ul class="list-group">
            <?php foreach (preg_split('/[\r\n]+/', (string)$c['learning_outcomes']) as $outcome): if (trim($outcome)): ?>
              <li class="list-group-item"><?= e(trim($outcome, ' -•')) ?></li>
            <?php endif; endforeach; ?>
          </ul>
        </section>
      <?php endif; ?>
      <section class="mb-4"><h2 class="h4">Requirements</h2><ul><li>A computer or mobile device with internet access</li><li>Curiosity and willingness to practice</li><li>Required software is explained within the course lessons</li></ul></section>
      <section><h2 class="h4">Who this course is for</h2><ul><li>Learners starting from <?= e($c['level']) ?> level</li><li>Professionals improving practical skills</li><li>Students preparing for real-world projects</li></ul></section>
    </div>

    <div class="tab-pane fade" id="curriculum" role="tabpanel" aria-labelledby="curriculum-tab" tabindex="0">
      <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
        <h2 class="h4 mb-0">Course curriculum</h2>
        <p class="mb-0 text-body-secondary"><?= count($curriculum) ?> lessons · <?= (int)$c['duration_minutes'] ?> minutes</p>
      </div>
      <?php
      $sections = [];
      foreach ($curriculum as $row) {
        $sections[$row['section_title'] ?: 'Course lessons'][] = $row;
      }
      ?>
      <?php if ($sections): ?>
        <div class="accordion" id="courseCurriculum">
          <?php $sectionIndex = 0; foreach ($sections as $sectionTitle => $items): $sectionIndex++; $duration = array_sum(array_column($items, 'video_duration_seconds')); ?>
            <div class="accordion-item">
              <h3 class="accordion-header" id="curriculumHeading<?= $sectionIndex ?>">
                <button class="accordion-button <?= $sectionIndex > 1 ? 'collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#curriculumSection<?= $sectionIndex ?>" aria-expanded="<?= $sectionIndex === 1 ? 'true' : 'false' ?>" aria-controls="curriculumSection<?= $sectionIndex ?>">
                  <?= e($sectionTitle) ?> <span class="text-body-secondary small ms-2"><?= count($items) ?> lessons · <?= \App\Services\TimeFormat::format($duration) ?></span>
                </button>
              </h3>
              <div id="curriculumSection<?= $sectionIndex ?>" class="accordion-collapse collapse <?= $sectionIndex === 1 ? 'show' : '' ?>" aria-labelledby="curriculumHeading<?= $sectionIndex ?>" data-bs-parent="#courseCurriculum">
                <div class="list-group list-group-flush">
                  <?php foreach ($items as $lesson): $locked = !$enrolled && empty($lesson['is_free_preview']); ?>
                    <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                      <span>
                        <i data-lucide="<?= $locked ? 'lock-keyhole' : 'play-circle' ?>" aria-hidden="true"></i>
                        <?= e($lesson['title']) ?>
                        <?php if (!empty($lesson['is_free_preview'])): ?><span class="badge text-bg-info">Preview</span><?php endif; ?>
                      </span>
                      <span class="small text-body-secondary"><?= $lesson['video_duration_seconds'] ? e(\App\Services\TimeFormat::format((int)$lesson['video_duration_seconds'])) : 'Video lesson' ?></span>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="alert alert-info mb-0">No lessons are published for this course yet.</div>
      <?php endif; ?>
    </div>

    <div class="tab-pane fade" id="reviews" role="tabpanel" aria-labelledby="reviews-tab" tabindex="0">
      <h2 class="h4">Student reviews</h2>
      <p><strong><?= $avg ? number_format($avg, 1) : 'No rating' ?></strong> <span class="text-warning"><?= $avg ? str_repeat('★', (int)round($avg)) : '☆☆☆☆☆' ?></span> · <?= $reviewsCount ?> reviews</p>
      <?php if ($reviews): ?>
        <div class="list-group">
          <?php foreach ($reviews as $review): ?>
            <article class="list-group-item">
              <div class="d-flex flex-wrap justify-content-between gap-2">
                <strong><?= e($review['student_name'] ?: 'Student') ?></strong>
                <span class="small text-body-secondary"><?= e(date('M j, Y', strtotime($review['created_at']))) ?></span>
              </div>
              <p class="text-warning mb-1" aria-label="<?= (int)$review['rating'] ?> out of 5 stars"><?= str_repeat('★', (int)$review['rating']) ?><?= str_repeat('☆', 5 - (int)$review['rating']) ?></p>
              <?php if ($review['review']): ?><p class="mb-0"><?= e($review['review']) ?></p><?php endif; ?>
            </article>
          <?php endforeach; ?>
        </div>
      <?php else: ?><p class="text-body-secondary">No approved reviews for this course yet.</p><?php endif; ?>
    </div>

    <div class="tab-pane fade" id="instructor" role="tabpanel" aria-labelledby="instructor-tab" tabindex="0">
      <h2 class="h4"><?= e($instructor['name'] ?? 'Instructor') ?></h2>
      <p class="text-body-secondary"><?= e($instructor['qualification'] ?: 'Professional course instructor') ?></p>
      <?php if (!empty($instructor['bio'])): ?><div class="mb-3"><?= nl2br(e($instructor['bio'])) ?></div><?php endif; ?>
      <p class="mb-0"><strong><?= (int)$instructor_stats['courses'] ?></strong> courses · <strong><?= (int)$instructor_stats['students'] ?></strong> students</p>
    </div>

    <div class="tab-pane fade" id="faqs" role="tabpanel" aria-labelledby="faqs-tab" tabindex="0">
      <h2 class="h4">Frequently asked questions</h2>
      <div class="accordion" id="courseFaqs">
        <?php foreach ([
          ['How do I access the course?', 'Enroll through this page, then open the course from your student dashboard.'],
          ['Can I learn at my own pace?', 'Yes. Lessons remain available according to your enrollment or subscription access.'],
          ['Do I receive a certificate?', 'Completed courses meeting the platform requirements can receive a completion certificate.'],
          ['Can I preview lessons first?', 'Lessons marked Preview can be opened before full enrollment.'],
        ] as $index => [$question, $answer]): ?>
          <div class="accordion-item">
            <h3 class="accordion-header" id="faqHeading<?= $index ?>">
              <button class="accordion-button <?= $index > 0 ? 'collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#faqAnswer<?= $index ?>" aria-expanded="<?= $index === 0 ? 'true' : 'false' ?>" aria-controls="faqAnswer<?= $index ?>"><?= e($question) ?></button>
            </h3>
            <div id="faqAnswer<?= $index ?>" class="accordion-collapse collapse <?= $index === 0 ? 'show' : '' ?>" aria-labelledby="faqHeading<?= $index ?>" data-bs-parent="#courseFaqs">
              <div class="accordion-body"><?= e($answer) ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<section class="container py-4">
  <div class="row g-3">
    <div class="col-md-6">
      <div class="card h-100"><div class="card-body">
        <h2 class="h5">This course includes</h2>
        <ul class="list-unstyled mb-0">
          <li><?= (int)$c['duration_minutes'] ?> minutes of on-demand video</li>
          <li><?= count($curriculum) ?> lessons</li>
          <li><?= (int)$quiz_count ?> quizzes</li>
          <li><?= (int)$resource_count ?> learning resources</li>
          <li>Certificate on completion</li>
        </ul>
      </div></div>
    </div>
    <div class="col-md-6">
      <div class="card h-100"><div class="card-body">
        <h2 class="h5">Share this course</h2>
        <div class="d-flex flex-wrap gap-2">
          <a class="btn btn-outline-secondary" href="https://www.facebook.com/sharer/sharer.php?u=<?= urlencode($shareUrl) ?>" target="_blank" rel="noopener">Facebook</a>
          <a class="btn btn-outline-secondary" href="https://www.linkedin.com/sharing/share-offsite/?url=<?= urlencode($shareUrl) ?>" target="_blank" rel="noopener">LinkedIn</a>
          <a class="btn btn-outline-secondary" href="https://wa.me/?text=<?= urlencode($shareUrl) ?>" target="_blank" rel="noopener">WhatsApp</a>
        </div>
      </div></div>
    </div>
  </div>
</section>

<?php if ($related): ?>
<section class="container py-4">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <h2 class="mb-0">Related courses</h2><a href="<?= e(url('courses')) ?>">View all courses</a>
  </div>
  <div class="row row-cols-1 row-cols-md-3 g-3">
    <?php foreach ($related as $relatedCourse): $relatedImage = $relatedCourse['thumbnail'] ?: $relatedCourse['featured_image']; ?>
      <div class="col"><article class="card h-100">
        <?php if ($relatedImage): ?><img src="<?= e(url('media/courses/' . basename($relatedImage))) ?>" class="card-img-top" alt="<?= e($relatedCourse['title']) ?>" loading="lazy"><?php endif; ?>
        <div class="card-body"><h3 class="h5"><a href="<?= e(url('courses/' . $relatedCourse['slug'])) ?>"><?= e($relatedCourse['title']) ?></a></h3>
          <div class="d-flex justify-content-between"><span><?= number_format((float)$relatedCourse['average_rating'], 1) ?> ★</span><strong><?= (int)$relatedCourse['is_free'] ? 'Free' : money($relatedCourse['price']) ?></strong></div>
        </div>
      </article></div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
