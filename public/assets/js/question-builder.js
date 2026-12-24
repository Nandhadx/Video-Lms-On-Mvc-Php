(function ($) {
  /* ---------- shared ---------- */
  const $type = $('#type_id');

  function caps() {
    return $type.find('option:selected').data('caps') || {};
  }

  function panel() {
    return caps().panel || 'options';
  }

  function applyType() {
    const c = caps();
    const p = c.panel || 'options';
    $('.type-panel').addClass('d-none');
    $('[data-panel="' + p + '"]').removeClass('d-none');
    $('.opt-text').toggle(c.option_text !== 'none');
    $('.opt-img-wrap').toggle(c.option_image !== 'none');
    $('#q-image-wrap').toggle(c.question_image !== 'none');
    $('#q-image-req').text(c.question_image === 'required' ? '(required)' : '(optional)');
    if (p === 'hotspot') { hsRender(); }
  }

  /* ---------- options panel ---------- */
  const $list = $('#options-list');
  let optCounter = $list.children().length + 1000;
  if ($list.length && typeof Sortable !== 'undefined') {
    Sortable.create($list[0], { handle: '.drag', animation: 150 });
  }

  function applyMulti() {
    if (!$('#allow-multi').is(':checked')) {
      const $on = $('.correct-input:checked');
      $on.slice(1).prop('checked', false);
    }
  }

  $('#add-option').on('click', function () {
    if ($list.children().length >= 12) { window.LMS.dialog.alert('Maximum 12 options'); return; }
    const html = $('#option-template').html().replace(/__i__/g, optCounter++);
    $list.append(html); applyType();
  });

  $list.on('click', '.remove-option', function () {
    if ($list.children().length <= 2) { window.LMS.dialog.alert('A question needs at least two options'); return; }
    $(this).closest('.option-row').remove();
  });

  $list.on('change', '.correct-input', function () {
    if (!$('#allow-multi').is(':checked') && this.checked) { $('.correct-input').not(this).prop('checked', false); }
  });

  $('#allow-multi').on('change', applyMulti);

  /* ---------- puzzle panel ---------- */
  const $pieces = $('#pieces-list');
  let pieceCounter = $pieces.children().length + 1000;
  if ($pieces.length && typeof Sortable !== 'undefined') {
    Sortable.create($pieces[0], { handle: '.drag', animation: 150 });
  }

  $('#add-piece').on('click', function () {
    if ($pieces.children().length >= 12) { window.LMS.dialog.alert('Maximum 12 pieces'); return; }
    const html = $('#piece-template').html().replace(/__i__/g, pieceCounter++);
    $pieces.append(html);
  });

  $pieces.on('click', '.remove-piece', function () {
    if ($pieces.children().length <= 2) { window.LMS.dialog.alert('A puzzle needs at least two pieces'); return; }
    $(this).closest('.piece-row').remove();
  });

  /* ---------- hotspot panel ---------- */
  let hotspots = Array.isArray(window.HS_INITIAL) ? window.HS_INITIAL.slice() : [];
  let hsSelected = -1;
  let drawingShape = null;
  let drawState = null;
  let dragState = null;
  let resizeState = null;
  let hsObjectUrl = null;

  function hsSetStatus(message) {
    $('#hs-editor-status').text(message);
  }

  function hsImageReady() {
    const $img = $('#hs-base-img');
    return !!($img.length && !$img.hasClass('d-none') && $img[0].complete && $img[0].naturalWidth);
  }

  function hsUpdateActions() {
    const ready = hsImageReady();
    const limitReached = hotspots.length >= 20;
    $('#hs-add-rect')
      .prop('disabled', !ready || limitReached)
      .attr('aria-pressed', drawingShape === 'rect' ? 'true' : 'false')
      .toggleClass('active', drawingShape === 'rect')
      .text(drawingShape === 'rect' ? 'Cancel rectangle' : 'Add rectangle');
    $('#hs-add-circle')
      .prop('disabled', !ready || limitReached)
      .attr('aria-pressed', drawingShape === 'circle' ? 'true' : 'false')
      .toggleClass('active', drawingShape === 'circle')
      .text(drawingShape === 'circle' ? 'Cancel circle' : 'Add circle');
    $('#hs-empty-state').toggleClass('d-none', ready);
    $('#hs-canvas-wrap')
      .toggleClass('hs-drawing-mode', !!drawingShape)
      .toggleClass('hs-moving-mode', !!drawState || !!dragState || !!resizeState);
  }

  function hsClamp(value, min, max) {
    return Math.min(Math.max(value, min), max);
  }

  function hsPoint(event) {
    const rect = $('#hs-base-img')[0].getBoundingClientRect();
    return {
      x: hsClamp((event.clientX - rect.left) / rect.width * 100, 0, 100),
      y: hsClamp((event.clientY - rect.top) / rect.height * 100, 0, 100)
    };
  }

  function hsRound(value) {
    return Math.round(value * 10) / 10;
  }

  function hsSyncHidden() {
    $('#hotspots-list input[data-hs-field]').remove();
    const $box = $('#hotspots-list');
    hotspots.forEach(function (h, i) {
      const fields = {
        'shape': h.shape,
        'x': h.x, 'y': h.y,
        'width': h.width, 'height': h.height, 'radius': h.radius,
        'label': h.label || ''
      };
      Object.keys(fields).forEach(function (k) {
        if (fields[k] === null || fields[k] === undefined || fields[k] === '') {
          if (k === 'width' || k === 'height' || k === 'radius') return;
        }
        $('<input type="hidden" data-hs-field="1">')
          .attr('name', 'hotspots[' + i + '][' + k + ']')
          .val(fields[k] === null || fields[k] === undefined ? '' : fields[k])
          .appendTo($box);
      });
      if (h.correct) {
        $('<input type="hidden" data-hs-field="1">')
          .attr('name', 'hotspots[' + i + '][correct]')
          .val('1').appendTo($box);
      }
    });
  }

  function hsRenderList() {
    const $box = $('#hotspots-list');
    $box.find('.hs-row, .hs-empty-list').remove();
    hotspots.forEach(function (h, i) {
      const shapeName = h.shape === 'circle' ? 'Circle' : 'Rectangle';
      const correctId = 'hs-correct-' + i;
      const $row = $('<div class="hs-row card mb-2">').toggleClass('border-primary', i === hsSelected);
      const $body = $('<div class="card-body p-3">');
      const $header = $('<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">');
      $header.append($('<div class="d-flex align-items-center gap-2">')
        .append($('<span class="badge text-bg-secondary">').text('Hotspot ' + (i + 1)))
        .append($('<span class="small text-body-secondary">').text(shapeName)));
      const $actions = $('<div class="d-flex align-items-center gap-3">');
      const $correct = $('<div class="form-check mb-0">')
        .append($('<input class="form-check-input" type="checkbox">').attr({ id: correctId, 'aria-label': 'Mark hotspot ' + (i + 1) + ' as correct' }).prop('checked', !!h.correct).on('change', function () {
          hotspots[i].correct = this.checked;
          hsSyncHidden();
          hsRenderOverlay();
        }))
        .append($('<label class="form-check-label">').attr('for', correctId).text('Correct answer'));
      $actions.append($correct);
      $actions.append($('<button type="button" class="btn btn-sm btn-outline-danger">')
        .attr('aria-label', 'Remove hotspot ' + (i + 1))
        .text('Remove')
        .on('click', function () {
          hotspots.splice(i, 1);
          hsSelected = -1;
          hsRender();
          hsSetStatus('Hotspot removed. Add a shape to mark another answer area.');
        }));
      $header.append($actions);
      $body.append($header);

      const $labelGroup = $('<div class="mb-2">');
      $labelGroup.append($('<label class="form-label mb-1">').attr('for', 'hs-label-' + i).text('Area name'));
      $labelGroup.append($('<input class="form-control" type="text" maxlength="150" placeholder="For example, red square">').attr({
        id: 'hs-label-' + i,
        'aria-label': 'Name for hotspot ' + (i + 1)
      }).val(h.label || '').on('input', function () {
        hotspots[i].label = this.value; hsSyncHidden();
      }));
      $body.append($labelGroup);
      $body.append($('<p class="form-text mb-0">').text('Drag this area to move it, or focus it and use the arrow keys. Use the small handle on the image to resize it; the handle also supports arrow keys.'));
      $row.append($body);
      $row.on('click', function (e) {
        if ($(e.target).is('input,button,label')) return;
        hsSelected = i; hsRender();
      });
      $box.append($row);
    });
    if (!hotspots.length) {
      $box.append($('<p class="hs-empty-list text-body-secondary mb-0">').text('No answer areas yet. Choose a shape, then drag on the image to add one.'));
    }
    hsSyncHidden();
  }

  function hsRenderOverlay() {
    const $img = $('#hs-base-img');
    const $ov = $('#hs-overlay');
    $ov.empty();
    hsUpdateActions();
    if (!hsImageReady()) return;
    const canvas = $('#hs-canvas-wrap')[0];
    const canvasRect = canvas.getBoundingClientRect();
    const imageRect = $img[0].getBoundingClientRect();
    const w = imageRect.width, h = imageRect.height;
    const left = imageRect.left - canvasRect.left - canvas.clientLeft + canvas.scrollLeft;
    const top = imageRect.top - canvasRect.top - canvas.clientTop + canvas.scrollTop;
    $ov.css({ width: w + 'px', height: h + 'px', left: left + 'px', top: top + 'px' });
    hotspots.forEach(function (s, i) {
      const shapeName = s.shape === 'circle' ? 'circle' : 'rectangle';
      const label = s.label ? ': ' + s.label : '';
      const $el = $('<div class="hs-shape" role="group" tabindex="0"></div>')
        .attr({
          'data-index': i,
          'aria-label': 'Hotspot ' + (i + 1) + ', ' + shapeName + label + (s.correct ? ', correct answer' : '') + '. Drag to move; drag the resize handle to resize.',
          'aria-keyshortcuts': 'ArrowLeft ArrowRight ArrowUp ArrowDown'
        })
        .css({
        position: 'absolute',
        border: (i === hsSelected ? '2px solid #0d6efd' : '2px solid ' + (s.correct ? '#198754' : '#dc3545')),
        background: s.correct ? 'rgba(25,135,84,.2)' : 'rgba(220,53,69,.15)',
        pointerEvents: 'auto',
        cursor: 'move',
        boxSizing: 'border-box'
      });
      if (s.shape === 'circle') {
        const r = (s.radius / 100) * Math.min(w, h);
        const cx = (s.x / 100) * w, cy = (s.y / 100) * h;
        $el.css({ left: (cx - r) + 'px', top: (cy - r) + 'px', width: (r * 2) + 'px', height: (r * 2) + 'px', borderRadius: '50%' });
      } else {
        $el.css({
          left: (s.x / 100 * w) + 'px', top: (s.y / 100 * h) + 'px',
          width: (s.width / 100 * w) + 'px', height: (s.height / 100 * h) + 'px'
        });
      }
      $el.append($('<button type="button" class="hs-resize-handle" aria-label="Resize hotspot ' + (i + 1) + '"></button>')
        .toggleClass('hs-resize-circle', s.shape === 'circle'));
      $el.on('keydown', function (event) {
        const onResizeHandle = $(event.target).is('.hs-resize-handle');
        const step = event.shiftKey ? 5 : 1;
        let dx = 0, dy = 0;
        if (event.key === 'ArrowLeft') dx = -step;
        if (event.key === 'ArrowRight') dx = step;
        if (event.key === 'ArrowUp') dy = -step;
        if (event.key === 'ArrowDown') dy = step;
        if (dx || dy) {
          event.preventDefault();
          hsSelected = i;
          if (onResizeHandle && s.shape === 'circle') {
            const change = dx + dy < 0 ? -step : step;
            s.radius = hsClamp(s.radius + change, 0.2, Math.min(s.x, 100 - s.x, s.y, 100 - s.y));
          } else if (onResizeHandle) {
            s.width = hsClamp(s.width + dx, 0.2, 100 - s.x);
            s.height = hsClamp(s.height + dy, 0.2, 100 - s.y);
          } else if (s.shape === 'circle') {
            s.x = hsClamp(s.x + dx, s.radius, 100 - s.radius);
            s.y = hsClamp(s.y + dy, s.radius, 100 - s.radius);
          } else {
            s.x = hsClamp(s.x + dx, 0, 100 - s.width);
            s.y = hsClamp(s.y + dy, 0, 100 - s.height);
          }
          s.x = hsRound(s.x);
          s.y = hsRound(s.y);
          if (s.shape === 'rect') {
            s.width = hsRound(s.width);
            s.height = hsRound(s.height);
          } else {
            s.radius = hsRound(s.radius);
          }
          hsSyncHidden();
          hsRenderOverlay();
          $('#hs-overlay .hs-shape[data-index="' + i + '"]' + (onResizeHandle ? ' .hs-resize-handle' : '')).trigger('focus');
          hsSetStatus((onResizeHandle ? 'Hotspot resized.' : 'Hotspot moved.') + ' Use an arrow key for 1% steps, or Shift plus an arrow key for 5% steps.');
        }
      });
      $ov.append($el);
    });
  }

  function hsRender() {
    hsRenderList();
    hsRenderOverlay();
  }

  function hsStartDrawing(shape) {
    if (!hsImageReady()) {
      hsSetStatus('Upload a question image above before adding answer areas.');
      return;
    }
    if (hotspots.length >= 20) {
      hsSetStatus('You have reached the limit of 20 answer areas.');
      return;
    }
    drawingShape = drawingShape === shape ? null : shape;
    hsUpdateActions();
    hsSetStatus(drawingShape
      ? 'Drag on the image to draw a ' + (shape === 'rect' ? 'rectangle' : 'circle').toLowerCase() + '. Select the active button again to cancel.'
      : 'Placement cancelled. Choose a shape when you are ready.');
  }

  function hsFinishPointer(event) {
    let focusHandleIndex = -1;
    if (drawState) {
      const h = hotspots[drawState.index];
      if (!drawState.moved && h) {
        if (h.shape === 'rect') {
          h.width = 18;
          h.height = 18;
          h.x = hsClamp(drawState.start.x, 0, 82);
          h.y = hsClamp(drawState.start.y, 0, 82);
        } else {
          h.radius = 8;
          h.x = hsClamp(drawState.start.x, 8, 92);
          h.y = hsClamp(drawState.start.y, 8, 92);
        }
      }
      const type = h && h.shape === 'circle' ? 'Circle' : 'Rectangle';
      drawState = null;
      drawingShape = null;
      hsSetStatus(type + ' placed. Drag it to move it; use its resize handle to adjust its size.');
    } else if (resizeState) {
      focusHandleIndex = resizeState.index;
      resizeState = null;
      hsSetStatus('Answer area resized.');
    } else if (dragState) {
      dragState = null;
      hsSetStatus('Answer area moved.');
    }
    $(document).off('.hsEditor');
    hsRender();
    if (focusHandleIndex >= 0) {
      $('#hs-overlay .hs-shape[data-index="' + focusHandleIndex + '"] .hs-resize-handle').trigger('focus');
    }
  }

  function hsMovePointer(event) {
    const point = hsPoint(event);
    if (drawState) {
      const h = hotspots[drawState.index];
      if (!h) return;
      const dx = point.x - drawState.start.x;
      const dy = point.y - drawState.start.y;
      if (Math.abs(dx) + Math.abs(dy) > 0.4) drawState.moved = true;
      if (h.shape === 'rect') {
        h.x = Math.min(drawState.start.x, point.x);
        h.y = Math.min(drawState.start.y, point.y);
        h.width = Math.max(0.2, Math.abs(dx));
        h.height = Math.max(0.2, Math.abs(dy));
      } else {
        const image = $('#hs-base-img')[0];
        const minSide = Math.min(image.clientWidth, image.clientHeight);
        const radiusPixels = Math.sqrt(
          Math.pow(dx / 100 * image.clientWidth, 2) +
          Math.pow(dy / 100 * image.clientHeight, 2)
        );
        const maxRadius = Math.min(drawState.start.x, 100 - drawState.start.x, drawState.start.y, 100 - drawState.start.y);
        h.x = drawState.start.x;
        h.y = drawState.start.y;
        h.radius = hsClamp(radiusPixels / minSide * 100, 0.2, Math.max(0.2, maxRadius));
      }
      h.x = hsRound(h.x);
      h.y = hsRound(h.y);
      if (h.shape === 'rect') {
        h.width = hsRound(Math.min(h.width, 100 - h.x));
        h.height = hsRound(Math.min(h.height, 100 - h.y));
      } else {
        h.radius = hsRound(h.radius);
      }
      hsRender();
      return;
    }
    if (resizeState) {
      const h = hotspots[resizeState.index];
      if (!h) return;
      if (h.shape === 'circle') {
        const image = $('#hs-base-img')[0];
        const minSide = Math.min(image.clientWidth, image.clientHeight);
        const dx = (point.x - h.x) / 100 * image.clientWidth;
        const dy = (point.y - h.y) / 100 * image.clientHeight;
        const maxRadius = Math.min(h.x, 100 - h.x, h.y, 100 - h.y);
        h.radius = hsRound(hsClamp(Math.sqrt(dx * dx + dy * dy) / minSide * 100, 0.2, Math.max(0.2, maxRadius)));
      } else {
        h.width = hsRound(hsClamp(resizeState.origin.width + point.x - resizeState.start.x, 0.2, 100 - h.x));
        h.height = hsRound(hsClamp(resizeState.origin.height + point.y - resizeState.start.y, 0.2, 100 - h.y));
      }
      hsRender();
      return;
    }
    if (dragState) {
      const h = hotspots[dragState.index];
      if (!h) return;
      const dx = point.x - dragState.start.x;
      const dy = point.y - dragState.start.y;
      if (h.shape === 'circle') {
        h.x = hsClamp(dragState.origin.x + dx, h.radius, 100 - h.radius);
        h.y = hsClamp(dragState.origin.y + dy, h.radius, 100 - h.radius);
      } else {
        h.x = hsClamp(dragState.origin.x + dx, 0, 100 - h.width);
        h.y = hsClamp(dragState.origin.y + dy, 0, 100 - h.height);
      }
      h.x = hsRound(h.x);
      h.y = hsRound(h.y);
      hsRender();
    }
  }

  $('#hs-add-rect').on('click', function () { hsStartDrawing('rect'); });
  $('#hs-add-circle').on('click', function () { hsStartDrawing('circle'); });

  $('#question_image').on('change', function () {
    const f = this.files && this.files[0];
    if (!f) return;
    if (hsObjectUrl) URL.revokeObjectURL(hsObjectUrl);
    hsObjectUrl = URL.createObjectURL(f);
    const $img = $('#hs-base-img');
    $img.attr('src', hsObjectUrl).removeClass('d-none').one('load', function () {
      hsSetStatus('Image ready. Choose a shape, then drag on the image to mark an answer area.');
      hsRender();
    }).one('error', function () {
      hsSetStatus('That image could not be previewed. Choose a different image file.');
      hsRender();
    });
  });
  $('#hs-base-img').on('load', function () {
    hsSetStatus('Image ready. Choose a shape, then drag on the image to mark an answer area.');
    hsRender();
  }).on('error', function () {
    hsSetStatus('That image could not be previewed. Choose a different image file.');
    hsRender();
  });
  $(window).on('resize', function () { if (panel() === 'hotspot') hsRenderOverlay(); });

  $('#hs-canvas-wrap').on('pointerdown', function (event) {
    if (panel() !== 'hotspot' || !hsImageReady() || event.button !== 0) return;
    const point = hsPoint(event);
    if (drawingShape) {
      event.preventDefault();
      const start = drawingShape === 'circle'
        ? { x: hsClamp(point.x, 8, 92), y: hsClamp(point.y, 8, 92) }
        : point;
      const correct = !hotspots.some(function (h) { return h.correct; });
      const h = drawingShape === 'rect'
        ? { shape: 'rect', x: start.x, y: start.y, width: 0.2, height: 0.2, radius: null, label: '', correct: correct }
        : { shape: 'circle', x: start.x, y: start.y, width: null, height: null, radius: 0.2, label: '', correct: correct };
      hotspots.push(h);
      hsSelected = hotspots.length - 1;
      drawState = { index: hsSelected, start: start, moved: false };
    } else {
      const $handle = $(event.target).closest('.hs-resize-handle');
      if ($handle.length) {
        event.preventDefault();
        const index = Number($handle.closest('.hs-shape').attr('data-index'));
        const h = hotspots[index];
        hsSelected = index;
        resizeState = {
          index: index,
          start: point,
          origin: { width: h.width, height: h.height }
        };
      } else {
      const $shape = $(event.target).closest('.hs-shape');
      if (!$shape.length) return;
      event.preventDefault();
      hsSelected = Number($shape.attr('data-index'));
      const h = hotspots[hsSelected];
      dragState = {
        index: hsSelected,
        start: point,
        origin: { x: h.x, y: h.y }
      };
      }
    }
    $(document).off('.hsEditor').on('pointermove.hsEditor', hsMovePointer).on('pointerup.hsEditor pointercancel.hsEditor', hsFinishPointer);
    hsRender();
  });

  /* ---------- type change + init ---------- */
  $type.on('change', applyType);
  applyType();
  hsUpdateActions();
  if (hsImageReady()) {
    hsSetStatus('Image ready. Choose a shape, then drag on the image to mark an answer area.');
  }
  if (hotspots.length) {
    hsSelected = 0;
    hsRender();
  }
})(jQuery);
