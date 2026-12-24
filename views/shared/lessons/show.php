<?php use App\Services\TimeFormat; ?>
<div class="page-header"><div><h1 class="page-title"><?= e($l['title']) ?></h1><div class="page-subtitle">Lesson preview and timeline.</div></div>
  <div><a class="btn btn-outline-secondary" href="<?= e(url("$prefix/lessons")) ?>">← Back</a>
  <a class="btn btn-primary" href="<?= e(url("$prefix/lessons/{$l['id']}/edit")) ?>">Edit</a></div></div>
<div class="row g-4">
  <div class="col-lg-8">
    <div class="<?= $player['type'] === 'video' ? 'mb-3' : 'ratio ratio-16x9 bg-dark rounded overflow-hidden mb-3' ?>">
      <?php if ($player['type'] === 'iframe'): ?><iframe src="<?= e($player['src']) ?>" title="Lesson video" allow="accelerometer; encrypted-media; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
      <?php else: ?>
        <video class="video-js vjs-fluid vjs-16-9 vjs-big-play-centered" playsinline controls
               controlsList="nodownload" disablePictureInPicture preload="metadata">
          <source src="<?= e($player['src']) ?>" type="video/mp4">
          Your browser does not support HTML video.
        </video>
      <?php endif; ?>
    </div>
    <p class="text-muted small">Admin preview of the raw video. Timeline questions are enforced in the student learning player.</p>
    <?php if ($l['description']): ?><div class="card shadow-sm mb-3"><div class="card-body"><?= nl2br(e($l['description'])) ?></div></div><?php endif; ?>
    <?php if ($l['learning_notes']): ?><div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">Learning notes</h2><?= nl2br(e($l['learning_notes'])) ?></div></div><?php endif; ?>
    <div class="card shadow-sm"><div class="card-body"><h2 class="h6">Timeline (<?= count($timeline) ?>)</h2>
      <?php if (!$timeline): ?><p class="text-muted mb-0">No questions attached.</p><?php else: ?>
      <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Time</th><th>Question</th><th>Rules</th><th>Active</th></tr></thead><tbody>
      <?php foreach ($timeline as $t): ?><tr>
        <td class="fw-semibold"><?= e(TimeFormat::format((int)$t['timestamp_seconds'])) ?></td>
        <td><?= e(mb_strimwidth($t['question_title'], 0, 70, '…')) ?> <?= $t['question_status'] !== 'published' ? '<span class="badge text-bg-warning">unpublished</span>' : '' ?></td>
        <td class="small"><?= $t['is_mandatory'] ? 'Mandatory' : 'Optional' ?> · <?= $t['allow_retry'] ? ($t['max_attempts'] ? (int)$t['max_attempts'] . ' attempts' : 'unlimited attempts') : 'no retry' ?></td>
        <td><?= $t['is_active'] ? '✓' : '—' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    </div></div>
  </div>
  <div class="col-lg-4"><div class="card shadow-sm"><div class="card-body small">
    <dl class="row mb-0">
      <dt class="col-5">Status</dt><dd class="col-7"><span class="badge text-bg-<?= $l['status']==='published'?'success':'secondary' ?>"><?= e($l['status']) ?></span></dd>
      <dt class="col-5">Provider</dt><dd class="col-7"><?= e(strtoupper($l['video_provider'])) ?></dd>
      <dt class="col-5">Duration</dt><dd class="col-7"><?= e(TimeFormat::format((int)$l['video_duration_seconds'])) ?></dd>
      <dt class="col-5">Level</dt><dd class="col-7"><?= e(ucfirst($l['level'])) ?></dd>
      <dt class="col-5">Category</dt><dd class="col-7"><?= e($category ?? '—') ?></dd>
      <dt class="col-5">Free preview</dt><dd class="col-7"><?= $l['is_free_preview'] ? 'Yes' : 'No' ?></dd>
      <dt class="col-5">Watch to complete</dt><dd class="col-7"><?= (int)$l['min_watch_percent'] ?>%</dd>
      <dt class="col-5">Used in</dt><dd class="col-7"><?= $courses ? e(implode(', ', array_column($courses, 'title'))) : 'No courses' ?></dd>
    </dl></div></div></div>
</div>
