<?php
use App\Services\TimeFormat;
/** One timeline item. $i = form index, $t = row data (empty for the JS template). */
if (!function_exists('timeline_row')) {
function timeline_row(string $i, array $t): void {
    $d = fn(string $k, int $default) => array_key_exists($k, $t) ? (int)$t[$k] : $default;
    $n = "timeline[" . e($i) . "]";
    $ts = isset($t['timestamp_seconds']) ? TimeFormat::format((int)$t['timestamp_seconds']) : ($t['timestamp'] ?? '');
?>
  <div class="timeline-row border rounded p-3 mb-2">
    <input type="hidden" name="<?= $n ?>[id]" value="<?= (int)($t['id'] ?? 0) ?>">
    <input type="hidden" name="<?= $n ?>[question_id]" value="<?= (int)($t['question_id'] ?? 0) ?>">
    <div class="d-flex gap-2 align-items-center">
      <div style="width:110px"><label class="form-label small mb-0">Time (m:ss)</label>
        <input class="form-control form-control-sm ts-input" name="<?= $n ?>[timestamp]" value="<?= e($ts) ?>" placeholder="1:30" required></div>
      <div class="flex-grow-1"><div class="small text-muted">Question</div>
        <div class="fw-semibold q-title"><?= e($t['question_title'] ?? ($t['title'] ?? '')) ?></div>
        <?php if (($t['question_status'] ?? 'published') !== 'published'): ?><span class="badge text-bg-warning">question not published</span><?php endif; ?>
        <?php if (!empty($t['attempt_count'])): ?><span class="badge text-bg-info"><?= (int)$t['attempt_count'] ?> student attempt(s)</span><?php endif; ?></div>
      <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#tl-<?= e($i) ?>">Settings</button>
      <button type="button" class="btn btn-sm btn-outline-danger remove-timeline" aria-label="Remove">✕</button>
    </div>
    <div class="collapse mt-3" id="tl-<?= e($i) ?>">
      <div class="row g-2">
        <?php foreach ([['is_mandatory','Mandatory answer',1],['pause_video','Pause video',1],['resume_after_answer','Resume after answer',1],['show_explanation','Show explanation',1],['show_learning_notes','Show learning notes',1],['allow_retry','Retry allowed',1],['is_active','Active',1]] as [$f,$lab,$def]): ?>
          <div class="col-6 col-md-4"><label class="form-check-label small"><input class="form-check-input me-1" type="checkbox" name="<?= $n ?>[<?= $f ?>]" value="1" <?= $d($f, $def) ? 'checked' : '' ?>><?= $lab ?></label></div>
        <?php endforeach; ?>
        <div class="col-6 col-md-3"><label class="form-label small mb-0">Max attempts (0 = unlimited)</label>
          <input class="form-control form-control-sm" type="number" min="0" max="20" name="<?= $n ?>[max_attempts]" value="<?= $d('max_attempts', 3) ?>"></div>
        <div class="col-6 col-md-3"><label class="form-label small mb-0">Display mode</label>
          <select class="form-select form-select-sm" name="<?= $n ?>[display_mode]"><?php foreach (['popup','fullscreen','sidebar'] as $m): ?><option value="<?= $m ?>" <?= ($t['display_mode'] ?? 'popup') === $m ? 'selected' : '' ?>><?= ucfirst($m) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-6"><label class="form-label small mb-0">Correct answer feedback</label>
          <input class="form-control form-control-sm" maxlength="500" name="<?= $n ?>[correct_feedback]" value="<?= e($t['correct_feedback'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label small mb-0">Incorrect answer feedback</label>
          <input class="form-control form-control-sm" maxlength="500" name="<?= $n ?>[incorrect_feedback]" value="<?= e($t['incorrect_feedback'] ?? '') ?>"></div>
      </div>
    </div>
  </div>
<?php } } ?>
