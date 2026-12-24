<?php
use App\Services\TimeFormat;
if (!function_exists('curriculum_row')) {
function curriculum_row(string $i, array $r): void { $n = 'curriculum[' . e($i) . ']'; ?>
  <div class="curr-row border rounded p-3 mb-3 d-flex gap-3 align-items-start">
    <span class="drag text-muted px-1 pt-1" style="cursor:grab" title="Drag to reorder">⠿</span>
    <input type="hidden" name="<?= $n ?>[lesson_id]" value="<?= (int)($r['lesson_id'] ?? 0) ?>">
    <div class="flex-grow-1">
      <div class="d-flex flex-wrap gap-2 align-items-center">
        <span class="fw-semibold l-title"><?= e($r['title'] ?? '') ?></span>
        <span class="badge l-status text-bg-<?= ($r['status'] ?? '') === 'published' ? 'success' : 'secondary' ?>"><?= e($r['status'] ?? 'draft') ?></span>
        <span class="text-muted small l-duration"><?= isset($r['video_duration_seconds']) ? e(TimeFormat::format((int)$r['video_duration_seconds'])) : e($r['duration'] ?? '') ?></span>
      </div>
      <div class="row g-2 mt-1">
        <div class="col-md-5"><input class="form-control form-control-sm" maxlength="150" placeholder="Section (optional)" name="<?= $n ?>[section_title]" value="<?= e($r['section_title'] ?? '') ?>"></div>
        <div class="col-auto"><label class="form-check-label small"><input class="form-check-input me-1" type="checkbox" name="<?= $n ?>[is_free_preview]" value="1" <?= !empty($r['is_free_preview']) ? 'checked' : '' ?>>Free preview</label></div>
        <div class="col-auto"><label class="form-check-label small"><input class="form-check-input me-1" type="checkbox" name="<?= $n ?>[is_required]" value="1" <?= !array_key_exists('is_required', $r) || $r['is_required'] ? 'checked' : '' ?>>Required</label></div>
      </div>
    </div>
    <button type="button" class="btn btn-sm btn-outline-danger remove-lesson" aria-label="Remove lesson">✕</button>
  </div>
<?php } } ?>
