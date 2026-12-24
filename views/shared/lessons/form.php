<?php
require_once ROOT_PATH . '/views/components/timeline_row.php';
use App\Services\TimeFormat;
$isEdit = (bool)$l; $old = $_SESSION['_old'] ?? null;
$val = fn(string $k, string $d = '') => ($isEdit && !$old) ? e($l[$k] ?? $d) : old($k, $d);
$sel = fn($a, $b) => (string)$a === (string)$b ? 'selected' : '';
$dur = $old ? old('duration') : ($isEdit ? TimeFormat::format((int)$l['video_duration_seconds']) : '');
$tlRows = $timeline; $oldTl = $old['timeline'] ?? null;
$action = $isEdit ? url("$prefix/lessons/{$l['id']}") : url("$prefix/lessons");
?>
<div class="page-header"><div><h1 class="page-title"><?= e($title) ?></h1><div class="page-subtitle">Configure video content and interactive question timeline.</div></div>
  <a class="btn btn-outline-secondary" href="<?= e(url("$prefix/lessons")) ?>">← Back</a></div>

<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" id="lesson-form" data-search-url="<?= e(url("$prefix/api/questions/search")) ?>">
  <?= csrf_field() ?>
  <div class="row g-4">
    <div class="col-lg-8">
      <div class="card shadow-sm mb-3"><div class="card-body">
        <div class="mb-3"><label class="form-label" for="title">Lesson title *</label>
          <input class="form-control" id="title" name="title" maxlength="200" required value="<?= $val('title') ?>"></div>
        <div class="mb-3"><label class="form-label" for="short_description">Short description</label>
          <input class="form-control" id="short_description" name="short_description" maxlength="500" value="<?= $val('short_description') ?>"></div>
        <div class="mb-3"><label class="form-label" for="description">Full description</label>
          <textarea class="form-control" id="description" name="description" rows="4"><?= $val('description') ?></textarea></div>
        <div class="mb-3"><label class="form-label" for="learning_notes">Learning notes</label>
          <textarea class="form-control" id="learning_notes" name="learning_notes" rows="4"><?= $val('learning_notes') ?></textarea></div>
        <div><label class="form-label">Featured image</label>
          <?php if ($isEdit && $l['featured_image']): ?><div class="mb-2"><img src="<?= e(url('media/' . $l['featured_image'])) ?>" height="70" class="rounded border" alt="">
            <label class="small ms-2"><input type="checkbox" name="remove_featured_image" value="1"> remove</label></div><?php endif; ?>
          <input class="form-control" type="file" name="featured_image" accept="image/*"></div>
      </div></div>

      <div class="card shadow-sm mb-3"><div class="card-body">
        <h2 class="h6">Video</h2>
        <div class="row g-3">
          <div class="col-md-9"><label class="form-label" for="video_url">Video URL *</label>
            <input class="form-control" id="video_url" name="video_url" maxlength="4096" required placeholder="YouTube, Vimeo, or direct .mp4 / S3 URL" value="<?= $val('video_url') ?>">
            <div class="form-text">Accepted: <?= e(implode(', ', $providers)) ?>. S3 and CloudFront videos use the direct MP4 provider; use the full Vimeo share link for unlisted videos.</div></div>
          <div class="col-md-3"><label class="form-label" for="duration">Duration * (m:ss)</label>
            <input class="form-control" id="duration" name="duration" required placeholder="10:00" value="<?= e($dur) ?>"><div class="form-text" id="duration-hint"></div></div>
        </div>
      </div></div>

      <div class="card shadow-sm"><div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <h2 class="h6 mb-0">Timeline questions</h2><span class="text-muted small">Video pauses at each timestamp</span></div>
        <div class="mb-3"><select id="question-search" style="width:100%" data-placeholder="Search published questions to add…"></select></div>
        <div id="timeline-list">
          <?php
            $i = 0;
            if ($oldTl) { foreach ($oldTl as $k => $t) { timeline_row((string)$k, $t + ['title' => $t['title'] ?? '']); $i++; } }
            else { foreach ($tlRows as $t) { timeline_row((string)$i++, $t); } }
          ?>
        </div>
        <div id="timeline-empty" class="text-muted small text-center py-3" <?= ($oldTl || $tlRows) ? 'style="display:none"' : '' ?>>No questions attached yet.</div>
        <template id="timeline-template"><?php timeline_row('__i__', []); ?></template>
      </div></div>
    </div>

    <div class="col-lg-4"><div class="card shadow-sm"><div class="card-body">
      <div class="mb-3"><label class="form-label" for="category_id">Category</label>
        <select class="form-select" id="category_id" name="category_id"><option value="">— None —</option>
          <?php $c = $old ? ($old['category_id'] ?? '') : ($l['category_id'] ?? ''); foreach ($categories as $cat): ?><option value="<?= (int)$cat['id'] ?>" <?= $sel($c, $cat['id']) ?>><?= e($cat['name']) ?></option><?php endforeach; ?></select></div>
      <div class="mb-3"><label class="form-label" for="level">Level *</label>
        <select class="form-select" id="level" name="level"><?php $lv = $old['level'] ?? ($l['level'] ?? 'beginner'); foreach (['beginner','intermediate','advanced'] as $x): ?><option value="<?= $x ?>" <?= $sel($lv, $x) ?>><?= ucfirst($x) ?></option><?php endforeach; ?></select></div>
      <div class="mb-3"><label class="form-label" for="min_watch_percent">Minimum watch % for completion</label>
        <input class="form-control" type="number" min="0" max="100" id="min_watch_percent" name="min_watch_percent" value="<?= $val('min_watch_percent', '90') ?>"></div>
      <div class="mb-3"><label class="form-label" for="status">Status</label>
        <select class="form-select" id="status" name="status"><?php $st = $old['status'] ?? ($l['status'] ?? 'draft'); foreach (['draft','published'] as $x): ?><option value="<?= $x ?>" <?= $sel($st, $x) ?>><?= ucfirst($x) ?></option><?php endforeach; ?></select></div>
      <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="is_free_preview" name="is_free_preview" value="1" <?= ($old ? !empty($old['is_free_preview']) : ($l['is_free_preview'] ?? 0)) ? 'checked' : '' ?>>
        <label class="form-check-label" for="is_free_preview">Free preview lesson</label></div>
      <button class="btn btn-primary w-100"><?= $isEdit ? 'Save changes' : 'Create lesson' ?></button>
    </div></div></div>
  </div>
</form>
