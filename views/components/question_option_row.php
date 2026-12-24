<?php
if (!function_exists('option_row')) {
function option_row(string $i, array $o, string $prefix) { ?>
  <div class="option-row border rounded p-2 mb-2 d-flex gap-2 align-items-start">
    <span class="drag text-muted px-1" style="cursor:grab" title="Drag to reorder">⠿</span>
    <input type="hidden" name="options[<?= e($i) ?>][id]" value="<?= (int)($o['id'] ?? 0) ?>">
    <div class="form-check pt-2"><input class="form-check-input correct-input" type="checkbox" name="options[<?= e($i) ?>][correct]" value="1" <?= !empty($o['is_correct']) ? 'checked' : '' ?> title="Correct answer"></div>
    <div class="flex-grow-1">
      <input class="form-control form-control-sm opt-text mb-1" name="options[<?= e($i) ?>][text]" maxlength="500" placeholder="Option text" value="<?= e($o['option_text'] ?? '') ?>">
      <div class="opt-img-wrap">
        <?php if (!empty($o['option_image'])): ?>
          <div class="mb-1"><img src="<?= e(url('media/' . $o['option_image'])) ?>" height="50" class="rounded border" alt="">
          <label class="small ms-2"><input type="checkbox" name="options[<?= e($i) ?>][remove_image]" value="1"> remove</label></div>
        <?php endif; ?>
        <input class="form-control form-control-sm" type="file" accept="image/*" name="option_images[<?= e($i) ?>]">
      </div>
    </div>
    <button type="button" class="btn btn-sm btn-outline-danger remove-option" aria-label="Remove option">✕</button>
  </div>
<?php }
}
