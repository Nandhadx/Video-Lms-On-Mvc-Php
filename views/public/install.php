<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($title) ?></title>
  <link href="https://bootswatch.com/5/sketchy/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<main class="container py-4 py-md-5">
  <div class="row justify-content-center">
    <div class="col-lg-8 col-xl-7">
      <header class="mb-4">
        <a class="navbar-brand" href="<?= e(url('/')) ?>"><?= e(config('app', 'name')) ?></a>
        <h1 class="h2 mt-3 mb-1">First-time setup</h1>
        <p class="text-body-secondary mb-0">Connect an empty MySQL database and initialize the LMS.</p>
      </header>

      <?php if ($error): ?>
        <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <?php if ($status === 'installed'): ?>
        <div class="alert alert-success" role="status">
          This database is already installed. The installer will not overwrite existing data.
        </div>
        <a class="btn btn-primary" href="<?= e(url('login')) ?>">Continue to login</a>
      <?php elseif ($status === 'incomplete'): ?>
        <div class="alert alert-warning" role="alert">
          The configured database contains tables but is not fully initialized. To protect existing data, setup is disabled. Configure a new empty database in <code>.env</code>, then reload this page.
        </div>
      <?php else: ?>
        <section class="card">
          <div class="card-body">
            <h2 class="h5">Database connection</h2>
            <p class="small text-body-secondary">The MySQL account needs permission to create a database and tables. Database settings are saved to the private <code>.env</code> file.</p>
            <form method="post" action="<?= e(url('install')) ?>">
              <?= csrf_field() ?>
              <div class="row g-3">
                <div class="col-md-8">
                  <label class="form-label" for="db_host">Database host</label>
                  <input class="form-control" id="db_host" name="db_host" value="<?= e($values['db_host']) ?>" required autocomplete="off">
                </div>
                <div class="col-md-4">
                  <label class="form-label" for="db_port">Port</label>
                  <input class="form-control" id="db_port" name="db_port" type="number" min="1" max="65535" value="<?= e($values['db_port']) ?>" required>
                </div>
                <div class="col-md-6">
                  <label class="form-label" for="db_name">Database name</label>
                  <input class="form-control" id="db_name" name="db_name" value="<?= e($values['db_name']) ?>" pattern="[A-Za-z0-9_]{1,64}" required>
                </div>
                <div class="col-md-6">
                  <label class="form-label" for="db_user">Database username</label>
                  <input class="form-control" id="db_user" name="db_user" value="<?= e($values['db_user']) ?>" required autocomplete="username">
                </div>
                <div class="col-12">
                  <label class="form-label" for="db_pass">Database password</label>
                  <input class="form-control" id="db_pass" name="db_pass" type="password" autocomplete="new-password">
                  <div class="form-text">Leave blank only when the MySQL account has no password or its password is supplied by the server environment.</div>
                </div>
              </div>
              <div class="alert alert-warning small mt-3 mb-3">
                Setup imports the demo catalog and creates the requested six demo accounts. Their shared password is <code>Demo@123</code>; change or remove these demo accounts before exposing a production site.
              </div>
              <button class="btn btn-primary" type="submit">Install Video LMS</button>
            </form>
          </div>
        </section>
      <?php endif; ?>
    </div>
  </div>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
