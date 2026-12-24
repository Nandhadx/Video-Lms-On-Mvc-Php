<?php
use App\Services\UserService;
$isEdit = (bool)$u; $old = $_SESSION['_old'] ?? null; $isInstr = $role === 'instructor';
$val = fn(string $k, string $d = '') => ($isEdit && !$old) ? e($u[$k] ?? $d) : old($k, $d);
$sel = fn($a, $b) => (string)$a === (string)$b ? 'selected' : '';
$soc = $old ? ($old['social'] ?? []) : $socials;
$action = url($isEdit ? "$base/{$u['id']}" : $base);
?>
<div class="d-flex justify-content-between mb-3"><h1 class="h4 mb-0"><?= e($title) ?></h1><a class="btn btn-outline-secondary" href="<?= e(url($base)) ?>">← Back</a></div>
<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" autocomplete="off"><?= csrf_field() ?>
<div class="row g-4">
  <div class="col-lg-8">
    <div class="card shadow-sm mb-3"><div class="card-body"><div class="row g-3">
      <div class="col-md-6"><label class="form-label" for="first_name">First name *</label><input class="form-control" id="first_name" name="first_name" maxlength="100" required value="<?= $val('first_name') ?>"></div>
      <div class="col-md-6"><label class="form-label" for="last_name">Last name *</label><input class="form-control" id="last_name" name="last_name" maxlength="100" required value="<?= $val('last_name') ?>"></div>
      <div class="col-md-6"><label class="form-label" for="email">Email *</label><input class="form-control" type="email" id="email" name="email" maxlength="160" required value="<?= $val('email') ?>"></div>
      <div class="col-md-6"><label class="form-label" for="password">Password <?= $isEdit ? '(leave blank to keep)' : '*' ?></label><input class="form-control" type="password" id="password" name="password" minlength="<?= (int)config('app','password_min_length') ?>" <?= $isEdit ? '' : 'required' ?> autocomplete="new-password" data-password-strength></div>
      <div class="col-md-6"><label class="form-label" for="phone">Phone</label><input class="form-control" id="phone" name="phone" value="<?= $val('phone') ?>"></div>
      <div class="col-md-6"><label class="form-label" for="date_of_birth">Date of birth</label><input class="form-control" type="date" id="date_of_birth" name="date_of_birth" max="<?= date('Y-m-d') ?>" value="<?= $val('date_of_birth') ?>"></div>
      <div class="col-md-12"><label class="form-label" for="qualification">Qualification / class</label><input class="form-control" id="qualification" name="qualification" maxlength="150" value="<?= $val('qualification') ?>"></div>
      <?php if ($isInstr): ?><div class="col-12"><label class="form-label" for="bio">Bio</label><textarea class="form-control" id="bio" name="bio" rows="4"><?= $val('bio') ?></textarea></div><?php endif; ?>
      <div class="col-12"><label class="form-label" for="address">Address</label><textarea class="form-control" id="address" name="address" rows="2"><?= $val('address') ?></textarea></div>
    </div></div></div>

    <div class="card shadow-sm mb-3"><div class="card-body"><h2 class="h6">Social profiles</h2><div class="row g-2">
      <?php foreach (UserService::SOCIAL as $k => $lab): ?><div class="col-md-6"><label class="form-label small mb-0" for="s_<?= $k ?>"><?= e($lab) ?></label>
        <input class="form-control form-control-sm" id="s_<?= $k ?>" name="social[<?= $k ?>]" maxlength="255" placeholder="https://…" value="<?= e($soc[$k] ?? '') ?>"></div><?php endforeach; ?>
    </div></div></div>

    <div class="card shadow-sm"><div class="card-body"><h2 class="h6">Documents</h2>
      <?php if ($docs): ?><ul class="list-group mb-3"><?php foreach ($docs as $d): ?>
        <li class="list-group-item d-flex justify-content-between align-items-center"><a href="<?= e(url('documents/' . $d['id'])) ?>"><?= e($d['title']) ?></a>
          <label class="small"><input type="checkbox" name="remove_documents[]" value="<?= (int)$d['id'] ?>"> remove</label></li><?php endforeach; ?></ul><?php endif; ?>
      <input class="form-control" type="file" name="documents[]" multiple accept=".pdf,.jpg,.jpeg,.png">
      <div class="form-text">PDF, JPG or PNG, up to <?= (int)(config('app','upload_max_bytes')/1048576) ?> MB each, 5 per upload.</div>
    </div></div>
  </div>

  <div class="col-lg-4"><div class="card shadow-sm"><div class="card-body">
    <div class="mb-3"><label class="form-label">Profile image</label>
      <?php if ($isEdit && $u['profile_image']): ?><div class="mb-2"><img src="<?= e(url('media/' . $u['profile_image'])) ?>" height="80" class="rounded border" alt=""> <label class="small ms-2"><input type="checkbox" name="remove_profile_image" value="1"> remove</label></div><?php endif; ?>
      <input class="form-control" type="file" name="profile_image" accept="image/*"></div>
    <?php if ($admin): ?>
      <div class="mb-3"><label class="form-label" for="status">Account status</label><select class="form-select" id="status" name="status">
        <?php $st = $old['status'] ?? ($u['status'] ?? 'active'); foreach (['active','inactive','suspended'] as $x): ?><option value="<?= $x ?>" <?= $sel($st, $x) ?>><?= ucfirst($x) ?></option><?php endforeach; ?></select></div>
      <?php if ($isInstr): ?><div class="mb-3"><label class="form-label" for="approval_status">Approval</label><select class="form-select" id="approval_status" name="approval_status">
        <?php $ap = $old['approval_status'] ?? ($u['approval_status'] ?? (config('app','instructor_auto_approve_admin_created') ? 'approved' : 'pending')); foreach (['approved','pending','rejected'] as $x): ?><option value="<?= $x ?>" <?= $sel($ap, $x) ?>><?= ucfirst($x) ?></option><?php endforeach; ?></select></div><?php endif; ?>
    <?php endif; ?>
    <button class="btn btn-primary w-100"><?= $isEdit ? 'Save changes' : 'Create' ?></button>
  </div></div></div>
</div></form>
