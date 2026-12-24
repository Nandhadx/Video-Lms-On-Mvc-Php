<?php /** @var array $v @var array $stats */ $chk = fn(string $k) => !empty($v[$k]) ? 'checked' : ''; ?>
<div class="page-header"><div><h1 class="page-title">Security &amp; Face Verification</h1>
  <div class="page-subtitle">Platform-wide controls. Each course still decides for itself whether face verification is used.</div></div>
  <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="<?= e(url('admin/security/face-diagnose')) ?>">Diagnostics</a><a class="btn btn-outline-primary" href="<?= e(url('admin/security/face-logs')) ?>">View verification logs</a></div></div>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card shadow-sm"><div class="card-body"><div class="small text-muted">Courses using face verification</div><div class="h3 mb-0"><?= (int)$stats['enabled_courses'] ?></div></div></div></div>
  <div class="col-md-4"><div class="card shadow-sm"><div class="card-body"><div class="small text-muted">Registered reference faces</div><div class="h3 mb-0"><?= (int)$stats['profiles'] ?></div></div></div></div>
  <div class="col-md-4"><div class="card shadow-sm"><div class="card-body"><div class="small text-muted">Results awaiting manual review</div><div class="h3 mb-0"><?= (int)$stats['pending_reviews'] ?></div></div></div></div>
</div>
<form method="post" action="<?= e(url('admin/security/face-settings')) ?>" class="card shadow-sm"><?= csrf_field() ?>
  <div class="card-body">
    <div class="alert alert-info small">
      <strong>How global and course settings combine.</strong> The master switch below is the only global setting that can turn the feature off everywhere.
      A course is checked only when the master switch is on <em>and</em> the course has enabled it. Global thresholds and intervals are used only where a course leaves them unset; they never overwrite a value a course has set.
    </div>
    <div class="row g-3">
      <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="g_en" name="face_global_enabled" value="1" <?= $chk('enabled') ?>><label class="form-check-label fw-semibold" for="g_en">Enable face verification platform-wide (master switch)</label></div></div>
      <div class="col-md-4"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="g_cam" name="face_camera_enabled" value="1" <?= $chk('camera') ?>><label class="form-check-label" for="g_cam">Camera verification</label></div></div>
      <div class="col-md-4"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="g_match" name="face_matching_enabled" value="1" <?= $chk('matching') ?>><label class="form-check-label" for="g_match">Face matching</label></div></div>
      <div class="col-md-4"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="g_per" name="face_periodic_enabled" value="1" <?= $chk('periodic') ?>><label class="form-check-label" for="g_per">Periodic verification</label></div></div>
      <div class="col-md-3"><label class="form-label" for="g_int">Default interval (minutes)</label><input class="form-control" type="number" min="1" max="120" id="g_int" name="face_default_interval_minutes" value="<?= (int)$v['interval'] ?>"></div>
      <div class="col-md-3"><label class="form-label" for="g_thr">Match threshold (0.30–0.80)</label><input class="form-control" id="g_thr" name="face_match_threshold" inputmode="decimal" value="<?= e(number_format((float)$v['threshold'], 2, '.', '')) ?>"><div class="form-text">Lower is stricter. 0.50 is a cautious default; 0.60 is the library's usual value.</div></div>
      <div class="col-md-3"><label class="form-label" for="g_att">Maximum attempts</label><input class="form-control" type="number" min="1" max="10" id="g_att" name="face_max_attempts" value="<?= (int)$v['max_attempts'] ?>"></div>
      <div class="col-md-3"><label class="form-label" for="g_ttl">Verification session lifetime (min)</label><input class="form-control" type="number" min="2" max="60" id="g_ttl" name="face_session_ttl_minutes" value="<?= (int)$v['session_ttl'] ?>"></div>
      <div class="col-md-3"><label class="form-label" for="g_ret">Reference face retention (days, 0 = until deleted)</label><input class="form-control" type="number" min="0" max="3650" id="g_ret" name="face_retention_days" value="<?= (int)$v['retention_days'] ?>"></div>
      <div class="col-md-3"><label class="form-label" for="g_lret">Log retention (days, 0 = keep)</label><input class="form-control" type="number" min="0" max="3650" id="g_lret" name="face_log_retention_days" value="<?= (int)$v['log_retention'] ?>"></div>
      <div class="col-md-6"><label class="form-label" for="g_contact">Alternative verification contact (shown to students)</label><input class="form-control" id="g_contact" name="face_manual_review_contact" maxlength="190" value="<?= e($v['review_contact']) ?>" placeholder="e.g. support@yourschool.edu"><div class="form-text">Students who cannot use a camera or do not consent are pointed here for manual identity verification.</div></div>
      <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="g_snap" name="face_store_snapshots" value="1" <?= $chk('store_snapshots') ?> disabled><label class="form-check-label text-muted" for="g_snap">Store verification snapshots (not implemented: no images are kept, only descriptors and results)</label></div></div>
    </div>
    <hr>
    <p class="small text-muted mb-0">Face matching here is software-based and runs in the browser to produce a descriptor; the server performs the comparison. It does not include liveness detection, so a photo or video of the student may pass, and it cannot stop virtual cameras or screen sharing. Treat results and browser signals as indicators for human review. Run <code>FaceService::purgeExpired()</code> from a daily cron job to apply the retention periods.</p>
  </div>
  <div class="card-footer"><button class="btn btn-primary">Save security settings</button></div>
</form>
