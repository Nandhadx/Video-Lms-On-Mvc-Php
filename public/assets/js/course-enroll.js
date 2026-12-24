(function ($) {
  const $f = $('#enroll-form'); if (!$f.length) return;
  $('#student-search').select2({
    placeholder: $('#student-search').data('placeholder'), width: '100%',
    ajax: { url: $f.data('search-url'), dataType: 'json', delay: 250, data: p => ({ q: p.term || '', page: p.page || 1 }), processResults: d => ({ results: d.results, pagination: d.pagination }) }
  });
})(jQuery);
