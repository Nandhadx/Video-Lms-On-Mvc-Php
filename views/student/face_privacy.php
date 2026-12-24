<?php /** @var ?array $profile @var array $settings @var array $faceBootstrap */ ?>
<div class="page-header"><div><h1 class="page-title">Biometric privacy</h1><div class="page-subtitle">Control the face data used for course identity checks.</div></div></div>
<div class="row g-3"><div class="col-lg-7"><div class="card shadow-sm"><div class="card-body">
  <h2 class="h6">Your reference face</h2>
  <?php if ($profile && $profile['consent_status'] === 'granted'): ?>
    <p class="mb-1"><span class="badge text-bg-success">Registered</span> since <?= e($profile['created_at']) ?>, last updated <?= e($profile['updated_at']) ?>.</p>
    <p class="small text-muted"><?= $profile['retention_until'] ? 'Scheduled for automatic deletion on ' . e($profile['retention_until']) . '.' : 'Kept until you delete it.' ?></p>
  <?php else: ?>
    <p class="mb-2"><span class="badge text-bg-secondary">Not registered</span></p>
    <p class="small text-muted">You will be asked to register only if you open a course that requires face verification.</p>
  <?php endif; ?>
  <div class="d-flex flex-wrap gap-2">
    <?php if ($settings['enabled']): ?><button type="button" class="btn btn-outline-primary" id="face-register-btn"><?= $profile ? 'Update reference face' : 'Register reference face' ?></button><?php endif; ?>
    <?php if ($profile): ?>
    <form method="post" action="<?= e(url('student/face/delete')) ?>" onsubmit="return confirm('Delete your reference face and withdraw all consents?');"><?= csrf_field() ?><button class="btn btn-outline-danger">Delete my face data</button></form>
    <?php endif; ?>
  </div>
</div></div></div>
<div class="col-lg-5"><div class="card shadow-sm"><div class="card-body small">
  <h2 class="h6">What we keep</h2>
  <ul class="mb-2"><li>An <strong>encrypted numeric descriptor</strong> of your face (no photo).</li><li>Records of each check: time, course, lesson, result, match score.</li><li>Browser signals such as tab switches, for review by staff.</li></ul>
  <p class="mb-2">Deleting your face data removes the descriptor, withdraws your consents and signs you out of any active verification. Past audit records may be kept for the retention period set by your institution.</p>
  <p class="mb-0">No camera, or you do not agree? <?= $settings['review_contact'] ? 'Contact <strong>' . e($settings['review_contact']) . '</strong> for alternative identity verification.' : 'Ask your instructor or administrator about alternative verification.' ?> A camera problem or an uncertain match is never counted against you on its own.</p>
</div></div></div></div>
<?php include ROOT_PATH . '/views/components/face_modal.php'; ?>
<script>window.LMS_FACE = <?= json_encode($faceBootstrap + ['policy' => ['matching' => true, 'reviewContact' => $settings['review_contact']], 'endpoints' => ['register' => url('student/face/register'), 'consent' => url('student/face/consent'), 'session' => url('student/face/session'), 'verify' => url('student/face/verify'), 'event' => url('student/face/event'), 'privacy' => url('student/privacy/face')]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;</script>
