// The till. Money is integer cents. The server re-prices every sale and refuses
// it if its total differs from the one shown here.
'use strict';
(() => {
  const $ = (id) => document.getElementById(id);
  const cfg = JSON.parse($('pos-config').textContent);
  const csrf = document.querySelector('meta[name=csrf]').content;
  const methods = ['cash', 'card', 'mobile'];

  let cart = [];        // {id, label, unit, image, price, taxBp, rx, stock, qty}
  let customer = null;  // {id, name, allergies}
  let heldId = null;    // set while a recalled cart is open
  let token = newToken();
  let totals = null;    // null when the discount can't be read

  function newToken() {
    return Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');
  }
  function toCents(v) {
    const m = /^(\d{1,10})(?:\.(\d{1,2}))?$/.exec(String(v).trim() || '0');
    return m ? Number(m[1]) * 100 + Number((m[2] || '').padEnd(2, '0')) : NaN;
  }
  const dec = (c) => Math.floor(c / 100) + '.' + String(c % 100).padStart(2, '0');
  const money = (c) => cfg.currency + (c / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  // Same as div_round() in helpers.php; BigInt because the products can pass 2^53.
  const divRound = (a, b, by) => (by === 0 ? 0 : Number((2n * BigInt(a) * BigInt(b) + BigInt(by)) / (2n * BigInt(by))));

  // Same steps as price_cart() in includes/sales.php.
  function price() {
    const v = toCents($('discount').value);
    const percent = $('discount-type').value === 'percent';
    const subtotal = cart.reduce((s, l) => s + l.price * l.qty, 0);
    if (Number.isNaN(v) || (percent && v > 10000)) return null;
    const discount = percent ? divRound(subtotal, v, 10000) : v;
    if (discount > subtotal) return null;
    let run = 0, given = 0, tax = 0;
    for (const l of cart) {
      const net = l.price * l.qty;
      run += net;
      const upTo = divRound(discount, run, subtotal);
      tax += divRound(net - (upTo - given), l.taxBp, 10000);
      given = upTo;
    }
    return { subtotal, discount, tax, total: subtotal - discount + tax };
  }

  async function api(url, data) {
    let res, out;
    try {
      res = await fetch('api/' + url, data ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': csrf }, body: JSON.stringify(data) } : {});
      out = await res.json();
    } catch (err) {
      throw new Error('No answer from the server. Check the connection and try again.');
    }
    if (res.status === 401) { location.href = 'login.php'; }
    if (!res.ok) throw new Error(out.error || 'Something went wrong.');
    return out;
  }

  // textContent throughout: names come from the database.
  function el(tag, props = {}, ...kids) {
    const n = Object.assign(document.createElement(tag), props);
    n.append(...kids);
    return n;
  }
  const label = (m) => [m.name, m.strength, m.form].filter(Boolean).join(' ');

  // --- Search -------------------------------------------------------------
  let seq = 0, timer;
  async function search(q, scanned) {
    const mine = ++seq;
    let r;
    try { r = await api('medicines.php?q=' + encodeURIComponent(q)); } catch (err) { note($('results'), err.message); return; }
    // A scan is always acted on; typed searches are dropped once a newer one starts.
    if (scanned && (r.exact || r.items.length === 1)) { add(r.items[0]); if ($('search').value.trim() === q) { $('search').value = ''; search(''); } return; }
    if (mine !== seq) return;
    if (!r.items.length) { note($('results'), q ? `Nothing matches "${q}".` : 'No medicines on sale yet.'); return; }
    $('results').replaceChildren(...r.items.map((m) => {
      const out = Number(m.on_hand) === 0;
      const name = el('strong', { textContent: label(m) });
      const b = el('button', { type: 'button', className: 'med', disabled: out, onclick: () => { add(m); $('search').select(); } },
        el('img', { src: m.image, alt: '', loading: 'lazy' }), name,
        el('span', { className: 'price', textContent: money(toCents(m.sell_price)) }),
        el('small', { textContent: [m.generic_name, m.unit, m.shelf && 'shelf ' + m.shelf].filter(Boolean).join(', ') }),
        el('small', { className: 'stock', textContent: out ? 'Out of stock' : m.on_hand + ' in stock' }));
      if (Number(m.rx_required)) name.append(' ', el('span', { className: 'tag rx', textContent: 'Rx' }));
      return b;
    }));
  }
  function note(box, text) { box.replaceChildren(el('p', { className: 'empty', textContent: text })); }
  $('search').addEventListener('input', (e) => { clearTimeout(timer); timer = setTimeout(() => search(e.target.value.trim()), 180); });
  $('search').addEventListener('keydown', (e) => {
    if (e.key !== 'Enter') return;
    e.preventDefault();
    clearTimeout(timer);
    if (e.target.value.trim()) search(e.target.value.trim(), true);
  });

  // --- Cart ---------------------------------------------------------------
  const toLine = (m, qty) => ({ id: Number(m.id), label: label(m), unit: m.unit, image: m.image, price: toCents(m.sell_price), taxBp: toCents(m.tax_rate), rx: !!Number(m.rx_required), stock: Number(m.on_hand), qty });
  function add(m) {
    const fresh = toLine(m, 1);
    const line = cart.find((l) => l.id === fresh.id);
    if (line) { Object.assign(line, fresh, { qty: line.qty + 1 }); } else { cart.push(fresh); }
    draw();
  }
  function setQty(line, v) {
    const n = Math.min(10000, Math.max(0, parseInt(v, 10) || 0));
    if (n === 0) cart = cart.filter((l) => l !== line); else line.qty = n;
    draw();
  }
  function draw() {
    if (!cart.length) note($('lines'), 'The cart is empty. Scan or search to add a medicine.');
    else {
      $('lines').replaceChildren(...cart.map((l) => {
        const over = l.qty > l.stock;
        const n = el('div', { className: 'line' + (over ? ' over' : '') },
          el('img', { className: 'thumb', src: l.image, alt: '', width: 44, height: 44 }),
          el('div', { className: 'what' }, el('strong', { textContent: l.label }), el('small', { textContent: `${money(l.price)} per ${l.unit}` })),
          el('div', { className: 'qty' },
            el('button', { type: 'button', textContent: '−', ariaLabel: 'One less ' + l.label, onclick: () => setQty(l, l.qty - 1) }),
            el('input', { value: l.qty, inputMode: 'numeric', ariaLabel: 'Quantity of ' + l.label, onchange: (e) => setQty(l, e.target.value) }),
            el('button', { type: 'button', textContent: '+', ariaLabel: 'One more ' + l.label, onclick: () => setQty(l, l.qty + 1) })),
          el('span', { className: 'amt', textContent: money(l.price * l.qty) }),
          el('button', { type: 'button', className: 'link', textContent: 'Remove', ariaLabel: 'Remove ' + l.label, onclick: () => setQty(l, 0) }));
        if (l.rx) n.querySelector('strong').append(' ', el('span', { className: 'tag rx', textContent: 'Rx' }));
        if (over) n.append(el('small', { className: 'warnline', textContent: l.stock ? `Only ${l.stock} in stock` : 'Out of stock' }));
        return n;
      }));
    }
    totals = price();
    const t = totals || { subtotal: cart.reduce((s, l) => s + l.price * l.qty, 0), discount: 0, tax: 0, total: 0 };
    $('subtotal').textContent = money(t.subtotal);
    $('less').textContent = totals ? (t.discount ? '-' : '') + money(t.discount) : 'Not valid';
    $('tax').textContent = money(t.tax);
    $('total').textContent = totals ? money(t.total) : 'Check discount';
    $('discount').setAttribute('aria-invalid', String(!totals));
    $('pay').disabled = !cart.length || !totals || cart.some((l) => l.qty > l.stock);
    $('hold').disabled = $('clear').disabled = !cart.length;
  }
  function reset() {
    cart = []; heldId = null; token = newToken();
    $('discount').value = ''; $('discount-type').value = 'percent';
    pick(null); draw();
    $('pay-form').reset();
    $('search').value = ''; search('');
    $('search').focus();
  }
  $('discount').addEventListener('input', draw);
  $('discount-type').addEventListener('change', draw);
  $('clear').addEventListener('click', () => { if (confirm('Empty this cart?')) reset(); });

  // --- Customer -----------------------------------------------------------
  let cseq = 0;
  function pick(c) {
    customer = c;
    cseq++;
    $('customer').value = c ? c.name : '';
    $('customer-results').hidden = true;
    $('allergy').hidden = !(c && c.allergies);
    $('allergy').textContent = c && c.allergies ? 'Allergies: ' + c.allergies : '';
  }
  $('customer').addEventListener('input', async (e) => {
    const typed = e.target.value;
    if (customer) { pick(null); e.target.value = typed; } // editing the name unlinks the record
    const mine = ++cseq;
    if (!typed.trim()) { $('customer-results').hidden = true; return; }
    let r;
    try { r = await api('customers.php?q=' + encodeURIComponent(typed.trim())); } catch (err) { return; }
    if (mine !== cseq) return;
    $('customer-results').replaceChildren(...(r.items.length
      ? r.items.map((c) => el('button', { type: 'button', textContent: c.name + (c.phone ? ', ' + c.phone : ''), onclick: () => pick(c) }))
      : [el('p', { className: 'empty', textContent: 'No match. Add them on the Customers page.' })]));
    $('customer-results').hidden = false;
  });
  $('customer').addEventListener('blur', () => setTimeout(() => {
    if ($('customer-results').contains(document.activeElement)) return;
    $('customer-results').hidden = true;
    if (!customer) $('customer').value = ''; // leftover text would look like a linked customer
  }, 200));

  // --- Payment ------------------------------------------------------------
  const f = $('pay-form').elements;
  const payInput = (m) => $('pay-' + m);
  function openPay() {
    if ($('pay').disabled || document.querySelector('dialog[open]')) return;
    const rx = cart.some((l) => l.rx);
    $('pay-total').textContent = money(totals.total);
    $('rx').hidden = !rx;
    $('approver').hidden = !(rx && cfg.needsApprover);
    f.rx_patient.required = f.rx_prescriber.required = rx;
    f.approver_username.required = f.approver_password.required = rx && cfg.needsApprover;
    if (rx && customer && !f.rx_patient.value) f.rx_patient.value = customer.name;
    methods.forEach((m) => { payInput(m).value = ''; });
    $('pay-error').hidden = true;
    change();
    $('pay-dialog').showModal();
    (rx ? f.rx_patient : payInput('cash')).focus();
  }
  function change() {
    const p = methods.map((m) => toCents(payInput(m).value));
    const sum = p.reduce((a, b) => a + b, 0);
    let msg, ok = false;
    if (Number.isNaN(sum)) msg = 'Enter amounts as digits, e.g. 12.50';
    else if (sum < totals.total) msg = 'Still to pay ' + money(totals.total - sum);
    else if (sum - totals.total > p[0]) msg = "Card and mobile can't be more than the total";
    else { ok = true; msg = 'Change ' + money(sum - totals.total); }
    $('change').textContent = msg;
    $('finish').disabled = !ok;
  }
  methods.forEach((m) => payInput(m).addEventListener('input', change));
  document.querySelectorAll('[data-rest]').forEach((b) => b.addEventListener('click', () => {
    const others = methods.filter((m) => m !== b.dataset.rest).reduce((s, m) => s + (toCents(payInput(m).value) || 0), 0);
    payInput(b.dataset.rest).value = dec(Math.max(0, totals.total - others));
    change();
  }));
  $('pay').addEventListener('click', openPay);
  $('pay-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    if ($('finish').disabled) return;
    $('finish').disabled = true;
    $('pay-error').hidden = true;
    try {
      // The token stays the same on a retry, so a sale that did go through isn't repeated.
      const r = await api('checkout.php', {
        token, expected_total: dec(totals.total), held_id: heldId, customer_id: customer && customer.id,
        items: cart.map((l) => ({ id: l.id, qty: l.qty })),
        discount_type: $('discount-type').value, discount_value: $('discount').value.trim(),
        payments: Object.fromEntries(methods.map((m) => [m, payInput(m).value.trim()])),
        rx: { patient: f.rx_patient.value, prescriber: f.rx_prescriber.value, reference: f.rx_reference.value },
        approver: { username: f.approver_username.value, password: f.approver_password.value },
      });
      $('pay-dialog').close();
      $('done-number').textContent = r.number;
      $('done-change').textContent = 'Change ' + money(toCents(r.change));
      $('receipt-frame').src = 'receipt.php?id=' + r.id;
      reset();
      $('done-dialog').showModal();
    } catch (err) {
      $('pay-error').textContent = err.message;
      $('pay-error').hidden = false;
      f.approver_password.value = '';
      await refresh();
      if (!totals || !cart.length) $('pay-dialog').close();
      else { $('pay-total').textContent = money(totals.total); change(); }
    } finally {
      delete $('pay-form').dataset.sent;
    }
  });
  $('done-dialog').addEventListener('close', () => $('search').focus());
  $('print').addEventListener('click', () => $('receipt-frame').contentWindow.print());

  // Pulls current prices and stock for everything in the cart.
  async function refresh() {
    if (!cart.length) return;
    try {
      const r = await api('medicines.php?ids=' + cart.map((l) => l.id).join(','));
      const now = new Map(r.items.map((m) => [Number(m.id), m]));
      cart = cart.filter((l) => now.has(l.id)).map((l) => toLine(now.get(l.id), l.qty));
      draw();
    } catch (err) { /* keep what is on screen; the server checks again at payment */ }
  }

  // --- Held sales ---------------------------------------------------------
  $('hold').addEventListener('click', async () => {
    if (!cart.length) return;
    $('hold').disabled = true;
    try {
      await api('held.php', {
        label: customer ? customer.name : `Walk-in, ${cart[0].label}`, replaces: heldId,
        cart: { items: cart.map((l) => ({ id: l.id, qty: l.qty })), customer, discount: $('discount').value, type: $('discount-type').value },
      });
      reset();
    } catch (err) { alert(err.message); draw(); }
  });
  async function showHeld() {
    let r;
    try { r = await api('held.php'); } catch (err) { alert(err.message); return; }
    if (!r.items.length) note($('held-list'), 'No sales on hold.');
    else {
      $('held-list').replaceChildren(...r.items.map((h) => el('div', { className: 'held' },
        el('div', {}, el('strong', { textContent: h.label }), el('small', { textContent: `${h.cart.items.length} item(s), held ${h.created_at.slice(0, 16)}` })),
        el('button', { type: 'button', className: 'btn main', textContent: 'Open', onclick: () => recall(h) }),
        el('button', { type: 'button', className: 'btn', textContent: 'Delete', onclick: async () => { if (confirm('Delete this held sale?')) { try { await api('held.php', { action: 'delete', id: h.id }); } catch (err) { alert(err.message); } showHeld(); } } }))));
    }
    if (!$('held-dialog').open) $('held-dialog').showModal();
  }
  async function recall(h) {
    if (cart.length && !confirm('Replace the cart on screen?')) return;
    let r;
    try { r = await api('medicines.php?ids=' + h.cart.items.map((i) => i.id).join(',')); } catch (err) { alert(err.message); return; }
    $('held-dialog').close();
    reset();
    const now = new Map(r.items.map((m) => [Number(m.id), m]));
    cart = h.cart.items.filter((i) => now.has(i.id)).map((i) => toLine(now.get(i.id), i.qty));
    heldId = h.id;
    $('discount').value = h.cart.discount; $('discount-type').value = h.cart.type;
    pick(h.cart.customer); draw();
    if (cart.length < h.cart.items.length) alert('Some items are no longer on sale and were left out.');
  }
  $('held-open').addEventListener('click', showHeld);

  document.addEventListener('keydown', (e) => {
    if (!['F2', 'F4', 'F8'].includes(e.key) || e.altKey) return;
    e.preventDefault();
    if (document.querySelector('dialog[open]')) return;
    if (e.key === 'F2') $('search').select();
    if (e.key === 'F4') openPay();
    if (e.key === 'F8') $('hold').click();
  });
  window.addEventListener('beforeunload', (e) => { if (cart.length) e.preventDefault(); });
  draw();
  search('');
})();
