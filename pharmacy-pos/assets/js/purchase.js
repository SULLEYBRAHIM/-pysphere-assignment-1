// Add and remove delivery lines, and keep a running total.
'use strict';
const body = document.getElementById('purchase-lines');
const tpl = document.getElementById('line-template');
const out = document.getElementById('purchase-total');
let next = body.children.length;

function total() {
  let sum = 0;
  for (const tr of body.children) {
    sum += Math.round((parseFloat(tr.querySelector('[data-cost]').value) || 0) * 100) * (parseInt(tr.querySelector('[data-qty]').value, 10) || 0);
  }
  out.textContent = 'Total ' + out.dataset.currency + (sum / 100).toLocaleString('en-US', { minimumFractionDigits: 2 });
}
document.getElementById('add-line').addEventListener('click', () => {
  const holder = document.createElement('tbody');
  holder.innerHTML = tpl.innerHTML.replaceAll('__I__', String(next++));
  const tr = holder.firstElementChild;
  body.append(tr);
  tr.querySelector('select').focus();
});
body.addEventListener('click', (e) => {
  if (!e.target.closest('[data-remove]')) return;
  if (body.children.length > 1) e.target.closest('tr').remove();
  else body.querySelectorAll('input,select').forEach((i) => { i.value = ''; });
  total();
});
body.addEventListener('input', total);
total();
