<?php
$type = $a['type_slug'];
$first = $responses[0] ?? [];
$media = static fn(string $path): string => url('media/' . $path);
?>
<div class="page-header">
  <div><h1 class="page-title"><?= e($a['question_title']) ?></h1><div class="page-subtitle"><?= e($a['student_name']) ?> (<?= e($a['student_email']) ?>)</div></div>
  <a class="btn btn-outline-secondary" href="<?= e(url("$prefix/submissions")) ?>">Back to submissions</a>
</div>

<div class="card card-body shadow-sm mb-3">
  <dl class="row mb-0">
    <dt class="col-sm-3">Course</dt><dd class="col-sm-9"><?= e($a['course_title'] ?? 'Not recorded (submitted before review tracking)') ?></dd>
    <dt class="col-sm-3">Lesson</dt><dd class="col-sm-9"><?= e($a['lesson_title']) ?></dd>
    <dt class="col-sm-3">Submitted</dt><dd class="col-sm-9"><?= e($a['attempted_at']) ?>, attempt <?= (int)$a['attempt_no'] ?></dd>
    <dt class="col-sm-3">Status</dt><dd class="col-sm-9 mb-0"><?= (int)$a['needs_review'] ? 'Pending review' : ((int)$a['is_correct'] ? 'Correct' : 'Incorrect') . ', score ' . e((float)$a['score']) ?></dd>
  </dl>
</div>

<div class="card card-body shadow-sm mb-3">
  <h2 class="h5">Response</h2>
  <?php if ($a['question_description']): ?><p><?= nl2br(e($a['question_description'])) ?></p><?php endif; ?>

  <?php if (!$responses): ?>
    <p class="text-muted mb-0">No response data was stored for this attempt.</p>

  <?php elseif ($type === 'draw'): ?>
    <?php if (!empty($first['drawing_path'])): ?>
      <a href="<?= e($media($first['drawing_path'])) ?>" target="_blank" rel="noopener"><img class="img-fluid border bg-white" src="<?= e($media($first['drawing_path'])) ?>" alt="Student drawing"></a>
    <?php else: ?><p class="text-muted">The drawing file is missing.</p><?php endif; ?>
    <?php if ($a['question_image']): ?><h3 class="h6 mt-3">Reference image</h3><img class="img-fluid border" src="<?= e($media($a['question_image'])) ?>" alt="Question reference"><?php endif; ?>
    <?php if (!empty($key['draw']['answer_text'])): ?><div class="alert alert-info mt-3 mb-0"><strong>Reviewer rubric:</strong> <?= nl2br(e($key['draw']['answer_text'])) ?></div><?php endif; ?>

  <?php elseif ($type === 'hotspot'): $pt = json_decode((string)($first['response_text'] ?? ''), true); ?>
    <?php if (is_array($pt) && is_numeric($pt['x'] ?? null) && is_numeric($pt['y'] ?? null)): ?>
      <p>Clicked at <?= e(round((float)$pt['x'], 1)) ?>% across, <?= e(round((float)$pt['y'], 1)) ?>% down (red dot).</p>
      <?php if ($a['question_image']): ?>
      <div class="position-relative d-inline-block align-self-start">
        <img class="img-fluid" src="<?= e($media($a['question_image'])) ?>" alt="Question image">
        <span class="position-absolute translate-middle rounded-circle bg-danger border border-light" style="width:14px;height:14px;left:<?= (float)$pt['x'] ?>%;top:<?= (float)$pt['y'] ?>%"></span>
      </div>
      <?php endif; ?>
    <?php else: ?><p class="text-muted mb-0">The click position could not be read.</p><?php endif; ?>

  <?php elseif ($type === 'puzzle'):
      $pieces = array_column($key['pieces'] ?? [], null, 'id');
      $given = array_filter(explode(',', (string)($first['puzzle_order'] ?? ''))); ?>
    <div class="row g-3">
    <?php foreach (["Student's order" => $given, 'Correct order' => array_keys($pieces)] as $heading => $ids): ?>
      <div class="col-md-6"><h3 class="h6"><?= e($heading) ?></h3><ol>
        <?php foreach ($ids as $pid): $p = $pieces[(int)$pid] ?? null; ?>
          <li><?php if (!$p): ?><span class="text-muted">Piece since removed</span><?php else: ?><?php if ($p['piece_image']): ?><img src="<?= e($media($p['piece_image'])) ?>" height="48" alt=""> <?php endif; ?><?= e($p['piece_text'] ?? '') ?><?php endif; ?></li>
        <?php endforeach; ?>
      </ol></div>
    <?php endforeach; ?>
    </div>

  <?php else:
      $chosen = array_map('intval', array_column($responses, 'option_id'));
      $options = $key['options'] ?? []; ?>
    <ul class="list-group">
      <?php foreach ($options as $o): $picked = in_array((int)$o['id'], $chosen, true); ?>
        <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
          <?php if ($o['option_image']): ?><img src="<?= e($media($o['option_image'])) ?>" height="56" alt=""><?php endif; ?>
          <span class="me-auto"><?= e($o['option_text'] ?? '') ?></span>
          <?php if ($picked): ?><span class="badge text-bg-primary">Student chose this</span><?php endif; ?>
          <?php if ((int)$o['is_correct']): ?><span class="badge text-bg-success">Correct answer</span><?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if (array_diff($chosen, array_map('intval', array_column($options, 'id')))): ?><p class="text-muted mt-2 mb-0">The student also chose an option that has since been removed.</p><?php endif; ?>
  <?php endif; ?>
</div>

<?php if ((int)$a['needs_review']): ?>
<form class="card card-body shadow-sm" method="post" action="<?= e(url("$prefix/submissions/{$a['id']}/review")) ?>">
  <?= csrf_field() ?>
  <h2 class="h5">Your review</h2>
  <fieldset class="mb-3"><legend class="form-label fs-6">Result</legend>
    <?php foreach (['correct' => 'Correct', 'incorrect' => 'Incorrect'] as $v => $label): ?>
      <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="decision" id="d-<?= $v ?>" value="<?= $v ?>" required <?= old('decision') === $v ? 'checked' : '' ?>><label class="form-check-label" for="d-<?= $v ?>"><?= $label ?></label></div>
    <?php endforeach; ?>
    <div class="form-text"><?= $canRetry ? 'If incorrect, the question reopens so the student can try again.' : 'The student has no retries left. Marking it incorrect records the result and does not block their progress.' ?></div>
  </fieldset>
  <div class="mb-3"><label class="form-label" for="score">Score, 0 to 100</label><input class="form-control w-auto" type="number" id="score" name="score" min="0" max="100" step="0.01" value="<?= old('score') ?>"><div class="form-text">Leave empty for 100 if correct, 0 if incorrect.</div></div>
  <div class="mb-3"><label class="form-label" for="feedback">Feedback to the student (optional)</label><textarea class="form-control" id="feedback" name="feedback" rows="3" maxlength="400"><?= old('feedback') ?></textarea></div>
  <div><button class="btn btn-primary">Save review</button></div>
</form>
<?php elseif ($a['reviewed_at']): ?>
<div class="card card-body shadow-sm">
  <h2 class="h5">Review</h2>
  <p class="mb-1">Reviewed <?= e($a['reviewed_at']) ?></p>
  <p class="mb-0"><?= $a['review_feedback'] ? nl2br(e($a['review_feedback'])) : 'No feedback was given.' ?></p>
</div>
<?php endif; ?>
