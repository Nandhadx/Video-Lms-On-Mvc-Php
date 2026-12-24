<?php
$isEdit = (bool)$q;
$val = fn(string $k, string $d = '') => $isEdit && !isset($_SESSION['_old']) ? e($q[$k] ?? $d) : old($k, $d);
$typeId = (int)(Core\Session::old('type_id') ?: ($q['type_id'] ?? ($types[0]['id'] ?? 0)));
$oldOpts = $_SESSION['_old']['options'] ?? null;
$oldHotspots = $_SESSION['_old']['hotspots'] ?? null;
$oldPieces = $_SESSION['_old']['pieces'] ?? null;
$rows = $options;
$sel = fn($a, $b) => (string)$a === (string)$b ? 'selected' : '';
$multi = $isEdit ? (int)$q['allow_multiple_answers'] : 0;
if (isset($_SESSION['_old'])) { $multi = !empty($_SESSION['_old']['allow_multiple_answers']) ? 1 : 0; }
$action = $isEdit ? url("$prefix/questions/{$q['id']}") : url("$prefix/questions");
$existingImageUrl = ($isEdit && !empty($q['image'])) ? url('media/' . $q['image']) : '';
require_once ROOT_PATH . '/views/components/question_option_row.php';
?>
<div class="page-header"><div><h1 class="page-title"><?= e($title) ?></h1><div class="page-subtitle">Create a clear assessment with feedback and difficulty.</div></div>
  <a class="btn btn-outline-secondary" href="<?= e(url("$prefix/questions")) ?>">← Back</a></div>

<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" id="question-form">
  <?= csrf_field() ?>
  <div class="row g-4">
    <div class="col-lg-8">
      <div class="card shadow-sm mb-3"><div class="card-body">
        <div class="mb-3"><label class="form-label" for="title">Question *</label>
          <textarea class="form-control" id="title" name="title" rows="2" maxlength="500" required><?= $val('title') ?></textarea></div>
        <div class="mb-3"><label class="form-label" for="description">Description</label>
          <textarea class="form-control" id="description" name="description" rows="3"><?= $val('description') ?></textarea></div>
        <div class="mb-3" id="q-image-wrap"><label class="form-label">Question image <span class="text-muted small" id="q-image-req"></span></label>
          <?php if ($isEdit && $q['image']): ?>
            <div class="question-image-preview-wrap d-flex flex-wrap align-items-center gap-3 mb-2" id="q-image-preview">
              <img src="<?= e(url('media/' . $q['image'])) ?>" class="question-image-preview-img rounded border" alt="Current question image" data-full="<?= e(url('media/' . $q['image'])) ?>">
              <div class="form-check question-image-remove">
                <input class="form-check-input" type="checkbox" name="remove_question_image" value="1" id="remove-q-image">
                <label class="form-check-label" for="remove-q-image">Remove current image</label>
              </div>
            </div>
          <?php endif; ?>
          <input class="form-control" type="file" name="question_image" id="question_image" accept="image/*"></div>
      </div></div>

      <!-- OPTIONS panel (types 1-4) -->
      <div class="card shadow-sm mb-3 type-panel" data-panel="options" id="panel-options">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h2 class="h6 mb-0">Answer options</h2>
            <div class="d-flex gap-3 align-items-center">
              <label class="form-check-label small"><input class="form-check-input me-1" type="checkbox" name="allow_multiple_answers" value="1" id="allow-multi" <?= $multi ? 'checked' : '' ?>> Allow multiple correct</label>
              <button type="button" class="btn btn-sm btn-outline-primary" id="add-option">+ Add option</button>
            </div>
          </div>
          <div id="options-list">
          <?php
            $i = 0;
            if ($oldOpts) { foreach ($oldOpts as $k => $o) { option_row((string)$k, ['id'=>$o['id']??0,'option_text'=>$o['text']??'','is_correct'=>!empty($o['correct'])], $prefix); $i++; } }
            elseif ($rows) { foreach ($rows as $o) { option_row((string)$i++, $o, $prefix); } }
            else { option_row('0', [], $prefix); option_row('1', [], $prefix); $i = 2; }
          ?>
          </div>
          <template id="option-template"><?php option_row('__i__', [], $prefix); ?></template>
        </div>
      </div>

      <!-- HOTSPOT panel -->
      <div class="card shadow-sm mb-3 type-panel d-none" data-panel="hotspot" id="panel-hotspot">
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <h2 class="h5 mb-0">Set hotspot answer areas</h2>
            <div class="d-flex flex-wrap gap-2" role="group" aria-label="Choose a hotspot shape">
              <button type="button" class="btn btn-outline-primary" id="hs-add-rect" disabled>Add rectangle</button>
              <button type="button" class="btn btn-outline-primary" id="hs-add-circle" disabled>Add circle</button>
            </div>
          </div>
          <ol class="small text-body-secondary ps-3 mb-3" id="hs-help">
            <li>Upload the question image above.</li>
            <li>Choose a shape, then drag on the image to mark the answer area. Drag an area to move it; use its small handle to resize it.</li>
            <li>Name each area and mark every acceptable answer as <strong>Correct</strong>.</li>
          </ol>
          <div class="alert alert-info py-2 mb-3" id="hs-editor-status" role="status" aria-live="polite">
            Upload a question image to start placing answer areas.
          </div>
          <div class="position-relative mb-3 border rounded overflow-hidden hs-editor-stage" id="hs-canvas-wrap" aria-describedby="hs-help hs-editor-status">
            <img id="hs-base-img" src="<?= e($existingImageUrl) ?>" alt="Question image preview" class="img-fluid d-block<?= $existingImageUrl ? '' : ' d-none' ?>" style="max-height:420px;margin:0 auto">
            <div id="hs-empty-state" class="position-absolute top-50 start-50 translate-middle text-center text-body-secondary px-3" aria-hidden="true">
              <strong>Image workspace</strong>
              <div class="small">Choose a question image above to enable hotspot placement.</div>
            </div>
            <div id="hs-overlay" class="position-absolute"></div>
          </div>
          <div id="hotspots-list"></div>
          <input type="hidden" id="hotspots-json" name="hotspots_json" value="">
        </div>
      </div>

      <!-- PUZZLE panel -->
      <div class="card shadow-sm mb-3 type-panel d-none" data-panel="puzzle" id="panel-puzzle">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h2 class="h6 mb-0">Puzzle pieces <span class="text-muted small">(order = correct order)</span></h2>
            <button type="button" class="btn btn-sm btn-outline-primary" id="add-piece">+ Add piece</button>
          </div>
          <div id="pieces-list">
          <?php
            $pi = 0;
            $pieceSource = $oldPieces;
            if (!$pieceSource && !empty($pieces)) {
                $pieceSource = [];
                foreach ($pieces as $p) {
                    $pieceSource[] = ['id' => $p['id'], 'text' => $p['piece_text'] ?? '', 'image' => $p['piece_image'] ?? ''];
                }
            }
            if ($pieceSource) {
                foreach ($pieceSource as $k => $p) {
                    $pid = (int)($p['id'] ?? 0);
                    $ptext = e($p['text'] ?? $p['piece_text'] ?? '');
                    $pimg = $p['image'] ?? $p['piece_image'] ?? '';
                    ?>
                    <div class="piece-row border rounded p-2 mb-2 d-flex gap-2 align-items-start">
                      <span class="drag text-muted px-1" style="cursor:grab" title="Drag to reorder">⠿</span>
                      <input type="hidden" name="pieces[<?= $pi ?>][id]" value="<?= $pid ?>">
                      <div class="flex-grow-1">
                        <input class="form-control form-control-sm mb-1" name="pieces[<?= $pi ?>][text]" maxlength="300" placeholder="Piece text" value="<?= $ptext ?>">
                        <?php if ($pimg): ?>
                          <div class="mb-1"><img src="<?= e(url('media/' . $pimg)) ?>" height="40" class="rounded border" alt="">
                          <label class="small ms-2"><input type="checkbox" name="pieces[<?= $pi ?>][remove_image]" value="1"> remove</label></div>
                        <?php endif; ?>
                        <input class="form-control form-control-sm" type="file" accept="image/*" name="piece_images[<?= $pi ?>]">
                      </div>
                      <button type="button" class="btn btn-sm btn-outline-danger remove-piece" aria-label="Remove">✕</button>
                    </div>
                    <?php
                    $pi++;
                }
            } else {
                for ($j = 0; $j < 2; $j++): ?>
                  <div class="piece-row border rounded p-2 mb-2 d-flex gap-2 align-items-start">
                    <span class="drag text-muted px-1" style="cursor:grab">⠿</span>
                    <input type="hidden" name="pieces[<?= $j ?>][id]" value="0">
                    <div class="flex-grow-1">
                      <input class="form-control form-control-sm mb-1" name="pieces[<?= $j ?>][text]" maxlength="300" placeholder="Piece text">
                      <input class="form-control form-control-sm" type="file" accept="image/*" name="piece_images[<?= $j ?>]">
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-danger remove-piece">✕</button>
                  </div>
                <?php endfor;
            }
          ?>
          </div>
          <template id="piece-template">
            <div class="piece-row border rounded p-2 mb-2 d-flex gap-2 align-items-start">
              <span class="drag text-muted px-1" style="cursor:grab">⠿</span>
              <input type="hidden" name="pieces[__i__][id]" value="0">
              <div class="flex-grow-1">
                <input class="form-control form-control-sm mb-1" name="pieces[__i__][text]" maxlength="300" placeholder="Piece text">
                <input class="form-control form-control-sm" type="file" accept="image/*" name="piece_images[__i__]">
              </div>
              <button type="button" class="btn btn-sm btn-outline-danger remove-piece">✕</button>
            </div>
          </template>
        </div>
      </div>

      <!-- DRAW panel -->
      <div class="card shadow-sm mb-3 type-panel d-none" data-panel="draw" id="panel-draw">
        <div class="card-body">
          <h2 class="h6 mb-3">Drawing question</h2>
          <p class="small text-muted">Students draw on a canvas. Answers always require instructor review. The optional question image is shown as a background/reference.</p>
          <div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="canvas_width">Canvas width (px)</label>
              <input class="form-control" type="number" id="canvas_width" name="canvas_width" min="200" max="2000" value="<?= e((string)(Core\Session::old('canvas_width') ?: ($draw['canvas_width'] ?? 800))) ?>"></div>
            <div class="col-md-6"><label class="form-label" for="canvas_height">Canvas height (px)</label>
              <input class="form-control" type="number" id="canvas_height" name="canvas_height" min="150" max="1500" value="<?= e((string)(Core\Session::old('canvas_height') ?: ($draw['canvas_height'] ?? 500))) ?>"></div>
            <div class="col-12"><label class="form-label" for="answer_text">Reviewer rubric (private)</label>
              <textarea class="form-control" id="answer_text" name="answer_text" rows="3" maxlength="5000" placeholder="Guidance for the person reviewing student drawings"><?= e(Core\Session::old('answer_text') ?: ($draw['answer_text'] ?? '')) ?></textarea></div>
          </div>
        </div>
      </div>

      <div class="card shadow-sm"><div class="card-body">
        <div class="mb-3"><label class="form-label" for="explanation">Explanation</label><textarea class="form-control" id="explanation" name="explanation" rows="3"><?= $val('explanation') ?></textarea></div>
        <div class="mb-3"><label class="form-label" for="learning_notes">Learning notes</label><textarea class="form-control" id="learning_notes" name="learning_notes" rows="3"><?= $val('learning_notes') ?></textarea></div>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label" for="success_message">Success message</label><input class="form-control" id="success_message" name="success_message" maxlength="500" value="<?= $val('success_message') ?>"></div>
          <div class="col-md-6"><label class="form-label" for="failure_message">Failure message</label><input class="form-control" id="failure_message" name="failure_message" maxlength="500" value="<?= $val('failure_message') ?>"></div>
          <div class="col-12"><label class="form-label" for="hint">Hint (optional)</label><input class="form-control" id="hint" name="hint" maxlength="500" value="<?= $val('hint') ?>"></div>
        </div>
      </div></div>
    </div>

    <div class="col-lg-4">
      <div class="card shadow-sm"><div class="card-body">
        <div class="mb-3"><label class="form-label" for="type_id">Question type *</label>
          <select class="form-select" id="type_id" name="type_id" required>
            <?php foreach ($types as $t): ?><option value="<?= (int)$t['id'] ?>" data-caps='<?= e(json_encode($caps[$t['slug']])) ?>' data-slug="<?= e($t['slug']) ?>" <?= $sel($typeId, $t['id']) ?>><?= e($t['name']) ?></option><?php endforeach; ?>
          </select>
          <div class="form-text">All seven question types are available.</div></div>
        <div class="mb-3"><label class="form-label" for="difficulty">Difficulty *</label>
          <select class="form-select" id="difficulty" name="difficulty" required>
            <?php $d = Core\Session::old('difficulty') ?: ($q['difficulty'] ?? 'medium'); foreach (['low','medium','high','critical'] as $x): ?><option value="<?= $x ?>" <?= $sel($d, $x) ?>><?= ucfirst($x) ?></option><?php endforeach; ?>
          </select></div>
        <div class="mb-3"><label class="form-label" for="category_id">Category</label>
          <select class="form-select" id="category_id" name="category_id"><option value="">— None —</option>
            <?php $c = Core\Session::old('category_id') ?: ($q['category_id'] ?? ''); foreach ($categories as $cat): ?><option value="<?= (int)$cat['id'] ?>" <?= $sel($c, $cat['id']) ?>><?= e($cat['name']) ?></option><?php endforeach; ?>
          </select></div>
        <div class="mb-3"><label class="form-label" for="status">Status</label>
          <select class="form-select" id="status" name="status">
            <?php $st = Core\Session::old('status') ?: ($q['status'] ?? 'draft'); foreach (['draft','published'] as $x): ?><option value="<?= $x ?>" <?= $sel($st, $x) ?>><?= ucfirst($x) ?></option><?php endforeach; ?>
          </select></div>
        <button class="btn btn-primary w-100"><?= $isEdit ? 'Save changes' : 'Create question' ?></button>
      </div></div>
    </div>
  </div>
</form>
<script>
window.HS_INITIAL = <?= json_encode(array_map(function ($h) {
    return [
        'id' => (int)($h['id'] ?? 0),
        'label' => $h['label'] ?? '',
        'shape' => $h['shape'] ?? 'rect',
        'x' => (float)$h['x'], 'y' => (float)$h['y'],
        'width' => isset($h['width']) ? (float)$h['width'] : null,
        'height' => isset($h['height']) ? (float)$h['height'] : null,
        'radius' => isset($h['radius']) ? (float)$h['radius'] : null,
        'correct' => !empty($h['is_correct']),
    ];
}, $oldHotspots ?: ($hotspots ?? [])), JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php $scripts = ['js/question-builder.js']; ?>
