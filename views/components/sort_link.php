<?php /** usage: $sortKey, $sortLabel */
$cur = $_GET['sort'] ?? ''; $dir = strtolower($_GET['dir'] ?? 'desc'); $next = ($cur === $sortKey && $dir === 'asc') ? 'desc' : 'asc'; ?>
<a class="text-decoration-none text-body" href="<?= e(query_url(['sort' => $sortKey, 'dir' => $next, 'page' => null])) ?>"><?= e($sortLabel) ?><?= $cur === $sortKey ? ($dir === 'asc' ? ' ▲' : ' ▼') : '' ?></a>
