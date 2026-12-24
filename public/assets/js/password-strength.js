(function () {
  const fields = document.querySelectorAll('input[type="password"][data-password-strength]');

  fields.forEach(function (input, index) {
    const meter = document.createElement('div');
    meter.className = 'mt-2';
    meter.id = input.id ? input.id + '-strength' : 'password-strength-' + index;

    const progress = document.createElement('div');
    progress.className = 'progress';
    progress.setAttribute('role', 'progressbar');
    progress.setAttribute('aria-label', 'Password strength');
    progress.setAttribute('aria-valuemin', '0');
    progress.setAttribute('aria-valuemax', '100');
    progress.setAttribute('aria-valuenow', '0');
    progress.setAttribute('aria-valuetext', 'No password entered');

    const bar = document.createElement('div');
    bar.className = 'progress-bar bg-secondary';
    bar.style.width = '0%';
    progress.appendChild(bar);

    const status = document.createElement('div');
    status.className = 'form-text';
    status.setAttribute('aria-live', 'polite');
    status.textContent = 'Password strength: Enter a password';

    meter.append(progress, status);
    input.insertAdjacentElement('afterend', meter);

    const descriptionIds = (input.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
    descriptionIds.push(meter.id);
    input.setAttribute('aria-describedby', descriptionIds.join(' '));

    input.addEventListener('input', function () {
      const password = input.value;
      const length = Array.from(password).length;
      const minimum = Number(input.minLength) || 8;
      const variety = [
        /[a-z]/.test(password),
        /[A-Z]/.test(password),
        /\d/.test(password),
        /[^a-zA-Z0-9]/.test(password)
      ].filter(Boolean).length;

      let level = { label: 'Weak', width: 33, color: 'bg-danger' };
      if (!length) {
        level = { label: 'Enter a password', width: 0, color: 'bg-secondary' };
      } else if (length >= minimum && variety >= 3 && length >= Math.max(12, minimum)) {
        level = { label: 'High', width: 100, color: 'bg-success' };
      } else if (length >= minimum && variety >= 2) {
        level = { label: 'Medium', width: 66, color: 'bg-warning' };
      }

      bar.className = 'progress-bar ' + level.color;
      bar.style.width = level.width + '%';
      progress.setAttribute('aria-valuenow', String(level.width));
      progress.setAttribute('aria-valuetext', level.label);
      status.textContent = 'Password strength: ' + level.label;
    });
  });
})();
