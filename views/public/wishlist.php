<section class="container py-4 py-lg-5" data-wishlist-page
         data-wishlist-endpoint="<?= e(url('api/wishlist/courses')) ?>">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div>
      <p class="text-body-secondary mb-1">Saved for later</p>
      <h1 class="mb-1">My wishlist</h1>
      <p class="text-body-secondary mb-0">Your saved courses are stored on this device.</p>
    </div>
    <a class="btn btn-outline-primary" href="<?= e(url('courses')) ?>">Browse courses</a>
  </div>

  <p class="small text-body-secondary" data-wishlist-count aria-live="polite"></p>
  <div class="alert alert-info" data-wishlist-loading role="status">Loading your saved courses…</div>
  <div class="alert alert-danger d-none" data-wishlist-error role="alert"></div>
  <div class="alert alert-success d-none" data-wishlist-feedback role="status" aria-live="polite"></div>
  <div class="alert alert-info d-none" data-wishlist-empty>
    <h2 class="h5">Your wishlist is empty</h2>
    <p>Save courses you want to explore later and they will appear here.</p>
    <a class="btn btn-primary" href="<?= e(url('courses')) ?>">Explore courses</a>
  </div>
  <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3" data-wishlist-items></div>
</section>
