<div class="page-header"><div><h1 class="page-title">Platform settings</h1><div class="page-subtitle">Control global LMS behavior and preferences.</div></div></div>
<form method="post" action="<?= e(url('admin/settings')) ?>" class="card shadow-sm">
  <?= csrf_field() ?>
  <div class="card-body row g-3">
    <?php foreach ($definitions as $key => $meta): ?>
      <div class="col-md-6">
        <?php if ($meta['type'] === 'bool'): ?>
          <div class="form-check mt-4">
            <input class="form-check-input" type="checkbox" name="<?= e($key) ?>" value="1" id="s-<?= e($key) ?>"
              <?= !empty($values[$key]) && $values[$key] !== '0' ? 'checked' : '' ?>>
            <label class="form-check-label" for="s-<?= e($key) ?>"><?= e($meta['label']) ?></label>
          </div>
        <?php else: ?>
          <label class="form-label" for="s-<?= e($key) ?>"><?= e($meta['label']) ?></label>
          <input class="form-control" id="s-<?= e($key) ?>" name="<?= e($key) ?>"
                 maxlength="<?= (int)($meta['max'] ?? 255) ?>"
                 value="<?= e((string)($values[$key] ?? '')) ?>">
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="card-footer">
    <button class="btn btn-primary">Save settings</button>
  </div>
</form>
