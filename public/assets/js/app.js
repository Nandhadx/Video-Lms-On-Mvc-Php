(function ($) {
  // Shared dashboard behavior: notifications and confirmations.
  if (window.lucide) window.lucide.createIcons();

  const csrf = $('meta[name="csrf-token"]').attr('content');
  $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': csrf } });
  window.LMS = { csrf };
  const dialogElement = document.getElementById('lmsDialog');
  const dialogTitle = document.getElementById('lmsDialogTitle');
  const dialogMessage = document.getElementById('lmsDialogMessage');
  const dialogInputWrap = document.getElementById('lmsDialogInputWrap');
  const dialogInputLabel = document.getElementById('lmsDialogInputLabel');
  const dialogInput = document.getElementById('lmsDialogInput');
  const dialogInputError = document.getElementById('lmsDialogInputError');
  const dialogCancel = document.getElementById('lmsDialogCancel');
  const dialogConfirm = document.getElementById('lmsDialogConfirm');
  const dialogModal = bootstrap.Modal.getOrCreateInstance(dialogElement);
  let resolveDialog = null;

  dialogElement.addEventListener('hidden.bs.modal', function () {
    if (resolveDialog) {
      resolveDialog(null);
      resolveDialog = null;
    }
  });

  function showDialog(options) {
    return new Promise(function (resolve) {
      const hasInput = options.inputLabel !== undefined;
      resolveDialog = resolve;
      dialogTitle.textContent = options.title;
      dialogMessage.textContent = options.text || '';
      dialogInputWrap.classList.toggle('d-none', !hasInput);
      dialogInputLabel.textContent = options.inputLabel || '';
      dialogInput.value = options.value || '';
      dialogInput.classList.remove('is-invalid');
      dialogInputError.textContent = '';
      dialogCancel.classList.toggle('d-none', options.type === 'alert');
      dialogConfirm.textContent = options.confirmText || (options.type === 'alert' ? 'OK' : 'Continue');
      dialogCancel.textContent = options.cancelText || 'Cancel';
      dialogCancel.onclick = function () { dialogModal.hide(); };
      dialogConfirm.onclick = function () {
        if (hasInput && options.required && !dialogInput.value.trim()) {
          dialogInputError.textContent = 'This field is required.';
          dialogInput.classList.add('is-invalid');
          return;
        }
        resolveDialog(hasInput ? dialogInput.value : true);
        resolveDialog = null;
        dialogModal.hide();
      };
      dialogModal.show();
      if (hasInput) dialogInput.focus();
    });
  }

  window.LMS.dialog = {
    alert: function (title, text) { return showDialog({ type: 'alert', title: title, text: text }); },
    confirm: function (title, text, confirmText) { return showDialog({ type: 'confirm', title: title, text: text, confirmText: confirmText }); },
    prompt: function (title, text, inputLabel, value, required) {
      return showDialog({ type: 'prompt', title: title, text: text, inputLabel: inputLabel, value: value, required: required });
    }
  };
  window.BASE_PATH = document.querySelector('meta[name="csrf-token"]')
    ? (document.querySelector('base') ? document.querySelector('base').href.replace(/\/$/, '') : '')
    : '';
  // derive base path from first script/link if needed
  (function () {
    const m = document.querySelector('script[src*="assets/js/app.js"]');
    if (m) {
      const u = m.getAttribute('src');
      const i = u.indexOf('/assets/');
      if (i > 0) window.BASE_PATH = u.substring(0, i);
      else if (i === 0) window.BASE_PATH = '';
    }
  })();

  function postTo(url) {
    const f = $('<form method="post" style="display:none"></form>').attr('action', url)
      .append($('<input type="hidden" name="_csrf">').val(csrf));
    $('body').append(f); f.trigger('submit');
  }

  $(document).on('click', '.js-delete', function () {
    const url = $(this).data('url'), name = $(this).data('name');
    window.LMS.dialog.confirm('Delete this record?', 'You are about to delete ' + name + '. This cannot be undone.', 'Yes, delete')
      .then(confirmed => { if (confirmed) postTo(url); });
  });

  $(document).on('click', '.js-confirm-post', function () {
    const d = $(this).data();
    window.LMS.dialog.confirm(d.title || 'Are you sure?', d.text || '', d.confirm || 'Yes')
      .then(confirmed => {
        if (!confirmed) return;
        const f = $('<form method="post" style="display:none"></form>').attr('action', d.url).append($('<input type="hidden" name="_csrf">').val(csrf));
        Object.entries(d.fields || {}).forEach(([k, v]) => f.append($('<input type="hidden">').attr('name', k).val(v)));
        $('body').append(f); f.trigger('submit');
      });
  });

  $('#check-all').on('change', function () { $('.row-check').prop('checked', this.checked); });
  $('#bulk-form').on('submit', function (e) {
    if (!$(this).find('[name=action]').val() || !$('.row-check:checked').length) {
      e.preventDefault(); window.LMS.dialog.alert('Select rows and an action first'); return;
    }
    if ($(this).find('[name=action]').val() === 'delete' && !this.dataset.ok) {
      e.preventDefault();
      const form = this;
      window.LMS.dialog.confirm('Delete selected questions?', '', 'Yes, delete')
        .then(confirmed => { if (confirmed) { form.dataset.ok = 1; form.submit(); } });
    }
  });

  function timeAgo(value) {
    // Server times are converted to an age there, so time zones cannot skew it.
    const s = Math.max(0, Number(value) || 0);
    if (s < 60) return 'Just now';
    if (s < 3600) return Math.floor(s / 60) + ' min ago';
    if (s < 86400) return Math.floor(s / 3600) + ' h ago';
    return Math.floor(s / 86400) + ' d ago';
  }

  function renderNotifs(data) {
    const n = data.unread || 0;
    $('#notif-badge').text(n > 99 ? '99+' : n).toggleClass('d-none', n === 0);
    $('#notif-bell').attr('aria-label', n ? 'Notifications, ' + n + ' unread' : 'Notifications');
    const $list = $('#notif-list').empty();
    if (!data.items || !data.items.length) {
      $list.append($('<p class="notif-empty"></p>').text('No notifications yet.'));
      return;
    }
    data.items.forEach(function (it) {
      const unread = !it.read_at;
      const href = it.link ? (window.BASE_PATH + '/' + String(it.link).replace(/^\//, '')) : '#';
      const $a = $('<a class="notif-item"></a>').toggleClass('is-unread', unread).attr('href', href);
      $a.append($('<span class="notif-title"></span>').text(it.title));
      if (it.body) $a.append($('<span class="notif-body"></span>').text(it.body));
      $a.append($('<span class="notif-time"></span>').text(timeAgo(it.age_seconds)));
      $a.on('click', function (e) {
        e.preventDefault();
        const go = function () { if (it.link) window.location.assign(href); else loadNotifs(); };
        if (unread) $.post(window.BASE_PATH + '/api/notifications/' + it.id + '/read').always(go);
        else go();
      });
      $list.append($a);
    });
  }

  function loadNotifs() {
    if (!$('#notif-bell').length) return;
    $.getJSON(window.BASE_PATH + '/api/notifications').done(renderNotifs).fail(function () {
      $('#notif-list').html('<p class="notif-empty">Notifications could not load. Close and open to retry.</p>');
    });
  }

  $('#notif-mark-all').on('click', function (e) {
    e.preventDefault(); e.stopPropagation();
    $.post(window.BASE_PATH + '/api/notifications/read-all').done(loadNotifs);
  });

  $('#notif-dropdown').on('show.bs.dropdown', loadNotifs);
  loadNotifs();
  setInterval(function () { if (!document.hidden) loadNotifs(); }, 60000);
  if ('serviceWorker' in navigator) navigator.serviceWorker.addEventListener('message', loadNotifs);
})(jQuery);
