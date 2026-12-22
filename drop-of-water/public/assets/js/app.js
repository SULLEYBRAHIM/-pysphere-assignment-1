/* Page behaviour. No framework and no inline scripts (the security policy blocks those). */
(function () {
  'use strict';
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => Array.from(el.querySelectorAll(s));
  const root = document.documentElement;
  const base = document.body.dataset.base || '';
  const csrf = document.body.dataset.csrf || '';
  const save = (k, v) => { try { localStorage.setItem(k, v); } catch (e) { /* private mode */ } };

  /** fetch() with our headers. Rejects with a readable message. */
  async function call(path, body) {
    let reply;
    try {
      reply = await fetch(base + path, { method: body ? 'POST' : 'GET', body, headers: { 'X-Requested-With': 'fetch', 'X-CSRF-Token': csrf }, credentials: 'same-origin' });
    } catch (e) {
      throw new Error('No connection to the server. Check the network and try again.');
    }
    if (reply.status === 401) { location.href = base + '/login'; }
    const data = await reply.json().catch(() => ({ error: 'The server sent an unexpected answer.' }));
    if (!reply.ok) { throw Object.assign(new Error(data.error || 'That did not work.'), { errors: data.errors || {} }); }
    lastRequest = Date.now();
    return data;
  }
  const debounce = (fn, wait) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), wait); }; };
  const el = (tag, text, cls) => { const n = document.createElement(tag); if (text !== undefined) n.textContent = text; if (cls) n.className = cls; return n; };

  /* ---- navigation, theme, menus ---- */
  document.addEventListener('click', (e) => {
    const t = e.target.closest('[data-act],[data-dialog],[data-close],[data-reveal],[data-print],[data-dismiss]');
    if (t) {
      if (t.dataset.act === 'theme') {
        root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
        save('dow-theme', root.dataset.theme);
        document.dispatchEvent(new Event('themechange'));
      } else if (t.dataset.act === 'side') {
        if (matchMedia('(max-width:860px)').matches) {
          root.classList.toggle('nav-open');
        } else {
          root.classList.toggle('collapsed');
          save('dow-side', root.classList.contains('collapsed') ? '1' : '0');
        }
      } else if (t.dataset.dialog) {
        const d = $(t.dataset.dialog); if (d) d.showModal();
      } else if ('close' in t.dataset) {
        t.closest('dialog').close();
      } else if ('reveal' in t.dataset) {
        const input = $('input', t.parentElement);
        input.type = input.type === 'password' ? 'text' : 'password';
        t.setAttribute('aria-label', input.type === 'password' ? 'Show password' : 'Hide password');
      } else if ('print' in t.dataset) {
        window.print();
      } else if ('dismiss' in t.dataset) {
        t.closest('.alert').remove();
      }
    }
    $$('details.menu[open]').forEach((d) => { if (!d.contains(e.target)) d.open = false; });
    const link = e.target.closest('a[href]');
    if (link && !link.target && !link.hasAttribute('download') && !e.ctrlKey && !e.metaKey && !link.getAttribute('href').startsWith('#') && !/export=|\/pdf/.test(link.href)) root.classList.add('loading');
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') { root.classList.remove('nav-open'); $$('details.menu[open]').forEach((d) => { d.open = false; }); }
  });
  window.addEventListener('pageshow', () => { root.classList.remove('loading'); $$('[aria-busy=true]').forEach((b) => b.removeAttribute('aria-busy')); });

  /* ---- confirmation and loading on every form ---- */
  const confirmBox = $('#confirm-dialog');
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (form.method === 'dialog') return;
    if (form.dataset.confirm && !form.dataset.sure && confirmBox) {
      e.preventDefault();
      $('h2', confirmBox).textContent = form.dataset.confirm;
      $('p', confirmBox).textContent = form.dataset.detail || '';
      const yes = $('[data-yes]', confirmBox);
      yes.textContent = form.dataset.yes || 'Continue';
      yes.classList.toggle('danger', 'danger' in form.dataset);
      yes.classList.toggle('primary', !('danger' in form.dataset));
      yes.onclick = () => { form.dataset.sure = '1'; confirmBox.close(); form.requestSubmit(); };
      confirmBox.showModal();
      return;
    }
    if (form.dataset.sent) { e.preventDefault(); return; } // second click while the first is on its way
    if (form.method === 'post') form.dataset.sent = '1';
    const button = e.submitter || $('button[type=submit],button:not([type])', form);
    if (button) button.setAttribute('aria-busy', 'true');
    root.classList.add('loading');
  });
  window.addEventListener('pageshow', () => $$('form').forEach((f) => { delete f.dataset.sent; delete f.dataset.sure; }));

  /* ---- filters: apply as soon as something is chosen, or typing stops ---- */
  $$('form[data-auto]').forEach((form) => {
    const go = debounce(() => form.requestSubmit(), 450);
    form.addEventListener('change', (e) => { if (e.target.type !== 'search' && (e.target.type !== 'date' || e.target.value)) go(); });
    $$('input[type=search]', form).forEach((i) => {
      i.addEventListener('input', go);
      if (i.value && i.hasAttribute('data-focus')) { i.focus(); i.setSelectionRange(i.value.length, i.value.length); }
    });
  });
  /* Phones show table rows as cards; each cell needs its column name. */
  $$('.stack-table').forEach((table) => {
    const names = $$('thead th', table).map((th) => th.textContent.trim());
    $$('tbody tr', table).forEach((tr) => Array.from(tr.children).forEach((td, i) => { td.dataset.label = names[i] || ''; }));
  });
  $$('[data-shows]').forEach((control) => { // a select or radio group that reveals related fields
    const name = control.dataset.shows;
    const update = () => {
      const value = control.matches('select') ? control.value : ($('input:checked', control) || {}).value;
      $$(`[data-when-${name}]`).forEach((n) => {
        const show = n.getAttribute(`data-when-${name}`).split(' ').includes(value);
        n.hidden = !show;
        if (!n.closest('[data-keep]')) $$('input,select,textarea', n).forEach((i) => { i.disabled = !show; });
      });
    };
    control.addEventListener('change', update); update();
  });

  /* A form in a dialog that came back with an error opens again. */
  const failed = $('dialog [aria-invalid=true]');
  if (failed) failed.closest('dialog').showModal();

  /* ---- member picker ---- */
  $$('.picker').forEach((picker) => {
    const input = $('input', picker); const list = $('ul', picker);
    const find = debounce(async () => {
      const q = input.value.trim();
      if (q.length < 2) { list.hidden = true; return; }
      try {
        const { members } = await call('/members/search?q=' + encodeURIComponent(q));
        list.replaceChildren(...(members.length ? members.map((m) => {
          const li = el('li'); const b = el('button'); b.type = 'button';
          const left = el('span'); left.append(el('b', m.name), el('small', ` ${m.no}, ${m.phone}`));
          b.append(left, el('small', m.standing));
          b.onclick = () => { const u = new URL(location.href); u.searchParams.set(picker.dataset.param || 'member', m.id); u.searchParams.delete('page'); location.href = u; };
          li.append(b); return li;
        }) : [Object.assign(el('li'), { innerHTML: '<p>No active member matches.</p>' })]));
        list.hidden = false;
      } catch (error) { list.replaceChildren(el('li', error.message)); list.hidden = false; }
    }, 220);
    input.addEventListener('input', find);
    input.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); const b = $('button', list); if (b && !list.hidden) b.click(); } if (e.key === 'ArrowDown') { const b = $('button', list); if (b) { e.preventDefault(); b.focus(); } } });
    list.addEventListener('keydown', (e) => { const move = { ArrowDown: 'nextElementSibling', ArrowUp: 'previousElementSibling' }[e.key]; if (move) { e.preventDefault(); const li = e.target.closest('li')[move]; ((li && $('button', li)) || input).focus(); } });
    document.addEventListener('click', (e) => { if (!picker.contains(e.target)) list.hidden = true; });
  });

  /* ---- live preview on the contribution form ---- */
  const payForm = $('#pay-form');
  if (payForm) {
    const panel = $('.quote'); const amount = $('#f_amount'); let turn = 0;
    const put = (k, v) => { const n = $(`[data-q=${k}]`, panel); if (n) n.textContent = v; };
    const refresh = async () => {
      const type = $('input[name=period_type]:checked', payForm).value;
      const typed = type === 'amount';
      amount.readOnly = !typed;
      $('#quantity-field').hidden = !['days', 'weeks', 'months'].includes(type);
      $('#until-field').hidden = type !== 'until';
      $('#quantity-field label').textContent = 'Number of ' + type;
      if ((typed && !amount.value.trim()) || (type === 'until' && !$('#f_until').value)) { panel.dataset.ready = ''; put('days', '0 days'); put('range', 'Enter an amount to see the days it covers'); return; }
      const mine = ++turn; panel.setAttribute('aria-busy', 'true');
      try {
        const q = await call('/contributions/quote', new FormData(payForm));
        if (mine !== turn) return; // a newer request is on its way
        if (!typed) amount.value = q.amount;
        put('days', q.days_text); put('range', q.range); put('amount', q.amount_text); put('rate', q.rate); put('previous', q.previous); put('expiry', q.expiry); put('next', q.next); put('credit', q.credit_after);
        put('used', q.credit_before ? `Includes ${q.credit_before} credit from earlier payments. ` : ''); put('arrears', q.arrears);
        put('error', '');
      } catch (error) { if (mine === turn) { put('days', '0 days'); put('range', ''); put('error', error.message); if (!typed) amount.value = ''; } }
      if (mine === turn) panel.removeAttribute('aria-busy');
    };
    const soon = debounce(refresh, 250);
    payForm.addEventListener('input', (e) => { if (['amount', 'quantity', 'until', 'period_type', 'date'].includes(e.target.name)) soon(); });
    refresh();
  }

  /* ---- calendar: choose a date for its details ---- */
  const dayBox = $('#day-dialog');
  if (dayBox) {
    document.addEventListener('click', async (e) => {
      const b = e.target.closest('[data-day]'); if (!b) return;
      const body = $('.day-body', dayBox);
      $('h2', dayBox).textContent = 'Loading…'; body.replaceChildren(); dayBox.showModal();
      try {
        const d = await call(`/calendar/${b.dataset.member}/${b.dataset.day}`);
        $('h2', dayBox).textContent = d.title;
        const dl = el('dl', undefined, 'rows');
        Object.entries(d.lines).forEach(([k, v]) => { const row = el('div'); row.append(el('dt', k), el('dd', v)); dl.append(row); });
        body.append(dl);
        if (d.receipt) { const a = el('a', 'Open the receipt', 'btn'); a.href = d.receipt; body.append(a); }
      } catch (error) { $('h2', dayBox).textContent = error.message; }
    });
  }

  /* ---- notifications ---- */
  const bell = $('#bell');
  if (bell) bell.addEventListener('toggle', () => { const pip = $('.pip', bell); if (bell.open && pip) { call('/notifications/read', new FormData()).then(() => pip.remove()).catch(() => {}); } });

  /* ---- automatic sign-out ---- */
  let lastRequest = Date.now();
  const minutes = Number(document.body.dataset.timeout || 0); const idleBox = $('#idle-dialog');
  if (minutes && idleBox) {
    let active = false;
    ['pointerdown', 'keydown', 'scroll'].forEach((n) => document.addEventListener(n, () => { active = true; }, { passive: true }));
    $('[data-stay]', idleBox).onclick = () => { call('/keep-alive', new FormData()).then(() => idleBox.close()).catch(() => location.reload()); };
    setInterval(() => {
      const idle = (Date.now() - lastRequest) / 1000; const left = minutes * 60 - idle;
      if (active && idle > 120 && !idleBox.open) { active = false; call('/keep-alive', new FormData()).catch(() => {}); return; }
      if (left <= 60 && !idleBox.open) idleBox.showModal();
      if (idleBox.open) $('[data-left]', idleBox).textContent = Math.max(0, Math.ceil(left));
      if (left <= -2) location.href = base + '/login';
    }, 1000);
  }
})();
