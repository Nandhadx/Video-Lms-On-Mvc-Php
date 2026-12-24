<?php use App\Services\UserService; $isInstr = $role === 'instructor'; $name = trim($u['first_name'] . ' ' . $u['last_name']);
$badge = ['active'=>'success','inactive'=>'secondary','suspended'=>'danger','pending'=>'warning','approved'=>'success','rejected'=>'danger']; ?>
<div class="d-flex justify-content-between mb-3"><h1 class="h4 mb-0"><?= e($name) ?></h1>
  <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="<?= e(url($base)) ?>">← Back</a>
  <?php if (!empty($canEdit)): ?><a class="btn btn-primary" href="<?= e(url("$base/{$u['id']}/edit")) ?>">Edit</a><?php endif; ?></div></div>
<div class="row g-4">
  <div class="col-lg-4"><div class="card shadow-sm"><div class="card-body text-center">
    <?php if ($u['profile_image']): ?><img src="<?= e(url('media/' . $u['profile_image'])) ?>" width="110" height="110" class="rounded-circle border mb-3 object-fit-cover" alt="">
    <?php else: ?><div class="rounded-circle bg-secondary-subtle d-inline-flex align-items-center justify-content-center mb-3 fs-1" style="width:110px;height:110px"><?= e(mb_strtoupper(mb_substr($u['first_name'], 0, 1))) ?></div><?php endif; ?>
    <div class="mb-2"><span class="badge text-bg-<?= $badge[$u['status']] ?>"><?= e($u['status']) ?></span>
      <?php if ($isInstr): ?><span class="badge text-bg-<?= $badge[$u['approval_status']] ?>"><?= e($u['approval_status']) ?></span><?php endif; ?></div>
    <dl class="row text-start small mb-0">
      <dt class="col-5">Email</dt><dd class="col-7 text-break"><?= e($u['email']) ?></dd>
      <dt class="col-5">Phone</dt><dd class="col-7"><?= e($u['phone'] ?? '—') ?></dd>
      <dt class="col-5">Date of birth</dt><dd class="col-7"><?= e($u['date_of_birth'] ?? '—') ?></dd>
      <dt class="col-5">Qualification</dt><dd class="col-7"><?= e($u['qualification'] ?? '—') ?></dd>
      <dt class="col-5">Registered</dt><dd class="col-7"><?= e(date('d M Y', strtotime($u['created_at']))) ?></dd>
      <dt class="col-5">Last login</dt><dd class="col-7"><?= e($u['last_login_at'] ?? 'Never') ?></dd>
      <dt class="col-5">Address</dt><dd class="col-7"><?= nl2br(e($u['address'] ?? '—')) ?></dd></dl>
    <?php if ($admin && (int)$u['id'] !== $me): ?><hr>
      <div class="d-flex flex-wrap gap-2 justify-content-center">
      <?php if ($isInstr && $u['approval_status'] !== 'approved'): ?><button class="btn btn-sm btn-success js-confirm-post" data-url="<?= e(url("$base/{$u['id']}/review")) ?>" data-fields='{"decision":"approved","return":"show"}' data-title="Approve <?= e($name) ?>?" data-confirm="Approve">Approve</button><?php endif; ?>
      <?php if ($isInstr && $u['approval_status'] !== 'rejected'): ?><button class="btn btn-sm btn-outline-danger js-confirm-post" data-url="<?= e(url("$base/{$u['id']}/review")) ?>" data-fields='{"decision":"rejected","return":"show"}' data-title="Reject <?= e($name) ?>?" data-confirm="Reject">Reject</button><?php endif; ?>
      <?php $to = $u['status'] === 'active' ? 'inactive' : 'active'; ?>
      <button class="btn btn-sm btn-outline-secondary js-confirm-post" data-url="<?= e(url("$base/{$u['id']}/status")) ?>" data-fields='{"status":"<?= $to ?>","return":"show"}' data-title="<?= $to === 'active' ? 'Activate' : 'Deactivate' ?> this account?" data-confirm="Yes"><?= $to === 'active' ? 'Activate' : 'Deactivate' ?></button></div>
    <?php endif; ?>
  </div></div></div>

  <div class="col-lg-8">
    <?php if ($u['bio']): ?><div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">Bio</h2><?= nl2br(e($u['bio'])) ?></div></div><?php endif; ?>
    <?php if ($socials): ?><div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">Social profiles</h2>
      <?php foreach ($socials as $k => $url): ?><a class="btn btn-sm btn-outline-primary me-1 mb-1" rel="noopener noreferrer nofollow" target="_blank" href="<?= e($url) ?>"><?= e(UserService::SOCIAL[$k] ?? $k) ?></a><?php endforeach; ?></div></div><?php endif; ?>
    <?php if ($docs): ?><div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">Documents</h2><ul class="mb-0">
      <?php foreach ($docs as $d): ?><li><a href="<?= e(url('documents/' . $d['id'])) ?>"><?= e($d['title']) ?></a> <span class="text-muted small">(<?= e(round($d['file_size'] / 1024)) ?> KB)</span></li><?php endforeach; ?></ul></div></div><?php endif; ?>

    <?php if ($isInstr): ?>
      <div class="card shadow-sm"><div class="card-body"><h2 class="h6">Courses (<?= count($courses) ?>) · <?= (int)$studentCount ?> student(s)</h2>
        <?php if (!$courses): ?><p class="text-muted mb-0">No courses yet.</p><?php else: ?><ul class="mb-0"><?php foreach ($courses as $c): ?>
          <li><?= e($c['title']) ?> <span class="badge text-bg-secondary"><?= e($c['approval_status']) ?></span> <span class="badge text-bg-<?= $c['publish_status'] === 'published' ? 'success' : 'secondary' ?>"><?= e($c['publish_status']) ?></span></li><?php endforeach; ?></ul><?php endif; ?></div></div>
    <?php else: ?>
      <div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">Enrollment history & progress</h2>
        <?php if (!$enrollments): ?><p class="text-muted mb-0">Not enrolled in any course.</p><?php else: ?>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Course</th><th>Source</th><th>Enrolled</th><th style="width:30%">Progress</th></tr></thead><tbody>
        <?php foreach ($enrollments as $e): ?><tr><td><?= e($e['title']) ?></td><td><?= e($e['source']) ?></td><td><?= e(date('d M Y', strtotime($e['enrolled_at']))) ?></td>
          <td><div class="progress" style="height:14px"><div class="progress-bar" style="width:<?= (float)$e['progress'] ?>%"><?= (int)$e['progress'] ?>%</div></div></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div></div>
      <div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">Subscription plans</h2>
        <?php if (!$subscriptions): ?><p class="text-muted mb-0">No plans.</p><?php else: ?><ul class="mb-0"><?php foreach ($subscriptions as $s): ?><li><?= e($s['name']) ?> — <?= e(date('d M Y', strtotime($s['starts_at']))) ?> to <?= e(date('d M Y', strtotime($s['expires_at']))) ?> <span class="badge text-bg-secondary"><?= e($s['status']) ?></span></li><?php endforeach; ?></ul><?php endif; ?></div></div>
      <div class="card shadow-sm"><div class="card-body"><h2 class="h6">Certificates</h2>
        <?php if (!$certificates): ?><p class="text-muted mb-0">None earned yet.</p><?php else: ?><ul class="mb-0"><?php foreach ($certificates as $c): ?><li><?= e($c['title']) ?> — <?= e($c['certificate_no']) ?></li><?php endforeach; ?></ul><?php endif; ?></div></div>
    <?php endif; ?>
  </div>
</div>
