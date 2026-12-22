/* Dashboard charts. Data arrives in data-chart attributes; colours come from the page's theme tokens. */
(function () {
  'use strict';
  const charts = [];
  const symbol = document.body.dataset.currency || '';
  const css = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
  const money = (v) => symbol + Number(v).toLocaleString('en-GH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const short = (v) => Math.abs(v) >= 1000 ? (v / 1000).toLocaleString('en-GH') + 'K' : Number(v).toLocaleString('en-GH');

  function draw(canvas) {
    const spec = JSON.parse(canvas.dataset.chart);
    const kind = canvas.dataset.kind; const isMoney = canvas.dataset.unit === 'money';
    const line = kind === 'line'; const sideways = kind === 'status';
    const colours = [css('--c1'), css('--c2'), css('--c3')];
    // Status bars use the calendar's meaning-bearing colours, in the calendar's order.
    const status = ['--cal-advance', '--cal-expires', '--ocean-ink', '--cal-overdue'].map(css);
    const surface = css('--card'); const grid = { color: css('--line'), drawTicks: false }; const ticks = { color: css('--muted'), padding: 8, font: { family: 'Hanken', size: 12 } };
    const numbers = { beginAtZero: true, grid, border: { display: false }, ticks: { ...ticks, maxTicksLimit: 6, precision: 0, callback: (v) => short(v) } };
    const names = { grid: { display: false }, border: { color: css('--line-strong') }, ticks: { ...ticks, maxRotation: 0, autoSkipPadding: 14 } };
    return new Chart(canvas, {
      type: line ? 'line' : 'bar',
      data: {
        labels: spec.labels,
        datasets: spec.series.map((s, i) => ({
          label: s.name, data: s.data,
          backgroundColor: line ? colours[i] + '1a' : (sideways ? status : colours[i]), borderColor: line ? colours[i] : surface,
          borderWidth: line ? 2 : 0, fill: line, tension: 0, pointRadius: 0, pointHoverRadius: 5, pointHoverBackgroundColor: colours[i], pointHoverBorderColor: surface, pointHoverBorderWidth: 2,
          borderRadius: 4, borderSkipped: 'start', maxBarThickness: 24, categoryPercentage: 0.72, barPercentage: 0.9,
        })),
      },
      options: {
        indexAxis: sideways ? 'y' : 'x', maintainAspectRatio: false, animation: matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 500 },
        interaction: { mode: 'index', intersect: false, axis: sideways ? 'y' : 'x' },
        scales: { x: sideways ? numbers : names, y: sideways ? { ...names, ticks: { ...ticks, color: css('--ink') } } : numbers },
        plugins: {
          legend: { display: false }, // the legend is HTML beside the title
          tooltip: { backgroundColor: css('--navy'), titleColor: '#fff', bodyColor: '#fff', padding: 11, cornerRadius: 8, boxPadding: 5, titleFont: { family: 'Hanken' }, bodyFont: { family: 'Hanken' }, callbacks: { label: (c) => ` ${c.dataset.label}: ${isMoney ? money(c.raw) : c.raw}` } },
        },
      },
      plugins: [{
        id: 'guide', // hairline under the pointer on line charts
        afterDraw(chart) {
          const active = chart.tooltip && chart.tooltip.getActiveElements();
          if (!line || !active || !active.length) return;
          const { ctx, chartArea } = chart; const x = active[0].element.x;
          ctx.save(); ctx.strokeStyle = css('--line-strong'); ctx.beginPath(); ctx.moveTo(x, chartArea.top); ctx.lineTo(x, chartArea.bottom); ctx.stroke(); ctx.restore();
        },
      }],
    });
  }
  function all() { charts.splice(0).forEach((c) => c.destroy()); document.querySelectorAll('canvas[data-chart]').forEach((c) => charts.push(draw(c))); }
  (document.fonts ? document.fonts.ready : Promise.resolve()).then(all);
  document.addEventListener('themechange', all);
  // Every chart can be read as a table.
  document.querySelectorAll('[data-table-toggle]').forEach((b) => b.addEventListener('click', () => {
    const card = b.closest('.card'); const table = card.querySelector('.chart-table'); const chart = card.querySelector('.chart');
    table.hidden = !table.hidden; chart.hidden = !table.hidden; b.textContent = table.hidden ? 'Show table' : 'Show chart';
  }));
})();
