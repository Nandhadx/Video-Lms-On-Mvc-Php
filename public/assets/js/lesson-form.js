(function ($) {
  const $form = $('#lesson-form'), $list = $('#timeline-list');
  let counter = $list.children().length + 1000;

  function fmt(sec) {
    sec = Math.round(sec); const h = Math.floor(sec / 3600), m = Math.floor(sec % 3600 / 60), s = sec % 60;
    return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(s).padStart(2, '0');
  }
  function toggleEmpty() { $('#timeline-empty').toggle($list.children().length === 0); }

  // Select2 AJAX question picker (published questions only; server re-validates on save)
  $('#question-search').select2({
    placeholder: $('#question-search').data('placeholder'), allowClear: true, width: '100%', minimumInputLength: 0,
    ajax: {
      url: $form.data('search-url'), dataType: 'json', delay: 250,
      data: p => ({ q: p.term || '', page: p.page || 1 }),
      processResults: (d, p) => ({ results: d.results, pagination: { more: d.pagination.more } })
    },
    templateResult: d => d.loading ? d.text : $('<span>').text(d.text + (d.difficulty ? '  [' + d.difficulty + ' · ' + d.type + ']' : ''))
  }).on('select2:select', function (e) {
    const q = e.params.data;
    const $row = $($('#timeline-template').html().replace(/__i__/g, counter++));
    $row.find('input[name$="[question_id]"]').val(q.id);
    $row.find('.q-title').text(q.text);
    $list.append($row); toggleEmpty();
    $row.find('.ts-input').trigger('focus');
    $(this).val(null).trigger('change');
  });

  $list.on('click', '.remove-timeline', function () { $(this).closest('.timeline-row').remove(); toggleEmpty(); });

  // For direct MP4 links, read the duration from the file's metadata to save typing
  $('#video_url').on('change', function () {
    const url = this.value.trim(), hint = $('#duration-hint').text('');
    if (!/\.mp4(\?.*)?$/i.test(url)) return;
    const v = document.createElement('video'); v.preload = 'metadata';
    v.onloadedmetadata = () => { if (isFinite(v.duration)) { $('#duration').val(fmt(v.duration)); hint.text('Detected from file'); } };
    v.onerror = () => hint.text('Could not read the file; enter the duration manually');
    v.src = url;
  });

  // Client-side sanity check (server validation is authoritative)
  $form.on('submit', function (e) {
    const m = $('#duration').val().trim().match(/^(?:(\d+):)?(\d+):(\d{1,2})$|^(\d+)$/);
    if (!m) return;
    const dur = m[4] ? +m[4] : (+(m[1] || 0)) * 3600 + (+m[2]) * 60 + (+m[3]);
    let bad = null;
    $list.find('.ts-input').each(function () {
      const t = this.value.trim().match(/^(?:(\d+):)?(\d+):(\d{1,2})$|^(\d+)$/);
      if (!t) { bad = 'Enter timestamps like 1:30.'; return false; }
      const s = t[4] ? +t[4] : (+(t[1] || 0)) * 3600 + (+t[2]) * 60 + (+t[3]);
      if (s >= dur) { bad = 'A timeline question is set at or after the end of the video.'; return false; }
    });
    if (bad) { e.preventDefault(); window.LMS.dialog.alert('Check the timeline', bad); }
  });
})(jQuery);
