<?php /** needs $page, $pages, $total, $perPage */ ?>
<div class="d-flex justify-content-between align-items-center mt-3">
  <div class="text-muted small"><?= (int)$total ?> record<?= $total == 1 ? '' : 's' ?></div>
  <?php if ($pages > 1): ?>
  <nav aria-label="Pagination"><ul class="pagination pagination-sm mb-0">
    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= e(query_url(['page' => $page - 1])) ?>">Prev</a></li>
    <?php for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++): ?>
      <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="<?= e(query_url(['page' => $i])) ?>"><?= $i ?></a></li>
    <?php endfor; ?>
    <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>"><a class="page-link" href="<?= e(query_url(['page' => $page + 1])) ?>">Next</a></li>
  </ul></nav>
  <?php endif; ?>
</div>
