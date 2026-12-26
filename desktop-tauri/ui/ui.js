'use strict';
// الشاشات المحلية: welcome (ربط الجهاز)، checking، locked (اشتراك منتهٍ أو موقوف)، revoked (أُلغي فمُسحت البيانات)، offline (انتهت المهلة دون اتصال)،
// noconn (صفحة من البوابة لم تُحمَّل دون اتصال؛ نقطة البيع تعمل من نسختها المحفوظة)
// Tauri: الأوامر عبر IPC (بدل preload في Electron)
const invoke = (cmd, args) => window.__TAURI_INTERNALS__.invoke(cmd, args || {});
window.desktopUi = {
  send: (action, value) => invoke('ui_action', { action, value: value == null ? null : String(value) }),
  info: () => invoke('ui_info'),
};

(async () => {
  const q = new URLSearchParams(location.search);
  const name = q.get('screen') || 'welcome';
  const info = await window.desktopUi.info();
  const s = info.strings;
  const $ = (id) => document.getElementById(id);
  document.documentElement.lang = info.lang;
  document.documentElement.dir = info.lang === 'ar' ? 'rtl' : 'ltr';
  document.title = s.appName;

  const screens = {
    welcome: [s.welcomeTitle, s.welcomeBody, [[s.welcomeAction, 'link']]],
    // أول تشغيل بعد الانتقال من نسخة Electron: الدخول مرة واحدة يربط الجهاز نفسه تلقائيًا
    migrated: [s.migratedTitle, s.migratedBody, [[s.welcomeAction, 'link']]],
    checking: [s.appName, s.checking, []],
    locked: [s.lockedTitle, q.get('msg') || s.lockedBody, [[s.lockedAction, 'subscription'], [s.retry, 'retry', true]]],
    revoked: [s.revokedTitle, s.revokedBody, [[s.revokedAction, 'link']]],
    offline: [s.offlineTitle, s.offlineBody.replace(':h', q.get('h') || '72'), [[s.retry, 'retry']]],
    noconn: q.get('pos')
      ? [s.noconnTitle, s.noconnPosBody, [[s.retry, 'retry']]]
      : [s.noconnTitle, s.noconnBody, [[s.noconnPos, 'pos'], [s.retry, 'retry', true]]],
  };
  const [title, body, actions] = screens[name] || screens.welcome;
  $('title').textContent = title;
  $('body').textContent = body;
  $('spinner').hidden = name !== 'checking';
  // فواتير بيعت دون اتصال ولم تصل للخادم بعد: تُرفع تلقائيًا من نقطة البيع حين يعود الاتصال
  if (info.pending > 0 && name !== 'checking') {
    $('pending').hidden = false;
    $('pending').textContent = s.pendingSales.replace(':n', info.pending);
  }
  document.body.dataset.screen = name;
  for (const [label, action, ghost] of actions) {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = ghost ? 'btn ghost' : 'btn';
    b.textContent = label;
    b.dataset.action = action;
    b.addEventListener('click', () => {
      b.disabled = true;
      window.desktopUi.send(action);
    });
    $('actions').append(b);
  }

  // عنوان الخادم: في شاشة الترحيب، أو من القائمة (edit=1)
  if (name === 'welcome' || q.get('edit')) {
    $('server-box').hidden = false;
    $('server-box').open = Boolean(q.get('edit'));
    $('server-label').textContent = s.server;
    $('server-save').textContent = s.serverSave;
    $('server-hint').textContent = s.serverHint;
    $('server').value = info.server;
    $('server-form').addEventListener('submit', (e) => {
      e.preventDefault();
      const v = $('server').value.trim();
      const ok = /^https:\/\/[^\s/]+/i.test(v) || /^http:\/\/(127\.0\.0\.1|localhost)(:\d+)?/i.test(v);
      $('server-hint').textContent = ok ? s.serverHint : s.serverInvalid;
      $('server-hint').classList.toggle('err', !ok);
      if (ok) window.desktopUi.send('server', v);
    });
  }
  $('ver').textContent = `${s.version} ${info.version}`;
  document.querySelector('.btn')?.focus();
})();
