<?php
/** @var array $bootstrap */
$provider = $lesson['video_provider'];
?>
<div class="learn-shell">
  <div class="page-header align-items-center">
    <div>
      <a class="small text-muted" href="<?= e(url('student/courses/' . $course['id'])) ?>">← <?= e($course['title']) ?></a>
      <h1 class="h5 mb-0 mt-1"><?= e($lesson['title']) ?></h1>
    </div>
    <div class="d-flex gap-2 align-items-center">
      <button class="btn btn-outline-primary btn-sm d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#courseCurriculum" aria-controls="courseCurriculum">Course curriculum</button>
      <span class="badge text-bg-<?= $progress['status']==='completed'?'success':'secondary' ?>" id="lesson-status"><?= e(str_replace('_',' ', $progress['status'])) ?></span>
      <span class="small text-muted" id="max-permitted-label">Allowed to <?= (int)$max_permitted ?>s</span>
    </div>
  </div>

  <div class="row g-3">
    <div class="col-lg-8">
      <div class="card shadow-sm mb-3">
        <div class="card-body p-2">
          <div id="player-host" class="<?= $provider === 'mp4' ? 'bg-dark rounded overflow-hidden position-relative' : 'ratio ratio-16x9 bg-dark rounded overflow-hidden position-relative' ?>">
            <?php if (!empty($face_locked)): ?>
              <div id="face-locked-placeholder" class="d-flex flex-column align-items-center justify-content-center text-center text-white p-5" style="min-height:320px" role="status">
                <div class="h5 mb-2">Identity verification required</div>
                <p class="mb-3 small">This lesson is protected. Verify your identity with your camera to start watching.</p>
                <button type="button" class="btn btn-primary" id="face-open-btn">Verify identity</button>
              </div>
            <?php elseif ($provider === 'mp4'): ?>
              <video id="lms-video" class="video-js vjs-fluid vjs-16-9 vjs-big-play-centered" playsinline controls
                     controlsList="nodownload" disablePictureInPicture preload="metadata"
                     data-provider="mp4">
                <source src="<?= e($player['src']) ?>" type="video/mp4">
                Your browser does not support HTML video.
              </video>
            <?php elseif ($provider === 'youtube'): ?>
              <div id="lms-youtube" class="w-100 h-100" data-provider="youtube" data-src="<?= e($player['src']) ?>"></div>
            <?php else: ?>
              <iframe id="lms-vimeo" class="w-100 h-100" data-provider="vimeo"
                      src="<?= e($player['src'] . (str_contains($player['src'], '?') ? '&' : '?') . 'api=1') ?>"
                      allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>
            <?php endif; ?>
          </div>
          <div class="small text-muted mt-2 px-1">
            Provider: <strong><?= e($provider) ?></strong>
            <?php if ($provider === 'mp4' && !empty($bootstrap['gates'])): ?>
              · <span class="checkpoint-legend-marker" aria-hidden="true"></span>Question checkpoints
              <span class="ms-2"><span class="checkpoint-legend-marker is-passed" aria-hidden="true"></span>Answered</span>
            <?php endif; ?>
            <?php if ($provider !== 'mp4'): ?>
              · Anti-skip is best-effort on embeds; server still enforces progress and questions.
            <?php endif; ?>
          </div>
          <?php if ($provider === 'youtube' && !empty($lesson['video_external_id'])): ?>
            <div class="alert alert-info mt-3 mb-0" id="youtube-player-error" role="status" aria-live="polite">
              <span id="youtube-player-error-message">If the embedded player stays blank, try the video directly on YouTube. External playback may not record lesson progress.</span>
              <a class="alert-link ms-1" href="<?= e('https://www.youtube.com/watch?v=' . rawurlencode((string)$lesson['video_external_id'])) ?>"
                 target="_blank" rel="noopener noreferrer">Open it on YouTube</a>.
            </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="d-flex justify-content-end mb-3">
        <?php if ($next_lesson): ?>
          <a id="next-lesson-action" class="btn btn-primary <?= $progress['status'] === 'completed' ? '' : 'd-none' ?>"
             href="<?= e(url('student/learn/' . $course['slug'] . '/' . $next_lesson['slug'])) ?>">
            Next lesson: <?= e($next_lesson['title']) ?> →
          </a>
        <?php else: ?>
          <a id="next-lesson-action" class="btn btn-success <?= $progress['status'] === 'completed' ? '' : 'd-none' ?>"
             href="<?= e(url('student/courses/' . $course['id'])) ?>">Course complete — back to course</a>
        <?php endif; ?>
      </div>

      <?php if ($lesson['short_description'] || $lesson['description']): ?>
      <div class="card shadow-sm mb-3"><div class="card-body">
        <?php if ($lesson['short_description']): ?><p class="mb-2"><?= e($lesson['short_description']) ?></p><?php endif; ?>
        <?php if ($lesson['description']): ?><div class="small"><?= nl2br(e($lesson['description'])) ?></div><?php endif; ?>
      </div></div>
      <?php endif; ?>

      <?php if ($lesson['learning_notes']): ?>
      <div class="card shadow-sm mb-3"><div class="card-body">
        <h2 class="h6">Learning notes</h2>
        <div class="small"><?= nl2br(e($lesson['learning_notes'])) ?></div>
      </div></div>
      <?php endif; ?>
    </div>

    <div class="col-lg-4">
      <div class="offcanvas-lg offcanvas-end" tabindex="-1" id="courseCurriculum" aria-labelledby="courseCurriculumLabel">
        <div class="offcanvas-header d-lg-none border-bottom">
          <h2 class="offcanvas-title h5" id="courseCurriculumLabel">Course curriculum</h2>
          <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#courseCurriculum" aria-label="Close curriculum"></button>
        </div>
        <div class="offcanvas-body p-0">
          <div class="card shadow-sm sticky-top">
            <div class="card-header fw-semibold d-none d-lg-block">Course curriculum</div>
            <div class="list-group list-group-flush" style="max-height:70vh;overflow:auto">
          <?php
          $section = null;
          foreach ($curriculum as $row):
            if (($row['section_title'] ?: '') !== (string)$section) {
              $section = $row['section_title'] ?: 'Lessons';
              echo '<div class="list-group-item small fw-semibold">' . e($section) . '</div>';
            }
            $active = (int)$row['lesson_id'] === (int)$lesson['lesson_id'];
            $done = !empty($row['completed']);
            $href = url('student/learn/' . $course['slug'] . '/' . $row['slug']);
          ?>
            <a href="<?= e($href) ?>"
               data-curriculum-lesson-id="<?= (int)$row['lesson_id'] ?>"
               class="list-group-item list-group-item-action d-flex justify-content-between align-items-center <?= $active ? 'active' : '' ?>">
              <span class="small d-flex align-items-start gap-1">
                <span class="curriculum-lesson-status" aria-hidden="true"><?= $done ? '✓' : ($active ? '▶' : '') ?></span>
                <span><?= e($row['title']) ?></span>
              </span>
              <?php if (!empty($row['video_duration_seconds'])): ?>
                <span class="badge text-bg-light"><?= e(\App\Services\TimeFormat::format((int)$row['video_duration_seconds'])) ?></span>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Question modal -->
<div class="modal fade" id="qModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-labelledby="qTitle" aria-hidden="true">
  <div class="modal-dialog modal-fullscreen">
    <div class="modal-content">
      <div class="modal-header flex-wrap gap-2">
        <div class="flex-grow-1">
          <div class="small text-muted" id="qMeta"></div>
          <h2 class="modal-title h5 mb-0 text-break" id="qTitle"></h2>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
          <button type="button" class="btn btn-sm btn-outline-secondary" id="qSpeakButton">Read question aloud</button>
          <span class="badge text-bg-secondary" id="qDiff"></span>
        </div>
      </div>
      <div class="modal-body">
        <p id="qDesc" class="small"></p>
        <div id="qImageWrap" class="mb-3 d-none text-center">
          <img id="qImage" class="img-fluid rounded border" style="max-height:240px" alt="">
        </div>
        <div id="qBody"></div>
        <div id="qFeedback" class="alert d-none mt-3 mb-0"></div>
        <div id="qExplain" class="small mt-2 d-none"></div>
        <div class="small text-muted mt-2" id="qAttempts"></div>
        <div class="alert alert-warning d-none mt-3 mb-0" id="qMediaStatus" role="status" aria-live="polite"></div>
      </div>
      <div class="modal-footer">
        <div class="d-flex flex-wrap gap-2 me-auto">
          <a class="btn btn-outline-secondary" href="<?= e(url('student/courses/' . $course['id'])) ?>">Exit lesson</a>
          <button type="button" class="btn btn-outline-primary" id="qRewatch">Rewatch from start</button>
        </div>
        <div class="d-flex flex-wrap gap-2">
          <button type="button" class="btn btn-outline-secondary d-none" id="qHintBtn">Hint</button>
          <button type="button" class="btn btn-primary" id="qSubmit">Submit answer</button>
          <button type="button" class="btn btn-success d-none" id="qContinue">Continue</button>
        </div>
      </div>
    </div>
  </div>
</div>

<?php if (!empty($face_enabled)) { include ROOT_PATH . '/views/components/face_modal.php'; } ?>
<script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.9.3/dist/confetti.browser.js"></script>
<script>window.LMS_PLAYER = <?= json_encode($bootstrap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;</script>
<?php
$playerEnginePath = 'js/player-engine.js';
$playerEngineVersion = filemtime(ROOT_PATH . '/public/assets/' . $playerEnginePath);
$scripts = array_merge($scripts ?? [], [$playerEnginePath . '?v=' . $playerEngineVersion]);
if (!empty($face_enabled)) { $scripts[] = 'js/face-verify.js?v=' . filemtime(ROOT_PATH . '/public/assets/js/face-verify.js'); }
if ($provider === 'youtube') {
  // YouTube API loaded by player-engine
}
if ($provider === 'vimeo') {
  // Vimeo API loaded by player-engine
}
?>
