<?php
require_once ROOT_PATH . '/views/components/curriculum_row.php';
$isEdit = (bool)$c; $old = $_SESSION['_old'] ?? null; $isAdmin = $prefix === 'admin';
$val = fn(string $k, string $d = '') => ($isEdit && !$old) ? e($c[$k] ?? $d) : old($k, $d);
$sel = fn($a, $b) => (string)$a === (string)$b ? 'selected' : '';
$isFree = $old ? !empty($old['is_free']) : ($isEdit ? (int)$c['is_free'] : 0);
$rows = $old['curriculum'] ?? null;
$action = url($isEdit ? "$prefix/courses/{$c['id']}" : "$prefix/courses");
?>
<div class="page-header"><div><h1 class="page-title"><?= e($title) ?></h1><div class="page-subtitle">Configure course content, pricing, and publishing.</div></div><a class="btn btn-outline-secondary" href="<?= e(url("$prefix/courses")) ?>">← Back</a></div>
<?php if ($isEdit && in_array($c['approval_status'], ['changes_requested','rejected'], true) && $c['approval_note']): ?>
  <div class="alert alert-warning"><strong>Admin note:</strong> <?= e($c['approval_note']) ?></div><?php endif; ?>
<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" id="course-form"
      data-lesson-url="<?= e(url("$prefix/api/lessons/search")) ?>" data-quick-url="<?= e(url("$prefix/api/lessons/quick-create")) ?>"><?= csrf_field() ?>
<div class="row g-4">
  <div class="col-lg-8">
    <div class="card shadow-sm mb-3"><div class="card-body"><div class="row g-3">
      <div class="col-12"><label class="form-label" for="title">Course title *</label><input class="form-control" id="title" name="title" maxlength="200" required value="<?= $val('title') ?>"></div>
      <div class="col-md-6"><label class="form-label" for="slug">Slug</label><input class="form-control" id="slug" name="slug" maxlength="200" placeholder="auto-generated from title" value="<?= $val('slug') ?>"></div>
      <div class="col-md-6"><label class="form-label" for="class_qualification">Class / qualification</label><input class="form-control" id="class_qualification" name="class_qualification" maxlength="150" value="<?= $val('class_qualification') ?>"></div>
      <div class="col-12"><label class="form-label" for="short_description">Short description</label><input class="form-control" id="short_description" name="short_description" maxlength="500" value="<?= $val('short_description') ?>"></div>
      <div class="col-12"><label class="form-label" for="description">Full description</label><textarea class="form-control" id="description" name="description" rows="5"><?= $val('description') ?></textarea></div>
      <div class="col-12"><label class="form-label" for="learning_outcomes">Learning outcomes (one per line)</label><textarea class="form-control" id="learning_outcomes" name="learning_outcomes" rows="3"><?= $val('learning_outcomes') ?></textarea></div>
      <div class="col-md-6"><label class="form-label">Featured image</label>
        <?php if ($isEdit && $c['featured_image']): ?><div class="mb-1"><img src="<?= e(url('media/' . $c['featured_image'])) ?>" height="60" class="rounded border" alt=""> <label class="small"><input type="checkbox" name="remove_featured_image" value="1"> remove</label></div><?php endif; ?>
        <input class="form-control" type="file" name="featured_image" accept="image/*"></div>
      <div class="col-md-6"><label class="form-label">Thumbnail</label>
        <?php if ($isEdit && $c['thumbnail']): ?><div class="mb-1"><img src="<?= e(url('media/' . $c['thumbnail'])) ?>" height="60" class="rounded border" alt=""> <label class="small"><input type="checkbox" name="remove_thumbnail" value="1"> remove</label></div><?php endif; ?>
        <input class="form-control" type="file" name="thumbnail" accept="image/*"></div>
    </div></div></div>

    <div class="card shadow-sm mb-3"><div class="card-body"><div class="d-flex justify-content-between align-items-center mb-2">
      <h2 class="h6 mb-0">Curriculum</h2><span class="text-muted small" id="curr-summary"></span></div>
      <div class="d-flex flex-wrap gap-2 mb-3"><div class="flex-grow-1"><select id="lesson-search" class="w-100" data-placeholder="Search lessons to add…"></select></div>
        <button type="button" class="btn btn-outline-primary text-nowrap" id="quick-lesson" data-bs-toggle="modal" data-bs-target="#quickLessonModal">+ New lesson</button></div>
      <div class="alert alert-success d-none" id="quick-lesson-success" role="status"></div>
      <div id="curr-list">
        <?php $i = 0; if ($rows) { foreach ($rows as $k => $r) { curriculum_row((string)$k, $r + ['title' => $r['title'] ?? '(lesson)']); $i++; } } else { foreach ($curriculum as $r) { curriculum_row((string)$i++, $r); } } ?>
      </div>
      <div id="curr-empty" class="alert alert-info py-4 mb-0" <?= ($rows || $curriculum) ? 'hidden' : '' ?>>No lessons yet. Search above or create a new one.</div>
      <template id="curr-template"><?php curriculum_row('__i__', []); ?></template>
      <div class="form-text">Drag ⠿ to reorder. Draft lessons can be added but students only see published ones.</div>
    </div></div>


    <?php if ($isAdmin): $F = $face ?? []; $fv = fn(string $k, $d = 0) => (int)($F[$k] ?? $d);
      $fIntervals = [2, 5, 10, 15]; $fInt = $fv('verification_interval_minutes', 10); $fCustom = !in_array($fInt, $fIntervals, true);
      $fChk = fn(string $k, int $d = 0) => $fv($k, $d) ? 'checked' : ''; ?>
    <div class="card shadow-sm mb-3" id="face-settings-card"><div class="card-body">
      <input type="hidden" name="face_form" value="1">
      <h2 class="h6">Face Verification Settings</h2>
      <?php if (!empty($faceGlobal) && empty($faceGlobal['enabled'])): ?>
        <div class="alert alert-warning small">Face verification is switched off globally (<a href="<?= e(url('admin/security/face-settings')) ?>">Security &amp; Face Verification</a>). Settings saved here are kept but have no effect until it is switched on.</div>
      <?php endif; ?>
      <div class="form-check form-switch mb-2">
        <input class="form-check-input" type="checkbox" role="switch" id="face_enabled" name="face_enabled" value="1" <?= $fChk('enabled') ?>>
        <label class="form-check-label fw-semibold" for="face_enabled">Enable Face Verification for this course</label>
      </div>
      <div class="form-text mb-2">Off by default. When off, students open this course with no camera request and no pop-ups.</div>
      <div id="face-options" <?= $fv('enabled') ? '' : 'hidden' ?>>
        <div class="row g-2">
          <?php foreach ([
            'face_before_start' => ['verify_before_start', 1, 'Verify student identity before starting the course'],
            'face_require_reference' => ['require_reference', 1, 'Require reference face registration'],
            'face_before_lesson' => ['verify_before_lesson', 0, 'Verify face before each new lesson'],
            'face_on_resume' => ['verify_on_resume', 0, 'Verify face when resuming a lesson'],
            'face_periodic' => ['periodic_verification', 0, 'Periodically verify face during video playback'],
            'face_multi' => ['detect_multiple_faces', 1, 'Detect multiple faces'],
            'face_absence' => ['absence_detection', 0, 'Detect when the student leaves the camera frame'],
            'face_after_suspicious' => ['verify_after_suspicious', 0, 'Require verification after suspicious activity'],
          ] as $name => [$col, $def, $label]): ?>
          <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" id="<?= $name ?>" name="<?= $name ?>" value="1" <?= $fChk($col, $def) ?>><label class="form-check-label small" for="<?= $name ?>"><?= e($label) ?></label></div></div>
          <?php endforeach; ?>
        </div>
        <hr>
        <div class="row g-2 align-items-end">
          <div class="col-md-4"><label class="form-label small" for="face_interval">Verification interval</label>
            <select class="form-select form-select-sm" id="face_interval" name="face_interval">
              <?php foreach ($fIntervals as $m): ?><option value="<?= $m ?>" <?= (!$fCustom && $fInt === $m) ? 'selected' : '' ?>>Every <?= $m ?> minutes</option><?php endforeach; ?>
              <option value="custom" <?= $fCustom ? 'selected' : '' ?>>Custom…</option></select></div>
          <div class="col-md-4" id="face-custom-wrap" <?= $fCustom ? '' : 'hidden' ?>><label class="form-label small" for="face_interval_custom">Custom (minutes)</label>
            <input class="form-control form-control-sm" type="number" min="1" max="120" id="face_interval_custom" name="face_interval_custom" value="<?= $fCustom ? $fInt : '' ?>"></div>
          <div class="col-md-4"><label class="form-label small" for="face_absence_seconds">Absence limit (seconds)</label>
            <input class="form-control form-control-sm" type="number" min="5" max="600" id="face_absence_seconds" name="face_absence_seconds" value="<?= $fv('absence_seconds', 20) ?>"></div>
          <div class="col-md-4"><label class="form-label small" for="face_match_threshold">Match threshold (0.30–0.80, lower = stricter)</label>
            <input class="form-control form-control-sm" id="face_match_threshold" name="face_match_threshold" inputmode="decimal" placeholder="global default" value="<?= e((string)($F['match_threshold'] ?? '')) ?>"></div>
          <div class="col-md-4"><label class="form-label small" for="face_max_attempts">Maximum attempts</label>
            <input class="form-control form-control-sm" type="number" min="1" max="10" id="face_max_attempts" name="face_max_attempts" value="<?= $fv('max_attempts', 3) ?>"></div>
          <div class="col-md-4"><label class="form-label small" for="face_lock_minutes">Lock after repeated failures (min, 0 = off)</label>
            <input class="form-control form-control-sm" type="number" min="0" max="1440" id="face_lock_minutes" name="face_lock_minutes" value="<?= $fv('fail_lock_minutes', 0) ?>"></div>
        </div>
        <hr>
        <div class="small fw-semibold mb-1">When verification fails</div>
        <div class="row g-2">
          <?php foreach ([
            'face_fail_pause' => ['fail_pause_video', 1, 'Pause video immediately'],
            'face_fail_popup' => ['fail_show_popup', 1, 'Display verification popup'],
            'face_fail_retry' => ['fail_allow_retry', 1, 'Allow limited retry attempts'],
            'face_fail_record' => ['fail_record_suspicious', 1, 'Record suspicious activity'],
            'face_fail_review' => ['fail_require_review', 0, 'Require instructor/admin review'],
          ] as $name => [$col, $def, $label]): ?>
          <div class="col-md-6"><div class="form-check"><input class="form-check-input" type="checkbox" id="<?= $name ?>" name="<?= $name ?>" value="1" <?= $fChk($col, $def) ?>><label class="form-check-label small" for="<?= $name ?>"><?= e($label) ?></label></div></div>
          <?php endforeach; ?>
        </div>
        <p class="form-text mt-2 mb-0">Basic face matching is not liveness detection: a photo or video held to the camera may pass. Camera problems and uncertain matches never count as failed attempts.</p>
      </div>
    </div></div>
    <script>
    (function () {
      var on = document.getElementById('face_enabled'), box = document.getElementById('face-options'),
          sel = document.getElementById('face_interval'), cw = document.getElementById('face-custom-wrap');
      if (on) on.addEventListener('change', function () { box.hidden = !on.checked; });
      if (sel) sel.addEventListener('change', function () { cw.hidden = sel.value !== 'custom'; });
    })();
    </script>
    <?php endif; ?>
    <div class="card shadow-sm"><div class="card-body"><h2 class="h6">SEO</h2><div class="row g-3">
      <div class="col-12"><label class="form-label" for="seo_title">SEO title</label><input class="form-control" id="seo_title" name="seo_title" maxlength="200" value="<?= $val('seo_title') ?>"></div>
      <div class="col-12"><label class="form-label" for="seo_description">SEO description</label><textarea class="form-control" id="seo_description" name="seo_description" rows="2" maxlength="320"><?= $val('seo_description') ?></textarea></div></div></div></div>
  </div>

  <div class="col-lg-4"><div class="card shadow-sm"><div class="card-body">
    <?php if ($isAdmin): ?><div class="mb-3"><label class="form-label" for="instructor_id">Instructor *</label><select class="form-select" id="instructor_id" name="instructor_id" required>
      <option value="">— Select —</option><?php $cur = $old['instructor_id'] ?? ($c['instructor_id'] ?? ''); foreach ($instructors as $in): ?><option value="<?= (int)$in['id'] ?>" <?= $sel($cur, $in['id']) ?>><?= e($in['name']) ?></option><?php endforeach; ?>
      <option value="<?= (int)auth_user()['id'] ?>" <?= $sel($cur, auth_user()['id']) ?>>Me (admin)</option></select></div><?php endif; ?>
    <div class="mb-3"><label class="form-label" for="category_id">Category</label><select class="form-select" id="category_id" name="category_id"><option value="">— None —</option>
      <?php $cur = $old['category_id'] ?? ($c['category_id'] ?? ''); foreach ($categories as $cat): ?><option value="<?= (int)$cat['id'] ?>" <?= $sel($cur, $cat['id']) ?>><?= e($cat['label']) ?></option><?php endforeach; ?></select></div>
    <div class="mb-3"><label class="form-label" for="level">Level *</label><select class="form-select" id="level" name="level"><?php $lv = $old['level'] ?? ($c['level'] ?? 'beginner'); foreach (['beginner','intermediate','advanced'] as $x): ?><option value="<?= $x ?>" <?= $sel($lv, $x) ?>><?= ucfirst($x) ?></option><?php endforeach; ?></select></div>
    <div class="mb-3"><label class="form-label" for="language">Language</label><input class="form-control" id="language" name="language" maxlength="40" value="<?= $val('language', 'English') ?>"></div>
    <hr>
    <div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="is_free" name="is_free" value="1" <?= $isFree ? 'checked' : '' ?>><label class="form-check-label" for="is_free">Free course</label></div>
    <?php if (!$paidAllowed): ?><div class="form-text mb-2">Paid courses are currently restricted to administrators.</div><?php endif; ?>
    <div id="price-wrap" <?= $isFree ? 'hidden' : '' ?>>
      <div class="mb-2"><label class="form-label" for="price">Price</label><input class="form-control" type="number" step="0.01" min="0" id="price" name="price" value="<?= $val('price') ?>"></div>
      <div class="mb-3"><label class="form-label" for="discount_price">Discount price</label><input class="form-control" type="number" step="0.01" min="0" id="discount_price" name="discount_price" value="<?= $val('discount_price') ?>"></div></div>
    <?php if ($isAdmin): ?><div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="is_featured" name="is_featured" value="1" <?= ($old ? !empty($old['is_featured']) : ($c['is_featured'] ?? 0)) ? 'checked' : '' ?>><label class="form-check-label" for="is_featured">Featured course</label></div><?php endif; ?>
    <div class="d-grid gap-2"><button class="btn btn-primary"><?= $isEdit ? 'Save changes' : 'Create course' ?></button>
      <?php if (!$isAdmin): ?><button class="btn btn-outline-success" name="submit_for_approval" value="1">Save &amp; submit for approval</button><?php endif; ?></div>
    <p class="small text-muted mt-2 mb-0">Duration is calculated from the curriculum.</p>
  </div></div></div>
</div></form>
<div class="modal fade" id="quickLessonModal" tabindex="-1" aria-labelledby="quickLessonTitle" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="quick-lesson-form">
      <div class="modal-header">
        <h2 class="modal-title h5" id="quickLessonTitle">Create lesson</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-danger d-none" id="quick-lesson-error" role="alert"></div>
        <div class="mb-3"><label class="form-label" for="ql-title">Lesson title</label><input class="form-control" id="ql-title" name="title" maxlength="200" required></div>
        <div class="mb-3"><label class="form-label" for="ql-url">Video URL</label><input class="form-control" id="ql-url" name="video_url" maxlength="4096" placeholder="YouTube, Vimeo, or direct .mp4 / S3 URL"></div>
        <div><label class="form-label" for="ql-dur">Duration</label><input class="form-control" id="ql-dur" name="duration" placeholder="m:ss"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary" id="quick-lesson-submit">Create lesson</button>
      </div>
    </form>
  </div>
</div>
