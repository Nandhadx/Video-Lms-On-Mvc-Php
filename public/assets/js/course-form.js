(function ($) {
  const $form = $('#course-form'), $list = $('#curr-list');
  let counter = $list.children().length + 1000;
  Sortable.create($list[0], { handle: '.drag', animation: 150, onEnd: summary });

  function toSec(t) { const m = (t || '').split(':').map(Number); if (m.some(isNaN)) return 0; return m.length === 3 ? m[0] * 3600 + m[1] * 60 + m[2] : m.length === 2 ? m[0] * 60 + m[1] : 0; }
  function summary() {
    const n = $list.children().length; let s = 0;
    $list.find('.l-duration').each(function () { s += toSec($(this).text().trim()); });
    $('#curr-summary').text(n + ' lesson' + (n === 1 ? '' : 's') + ' · ' + Math.ceil(s / 60) + ' min');
    $('#curr-empty').toggle(n === 0);
  }
  function addRow(l) {
    if ($list.find('input[name$="[lesson_id]"]').filter(function () { return +this.value === +l.id; }).length) { window.LMS.dialog.alert('Already in the curriculum'); return; }
    const $r = $($('#curr-template').html().replace(/__i__/g, counter++));
    $r.find('input[name$="[lesson_id]"]').val(l.id);
    $r.find('.l-title').text(l.title);
    $r.find('.l-status').text(l.status).toggleClass('text-bg-success', l.status === 'published').toggleClass('text-bg-secondary', l.status !== 'published');
    $r.find('.l-duration').text(l.duration);
    $list.append($r); summary();
  }

  $('#lesson-search').select2({
    placeholder: $('#lesson-search').data('placeholder'), allowClear: true, width: '100%',
    ajax: { url: $form.data('lesson-url'), dataType: 'json', delay: 250, data: p => ({ q: p.term || '', page: p.page || 1 }),
            processResults: d => ({ results: d.results, pagination: d.pagination }) },
    templateResult: d => d.loading ? d.text : $('<span>').text(d.text + (d.duration ? '  [' + d.duration + (d.status === 'draft' ? ', draft' : '') + ']' : ''))
  }).on('select2:select', function (e) { addRow(e.params.data); $(this).val(null).trigger('change'); });

  $list.on('click', '.remove-lesson', function () { $(this).closest('.curr-row').remove(); summary(); });
  $('#is_free').on('change', function () { $('#price-wrap').toggle(!this.checked); });

  const quickLessonModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('quickLessonModal'));
  document.getElementById('quickLessonModal').addEventListener('show.bs.modal', function () {
    document.getElementById('quick-lesson-form').reset();
    document.getElementById('quick-lesson-error').classList.add('d-none');
    document.getElementById('quick-lesson-success').classList.add('d-none');
  });
  $('#quick-lesson-form').on('submit', async function (event) {
    event.preventDefault();
    const submit = document.getElementById('quick-lesson-submit');
    const error = document.getElementById('quick-lesson-error');
    const success = document.getElementById('quick-lesson-success');
    error.classList.add('d-none');
    submit.disabled = true;
    try {
      const body = new URLSearchParams(new FormData(this));
      const response = await fetch($form.data('quick-url'), {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': window.LMS.csrf, 'Accept': 'application/json' },
        body: body
      });
      const result = await response.json();
      if (!response.ok || !result.success) {
        error.textContent = (result.errors || [result.message || 'Could not create the lesson.']).join(' ');
        error.classList.remove('d-none');
        return;
      }
      addRow(result.lesson);
      quickLessonModal.hide();
      success.textContent = 'Lesson created as a draft. Add its video questions from the Lessons page.';
      success.classList.remove('d-none');
    } catch (requestError) {
      error.textContent = 'Could not create the lesson. Check your connection and try again.';
      error.classList.remove('d-none');
    } finally {
      submit.disabled = false;
    }
  });

  summary();
})(jQuery);
