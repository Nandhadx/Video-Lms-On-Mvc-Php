<?php
$publicPath = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
$publicBase = trim(BASE_PATH, '/');
if ($publicBase !== '' && str_starts_with($publicPath, $publicBase)) {
  $publicPath = trim(substr($publicPath, strlen($publicBase)), '/');
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="<?= e($robots ?? 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1') ?>">
  <meta property="og:type" content="<?= e($og_type ?? 'website') ?>">
  <meta property="og:site_name" content="<?= e(config('app', 'name')) ?>">
  <meta property="og:title" content="<?= e($title ?? config('app', 'name')) ?>">
  <meta property="og:description" content="<?= e($meta_description ?? '') ?>">
  <meta property="og:url" content="<?= e($canonical_url ?? canonical_url()) ?>">
  <?php if (!empty($og_image)): ?><meta property="og:image" content="<?= e($og_image) ?>"><?php endif; ?>
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= e($title ?? config('app', 'name')) ?>">
  <meta name="twitter:description" content="<?= e($meta_description ?? '') ?>">
  <?php if (!empty($og_image)): ?><meta name="twitter:image" content="<?= e($og_image) ?>"><?php endif; ?>
  <link rel="canonical" href="<?= e($canonical_url ?? canonical_url()) ?>">
  <?php if (!empty($meta_description)): ?><meta name="description" content="<?= e($meta_description) ?>"><?php endif; ?>
  <title><?= e($title ?? config('app', 'name')) ?> · <?= e(config('app', 'name')) ?></title>
  <link href="https://bootswatch.com/5/sketchy/bootstrap.min.css" rel="stylesheet">
  <?php if ($publicPath === ''): ?><link href="https://cdn.jsdelivr.net/npm/swiper@11.2.10/swiper-bundle.min.css" rel="stylesheet"><?php endif; ?>
  <?php if (!empty($videojs)): ?><link href="https://vjs.zencdn.net/8.23.4/video-js.css" rel="stylesheet"><?php endif; ?>
  <link href="<?= e(asset('css/app.css')) ?>" rel="stylesheet">
</head>
<body class="d-flex flex-column min-vh-100">
<a class="visually-hidden-focusable position-fixed top-0 start-0 m-2 p-2 bg-body border" href="#main-content">Skip to main content</a>
<?php
$publicCategories = Core\Database::fetchAll(
  "SELECT cc.id, cc.name, COUNT(c.id) AS course_count
   FROM course_categories cc
   LEFT JOIN courses c ON c.category_id=cc.id
     AND c.deleted_at IS NULL
     AND c.publish_status='published'
     AND c.approval_status='approved'
   WHERE cc.status='active' AND cc.deleted_at IS NULL
   GROUP BY cc.id, cc.name
   HAVING COUNT(c.id) > 0
   ORDER BY cc.name
   LIMIT 8"
);
?>
<header>
  <nav class="navbar navbar-expand-lg border-bottom" aria-label="Primary navigation">
    <div class="container">
      <a class="navbar-brand" href="<?= e(url('/')) ?>"><?= e(config('app', 'name')) ?></a>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#publicNavigation" aria-controls="publicNavigation" aria-expanded="false" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
      </button>
      <div class="collapse navbar-collapse" id="publicNavigation">
        <ul class="navbar-nav me-auto mb-2 mb-lg-0">
          <li class="nav-item">
            <a class="nav-link <?= $publicPath === '' ? 'active' : '' ?>" href="<?= e(url('/')) ?>">Home</a>
          </li>
          <li class="nav-item">
            <a class="nav-link <?= $publicPath === 'courses' || str_starts_with($publicPath, 'courses/') ? 'active' : '' ?>" href="<?= e(url('courses')) ?>">Courses</a>
          </li>
          <li class="nav-item">
            <a class="nav-link <?= $publicPath === 'wishlist' ? 'active' : '' ?>" href="<?= e(url('wishlist')) ?>">Wishlist</a>
          </li>
          <?php if ($publicCategories): ?>
          <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Categories</a>
            <ul class="dropdown-menu">
              <?php foreach ($publicCategories as $category): ?>
                <li><a class="dropdown-item" href="<?= e(url('courses?category=' . (int)$category['id'])) ?>"><?= e($category['name']) ?> <span class="text-body-secondary">(<?= (int)$category['course_count'] ?>)</span></a></li>
              <?php endforeach; ?>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item" href="<?= e(url('courses')) ?>">All courses</a></li>
            </ul>
          </li>
          <?php endif; ?>
          <li class="nav-item"><a class="nav-link <?= $publicPath === 'pricing' ? 'active' : '' ?>" href="<?= e(url('pricing')) ?>">Pricing</a></li>
          <li class="nav-item"><a class="nav-link <?= $publicPath === 'verify-certificate' ? 'active' : '' ?>" href="<?= e(url('verify-certificate')) ?>">Verify certificate</a></li>
          <li class="nav-item"><a class="nav-link <?= $publicPath === 'contact' ? 'active' : '' ?>" href="<?= e(url('contact')) ?>">Contact</a></li>
        </ul>
        <div class="d-flex flex-column flex-lg-row gap-2">
          <?php if (auth_user()): ?>
            <a class="btn btn-outline-primary" href="<?= e(url(dashboard_path_for(auth_user()['role']))) ?>">Dashboard</a>
          <?php else: ?>
            <a class="btn btn-outline-primary" href="<?= e(url('login')) ?>">Log in</a>
            <a class="btn btn-primary" href="<?= e(url('register')) ?>">Sign up</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </nav>
</header>
<?php
$breadcrumbLabels = [
  'courses' => 'Courses',
  'wishlist' => 'My wishlist',
  'pricing' => 'Pricing',
  'verify-certificate' => 'Verify certificate',
  'contact' => 'Contact',
];
$breadcrumbLabel = $breadcrumbLabels[$publicPath] ?? ($title ?? 'Page');
if (str_starts_with($publicPath, 'courses/')) {
  $breadcrumbLabel = $title ?? 'Course';
}
?>
<?php if ($publicPath !== ''): ?>
  <div class="container py-3">
    <nav aria-label="Breadcrumb">
      <ol class="breadcrumb mb-0">
        <li class="breadcrumb-item"><a href="<?= e(url('/')) ?>">Home</a></li>
        <?php if (str_starts_with($publicPath, 'courses/')): ?><li class="breadcrumb-item"><a href="<?= e(url('courses')) ?>">Courses</a></li><?php endif; ?>
        <li class="breadcrumb-item active" aria-current="page"><?= e($breadcrumbLabel) ?></li>
      </ol>
    </nav>
  </div>
<?php endif; ?>
<main id="main-content" class="flex-grow-1">
  <?php require ROOT_PATH . '/views/components/flash.php'; ?>
  <?= $content ?>
</main>
<footer class="border-top mt-5 py-4">
  <div class="container">
    <div class="row g-3">
      <div class="col-md-6">
        <a class="navbar-brand" href="<?= e(url('/')) ?>"><?= e(config('app', 'name')) ?></a>
        <p class="mb-0">Interactive video learning with lessons, assessments, progress tracking, and certificates.</p>
      </div>
      <div class="col-md-3">
        <h2 class="h6">Explore</h2>
        <ul class="list-unstyled mb-0">
          <li><a href="<?= e(url('/')) ?>">Home</a></li>
          <li><a href="<?= e(url('courses')) ?>">Courses</a></li>
          <li><a href="<?= e(url('wishlist')) ?>">Wishlist</a></li>
          <li><a href="<?= e(url('pricing')) ?>">Pricing</a></li>
        </ul>
      </div>
      <div class="col-md-3">
        <h2 class="h6">Support</h2>
        <ul class="list-unstyled mb-0">
          <li><a href="<?= e(url('verify-certificate')) ?>">Verify certificate</a></li>
          <li><a href="<?= e(url('contact')) ?>">Contact</a></li>
        </ul>
      </div>
    </div>
    <div class="d-flex flex-wrap justify-content-between gap-2 border-top mt-3 pt-3">
      <span>&copy; <?= date('Y') ?> <?= e(config('app', 'name')) ?>.</span>
    </div>
  </div>
</footer>
<?php if (!empty($structured_data)): ?>
<script type="application/ld+json"><?= json_encode($structured_data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<?php if (!empty($videojs)): ?>
<script src="https://vjs.zencdn.net/8.23.4/video.min.js"></script>
<script src="<?= e(asset('js/videojs-init.js')) ?>"></script>
<?php endif; ?>
<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script>
<?php if ($publicPath === ''): ?>
<script src="https://cdn.jsdelivr.net/npm/swiper@11.2.10/swiper-bundle.min.js"></script>
<?php $homeSwipers = 'js/home-swipers.js'; ?>
<script src="<?= e(asset($homeSwipers . '?v=' . filemtime(ROOT_PATH . '/public/assets/' . $homeSwipers))) ?>"></script>
<script src="https://cdn.jsdelivr.net/npm/gsap@3.13.0/dist/gsap.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/gsap@3.13.0/dist/ScrollTrigger.min.js"></script>
<?php $homeAnimations = 'js/home-animations.js'; ?>
<script src="<?= e(asset($homeAnimations . '?v=' . filemtime(ROOT_PATH . '/public/assets/' . $homeAnimations))) ?>"></script>
<?php endif; ?>
<?php $publicLmsScript = 'js/public-lms.js'; ?>
<script src="<?= e(asset($publicLmsScript . '?v=' . filemtime(ROOT_PATH . '/public/assets/' . $publicLmsScript))) ?>"></script>
</body>
</html>
