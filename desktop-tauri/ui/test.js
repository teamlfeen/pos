'use strict';
(async () => {
  const q = new URLSearchParams(location.search);
  const info = await window.__TAURI_INTERNALS__.invoke('ui_info', {});
  const s = info.strings;
  document.documentElement.dir = q.get('lang') === 'en' ? 'ltr' : 'rtl';
  document.getElementById('title').textContent = `${s.appName} — ${s.testTitle}`;
  document.getElementById('printer').textContent = `${q.get('role') === 'kitchen' ? s.kitchenPrinter : s.receiptPrinter}: ${q.get('printer') || s.defaultPrinter}`;
  document.getElementById('line').textContent = s.testLine;
  document.getElementById('when').textContent = q.get('when') || '';
})();
