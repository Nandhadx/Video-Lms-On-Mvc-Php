<div class="container py-5">
  <div class="row g-4 justify-content-center">
    <div class="col-lg-4">
      <div>
        <span class="badge text-bg-primary mb-3">Support</span>
        <h1 class="display-6 mb-3">Contact us</h1>
        <p class="text-muted mb-4">Questions about courses, subscriptions, or certificates? Send a message and our team will respond.</p>
        <?php if (!empty($contact_email) || !empty($support_phone)): ?>
          <ul class="list-group">
            <?php if ($contact_email): ?>
              <li class="list-group-item"><span class="small text-body-secondary d-block">Email</span><a href="mailto:<?= e($contact_email) ?>"><?= e($contact_email) ?></a></li>
            <?php endif; ?>
            <?php if ($support_phone): ?>
              <li class="list-group-item"><span class="small text-body-secondary d-block">Phone</span><?= e($support_phone) ?></li>
            <?php endif; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>
    <div class="col-lg-7">
      <form method="post" action="<?= e(url('contact')) ?>" class="card">
        <?= csrf_field() ?>
        <div class="card-header px-4 py-3">
          <h2 class="h5 mb-1">Send a message</h2>
          <p class="text-muted small mb-0">Fields marked * are required.</p>
        </div>
        <div class="card-body p-4">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label" for="contact-name">Name *</label>
              <input class="form-control" id="contact-name" name="name" required maxlength="120" value="<?= old('name') ?>" placeholder="Your name">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="contact-email">Email *</label>
              <input class="form-control" id="contact-email" type="email" name="email" required maxlength="190" value="<?= old('email') ?>" placeholder="you@example.com">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="contact-phone">Phone</label>
              <input class="form-control" id="contact-phone" name="phone" maxlength="30" value="<?= old('phone') ?>" placeholder="+1 555 000 0000">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="contact-subject">Subject *</label>
              <input class="form-control" id="contact-subject" name="subject" required maxlength="200" value="<?= old('subject') ?>" placeholder="How can we help?">
            </div>
            <div class="col-12">
              <label class="form-label" for="contact-message">Message *</label>
              <textarea class="form-control" id="contact-message" name="message" rows="6" required maxlength="5000" placeholder="Write your message here..."><?= old('message') ?></textarea>
            </div>
          </div>
        </div>
        <div class="card-footer px-4 py-3 d-flex justify-content-end">
          <button class="btn btn-primary px-4">Send message</button>
        </div>
      </form>
    </div>
  </div>
</div>
