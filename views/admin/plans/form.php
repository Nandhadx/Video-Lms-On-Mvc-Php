<?php
$p = $plan ?? null;
$old = isset($_SESSION['_old']) && is_array($_SESSION['_old']) ? $_SESSION['_old'] : [];
?>
<div class="page-header"><div><h1 class="page-title"><?= e($title) ?></h1><div class="page-subtitle">Set plan access and pricing details.</div></div></div>
<form method="post" action="<?= e(url($p ? 'admin/plans/'.$p['id'] : 'admin/plans')) ?>" class="card shadow-sm">
  <?= csrf_field() ?>
  <div class="card-body row g-3">
    <div class="col-md-6">
      <label class="form-label">Name *</label>
      <input class="form-control" name="name" required maxlength="120" value="<?= e($old['name'] ?? $p['name'] ?? '') ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label">Price *</label>
      <input class="form-control" type="number" step="0.01" min="0" name="price" required value="<?= e($old['price'] ?? $p['price'] ?? '0') ?>">
    </div>
    <div class="col-md-3">
      <label class="form-label">Duration (days) *</label>
      <input class="form-control" type="number" min="1" max="3650" name="duration_days" required value="<?= e($old['duration_days'] ?? $p['duration_days'] ?? '30') ?>">
    </div>
    <div class="col-md-4">
      <label class="form-label">Billing period</label>
      <select class="form-select" name="billing_period">
        <?php foreach (['monthly','yearly','custom'] as $b): ?>
          <option value="<?= $b ?>" <?= ($old['billing_period'] ?? $p['billing_period'] ?? 'monthly')===$b?'selected':'' ?>><?= $b ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4">
      <label class="form-label">Course access</label>
      <select class="form-select" name="course_access_type" id="accessType">
        <?php foreach (['unlimited'=>'All courses','selected'=>'Selected courses','limited'=>'Limited count'] as $k=>$lab): ?>
          <option value="<?= $k ?>" <?= ($old['course_access_type'] ?? $p['course_access_type'] ?? 'unlimited')===$k?'selected':'' ?>><?= $lab ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4" id="limitWrap">
      <label class="form-label">Course limit</label>
      <input class="form-control" type="number" min="1" name="course_access_limit" value="<?= e($old['course_access_limit'] ?? $p['course_access_limit'] ?? '') ?>">
    </div>
    <div class="col-12">
      <label class="form-label">Description</label>
      <textarea class="form-control" name="description" rows="3"><?= e($old['description'] ?? $p['description'] ?? '') ?></textarea>
    </div>
    <div class="col-12">
      <label class="form-label">Features (one per line)</label>
      <?php
        $ft = $old['features'] ?? $old['features_text'] ?? null;
        if ($ft === null) { $ft = array_column($features, 'feature_text'); }
        if (!is_array($ft)) { $ft = preg_split('/\r\n|\r|\n/', (string)$ft) ?: []; }
      ?>
      <textarea class="form-control" name="features_text" id="featuresText" rows="5" placeholder="Access to all courses&#10;Certificates included"><?= e(implode("\n", $ft)) ?></textarea>
      <div id="featuresHidden"></div>
    </div>
    <div class="col-12" id="coursesWrap">
      <label class="form-label">Selected courses</label>
      <select class="form-select" name="course_ids[]" multiple size="8">
        <?php $sel = $old['course_ids'] ?? $course_ids; if (!is_array($sel)) $sel = [];
        foreach ($courses as $c): ?>
          <option value="<?= (int)$c['id'] ?>" <?= in_array((int)$c['id'], array_map('intval', $sel), true)?'selected':'' ?>><?= e($c['title']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3 form-check ms-2">
      <input class="form-check-input" type="checkbox" name="allow_premium_courses" value="1" id="ap" <?= !empty($old['allow_premium_courses'] ?? $p['allow_premium_courses'] ?? 1)?'checked':'' ?>>
      <label class="form-check-label" for="ap">Premium courses</label>
    </div>
    <div class="col-md-3 form-check">
      <input class="form-check-input" type="checkbox" name="allow_free_courses" value="1" id="af" <?= !empty($old['allow_free_courses'] ?? $p['allow_free_courses'] ?? 1)?'checked':'' ?>>
      <label class="form-check-label" for="af">Free courses</label>
    </div>
    <div class="col-md-3 form-check">
      <input class="form-check-input" type="checkbox" name="allow_certificates" value="1" id="ac" <?= !empty($old['allow_certificates'] ?? $p['allow_certificates'] ?? 1)?'checked':'' ?>>
      <label class="form-check-label" for="ac">Certificates</label>
    </div>
    <div class="col-md-3 form-check">
      <input class="form-check-input" type="checkbox" name="allow_downloads" value="1" id="ad" <?= !empty($old['allow_downloads'] ?? $p['allow_downloads'] ?? 0)?'checked':'' ?>>
      <label class="form-check-label" for="ad">Downloads</label>
    </div>
    <div class="col-md-3 form-check">
      <input class="form-check-input" type="checkbox" name="is_featured" value="1" id="fe" <?= !empty($old['is_featured'] ?? $p['is_featured'] ?? 0)?'checked':'' ?>>
      <label class="form-check-label" for="fe">Featured</label>
    </div>
    <div class="col-md-3">
      <label class="form-label">Status</label>
      <select class="form-select" name="status">
        <option value="active" <?= ($old['status'] ?? $p['status'] ?? 'active')==='active'?'selected':'' ?>>active</option>
        <option value="inactive" <?= ($old['status'] ?? $p['status'] ?? '')==='inactive'?'selected':'' ?>>inactive</option>
      </select>
    </div>
  </div>
  <div class="card-footer d-flex gap-2">
    <button class="btn btn-primary">Save plan</button>
    <a class="btn btn-outline-secondary" href="<?= e(url('admin/plans')) ?>">Cancel</a>
  </div>
</form>
<script>
(function(){
  const form = document.querySelector('form.card');
  form.addEventListener('submit', function(){
    const lines = document.getElementById('featuresText').value.split(/\r?\n/);
    const box = document.getElementById('featuresHidden');
    box.innerHTML = '';
    lines.forEach(function(l){
      l = l.trim(); if(!l) return;
      const i = document.createElement('input');
      i.type = 'hidden'; i.name = 'features[]'; i.value = l;
      box.appendChild(i);
    });
  });
  function toggle(){
    const t = document.getElementById('accessType').value;
    document.getElementById('limitWrap').style.display = t==='limited' ? '' : 'none';
    document.getElementById('coursesWrap').style.display = t==='selected' ? '' : 'none';
  }
  document.getElementById('accessType').addEventListener('change', toggle);
  toggle();
})();
</script>
