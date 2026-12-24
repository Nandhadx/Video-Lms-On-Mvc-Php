<?php /** Camera verification / registration modal. Driven by public/assets/js/face-verify.js */ ?>
<style>
  #faceModal .face-stage{position:relative;background:#111;border-radius:.5rem;overflow:hidden;aspect-ratio:4/3;max-height:60vh;margin:0 auto}
  #faceModal .face-stage video,#faceModal .face-stage canvas.face-overlay{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;transform:scaleX(-1)}
  #faceModal .face-guide{position:absolute;left:50%;top:50%;width:46%;height:72%;transform:translate(-50%,-50%);border:3px dashed rgba(255,255,255,.85);border-radius:50%;pointer-events:none}
  #faceModal .face-stage.is-ok .face-guide{border-color:#28a745}
  #faceModal .face-stage.is-bad .face-guide{border-color:#dc3545}
  #faceModal canvas#face-preview{max-width:100%;border-radius:.5rem;transform:scaleX(-1)}
  @media (prefers-reduced-motion:no-preference){#faceModal .face-guide{transition:border-color .2s}}
</style>
<div class="modal fade" id="faceModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-labelledby="faceModalTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header"><h2 class="modal-title h5" id="faceModalTitle">Verify your identity</h2></div>
      <div class="modal-body">
        <p class="small" id="face-intro"></p>

        <div id="face-step-consent" hidden>
          <div class="alert alert-info small">
            <strong>What is captured and why.</strong> Your camera is used only while this window or the lesson monitor is active.
            We compute a numeric face descriptor in your browser and store it <em>encrypted</em> to check later that the person watching is you.
            Photos and video are <strong>not uploaded or stored</strong>. Results and timestamps of each check are kept for the course's audit log.
            You can delete your reference face at any time under <a href="<?= e(url('student/privacy/face')) ?>">Biometric privacy</a>.
            Camera checks are a software check, not a guarantee of identity.
          </div>
          <div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="face-consent-check" autocomplete="off"><label class="form-check-label" for="face-consent-check">I understand and agree to use my camera and a stored face descriptor to verify my identity in this course.</label></div>
          <p class="small text-muted mb-0" id="face-alt-contact"></p>
        </div>

        <div id="face-step-camera" hidden>
          <div class="face-stage" id="face-stage">
            <video id="face-video" playsinline muted autoplay aria-label="Live camera preview"></video>
            <canvas class="face-overlay" id="face-overlay" aria-hidden="true"></canvas>
            <div class="face-guide" aria-hidden="true"></div>
          </div>
          <div class="progress mt-2" style="height:.5rem" role="progressbar" aria-label="Verification progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><div class="progress-bar" id="face-progress-bar" style="width:0%"></div></div>
          <div class="mt-2 text-center fw-semibold" id="face-status" role="status" aria-live="polite">Camera is off.</div>
        </div>

        <div id="face-step-review" class="text-center" hidden>
          <canvas id="face-preview" aria-label="Captured reference photo preview"></canvas>
          <p class="small text-muted mt-2 mb-0">Only a numeric descriptor is saved, not this picture. Retake it if your face is unclear.</p>
        </div>

        <div id="face-step-result" class="text-center py-3" hidden><div class="h1 mb-2" id="face-result-icon" aria-hidden="true"></div><div id="face-result-msg" role="status" aria-live="polite"></div></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" id="face-close-btn" hidden>Close</button>
        <button type="button" class="btn btn-primary" id="face-consent-continue" hidden disabled>Agree and continue</button>
        <button type="button" class="btn btn-primary" id="face-start-btn" hidden>Start camera</button>
        <button type="button" class="btn btn-primary" id="face-capture-btn" hidden disabled>Capture</button>
        <button type="button" class="btn btn-outline-secondary" id="face-retake-btn" hidden>Retake</button>
        <button type="button" class="btn btn-success" id="face-submit-btn" hidden>Use this photo</button>
        <button type="button" class="btn btn-primary" id="face-retry-btn" hidden>Try again</button>
      </div>
    </div>
  </div>
</div>
