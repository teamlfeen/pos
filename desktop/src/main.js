'use strict';
// لفين نقطة البيع لسطح المكتب (TAS-3110): نافذة لبوابة المتجر مرتبطة بترخيص جهاز يتحقق منه الخادم دوريًا.
// الإلغاء يمسح بيانات النسخة ويقفلها، والانتهاء يقفلها، وانقطاع الاتصال مسموح حتى offline_hours ثم تتوقف.
const path = require('node:path');
const os = require('node:os');
const { app, BrowserWindow, Menu, ipcMain, net, session, shell, dialog, nativeTheme, powerMonitor } = require('electron');
const store = require('./store');
const { classify, evaluate, offlineLeftMs, domainMove } = require('./license');
const { t, pick } = require('./i18n');

const VERSION = app.getVersion();
const PRELOAD = path.join(__dirname, 'preload.js');
// صفحات يُسمح بها قبل ربط الجهاز (الدخول والتحقق وكلمة المرور والربط)
// وصفحة الاشتراك: متجر منتهي الاشتراك يُحوَّل إليها من صفحة الربط، فيجدد منها بدل الدوران بين الصفحتين
const BEFORE_LINK = /^\/(login|logout|forgot-password|reset-password|password|two-factor|desktop-link|settings\/subscription)(\/|$)/;
// بوابات الدفع تُفتح داخل التطبيق ليكمل التاجر تجديد الاشتراك
const PAY_HOSTS = /(^|\.)(oppwa\.com|hyperpay\.com|tabby\.ai|tamara\.co)$/;
const KITCHEN = /^\/(kitchen|restaurant\/tickets)(\/|$)/;

let cfg;
let lang;
let win = null;
let screen = null; // الشاشة المحلية المعروضة (welcome/locked/revoked/offline/checking) أو null عند عرض البوابة
let timer = null;
let checking = null;
const printWindows = new WeakSet();

// للفحص الآلي فقط: مجلد بيانات منفصل، وتسجيل طلبات الطباعة بدل إرسالها للطابعة
if (process.env.LFEEN_POS_USERDATA) app.setPath('userData', process.env.LFEEN_POS_USERDATA);
const PRINT_DRY = process.env.LFEEN_POS_PRINT_DRYRUN === '1';

if (!app.requestSingleInstanceLock()) {
  app.quit();
} else {
  app.on('second-instance', () => {
    if (win) {
      if (win.isMinimized()) win.restore();
      win.focus();
    }
  });
  app.whenReady().then(boot);
  app.on('window-all-closed', () => app.quit());
}

const origin = () => new URL(cfg.server).origin;
const license = () => store.getLicense(cfg);
const persist = () => store.save(cfg);

function webPreferences() {
  return {
    preload: PRELOAD,
    contextIsolation: true,
    sandbox: true,
    nodeIntegration: false,
    nodeIntegrationInSubFrames: true, // ليصل تحويل window.print إلى إطارات الطباعة المخفية
    spellcheck: false,
    additionalArguments: [`--lfeen-origin=${origin()}`, `--lfeen-version=${VERSION}`],
  };
}

function boot() {
  cfg = store.load();
  lang = cfg.lang || pick(app.getLocale());
  nativeTheme.themeSource = 'system';
  persist();
  win = newWindow();
  win.maximize();
  buildMenu();
  if (!license()) {
    showScreen('welcome');
  } else {
    showScreen('checking');
    check(true);
  }
  powerMonitor.on('resume', () => license() && check(false));
}

function newWindow(opts = {}) {
  const w = new BrowserWindow({
    width: 1366, height: 860, minWidth: 900, minHeight: 600, show: false,
    title: t(lang, 'appName'), backgroundColor: nativeTheme.shouldUseDarkColors ? '#0a0a0a' : '#ffffff',
    icon: path.join(__dirname, 'ui', 'icon.png'),
    webPreferences: webPreferences(), ...opts,
  });
  w.once('ready-to-show', () => w.show());
  guard(w.webContents);
  return w;
}

/** التنقل: البوابة داخل التطبيق، وبوابات الدفع، وما عداها في المتصفح. قبل الربط تُحصر الصفحات في الدخول والربط */
function guard(wc) {
  const onNav = (e, url) => {
    let u;
    try {
      u = new URL(url);
    } catch {
      return e.preventDefault();
    }
    if (u.protocol === 'file:' || u.protocol === 'data:') return;
    if (u.origin === origin()) {
      if (!license() && !BEFORE_LINK.test(u.pathname)) {
        e.preventDefault();
        wc.loadURL(linkUrl());
      }
      return;
    }
    if (u.protocol === 'https:' && PAY_HOSTS.test(u.hostname)) return;
    e.preventDefault();
    if (u.protocol === 'https:' || u.protocol === 'mailto:' || u.protocol === 'tel:') shell.openExternal(url);
  };
  wc.on('will-navigate', onNav);
  // آخر رابط طُلب في الإطار الرئيسي، لمعرفة مصدر التحويل
  let requested = '';
  const track = (d) => { if (d.isMainFrame) requested = d.url; };
  wc.on('did-start-navigation', track);
  wc.on('did-redirect-navigation', track);
  wc.on('will-redirect', (e, url) => {
    // الخادم نقل البوابة إلى نطاق جديد بالمسار نفسه: يُعتمد النطاق الجديد (الترخيص يبقى صالحًا) ويُعاد التشغيل مرة واحدة
    const moved = domainMove(origin(), requested, url);
    if (moved) {
      e.preventDefault();
      cfg.server = moved;
      persist();
      app.relaunch();
      app.exit(0);
      return;
    }
    onNav(e, url);
  });
  wc.setWindowOpenHandler(({ url }) => {
    try {
      const u = new URL(url);
      if (u.origin === origin() && license()) {
        return { action: 'allow', overrideBrowserWindowOptions: { webPreferences: webPreferences(), autoHideMenuBar: true } };
      }
      if (u.protocol === 'https:') shell.openExternal(url);
    } catch {}
    return { action: 'deny' };
  });
  wc.on('did-create-window', (child) => guard(child.webContents));
  // صفحة الدخول بعد الربط: إن أعاد الخادم توجيهها إلى صفحة غير الربط قبل الترخيص
  wc.on('did-navigate', (_e, url) => {
    try {
      const u = new URL(url);
      if (u.origin === origin() && !license() && !BEFORE_LINK.test(u.pathname)) wc.loadURL(linkUrl());
    } catch {}
  });
}

function linkUrl() {
  const q = new URLSearchParams({ device: cfg.deviceId, name: os.hostname().slice(0, 80), platform: process.platform === 'darwin' ? 'darwin' : 'win32', version: VERSION });
  return `${origin()}/desktop-link?${q}`;
}

function showScreen(name, extra = {}) {
  screen = name;
  for (const w of BrowserWindow.getAllWindows()) if (w !== win && !printWindows.has(w)) w.destroy();
  win.loadFile(path.join(__dirname, 'ui', 'index.html'), { query: { screen: name, lang, ...extra } });
}

function openApp(url) {
  screen = null;
  win.loadURL(url || `${origin()}/pos`);
}

/** يتحقق من الترخيص ويطبّق النتيجة. initial: أول تشغيل (يفتح نقطة البيع إن نجح) */
async function check(initial) {
  if (checking) return checking;
  checking = (async () => {
    const token = license();
    if (!token) return showScreen('welcome');
    let result;
    try {
      const res = await net.fetch(`${origin()}/api/v1/desktop/check`, {
        method: 'POST',
        headers: { Authorization: `Bearer ${token}`, 'Content-Type': 'application/json', Accept: 'application/json', 'Accept-Language': lang },
        body: JSON.stringify({ device: cfg.deviceId, version: VERSION }),
      });
      result = classify(res.status, await res.json().catch(() => null));
    } catch {
      result = { kind: 'network', body: null };
    }
    const d = evaluate({ lastOk: cfg.lastOk, offlineHours: cfg.offlineHours }, result);
    cfg.lastOk = d.lastOk;
    cfg.offlineHours = d.offlineHours;
    if (result.kind === 'ok') cfg.store = result.body.store;
    if (d.wipe) await wipe();
    persist();
    schedule(d.checkMinutes);

    if (d.screen === 'app') {
      if (initial || screen) openApp();
    } else if (d.screen === 'offline') {
      showScreen('offline', { h: d.offlineHours });
    } else {
      showScreen(d.screen, d.message ? { msg: d.message } : {});
    }
  })().finally(() => {
    checking = null;
  });
  return checking;
}

function schedule(minutes) {
  clearInterval(timer);
  timer = setInterval(() => check(false), Math.max(5, minutes) * 60 * 1000);
}

/** مسح بيانات النسخة: الترخيص والجلسة والكاش والتخزين المحلي */
async function wipe() {
  store.setLicense(cfg, null);
  cfg.lastOk = null;
  cfg.store = null;
  await session.defaultSession.clearStorageData();
  await session.defaultSession.clearCache();
  await session.defaultSession.clearAuthCache();
}

// ===== من الصفحات =====

ipcMain.on('activated', async (e, { token, next } = {}) => {
  if (!sameOrigin(e.senderFrame?.url) || !/^[A-Za-z0-9]{48}$/.test(String(token))) return;
  store.setLicense(cfg, token);
  persist();
  await check(false);
  if (!screen && sameOrigin(next)) win.loadURL(next);
});

ipcMain.on('ui', async (e, { action, value } = {}) => {
  if (!e.senderFrame?.url.startsWith('file:')) return;
  if (action === 'link') {
    screen = null;
    win.loadURL(linkUrl());
  } else if (action === 'retry') {
    showScreen('checking');
    await check(true);
  } else if (action === 'subscription') {
    screen = null;
    win.loadURL(`${origin()}/settings/subscription`);
  } else if (action === 'server') {
    setServer(value);
  }
});

ipcMain.handle('ui-info', () => ({
  lang, server: cfg.server, version: VERSION, left: offlineLeftMs(cfg.lastOk, cfg.offlineHours),
  strings: require('./i18n').dict[lang],
}));

function sameOrigin(url) {
  try {
    return new URL(url).origin === origin();
  } catch {
    return false;
  }
}

function setServer(value) {
  let u;
  try {
    u = new URL(String(value).trim());
  } catch {
    return false;
  }
  if (u.protocol !== 'https:' && !(u.protocol === 'http:' && ['127.0.0.1', 'localhost'].includes(u.hostname))) return false;
  if (u.origin !== origin()) {
    // خادم آخر = ربط جديد: الترخيص القديم لا يصلح له
    store.setLicense(cfg, null);
    cfg.lastOk = null;
    cfg.server = u.origin;
    persist();
    app.relaunch();
    app.exit(0);
  }
  return true;
}

// ===== الطباعة =====
// window.print في أي صفحة أو إطار من البوابة يصل هنا (preload). الصفحة الرئيسية تُطبع مباشرة، والإطار المخفي
// (إيصال أو تذكرة مطبخ تطبع نفسها) يُحمَّل في نافذة مخفية ويُطبع منها على الطابعة المناسبة دون نافذة الطباعة.

function printOptions(url) {
  let kitchen = false;
  try {
    kitchen = KITCHEN.test(new URL(url).pathname);
  } catch {}
  const deviceName = (kitchen ? cfg.kitchenPrinter : cfg.receiptPrinter) || undefined;
  return { silent: Boolean(cfg.silent), printBackground: true, deviceName, margins: { marginType: 'none' } };
}

ipcMain.on('print', (e) => {
  const owner = BrowserWindow.fromWebContents(e.sender);
  if (owner && printWindows.has(owner)) return; // نافذة الطباعة المخفية تُطبع بعد تحميلها
  const frame = e.senderFrame;
  if (!frame || !sameOrigin(frame.url)) return;
  if (PRINT_DRY) {
    console.log('LFEEN_PRINT ' + JSON.stringify({ url: frame.url, top: frame === e.sender.mainFrame, ...printOptions(frame.url) }));
    return;
  }
  if (frame === e.sender.mainFrame) {
    e.sender.print(printOptions(frame.url));
  } else {
    printUrl(frame.url, printOptions(frame.url));
  }
});

function printUrl(url, opts) {
  const pw = new BrowserWindow({ show: false, webPreferences: webPreferences() });
  printWindows.add(pw);
  const done = () => !pw.isDestroyed() && pw.destroy();
  setTimeout(done, 60000);
  pw.webContents.once('did-finish-load', () => setTimeout(() => {
    if (pw.isDestroyed()) return;
    pw.webContents.print(opts, () => setTimeout(done, 500));
  }, 400));
  pw.loadURL(url);
}

function testPrint(kind) {
  const html = `<!doctype html><meta charset="utf-8"><body style="font:14px system-ui;width:72mm;margin:0;padding:4mm;direction:${lang === 'ar' ? 'rtl' : 'ltr'}">
    <h3 style="margin:0 0 6px">${t(lang, 'appName')} — ${t(lang, 'testTitle')}</h3><p>${t(lang, kind === 'kitchen' ? 'kitchenPrinter' : 'receiptPrinter')}</p>
    <p>${t(lang, 'testLine')}</p><p dir="ltr">${new Date().toLocaleString()}</p></body>`;
  const opts = { silent: Boolean(cfg.silent), printBackground: true, deviceName: (kind === 'kitchen' ? cfg.kitchenPrinter : cfg.receiptPrinter) || undefined };
  const pw = new BrowserWindow({ show: false, webPreferences: { sandbox: true, contextIsolation: true } });
  printWindows.add(pw);
  pw.webContents.once('did-finish-load', () => pw.webContents.print(opts, () => setTimeout(() => pw.destroy(), 500)));
  pw.loadURL('data:text/html;charset=utf-8,' + encodeURIComponent(html));
}

// ===== القوائم =====

async function buildMenu() {
  const printers = await win.webContents.getPrintersAsync().catch(() => []);
  const L = (k, v) => t(lang, k, v);
  const printerItems = (key) => [
    { label: L('defaultPrinter'), type: 'radio', checked: !cfg[key], click: () => { cfg[key] = null; persist(); } },
    ...printers.map((p) => ({ label: p.displayName || p.name, type: 'radio', checked: cfg[key] === p.name, click: () => { cfg[key] = p.name; persist(); } })),
    ...(printers.length ? [] : [{ label: L('noPrinters'), enabled: false }]),
  ];
  const go = (p) => () => license() && !screen ? win.loadURL(`${origin()}${p}`) : null;
  const template = [
    ...(process.platform === 'darwin' ? [{ label: L('appName'), submenu: [
      { label: L('about'), click: about }, { type: 'separator' }, { role: 'hide' }, { role: 'hideOthers' }, { type: 'separator' }, { label: L('quit'), role: 'quit' },
    ] }] : []),
    { label: L('menuEdit'), submenu: [
      { label: L('undo'), role: 'undo' }, { label: L('redo'), role: 'redo' }, { type: 'separator' },
      { label: L('cut'), role: 'cut' }, { label: L('copy'), role: 'copy' }, { label: L('paste'), role: 'paste' }, { label: L('selectAll'), role: 'selectAll' },
    ] },
    { label: L('menuView'), submenu: [
      { label: L('reload'), accelerator: 'CmdOrCtrl+R', click: () => (screen ? check(true) : win.webContents.reload()) },
      { label: L('fullscreen'), accelerator: process.platform === 'darwin' ? 'Ctrl+Cmd+F' : 'F11', click: () => win.setFullScreen(!win.isFullScreen()) },
      { type: 'separator' },
      { label: L('zoomIn'), role: 'zoomIn' }, { label: L('zoomOut'), role: 'zoomOut' }, { label: L('zoomReset'), role: 'resetZoom' },
    ] },
    { label: L('menuWindow'), submenu: [
      { label: L('pos'), accelerator: 'CmdOrCtrl+1', click: go('/pos') },
      { label: L('dashboard'), accelerator: 'CmdOrCtrl+2', click: go('/') },
      { label: L('kitchen'), accelerator: 'CmdOrCtrl+3', click: () => {
        if (!license() || screen) return;
        const k = newWindow({ autoHideMenuBar: true });
        k.loadURL(`${origin()}/kitchen`);
      } },
      { type: 'separator' }, { role: 'minimize' },
    ] },
    { label: L('menuPrint'), submenu: [
      { label: L('silentPrint'), type: 'checkbox', checked: Boolean(cfg.silent), click: (i) => { cfg.silent = i.checked; persist(); } },
      { label: L('receiptPrinter'), submenu: printerItems('receiptPrinter') },
      { label: L('kitchenPrinter'), submenu: printerItems('kitchenPrinter') },
      { type: 'separator' },
      { label: `${L('testPrint')} — ${L('receiptPrinter')}`, click: () => testPrint('receipt') },
      { label: `${L('testPrint')} — ${L('kitchenPrinter')}`, click: () => testPrint('kitchen') },
    ] },
    { label: L('menuDevice'), submenu: [
      { label: L('licenseStatus'), click: status },
      { label: L('subscription'), click: () => { if (license()) { screen = null; win.loadURL(`${origin()}/settings/subscription`); } } },
      { type: 'separator' },
      { label: L('language'), submenu: [['ar', 'العربية'], ['en', 'English']].map(([code, name]) => ({
        label: name, type: 'radio', checked: lang === code, click: () => { lang = cfg.lang = code; persist(); buildMenu(); if (screen) showScreen(screen); },
      })) },
      { label: L('changeServer'), click: () => showScreen(license() ? screen || 'welcome' : 'welcome', { edit: 1 }) },
      { label: L('unlink'), click: unlink },
      ...(process.platform === 'darwin' ? [] : [{ type: 'separator' }, { label: L('about'), click: about }, { label: L('quit'), role: 'quit' }]),
    ] },
  ];
  Menu.setApplicationMenu(Menu.buildFromTemplate(template));
}

function status() {
  const at = cfg.lastOk ? new Date(cfg.lastOk).toLocaleString(lang === 'ar' ? 'ar-SA-u-nu-latn' : 'en-GB') : t(lang, 'licenseNever');
  dialog.showMessageBox(win, { type: 'info', title: t(lang, 'licenseStatus'), message: license() ? t(lang, 'licenseOk', { store: cfg.store || '—', at }) : t(lang, 'welcomeBody'), detail: `${cfg.server}\n${cfg.deviceId}` });
}

async function unlink() {
  const r = await dialog.showMessageBox(win, { type: 'warning', buttons: [t(lang, 'unlink'), t(lang, 'cancel')], defaultId: 1, cancelId: 1, message: t(lang, 'unlinkConfirm') });
  if (r.response !== 0) return;
  await wipe();
  persist();
  showScreen('welcome');
}

function about() {
  dialog.showMessageBox(win, { type: 'info', title: t(lang, 'about'), message: t(lang, 'appName'), detail: `${t(lang, 'version')} ${VERSION}\n© RoyDigi` });
}

module.exports = { linkUrl };
