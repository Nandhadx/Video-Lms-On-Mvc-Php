<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive">
<title><?= e($title ?? '') ?> · <?= e(config('app', 'name')) ?></title>
<link href="https://bootswatch.com/5/sketchy/bootstrap.min.css" rel="stylesheet">
<link href="<?= e(asset('css/app.css')) ?>" rel="stylesheet"></head>
<body class="bg-body d-flex flex-column min-vh-100">
<a class="visually-hidden-focusable position-fixed top-0 start-0 m-2 p-2 bg-light text-body" href="#main-content">Skip to main content</a>
<nav class="navbar navbar-expand border-bottom"><div class="container">
  <a class="navbar-brand fw-bold" href="<?= e(url('/')) ?>"><?= e(config('app', 'name')) ?></a>
  <div class="ms-auto d-flex gap-2 align-items-center">
    <?php if (auth_user()): ?>
      <a class="btn btn-outline-primary btn-sm" href="<?= e(url(dashboard_path_for(auth_user()['role']))) ?>">Dashboard</a>
    <?php else: ?>
      <a class="btn btn-outline-primary btn-sm" href="<?= e(url('login')) ?>">Log in</a>
      <a class="btn btn-primary btn-sm" href="<?= e(url('register')) ?>">Sign up</a>
    <?php endif; ?>
  </div></div></nav>
<?php
$authPath = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
$authBase = trim(BASE_PATH, '/');
if ($authBase !== '' && str_starts_with($authPath, $authBase)) {
  $authPath = trim(substr($authPath, strlen($authBase)), '/');
}
$authLabels = [
  'login' => 'Log in',
  'register' => 'Student registration',
  'register/instructor' => 'Instructor registration',
  'forgot-password' => 'Forgot password',
  'reset-password' => 'Reset password',
];
$authLabel = $authLabels[$authPath] ?? ($title ?? 'Account');
?>
<div class="auth-breadcrumb-bar">
  <div class="container">
    <nav aria-label="Breadcrumb">
      <ol class="breadcrumb mb-0">
        <li class="breadcrumb-item"><a href="<?= e(url('/')) ?>">Home</a></li>
        <li class="breadcrumb-item active" aria-current="page"><?= e($authLabel) ?></li>
      </ol>
    </nav>
  </div>
</div>
<main id="main-content" class="container py-5" style="max-width:<?= isset($role) || ($title ?? '') === 'Log in' ? '520px' : '960px' ?>">
  <?php require ROOT_PATH . '/views/components/flash.php'; ?>
  <?= $content ?>
</main>
<footer class="public-footer auth-footer mt-auto">
  <div class="container">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
      <a class="public-footer-brand" href="<?= e(url('/')) ?>"><?= e(config('app', 'name')) ?></a>
      <div class="d-flex flex-wrap gap-3 small">
        <a href="<?= e(url('courses')) ?>">Courses</a>
        <a href="<?= e(url('pricing')) ?>">Pricing</a>
        <a href="<?= e(url('contact')) ?>">Contact</a>
      </div>
    </div>
  </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
<script src="<?= e(asset('js/password-strength.js')) ?>"></script>
<script>window.lucide && window.lucide.createIcons();</script>
</body></html>
