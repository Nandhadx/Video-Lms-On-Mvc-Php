(function () {
  if (typeof Chart === 'undefined' || !window.DASH_CHARTS) return;
  const C = window.DASH_CHARTS;
  const common = { responsive: true, maintainAspectRatio: true, plugins: { legend: { display: false } } };

  function line(id, labels, data, color) {
    const el = document.getElementById(id);
    if (!el) return;
    new Chart(el, {
      type: 'line',
      data: {
        labels: labels,
        datasets: [{ data: data, borderColor: color, backgroundColor: color + '33', fill: true, tension: 0.3, pointRadius: 3 }]
      },
      options: common
    });
  }

  if (C.registrations) line('chart-reg', C.registrations.labels, C.registrations.data, '#0d6efd');
  if (C.revenue) line('chart-rev', C.revenue.labels, C.revenue.data, '#198754');
  if (C.enrollments) line('chart-enr', C.enrollments.labels, C.enrollments.data, '#6f42c1');

  if (C.free_paid) {
    const el = document.getElementById('chart-fp');
    if (el) {
      new Chart(el, {
        type: 'doughnut',
        data: {
          labels: ['Free', 'Paid'],
          datasets: [{ data: [C.free_paid.free, C.free_paid.paid], backgroundColor: ['#20c997', '#fd7e14'] }]
        },
        options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
      });
    }
  }
})();
