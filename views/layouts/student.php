<?php $u = auth_user(); ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <meta name="robots" content="noindex, nofollow, noarchive">
  <title><?= e($title ?? '') ?> · <?= e(config('app', 'name')) ?></title>
  <link href="https://bootswatch.com/5/sketchy/bootstrap.min.css" rel="stylesheet">
  <?php if (!empty($videojs)): ?><link href="https://vjs.zencdn.net/8.23.4/video-js.css" rel="stylesheet"><?php endif; ?>
  <link href="<?= e(asset('css/app.css')) ?>" rel="stylesheet">
  <link rel="manifest" href="<?= e(url('manifest.webmanifest')) ?>">
  <link rel="apple-touch-icon" href="<?= e(asset('images/icon-192.png')) ?>">
  <meta name="app-base" content="<?= e(BASE_PATH) ?>">
  <meta name="user-id" content="<?= (int)$u['id'] ?>">
</head>
<body class="d-flex flex-column min-vh-100">
<a class="visually-hidden-focusable position-fixed top-0 start-0 m-2 p-2 bg-body border" href="#main-content">Skip to main content</a>
<header class="student-header">
  <nav class="navbar navbar-expand-lg border-bottom" aria-label="Student navigation">
    <div class="container-xxl">
      <a class="navbar-brand" href="<?= e(url('student/dashboard')) ?>"><?= e(config('app', 'name')) ?></a>
      <div class="d-flex align-items-center gap-2 ms-auto order-lg-last">
        <?php require ROOT_PATH . '/views/components/notifications.php'; ?>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#studentNavigation" aria-controls="studentNavigation" aria-expanded="false" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
      </button>
      </div>
      <div class="collapse navbar-collapse" id="studentNavigation">
        <ul class="navbar-nav me-auto mb-2 mb-lg-0">
          <li class="nav-item"><a class="nav-link" href="<?= e(url('student/dashboard')) ?>">Home</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= e(url('courses')) ?>">Explore Courses</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= e(url('student/courses')) ?>">My Learning</a></li>
          <li class="nav-item"><a class="nav-link" href="<?= e(url('student/certificates')) ?>">My Certificates</a></li>
        </ul>
        <div class="d-flex flex-column flex-lg-row align-items-stretch align-items-lg-center gap-2">

          <div class="dropdown">
            <button class="btn btn-outline-primary dropdown-toggle d-inline-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
              <?php if (!empty($u['profile_image'])): ?>
                <img src="<?= e(url('media/' . $u['profile_image'])) ?>" class="rounded-circle object-fit-cover" width="28" height="28" alt="">
              <?php else: ?>
                <span class="rounded-circle bg-secondary-subtle d-inline-flex align-items-center justify-content-center" style="width:28px;height:28px"><?= e(mb_strtoupper(mb_substr($u['first_name'], 0, 1))) ?></span>
              <?php endif; ?>
              <span>Profile</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
              <li><h6 class="dropdown-header"><?= e($u['first_name'] . ' ' . $u['last_name']) ?></h6></li>
              <li><a class="dropdown-item" href="<?= e(url('student/profile')) ?>">Profile and settings</a></li>
              <li><a class="dropdown-item" href="<?= e(url('student/subscriptions')) ?>">Subscriptions</a></li>
              <li><hr class="dropdown-divider"></li>
              <li>
                <form method="post" action="<?= e(url('logout')) ?>">
                  <?= csrf_field() ?><button class="dropdown-item" type="submit">Log out</button>
                </form>
              </li>
            </ul>
          </div>
        </div>
      </div>
    </div>
  </nav>
</header>
<main id="main-content" class="container-xxl flex-grow-1 py-4">
  <?php require ROOT_PATH . '/views/components/flash.php'; ?>
  <?= $content ?>
</main>
<footer class="student-footer border-top mt-4 py-3">
  <div class="container-xxl d-flex flex-wrap justify-content-between gap-2 text-body-secondary">
    <span>&copy; <?= date('Y') ?> <?= e(config('app', 'name')) ?></span>
    <a href="<?= e(url('/')) ?>">Visit the public website</a>
  </div>
</footer>
<div class="modal fade" id="lmsDialog" tabindex="-1" aria-labelledby="lmsDialogTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title h5" id="lmsDialogTitle"></h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="mb-0" id="lmsDialogMessage"></p>
        <div class="mt-3 d-none" id="lmsDialogInputWrap">
          <label class="form-label" for="lmsDialogInput" id="lmsDialogInputLabel"></label>
          <textarea class="form-control" id="lmsDialogInput" rows="3"></textarea>
          <div class="invalid-feedback" id="lmsDialogInputError"></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" id="lmsDialogCancel">Cancel</button>
        <button type="button" class="btn btn-primary" id="lmsDialogConfirm">Continue</button>
      </div>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('js/password-strength.js')) ?>"></script>
<?php if (!empty($videojs)): ?>
<script src="https://vjs.zencdn.net/8.23.4/video.min.js"></script>
<script src="<?= e(asset('js/videojs-init.js')) ?>"></script>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
<?php if (!empty($chartjs)): ?><script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script><?php endif; ?>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<script src="<?= e(asset('js/push.js')) ?>"></script>
<?php foreach (($scripts ?? []) as $js): ?><script src="<?= e(asset($js)) ?>"></script><?php endforeach; ?>
</body>
</html>
