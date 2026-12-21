// Asks for confirmation when a submit button carries data-confirm
function confirmAction(ev) {
  const btn = ev.submitter;
  if (btn && btn.dataset.confirm && !window.confirm(btn.dataset.confirm)) {
    ev.preventDefault();
    return false;
  }
  return true;
}

document.addEventListener('submit', function (ev) {
  const form = ev.target;
  if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
    ev.preventDefault();
  }
});

// Close alerts after a while
setTimeout(function () {
  document.querySelectorAll('.alert-success').forEach(function (a) {
    a.style.transition = 'opacity .5s';
    a.style.opacity = '0';
    setTimeout(function () { a.remove(); }, 600);
  });
}, 5000);
