<div class="certificate-sheet border border-3 p-5 text-center" style="max-width:800px;margin:0 auto">
  <div class="text-uppercase text-muted small letter-spacing">Certificate of completion</div>
  <h1 class="display-6 my-3"><?= e(config('app', 'name')) ?></h1>
  <p class="lead">This certifies that</p>
  <p class="fs-3 fw-bold"><?= e($cert['student_name'] ?: $cert['email']) ?></p>
  <p>has successfully completed</p>
  <p class="fs-4 fw-semibold"><?= e($cert['course_title']) ?></p>
  <p class="text-muted small mt-4">Certificate no. <?= e($cert['certificate_no']) ?></p>
  <p class="text-muted small">Issued <?= e(date('F j, Y', strtotime($cert['issued_at']))) ?></p>
  <hr>
  <p class="small mb-0">Verify at <?= e(url('verify-certificate')) ?>?no=<?= e(urlencode($cert['certificate_no'])) ?></p>
</div>
<div class="certificate-actions" aria-label="Certificate actions">
  <button class="btn btn-outline-primary" type="button" onclick="window.print()" aria-label="Print certificate">
    <i data-lucide="printer" style="width:17px"></i>
    <span>Print certificate</span>
  </button>
  <a class="btn btn-outline-secondary" href="<?= e(url('student/certificates')) ?>">
    <i data-lucide="arrow-left" style="width:17px"></i>
    <span>Back to certificates</span>
  </a>
</div>
