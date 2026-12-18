'use strict';
(async () => {
  const invoke = (cmd, args) => window.__TAURI_INTERNALS__.invoke(cmd, args || {});
  const q = new URLSearchParams(location.search);
  const info = await invoke('ui_info');
  const s = info.strings;
  const $ = (id) => document.getElementById(id);
  document.documentElement.lang = info.lang;
  document.documentElement.dir = info.lang === 'ar' ? 'rtl' : 'ltr';
  $('title').textContent = q.get('kind') === 'kitchen' ? s.askKitchenPrinter : s.askReceiptPrinter;
  $('body').textContent = s.askPrinterDetail;
  let names = [];
  try { names = JSON.parse(q.get('names') || '[]'); } catch {}
  const label = (n) => info.printers.find((p) => p.name === n)?.label || n;
  const add = (text, action, value, ghost) => {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = ghost ? 'btn ghost' : 'btn';
    b.textContent = text;
    b.addEventListener('click', () => invoke('ui_action', { action, value }));
    $('actions').append(b);
  };
  names.forEach((n, i) => add(label(n), 'printer', n, i > 0));
  add(s.cancel, 'cancel', null, true);
  document.querySelector('.btn')?.focus();
})();
