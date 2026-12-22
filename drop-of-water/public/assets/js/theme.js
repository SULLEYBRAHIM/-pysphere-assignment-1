// Runs before the page paints, so dark mode never flashes white.
(function () {
  let saved = null;
  try { saved = localStorage.getItem('dow-theme'); } catch (e) { /* private mode */ }
  document.documentElement.dataset.theme = saved || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
  try { if (localStorage.getItem('dow-side') === '1') document.documentElement.classList.add('collapsed'); } catch (e) { /* same */ }
})();
