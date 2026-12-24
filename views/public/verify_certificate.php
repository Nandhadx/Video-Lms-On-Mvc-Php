<div class="container py-5" style="max-width:640px">
  <header class="mb-4">
    <span class="badge text-bg-primary mb-2">Certificate verification</span>
    <h1 class="h3 mb-2">Verify certificate</h1>
  </header>
  <p class="text-muted small">Enter the certificate number printed on the award (e.g. VLMS-2026-AB12CD34).</p>
  <form method="post" action="<?= e(url('verify-certificate')) ?>" class="mb-4">
    <?= csrf_field() ?>
    <div class="input-group">
      <input class="form-control" name="no" value="<?= e($query ?? '') ?>" placeholder="Certificate number" required>
      <button class="btn btn-primary">Verify</button>
    </div>
  </form>
  <?php if (!empty($searched)): ?>
    <?php if ($result): ?>
      <div class="alert alert-success">
        <strong>Valid certificate</strong>
        <hr>
        <div><strong><?= e($result['student_name'] ?: $result['email']) ?></strong></div>
        <div>Course: <?= e($result['course_title']) ?></div>
        <div>Number: <?= e($result['certificate_no']) ?></div>
        <div>Issued: <?= e(date('F j, Y', strtotime($result['issued_at']))) ?></div>
      </div>
    <?php else: ?>
      <div class="alert alert-danger">No certificate found for that number.</div>
    <?php endif; ?>
  <?php endif; ?>
</div>
