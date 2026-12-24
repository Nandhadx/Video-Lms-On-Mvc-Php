<section class="container py-4">
  <div class="mb-4">
    <h1>Courses</h1>
    <p class="lead mb-0">Search and filter the catalog to find your next course.</p>
  </div>
  <div class="row g-4">
    <aside class="col-lg-3 offcanvas-lg offcanvas-start" tabindex="-1" id="courseFilters" aria-labelledby="courseFiltersLabel">
      <div class="offcanvas-header d-lg-none border-bottom">
        <h2 class="h5 mb-0" id="courseFiltersLabel">Course filters</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#courseFilters" aria-label="Close filters"></button>
      </div>
      <div class="offcanvas-body p-0">
        <form method="get" action="<?= e(url('courses')) ?>" class="card">
          <div class="card-header d-flex justify-content-between align-items-center">
            <h2 class="h5 mb-0">Filters</h2>
            <a href="<?= e(url('courses')) ?>">Clear</a>
          </div>
          <div class="card-body">
            <div class="mb-3">
              <label class="form-label" for="course-search">Search courses</label>
              <input class="form-control" id="course-search" name="q" value="<?= e($filters['q']) ?>" placeholder="Name or keyword">
            </div>
            <fieldset class="mb-3">
              <legend class="h6">Category</legend>
              <div class="form-check">
                <input class="form-check-input" id="category-all" type="radio" name="category" value="0" <?= !$filters['category'] ? 'checked' : '' ?>>
                <label class="form-check-label" for="category-all">All categories</label>
              </div>
              <?php foreach ($categories as $cat): ?>
                <div class="form-check">
                  <input class="form-check-input" id="category-<?= (int)$cat['id'] ?>" type="radio" name="category" value="<?= (int)$cat['id'] ?>" <?= (int)$filters['category'] === (int)$cat['id'] ? 'checked' : '' ?>>
                  <label class="form-check-label" for="category-<?= (int)$cat['id'] ?>"><?= e($cat['name']) ?> <span class="text-body-secondary">(<?= (int)$cat['course_count'] ?>)</span></label>
                </div>
              <?php endforeach; ?>
            </fieldset>
            <fieldset class="mb-3">
              <legend class="h6">Price</legend>
              <?php foreach ([['', 'All prices'], ['free', 'Free'], ['under500', '₹0–₹499'], ['500to999', '₹500–₹999'], ['1000plus', '₹1,000+']] as [$value, $label]): ?>
                <div class="form-check">
                  <input class="form-check-input" id="price-<?= $value === '' ? 'all' : e($value) ?>" type="radio" name="price" value="<?= e($value) ?>" <?= $filters['price'] === $value ? 'checked' : '' ?>>
                  <label class="form-check-label" for="price-<?= $value === '' ? 'all' : e($value) ?>"><?= e($label) ?></label>
                </div>
              <?php endforeach; ?>
            </fieldset>
            <fieldset class="mb-3">
              <legend class="h6">Level</legend>
              <?php foreach ([['', 'All levels'], ['beginner', 'Beginner'], ['intermediate', 'Intermediate'], ['advanced', 'Advanced']] as [$value, $label]): ?>
                <div class="form-check">
                  <input class="form-check-input" id="level-<?= $value === '' ? 'all' : e($value) ?>" type="radio" name="level" value="<?= e($value) ?>" <?= $filters['level'] === $value ? 'checked' : '' ?>>
                  <label class="form-check-label" for="level-<?= $value === '' ? 'all' : e($value) ?>"><?= e($label) ?></label>
                </div>
              <?php endforeach; ?>
            </fieldset>
            <fieldset class="mb-3">
              <legend class="h6">Rating</legend>
              <?php foreach ([['0', 'All ratings'], ['4.5', '4.5 and above'], ['4', '4.0 and above']] as [$value, $label]): ?>
                <div class="form-check">
                  <input class="form-check-input" id="rating-<?= e($value) ?>" type="radio" name="rating" value="<?= e($value) ?>" <?= (float)$filters['rating'] === (float)$value ? 'checked' : '' ?>>
                  <label class="form-check-label" for="rating-<?= e($value) ?>"><?= e($label) ?></label>
                </div>
              <?php endforeach; ?>
            </fieldset>
            <label class="form-label" for="course-sort">Sort by</label>
            <select class="form-select mb-3" id="course-sort" name="sort">
              <?php foreach ([['popular', 'Most popular'], ['latest', 'Latest'], ['rating', 'Highest rated'], ['price_low', 'Price: low to high'], ['price_high', 'Price: high to low']] as [$value, $label]): ?>
                <option value="<?= e($value) ?>" <?= $filters['sort'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
            <button class="btn btn-primary w-100" type="submit">Apply filters</button>
          </div>
        </form>
      </div>
    </aside>

    <div class="col-lg-9">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <p class="mb-0">Showing <strong><?= (int)$total ?></strong> courses</p>
        <button class="btn btn-outline-primary d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#courseFilters" aria-controls="courseFilters">Filters</button>
      </div>
      <?php if ($courses): ?>
        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
          <?php foreach ($courses as $c): ?>
            <?php $img = $c['thumbnail'] ?: $c['featured_image']; ?>
            <div class="col">
              <article class="card h-100">
                <a class="ratio ratio-16x9 bg-body-secondary d-flex align-items-center justify-content-center" href="<?= e(url('courses/' . $c['slug'])) ?>">
                  <?php if ($img): ?><img src="<?= e(url('media/courses/' . basename($img))) ?>" class="object-fit-cover" alt="<?= e($c['title']) ?>" loading="lazy"><?php else: ?><span class="d-flex align-items-center justify-content-center display-5 text-body-secondary" aria-hidden="true"><?= e(strtoupper(substr($c['title'], 0, 1))) ?></span><?php endif; ?>
                </a>
                <div class="card-body d-flex flex-column">
                  <span class="badge text-bg-secondary align-self-start mb-2"><?= e($c['category_name'] ?: 'Course') ?></span>
                  <h2 class="h5"><a class="link-body-emphasis" href="<?= e(url('courses/' . $c['slug'])) ?>"><?= e($c['title']) ?></a></h2>
                  <p class="text-body-secondary"><?= e(mb_strimwidth((string)$c['short_description'], 0, 100, '…')) ?></p>
                  <p class="small mb-2"><?= e($c['instructor_name'] ?: 'Instructor') ?> · <?= number_format((float)$c['average_rating'], 1) ?> ★ (<?= (int)$c['review_count'] ?>)</p>
                  <div class="mt-auto d-flex justify-content-between align-items-center">
                    <span class="small"><?= (int)$c['duration_minutes'] ?> min</span>
                    <strong><?= (int)$c['is_free'] ? 'Free' : money($c['price']) ?></strong>
                  </div>
                  <a class="btn btn-outline-primary mt-3" href="<?= e(url('courses/' . $c['slug'])) ?>">View details</a>
                </div>
              </article>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="alert alert-info" role="status">
          <h2 class="h5">No courses found</h2>
          <p>Try changing your search or filters.</p>
          <a class="btn btn-primary" href="<?= e(url('courses')) ?>">Clear filters</a>
        </div>
      <?php endif; ?>
      <?php if ($pages > 1): ?>
        <?php $base = $_GET; unset($base['page']); ?>
        <nav class="mt-4" aria-label="Course pages">
          <ul class="pagination justify-content-center flex-wrap">
            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= e(url('courses') . '?' . http_build_query(array_merge($base, ['page' => max(1, $page - 1)]))) ?>">Previous</a></li>
            <?php for ($i = 1; $i <= $pages; $i++): ?>
              <li class="page-item <?= $i == $page ? 'active' : '' ?>"><a class="page-link" href="<?= e(url('courses') . '?' . http_build_query(array_merge($base, ['page' => $i]))) ?>" <?= $i == $page ? 'aria-current="page"' : '' ?>><?= $i ?></a></li>
            <?php endfor; ?>
            <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>"><a class="page-link" href="<?= e(url('courses') . '?' . http_build_query(array_merge($base, ['page' => min($pages, $page + 1)]))) ?>">Next</a></li>
          </ul>
        </nav>
      <?php endif; ?>
    </div>
  </div>
</section>
