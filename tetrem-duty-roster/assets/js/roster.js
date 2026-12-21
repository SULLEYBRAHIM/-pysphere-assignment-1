/* Roster grid editing: select cells, set codes with the palette or the keyboard, save over fetch. */
(function () {
  const table = document.getElementById('roster');
  if (!table) return;

  const year = +table.dataset.year;
  const month = +table.dataset.month;
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const status = document.getElementById('save-status');
  const palette = document.getElementById('palette');
  const colors = {};
  const validCodes = new Set();
  palette.querySelectorAll('.code-btn').forEach(function (b) {
    if (b.dataset.code) {
      validCodes.add(b.dataset.code);
      colors[b.dataset.code] = getComputedStyle(b).getPropertyValue('--c').trim();
    }
  });
  const hours = window.SHIFT_HOURS || {};

  let selected = [];
  let anchor = null;

  function cellsOfRow(tr) { return Array.from(tr.querySelectorAll('td.cell')); }

  function clearSelection() {
    selected.forEach(function (c) { c.classList.remove('selected'); });
    selected = [];
  }

  function select(cell, mode) {
    if (mode === 'range' && anchor && anchor.parentElement === cell.parentElement) {
      const row = cellsOfRow(cell.parentElement);
      const a = row.indexOf(anchor), b = row.indexOf(cell);
      clearSelection();
      row.slice(Math.min(a, b), Math.max(a, b) + 1).forEach(function (c) { c.classList.add('selected'); selected.push(c); });
      return;
    }
    if (mode === 'toggle') {
      if (cell.classList.contains('selected')) {
        cell.classList.remove('selected');
        selected = selected.filter(function (c) { return c !== cell; });
      } else {
        cell.classList.add('selected');
        selected.push(cell);
      }
    } else {
      clearSelection();
      cell.classList.add('selected');
      selected.push(cell);
    }
    anchor = cell;
    cell.focus({ preventScroll: true });
  }

  function pad(n) { return String(n).padStart(2, '0'); }

  function paint(cell, code) {
    cell.dataset.code = code;
    const span = cell.querySelector('span');
    span.textContent = code;
    if (code) span.style.setProperty('--c', colors[code] || '#999');
    else span.style.removeProperty('--c');
  }

  function recount(rows) {
    // per-staff totals
    rows.forEach(function (tr) {
      const counts = {};
      cellsOfRow(tr).forEach(function (c) { if (c.dataset.code) counts[c.dataset.code] = (counts[c.dataset.code] || 0) + 1; });
      let hrs = 0;
      tr.querySelectorAll('td[data-tot]').forEach(function (td) {
        const k = td.dataset.tot;
        if (k === 'hours') return;
        td.textContent = counts[k] || 0;
        hrs += (counts[k] || 0) * (hours[k] || 0);
      });
      const h = tr.querySelector('td[data-tot="hours"]');
      if (h) h.textContent = (Math.round(hrs * 10) / 10).toString();
    });
    // per-day coverage
    table.querySelectorAll('tr.coverage').forEach(function (cov) {
      const code = cov.dataset.cover, min = +cov.dataset.min;
      cov.querySelectorAll('td[data-day]').forEach(function (td) {
        const day = td.dataset.day;
        const n = table.querySelectorAll('tbody td.cell[data-day="' + day + '"][data-code="' + code + '"]').length;
        td.textContent = n;
        td.classList.toggle('short', n < min);
      });
    });
  }

  function show(msg, kind) {
    status.textContent = msg;
    status.className = 'save-status no-print show ' + (kind || '');
    clearTimeout(show.t);
    show.t = setTimeout(function () { status.classList.remove('show'); }, kind === 'error' ? 6000 : 1800);
  }

  function apply(code) {
    if (!selected.length) { show('Click a cell first.', 'error'); return; }
    const cells = selected.slice();
    const before = cells.map(function (c) { return c.dataset.code; });
    const payload = cells.map(function (c) {
      return { staff_id: +c.parentElement.dataset.staff, date: year + '-' + pad(month) + '-' + pad(+c.dataset.day), code: code };
    });
    cells.forEach(function (c) { paint(c, code); c.classList.add('saving'); });
    const rows = Array.from(new Set(cells.map(function (c) { return c.parentElement; })));
    recount(rows);
    show('Saving…');
    fetch('api/roster_cell.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ cells: payload }),
      credentials: 'same-origin'
    }).then(function (r) {
      return r.json().catch(function () { return { ok: false, error: 'Server error ' + r.status }; });
    }).then(function (res) {
      cells.forEach(function (c) { c.classList.remove('saving'); });
      if (!res.ok) throw new Error(res.error || 'Not saved');
      show('Saved ' + res.saved + ' cell' + (res.saved === 1 ? '' : 's'), 'ok');
    }).catch(function (err) {
      cells.forEach(function (c, i) { paint(c, before[i]); c.classList.remove('saving'); });
      recount(rows);
      show(err.message + ' – change undone.', 'error');
    });
    // move along the row after a single edit, the way people fill the paper sheet
    if (cells.length === 1) {
      const next = cells[0].nextElementSibling;
      if (next && next.classList.contains('cell')) select(next);
    }
  }

  table.addEventListener('click', function (ev) {
    const cell = ev.target.closest('td.cell');
    if (!cell) return;
    select(cell, ev.shiftKey ? 'range' : (ev.ctrlKey || ev.metaKey ? 'toggle' : 'single'));
  });

  table.addEventListener('keydown', function (ev) {
    const cell = ev.target.closest('td.cell');
    if (!cell) return;
    const key = ev.key.toUpperCase();
    if (validCodes.has(key) && !ev.ctrlKey && !ev.metaKey && !ev.altKey) {
      ev.preventDefault();
      if (!selected.includes(cell)) select(cell);
      apply(key);
      return;
    }
    if (ev.key === 'Delete' || ev.key === 'Backspace') { ev.preventDefault(); apply(''); return; }
    const moves = { ArrowRight: [0, 1], ArrowLeft: [0, -1], ArrowDown: [1, 0], ArrowUp: [-1, 0] };
    if (moves[ev.key]) {
      ev.preventDefault();
      const [dr, dc] = moves[ev.key];
      const tr = cell.parentElement;
      const rowCells = cellsOfRow(tr);
      const idx = rowCells.indexOf(cell);
      let target = null;
      if (dr === 0) target = rowCells[idx + dc];
      else {
        const otherRow = dr > 0 ? tr.nextElementSibling : tr.previousElementSibling;
        if (otherRow) target = cellsOfRow(otherRow)[idx];
      }
      if (target) select(target, ev.shiftKey ? 'range' : 'single');
    }
  });

  palette.addEventListener('click', function (ev) {
    const b = ev.target.closest('.code-btn');
    if (b) apply(b.dataset.code);
  });
})();
