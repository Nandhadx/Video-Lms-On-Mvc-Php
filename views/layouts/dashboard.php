<?php $u = auth_user(); $role = $u['role']; ?>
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
  <?php if (!empty($select2)): ?><link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet"><?php endif; ?>
  <link href="<?= e(asset('css/app.css') . '?v=' . filemtime(ROOT_PATH . '/public/assets/css/app.css')) ?>" rel="stylesheet">
  <link rel="manifest" href="<?= e(url('manifest.webmanifest')) ?>">
  <link rel="apple-touch-icon" href="<?= e(asset('images/icon-192.png')) ?>">
  <meta name="app-base" content="<?= e(BASE_PATH) ?>">
  <meta name="user-id" content="<?= (int)$u['id'] ?>">
</head>
<body>
<a class="visually-hidden-focusable position-fixed top-0 start-0 m-2 p-2 bg-body border" href="#main-content">Skip to main content</a>
<div class="d-flex" id="app-shell">
  <aside class="sidebar offcanvas-lg offcanvas-start border-end" tabindex="-1" id="dashboardSidebar" aria-labelledby="dashboardSidebarLabel">
    <div class="offcanvas-header d-lg-none border-bottom">
      <span class="h5 mb-0" id="dashboardSidebarLabel"><?= e(config('app', 'name')) ?></span>
      <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#dashboardSidebar" aria-label="Close navigation"></button>
    </div>
    <a class="sidebar-brand fw-semibold d-none d-lg-flex" href="<?= e(url(dashboard_path_for($role))) ?>">
      <span class="sidebar-brand-mark" aria-hidden="true">V</span>
      <span><?= e(config('app', 'name')) ?></span>
    </a>
    <?php require ROOT_PATH . '/views/components/sidebar.php'; ?>
  </aside>
  <div class="app-main">
    <header class="navbar border-bottom app-topbar">
      <div class="container-fluid flex-nowrap gap-2 px-3 px-lg-4">
        <button class="btn btn-outline-secondary d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#dashboardSidebar" aria-controls="dashboardSidebar" aria-label="Open navigation">
          <span class="navbar-toggler-icon"></span>
        </button>
        <div class="me-auto">
          <nav aria-label="Breadcrumb"><ol class="breadcrumb mb-0"><li class="breadcrumb-item active topbar-title" aria-current="page"><?= e($title ?? '') ?></li></ol></nav>
        </div>
        <div class="topbar-actions">
          <?php require ROOT_PATH . '/views/components/notifications.php'; ?>
          <a class="d-flex align-items-center gap-2 text-decoration-none text-body" href="<?= e(url($role . '/profile')) ?>" aria-label="Profile and settings">
            <?php if (!empty($u['profile_image'])): ?>
              <img class="topbar-avatar d-none d-sm-block object-fit-cover" src="<?= e(url('media/' . $u['profile_image'])) ?>" alt="" width="36" height="36">
            <?php else: ?>
              <span class="topbar-avatar d-none d-sm-grid"><?= e(strtoupper(substr($u['first_name'], 0, 1) . substr($u['last_name'], 0, 1))) ?></span>
            <?php endif; ?>
            <span class="d-sm-none small">Profile</span>
            <span class="topbar-user d-none d-md-block">
              <span class="small fw-bold d-block"><?= e($u['first_name'] . ' ' . $u['last_name']) ?></span>
              <span class="small text-body-secondary"><?= e(ucfirst($role)) ?></span>
            </span>
          </a>
          <form method="post" action="<?= e(url('logout')) ?>">
            <?= csrf_field() ?><button class="btn btn-outline-secondary" type="submit" title="Log out" aria-label="Log out"><i data-lucide="log-out" style="width:18px"></i></button>
          </form>
        </div>
      </div>
    </header>
    <main id="main-content" class="app-content">
      <?php require ROOT_PATH . '/views/components/flash.php'; ?>
      <?= $content ?>
    </main>
    <footer class="app-footer">
      <div class="container-fluid d-flex flex-wrap justify-content-between gap-2 px-4 py-3">
        <span>&copy; <?= date('Y') ?> <?= e(config('app', 'name')) ?></span>
        <a href="<?= e(url('/')) ?>">View public website</a>
      </div>
    </footer>
  </div>
</div>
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
<?php if (!empty($videojs)): ?>
<script src="https://vjs.zencdn.net/8.23.4/video.min.js"></script>
<script src="<?= e(asset('js/videojs-init.js')) ?>"></script>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
<?php if (!empty($select2)): ?><script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script><?php endif; ?>
<?php if (!empty($chartjs)): ?><script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script><?php endif; ?>
<script src="<?= e(asset('js/password-strength.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<script src="<?= e(asset('js/push.js')) ?>"></script>
<?php foreach (($scripts ?? []) as $js): ?><script src="<?= e(asset($js)) ?>"></script><?php endforeach; ?>
</body>
</html>
