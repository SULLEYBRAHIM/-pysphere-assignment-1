// Shared by every page.
'use strict';
document.addEventListener('click', (e) => {
  if (e.target.closest('[data-menu]')) document.body.classList.add('menu-open');
  else if (!e.target.closest('.side')) document.body.classList.remove('menu-open');
  if (e.target.closest('[data-print]')) window.print();
  const close = e.target.closest('[data-close]');
  if (close) close.closest('dialog').close();
});
document.addEventListener('submit', (e) => {
  const f = e.target;
  if (f.dataset.confirm && !confirm(f.dataset.confirm)) { e.preventDefault(); return; }
  // getAttribute, because the refund form has a field called "method".
  if (f.getAttribute('method') !== 'post') return;
  if (f.dataset.sent) { e.preventDefault(); return; } // a double click must not submit twice
  f.dataset.sent = '1';
});
window.addEventListener('pageshow', () => document.querySelectorAll('form[data-sent]').forEach((f) => delete f.dataset.sent));
// Show a chosen picture before it is uploaded.
document.addEventListener('change', (e) => {
  const file = e.target.dataset.preview && e.target.files[0];
  if (file) document.getElementById(e.target.dataset.preview).src = URL.createObjectURL(file);
});
