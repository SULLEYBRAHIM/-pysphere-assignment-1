// node build.js   Turns manual.html into ../Pharmacy-POS-Manual.pdf.
// Needs Playwright and pdftotext. Runs twice: the first pass finds page numbers.
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');
(async () => {
  const out = path.join(__dirname, '../Pharmacy-POS-Manual.pdf');
  const b = await chromium.launch();
  const p = await b.newPage();
  await p.goto('file://' + path.join(__dirname, 'manual.html'));
  await p.evaluate(() => document.fonts.ready);
  const save = () => p.pdf({ path: out, preferCSSPageSize: true, printBackground: true, outline: true, tagged: true });
  await save();
  const pages = execFileSync('pdftotext', ['-layout', out, '-']).toString().split('\f');
  const at = {};
  pages.forEach((t, i) => { const m = /^\s*Chapter (\d+)\s*$/m.exec(t); if (m) at['c' + m[1]] = i + 1; });
  await p.evaluate((n) => document.querySelectorAll('[data-p]').forEach((s) => { s.textContent = n[s.dataset.p]; }), at);
  await save();
  await b.close();
  console.log(at, pages.length - 1, 'pages');
})();
