<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex, nofollow, noarchive">
<title>Error <?= e($title) ?></title>
<link href="https://bootswatch.com/5/sketchy/bootstrap.min.css" rel="stylesheet">
<link href="<?= e(asset('css/app.css')) ?>" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center justify-content-center min-vh-100">
  <div class="card text-center p-4" style="max-width:460px">
    <h1 class="display-3 fw-bold"><?= e($title) ?></h1>
    <p class="lead text-muted"><?= e($msg) ?></p>
    <a class="btn btn-primary" href="<?= e(url('/')) ?>">Back to home</a>
  </div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
