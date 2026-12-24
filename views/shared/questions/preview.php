<div class="d-flex justify-content-between mb-3"><h1 class="h4 mb-0">Question Preview</h1>
  <div><a class="btn btn-outline-secondary" href="<?= e(url("$prefix/questions")) ?>">← Back</a>
  <a class="btn btn-primary" href="<?= e(url("$prefix/questions/{$q['id']}/edit")) ?>">Edit</a></div></div>
<div class="card shadow-sm" style="max-width:760px"><div class="card-body">
  <div class="mb-2"><span class="badge text-bg-secondary"><?= e($q['type_name']) ?></span>
    <span class="badge text-bg-info"><?= e(ucfirst($q['difficulty'])) ?></span>
    <span class="badge text-bg-<?= $q['status']==='published'?'success':'secondary' ?>"><?= e($q['status']) ?></span></div>
  <h2 class="h5"><?= e($q['title']) ?></h2>
  <?php if ($q['description']): ?><p><?= nl2br(e($q['description'])) ?></p><?php endif; ?>
  <?php if ($q['image']): ?><img class="img-fluid rounded border mb-3" style="max-height:320px" src="<?= e(url('media/' . $q['image'])) ?>" alt=""><?php endif; ?>

  <?php if (!empty($options)): ?>
  <div class="list-group mb-3">
    <?php foreach ($options as $o): ?>
      <div class="list-group-item d-flex align-items-center gap-3 <?= $o['is_correct'] ? 'list-group-item-success' : '' ?>">
        <?php if ($o['option_image']): ?><img src="<?= e(url('media/' . $o['option_image'])) ?>" height="60" class="rounded border" alt=""><?php endif; ?>
        <span class="flex-grow-1"><?= e($o['option_text'] ?? '') ?></span>
        <?php if ($o['is_correct']): ?><span class="badge text-bg-success">Correct</span><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if (!empty($hotspots)): ?>
  <h3 class="h6">Hotspots</h3>
  <ul class="list-group mb-3">
    <?php foreach ($hotspots as $h): ?>
      <li class="list-group-item d-flex justify-content-between align-items-center <?= $h['is_correct'] ? 'list-group-item-success' : '' ?>">
        <span>
          <span class="badge bg-secondary me-1"><?= e($h['shape']) ?></span>
          <?= e($h['label'] ?: ('@ ' . $h['x'] . ',' . $h['y'])) ?>
          <small class="text-muted ms-2">
            <?php if ($h['shape'] === 'circle'): ?>r=<?= e($h['radius']) ?>%
            <?php else: ?>w=<?= e($h['width']) ?>% h=<?= e($h['height']) ?>%<?php endif; ?>
          </small>
        </span>
        <?php if ($h['is_correct']): ?><span class="badge text-bg-success">Correct</span><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>

  <?php if (!empty($pieces)): ?>
  <h3 class="h6">Puzzle pieces (correct order)</h3>
  <ol class="list-group list-group-numbered mb-3">
    <?php foreach ($pieces as $p): ?>
      <li class="list-group-item d-flex align-items-center gap-3">
        <?php if ($p['piece_image']): ?><img src="<?= e(url('media/' . $p['piece_image'])) ?>" height="48" class="rounded border" alt=""><?php endif; ?>
        <span><?= e($p['piece_text'] ?? '') ?></span>
      </li>
    <?php endforeach; ?>
  </ol>
  <?php endif; ?>

  <?php if (!empty($draw)): ?>
  <div class="alert alert-info mb-3">
    <strong>Drawing question</strong> — student submissions require manual review.
    <div class="small mt-1">Canvas: <?= (int)$draw['canvas_width'] ?> × <?= (int)$draw['canvas_height'] ?> px</div>
    <?php if ($draw['answer_text']): ?><div class="mt-2"><strong>Reviewer rubric:</strong> <?= e($draw['answer_text']) ?></div><?php endif; ?>
  </div>
  <?php endif; ?>

  <?php foreach (['hint'=>'Hint','explanation'=>'Explanation','learning_notes'=>'Learning notes','success_message'=>'Success message','failure_message'=>'Failure message'] as $k => $label): if ($q[$k]): ?>
    <p class="mb-1"><strong><?= $label ?>:</strong> <?= e($q[$k]) ?></p>
  <?php endif; endforeach; ?>
</div></div>
