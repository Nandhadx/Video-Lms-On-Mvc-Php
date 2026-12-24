<?php
$hasOld = isset($_SESSION['_old']);
$val = fn(string $key, string $default = '') => $hasOld ? old($key, $default) : e($u[$key] ?? $default);
$socialValue = fn(string $platform) => e($_SESSION['_old']['social'][$platform] ?? $socials[$platform] ?? '');
$initial = mb_strtoupper(mb_substr((string)($u['first_name'] ?? ''), 0, 1));
?>
<div class="page-header">
  <div>
    <h1 class="page-title"><?= e($title) ?></h1>
    <div class="page-subtitle">Update your personal details, profile photo, and account password.</div>
  </div>
  <span class="badge text-bg-secondary"><?= e(ucfirst($u['role'])) ?> account</span>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <form method="post" action="<?= e(url($profilePath)) ?>" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <section class="card shadow-sm mb-3" aria-labelledby="profile-details-heading">
        <div class="card-body">
          <h2 class="h5 mb-3" id="profile-details-heading">Personal details</h2>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label" for="first_name">First name <span class="text-danger">*</span></label>
              <input class="form-control" id="first_name" name="first_name" maxlength="100" required autocomplete="given-name" value="<?= $val('first_name') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="last_name">Last name <span class="text-danger">*</span></label>
              <input class="form-control" id="last_name" name="last_name" maxlength="100" required autocomplete="family-name" value="<?= $val('last_name') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="email">Sign-in email</label>
              <input class="form-control" id="email" type="email" value="<?= e($u['email']) ?>" readonly>
              <div class="form-text">Contact support to change your sign-in email.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="phone">Phone</label>
              <input class="form-control" id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="20" value="<?= $val('phone') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="date_of_birth">Date of birth</label>
              <input class="form-control" id="date_of_birth" name="date_of_birth" type="date" min="1900-01-01" max="<?= date('Y-m-d') ?>" value="<?= $val('date_of_birth') ?>">
              <div class="form-text">Only you and authorized learning staff can see this date.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="qualification">Qualification / class</label>
              <input class="form-control" id="qualification" name="qualification" maxlength="150" value="<?= $val('qualification') ?>">
            </div>
            <div class="col-12">
              <label class="form-label" for="address">Address</label>
              <textarea class="form-control" id="address" name="address" rows="2" maxlength="500" autocomplete="street-address"><?= $val('address') ?></textarea>
            </div>
            <div class="col-12">
              <label class="form-label" for="bio">About you</label>
              <textarea class="form-control" id="bio" name="bio" rows="4" maxlength="5000" aria-describedby="bio-help"><?= $val('bio') ?></textarea>
              <div class="form-text" id="bio-help">Share a short introduction (up to 5,000 characters).</div>
            </div>
          </div>
        </div>
      </section>

      <section class="card shadow-sm mb-3" aria-labelledby="profile-photo-heading">
        <div class="card-body">
          <h2 class="h5 mb-3" id="profile-photo-heading">Profile photo</h2>
          <div class="profile-image-actions d-flex flex-wrap align-items-center gap-3 mb-3">
            <?php if (!empty($u['profile_image'])): ?>
              <img src="<?= e(url('media/' . $u['profile_image'])) ?>" class="profile-image-preview img-thumbnail" alt="Current profile photo">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" id="remove_profile_image" name="remove_profile_image" value="1" <?= !empty($_SESSION['_old']['remove_profile_image']) ? 'checked' : '' ?>>
                <label class="form-check-label" for="remove_profile_image">Remove current photo</label>
              </div>
            <?php else: ?>
              <div class="profile-image-placeholder rounded-circle bg-secondary-subtle d-flex align-items-center justify-content-center" role="img" aria-label="No profile photo"><?= e($initial ?: '?') ?></div>
              <span class="text-body-secondary">No profile photo uploaded yet.</span>
            <?php endif; ?>
          </div>
          <label class="form-label" for="profile_image"><?= !empty($u['profile_image']) ? 'Choose a new photo' : 'Upload a photo' ?></label>
          <input class="form-control" id="profile_image" type="file" name="profile_image" accept="image/jpeg,image/png,image/webp,image/gif">
          <div class="form-text">JPG, PNG, WEBP, or GIF. Maximum <?= (int)round(config('app', 'upload_max_bytes') / 1048576) ?> MB.</div>
        </div>
      </section>

      <section class="card shadow-sm mb-3" aria-labelledby="profile-social-heading">
        <div class="card-body">
          <h2 class="h5 mb-3" id="profile-social-heading">Social links</h2>
          <div class="row g-3">
            <?php foreach (\App\Services\UserService::SOCIAL as $platform => $label): ?>
              <div class="col-md-6">
                <label class="form-label" for="social_<?= e($platform) ?>"><?= e($label) ?></label>
                <input class="form-control" id="social_<?= e($platform) ?>" type="url" name="social[<?= e($platform) ?>]" maxlength="255" autocomplete="url" placeholder="https://" value="<?= $socialValue($platform) ?>">
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </section>

      <button class="btn btn-primary" type="submit">Save profile</button>
    </form>

    <?php if (($u['role'] ?? '') === 'student'): ?>
      <form method="post" action="<?= e(url('student/profile/preferences')) ?>" class="mt-4">
        <?= csrf_field() ?>
        <section class="card shadow-sm" aria-labelledby="student-accessibility-heading">
          <div class="card-body">
            <h2 class="h5 mb-2" id="student-accessibility-heading">Learning accessibility</h2>
            <p class="small text-body-secondary">Uses local voices provided by your browser or device. This app does not send question text to an external text-to-speech service. Available voices vary by device.</p>
            <div class="form-check mb-3">
              <input type="hidden" name="read_questions_aloud" value="0">
              <input class="form-check-input" type="checkbox" id="read_questions_aloud" name="read_questions_aloud" value="1" aria-describedby="question-autoplay-help" <?= !empty($studentPreferences['read_questions_aloud']) ? 'checked' : '' ?>>
              <label class="form-check-label" for="read_questions_aloud">Autoplay question narration when the popup opens</label>
              <div class="form-text ms-4" id="question-autoplay-help">Automatically reads the question and answer choices. Turn this off to use the popup's “Read question aloud” button manually.</div>
            </div>
            <div class="form-check mb-3">
              <input type="hidden" name="question_popup_sound" value="0">
              <input class="form-check-input" type="checkbox" id="question_popup_sound" name="question_popup_sound" value="1" <?= !empty($studentPreferences['question_popup_sound']) ? 'checked' : '' ?>>
              <label class="form-check-label" for="question_popup_sound">Play a short sound when a question opens</label>
            </div>
            <button class="btn btn-outline-primary" type="submit">Save accessibility settings</button>
          </div>
        </section>
      </form>
    <?php endif; ?>
  </div>

  <div class="col-lg-4">
    <section class="card shadow-sm" aria-labelledby="profile-password-heading">
      <div class="card-body">
        <h2 class="h5 mb-2" id="profile-password-heading">Change password</h2>
        <p class="text-body-secondary small">Confirm your current password before choosing a new one.</p>
        <form method="post" action="<?= e(url($profilePath . '/password')) ?>">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label" for="current_password">Current password</label>
            <input class="form-control" id="current_password" type="password" name="current_password" required autocomplete="current-password">
          </div>
          <div class="mb-3">
            <label class="form-label" for="password">New password</label>
            <input class="form-control" id="password" type="password" name="password" required minlength="<?= (int)config('app', 'password_min_length') ?>" autocomplete="new-password" data-password-strength>
          </div>
          <div class="mb-3">
            <label class="form-label" for="password_confirm">Confirm new password</label>
            <input class="form-control" id="password_confirm" type="password" name="password_confirm" required minlength="<?= (int)config('app', 'password_min_length') ?>" autocomplete="new-password">
          </div>
          <button class="btn btn-outline-primary w-100" type="submit">Update password</button>
        </form>
      </div>
    </section>
  </div>
</div>
