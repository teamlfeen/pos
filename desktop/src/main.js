'use strict';
// لفين نقطة البيع لسطح المكتب (TAS-3110): نافذة لبوابة المتجر مرتبطة بترخيص جهاز يتحقق منه الخادم دوريًا.
// الإلغاء يمسح بيانات النسخة ويقفلها، والانتهاء يقفلها، وانقطاع الاتصال مسموح حتى offline_hours ثم تتوقف.
const path = require('node:path');
const os = require('node:os');
const fs = require('node:fs');
const crypto = require('node:crypto');
const { app, BrowserWindow, Menu, ipcMain, net, session, shell, dialog, nativeTheme, powerMonitor } = require('electron');
const store = require('./store');
const { classify, evaluate, offlineLeftMs, domainMove, newer } = require('./license');
const { t, pick } = require('./i18n');
const printing = require('./printing');
const updater = require('./updater');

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
let failedUrl = null; // آخر صفحة من البوابة تعذّر تحميلها (شاشة noconn)
let waitTimer = null;
const printWindows = new WeakSet();
const CHECK_TIMEOUT_MS = 15000;

// للفحص الآلي فقط: مجلد بيانات منفصل، وتسجيل طلبات الطباعة بدل إرسالها للطابعة (ومعه سؤال المغادرة يُسجَّل ويُقبل)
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
  // Electron يكتب الكوكيز وlocalStorage إلى القرص على فترات: يُكتبان قبل الخروج، وإلا عاد التطبيق بجلسة ما قبل الدخول
  // (ولا دخول دون اتصال، فتتوقف مزامنة فواتير البيع دون اتصال حتى يدخل الكاشير من جديد) وبطابور ناقص
  let flushed = false;
  app.on('before-quit', (e) => {
    if (flushed) return;
    e.preventDefault();
    flushed = true;
    session.defaultSession.flushStorageData();
    Promise.race([session.defaultSession.cookies.flushStore(), new Promise((r) => setTimeout(r, 2000))]).finally(() => {
      runInstaller(); // تحديث نُزّل: يُثبَّت بعد خروج التطبيق
      app.quit();
    });
  });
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
  win.webContents.on('did-fail-load', onFailLoad);
  // آخر صندوق فُتح: التطبيق يبدأ عليه، فيفتح من نسخته المحفوظة إن بدأ التشغيل دون اتصال
  win.webContents.on('did-navigate', (_e, url) => {
    session.defaultSession.cookies.flushStore().catch(() => {}); // جلسة الدخول على القرص فورًا (انقطاع الكهرباء مثلًا)
    try {
      const u = new URL(url);
      const reg = u.searchParams.get('register');
      if (u.origin !== origin() || u.pathname !== '/pos' || !/^\d+$/.test(reg || '')) return;
      const last = `${u.origin}/pos?register=${reg}`; // الصندوق وحده، دون طلب أو أمر محمّل
      if (cfg.lastPos !== last) {
        cfg.lastPos = last;
        persist();
      }
    } catch {}
  });
  buildMenu();
  if (!license()) {
    // أول تشغيل (TAS-3273): صفحة الدخول مباشرة، وبعده يُربط الجهاز تلقائيًا. دون اتصال تظهر شاشة الترحيب
    screen = null;
    win.loadURL(linkUrl());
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
  // الصفحة تمنع المغادرة (نقطة البيع دون اتصال وعليها فواتير لم تُرفع): Electron يلغي التنقل بصمت، فيُسأل الكاشير هنا
  w.webContents.on('will-prevent-unload', (e) => {
    if (PRINT_DRY) { // الفحص الآلي: يُسجَّل السؤال وتُختار المغادرة
      console.log('LFEEN_LEAVE_PROMPT');
      return e.preventDefault();
    }
    const r = dialog.showMessageBoxSync(w, {
      type: 'warning', buttons: [t(lang, 'leave'), t(lang, 'stay')], defaultId: 1, cancelId: 1,
      message: t(lang, 'leaveTitle'), detail: t(lang, 'leaveBody'),
    });
    if (r === 0) e.preventDefault(); // preventDefault هنا = تجاهل المنع والمغادرة
  });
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
  if (name !== 'noconn') stopWaiting();
  // انقطاع صفحة واحدة لا يغلق نافذة المطبخ؛ القفل والإلغاء وانتهاء المهلة يغلقون كل النوافذ
  if (name !== 'noconn') for (const w of BrowserWindow.getAllWindows()) if (w !== win && !printWindows.has(w)) w.destroy();
  win.loadFile(path.join(__dirname, 'ui', 'index.html'), { query: { screen: name, lang, ...extra } });
}

function openApp(url) {
  screen = null;
  stopWaiting();
  win.loadURL(url || (sameOrigin(cfg.lastPos) ? cfg.lastPos : `${origin()}/pos`));
}

/**
 * صفحة من البوابة لم تُحمَّل (لا إنترنت أو الخادم لا يرد): بدل صفحة خطأ المتصفح تظهر شاشة محلية
 * فيها العودة إلى نقطة البيع (تعمل دون اتصال من نسختها المحفوظة)، وتُعاد الصفحة تلقائيًا حين يرد الخادم.
 */
function onFailLoad(_e, code, _desc, url, isMainFrame) {
  if (isMainFrame && code !== -3 && !screen && !license() && sameOrigin(url)) return showScreen('welcome'); // لم يُربط بعد ولا اتصال
  if (!isMainFrame || code === -3 || screen || !license() || !sameOrigin(url)) return; // -3 = أُلغي التحميل (تنقل آخر)
  failedUrl = url;
  const pos = new URL(url).pathname.replace(/\/+$/, '') === '/pos';
  showScreen('noconn', pos ? { pos: 1 } : {});
  stopWaiting();
  waitTimer = setInterval(async () => {
    if (screen !== 'noconn') return stopWaiting();
    if (await reachable()) openApp(failedUrl);
  }, 10000);
}

function stopWaiting() {
  clearInterval(waitTimer);
  waitTimer = null;
}

/** الخادم يرد (أي رد دون 5xx) */
async function reachable() {
  try {
    const res = await net.fetch(`${origin()}/up`, { method: 'HEAD', cache: 'no-store', signal: AbortSignal.timeout(5000) });
    return res.status < 500;
  } catch {
    return false;
  }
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
        signal: AbortSignal.timeout(CHECK_TIMEOUT_MS), // شبكة معلّقة لا تُبقي التطبيق على شاشة «جارٍ التحقق»
      });
      result = classify(res.status, await res.json().catch(() => null));
    } catch {
      result = { kind: 'network', body: null };
    }
    const d = evaluate({ lastOk: cfg.lastOk, offlineHours: cfg.offlineHours }, result);
    cfg.lastOk = d.lastOk;
    cfg.offlineHours = d.offlineHours;
    if (result.kind === 'ok') {
      cfg.store = result.body.store;
      notifyUpdate(result.body.latest);
    }
    if (d.wipe) await wipe();
    persist();
    // بعد انتهاء المهلة دون اتصال يُعاد الفحص كل دقيقة، فيعود التطبيق وحده حين يرجع الإنترنت
    schedule(d.screen === 'offline' ? 1 : d.checkMinutes);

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

/**
 * التحديث التلقائي (TAS-3273): إصدار أحدث على الخادم يُنزَّل في الخلفية برمز الجهاز، ثم يُسأل الكاشير مرة واحدة:
 * «ثبّت الآن» يغلق التطبيق ويثبّت ويعيد فتحه، و«لاحقًا» يثبّت عند الخروج. تعذّر التنزيل يُعاد في الفحص التالي.
 */
let updating = false;
let installOnQuit = null;
async function notifyUpdate(latest) {
  if (updating || installOnQuit || !newer(latest, VERSION) || PRINT_DRY || process.env.LFEEN_POS_NO_UPDATE === '1') return;
  updating = true;
  try {
    const file = await updater.download(net.fetch, { origin: origin(), token: license(), platform: process.platform, version: latest, dir: path.join(app.getPath('userData'), 'updates') });
    console.log('LFEEN_UPDATE ' + JSON.stringify({ latest, file })); // سجل للفحص الآلي (stdout)
    if (!file) return;
    const r = await dialog.showMessageBox(win, {
      type: 'info', buttons: [t(lang, 'updateNow'), t(lang, 'later')], defaultId: 0, cancelId: 1,
      message: t(lang, 'updateTitle', { v: latest }), detail: t(lang, 'updateBody', { v: latest, cur: VERSION }),
    });
    installOnQuit = file;
    if (r.response === 0) app.quit(); // before-quit يحفظ الجلسة والطابور ثم يبدأ التثبيت
  } catch (err) {
    console.log('LFEEN_UPDATE ' + JSON.stringify({ latest, error: String(err).slice(0, 200) })); // لا اتصال أو انقطع التنزيل: يُعاد في الفحص التالي
  } finally {
    updating = false;
  }
}

function runInstaller() {
  if (!installOnQuit) return;
  const file = installOnQuit;
  installOnQuit = null;
  try {
    updater.install({ platform: process.platform, file, execPath: process.execPath, pid: process.pid, openPath: (f) => shell.openPath(f) });
  } catch {}
}

function schedule(minutes) {
  clearInterval(timer);
  timer = setInterval(() => check(false), Math.max(1, minutes) * 60 * 1000);
}

/** مسح بيانات النسخة: الترخيص والجلسة والكاش والتخزين المحلي */
async function wipe() {
  store.setLicense(cfg, null);
  cfg.lastOk = null;
  cfg.store = null;
  cfg.lastPos = null;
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
  } else if (action === 'retry' && screen === 'noconn' && failedUrl) {
    openApp(failedUrl);
  } else if (action === 'retry') {
    showScreen('checking');
    await check(true);
  } else if (action === 'pos') {
    openApp();
  } else if (action === 'subscription') {
    screen = null;
    win.loadURL(`${origin()}/settings/subscription`);
  } else if (action === 'server') {
    setServer(value);
  }
});

// ===== نسخة احتياطية لفواتير البيع دون اتصال =====
// نقطة البيع تحفظ طابورها في localStorage، وتنسخه هنا إلى ملف في مجلد بيانات التطبيق. الملف يبقى بعد مسح الكاش
// أو إلغاء الربط، وتُستعاد منه الفواتير إن فرغ التخزين المحلي، فلا تضيع فاتورة لم تصل للخادم والهيئة.
// الخادم يرفض تكرار الفاتورة نفسها (client_uuid)، فالاستعادة آمنة.
const QUEUE_KEY = /^pos\.queue\.\d{1,10}$/;

function queueFile(key) {
  const id = crypto.createHash('sha256').update(`${origin()}|${key}`).digest('hex').slice(0, 24);
  return path.join(app.getPath('userData'), 'offline-sales', `${id}.json`);
}

ipcMain.on('queue-save', (e, { key, json } = {}) => {
  if (!sameOrigin(e.senderFrame?.url) || !QUEUE_KEY.test(String(key)) || typeof json !== 'string' || json.length > 20 * 1024 * 1024) return;
  try {
    const f = queueFile(key);
    fs.mkdirSync(path.dirname(f), { recursive: true });
    if (json === '[]') return fs.rmSync(f, { force: true });
    fs.writeFileSync(`${f}.tmp`, json, { mode: 0o600 });
    fs.renameSync(`${f}.tmp`, f); // كتابة كاملة أو لا شيء
  } catch {}
  session.defaultSession.flushStorageData(); // الطابور في localStorage على القرص فورًا
});

ipcMain.handle('queue-load', (e, key) => {
  if (!sameOrigin(e.senderFrame?.url) || !QUEUE_KEY.test(String(key))) return null;
  try {
    return fs.readFileSync(queueFile(key), 'utf8');
  } catch {
    return null;
  }
});

/** عدد الفواتير المحفوظة على الجهاز ولم تصل للخادم (كل الصناديق) */
function pendingSales() {
  try {
    const dir = path.join(app.getPath('userData'), 'offline-sales');
    return fs.readdirSync(dir).filter((f) => f.endsWith('.json')).reduce((n, f) => {
      try {
        return n + JSON.parse(fs.readFileSync(path.join(dir, f), 'utf8')).length;
      } catch {
        return n;
      }
    }, 0);
  } catch {
    return 0;
  }
}

ipcMain.handle('ui-info', () => ({
  pending: pendingSales(),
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

// الطابعات المتاحة (تُقرأ عند بناء القائمة، وتُحدَّث قبل الطباعة إن كانت فارغة)
let printers = [];
// الفحص الآلي فقط: طابعات وهمية بدل طابعات الجهاز (LFEEN_POS_FAKE_PRINTERS='[{"name":"…"}]')
const FAKE_PRINTERS = PRINT_DRY && process.env.LFEEN_POS_FAKE_PRINTERS ? JSON.parse(process.env.LFEEN_POS_FAKE_PRINTERS) : null;
async function loadPrinters() {
  if (FAKE_PRINTERS) return (printers = FAKE_PRINTERS);
  printers = await win.webContents.getPrintersAsync().catch(() => printers);
  return printers;
}

/** طابعة الدور: اختيار الكاشير، وإلا الحرارية تلقائيًا، وإلا يُسأل الكاشير مرة واحدة ويُحفظ اختياره (BUG-3716) */
const ROLE_KEY = { receipt: 'receiptPrinter', kitchen: 'kitchenPrinter' };
const resolveFor = (kind) => printing.resolvePrinter(printers, kind, cfg[ROLE_KEY[kind]], kind === 'kitchen' ? cfg.receiptPrinter : null);
const asking = {};

/** اسم الطابعة، أو undefined لطابعة النظام، أو null إن ألغى الكاشير الاختيار (فلا يُطبع شيء) */
async function printerFor(kind) {
  if (!printers.length) await loadPrinters();
  const r = resolveFor(kind);
  if (!r.ask) return r.name;
  if (!cfg.silent) return undefined; // نافذة الطباعة ستظهر على أي حال وفيها الاختيار
  return (asking[kind] ??= askPrinter(kind, r.ask).finally(() => delete asking[kind]));
}

async function askPrinter(kind, names) {
  const shown = names.slice(0, 8);
  const label = (n) => printers.find((p) => p.name === n)?.displayName || n;
  if (PRINT_DRY) { // الفحص الآلي: يُسجَّل السؤال ويُختار الأول
    console.log('LFEEN_PRINTER_ASK ' + JSON.stringify({ kind, options: shown }));
  }
  const { response } = PRINT_DRY ? { response: 0 } : await dialog.showMessageBox(win, {
    type: 'question', noLink: true, defaultId: 0, cancelId: shown.length,
    buttons: [...shown.map(label), t(lang, 'cancel')],
    title: t(lang, 'appName'),
    message: t(lang, kind === 'kitchen' ? 'askKitchenPrinter' : 'askReceiptPrinter'),
    detail: t(lang, 'askPrinterDetail'),
  });
  if (response >= shown.length) return null;
  cfg[ROLE_KEY[kind]] = shown[response];
  persist();
  buildMenu();
  return shown[response];
}

const kindOf = (url) => {
  try {
    return KITCHEN.test(new URL(url).pathname) ? 'kitchen' : 'receipt';
  } catch {
    return 'receipt';
  }
};

/** خيارات الطباعة لرابط، أو null إن ألغى الكاشير اختيار الطابعة */
async function printOptions(url, page) {
  const deviceName = await printerFor(kindOf(url));
  return deviceName === null ? null : printing.printOptions({ silent: cfg.silent, deviceName, page });
}

ipcMain.on('print', async (e, { page } = {}) => {
  const owner = BrowserWindow.fromWebContents(e.sender);
  if (owner && printWindows.has(owner)) return; // نافذة الطباعة المخفية تُطبع بعد تحميلها
  const frame = e.senderFrame;
  if (!frame || !sameOrigin(frame.url)) return;
  if (!printers.length) await loadPrinters();
  if (frame !== e.sender.mainFrame) return printUrl(frame.url, page);
  const opts = await printOptions(frame.url, page);
  if (PRINT_DRY) {
    console.log('LFEEN_PRINT ' + JSON.stringify({ url: frame.url, top: true, page: page || null, printers: printers.map((p) => p.name), ...opts, cancelled: !opts }));
    return;
  }
  if (opts) e.sender.print(opts, (ok, why) => ok || printFailed(why));
});

/** الإطار المخفي (إيصال أو تذكرة تطبع نفسها) يُحمَّل في نافذة مخفية، ويُقرأ مقاسه بعد اكتمال القياس ثم يُطبع */
function printUrl(url, page) {
  const pw = new BrowserWindow({ show: false, webPreferences: webPreferences() });
  printWindows.add(pw);
  const done = () => !pw.isDestroyed() && pw.destroy();
  setTimeout(done, 180000); // يتسع لسؤال الكاشير عن الطابعة أول مرة
  pw.webContents.once('did-finish-load', () => setTimeout(async () => {
    if (pw.isDestroyed()) return;
    const measured = await pw.webContents.executeJavaScript('document.fonts.ready.then(() => document.documentElement.dataset.printPage || "")').catch(() => '');
    const opts = await printOptions(url, measured || page);
    if (PRINT_DRY) { // الفحص الآلي: المسار نفسه دون إرسال للطابعة
      console.log('LFEEN_PRINT ' + JSON.stringify({ url, top: false, page: measured || page || null, framePage: page || null, ...opts, cancelled: !opts }));
      return done();
    }
    if (!opts || pw.isDestroyed()) return done();
    pw.webContents.print(opts, (ok, why) => {
      if (!ok) printFailed(why);
      setTimeout(done, 500);
    });
  }, 400));
  pw.loadURL(url);
}

/** فشل الطباعة (لا ورق، أو الطابعة مفصولة): تنبيه واحد بدل صمت */
function printFailed(why) {
  if (!why || /cancel/i.test(why) || !win) return;
  dialog.showMessageBox(win, { type: 'warning', message: t(lang, 'printFailed'), detail: String(why) });
}

async function testPrint(kind) {
  await loadPrinters();
  const device = await printerFor(kind);
  if (device === null) return;
  const html = `<!doctype html><meta charset="utf-8"><body style="font:14px system-ui;width:72mm;margin:0;padding:4mm;box-sizing:border-box;direction:${lang === 'ar' ? 'rtl' : 'ltr'}">
    <h3 style="margin:0 0 6px">${t(lang, 'appName')} — ${t(lang, 'testTitle')}</h3><p>${t(lang, kind === 'kitchen' ? 'kitchenPrinter' : 'receiptPrinter')}: ${device || t(lang, 'defaultPrinter')}</p>
    <p>${t(lang, 'testLine')}</p><p dir="ltr">${new Date().toLocaleString()}</p></body>`;
  const opts = printing.printOptions({ silent: cfg.silent, deviceName: device, page: '72x60' });
  const pw = new BrowserWindow({ show: false, webPreferences: { sandbox: true, contextIsolation: true } });
  printWindows.add(pw);
  pw.webContents.once('did-finish-load', () => pw.webContents.print(opts, (ok, why) => {
    if (!ok) printFailed(why);
    setTimeout(() => pw.destroy(), 500);
  }));
  pw.loadURL('data:text/html;charset=utf-8,' + encodeURIComponent(html));
}

// ===== القوائم =====

async function buildMenu() {
  await loadPrinters();
  const L = (k, v) => t(lang, k, v);
  // «تلقائي» يعرض الطابعة التي يختارها التطبيق، أو أنه سيسأل عند أول طباعة
  const autoName = (key) => {
    const r = printing.resolvePrinter(printers, key === 'kitchenPrinter' ? 'kitchen' : 'receipt', null, key === 'kitchenPrinter' ? cfg.receiptPrinter : null);
    if (r.ask) return L('askOnFirstPrint');
    return r.name ? (printers.find((p) => p.name === r.name)?.displayName || r.name) : L('defaultPrinter');
  };
  const printerItems = (key) => [
    { label: L('autoPrinter', { name: autoName(key) }), type: 'radio', checked: !cfg[key], click: () => { cfg[key] = null; persist(); } },
    ...printers.map((p) => ({ label: p.displayName || p.name, type: 'radio', checked: cfg[key] === p.name, click: () => { cfg[key] = p.name; persist(); } })),
    ...(printers.length ? [] : [{ label: L('noPrinters'), enabled: false }]),
  ];
  const go = (p) => () => license() && (!screen || screen === 'noconn') ? openApp(`${origin()}${p}`) : null;
  const template = [
    ...(process.platform === 'darwin' ? [{ label: L('appName'), submenu: [
      { label: L('about'), click: about }, { type: 'separator' }, { role: 'hide' }, { role: 'hideOthers' }, { type: 'separator' }, { label: L('quit'), role: 'quit' },
    ] }] : []),
    { label: L('menuEdit'), submenu: [
      { label: L('undo'), role: 'undo' }, { label: L('redo'), role: 'redo' }, { type: 'separator' },
      { label: L('cut'), role: 'cut' }, { label: L('copy'), role: 'copy' }, { label: L('paste'), role: 'paste' }, { label: L('selectAll'), role: 'selectAll' },
    ] },
    { label: L('menuView'), submenu: [
      { label: L('reload'), accelerator: 'CmdOrCtrl+R', click: () => (screen === 'noconn' ? openApp(failedUrl) : screen ? check(true) : win.webContents.reload()) },
      { label: L('fullscreen'), accelerator: process.platform === 'darwin' ? 'Ctrl+Cmd+F' : 'F11', click: () => win.setFullScreen(!win.isFullScreen()) },
      { type: 'separator' },
      { label: L('zoomIn'), role: 'zoomIn' }, { label: L('zoomOut'), role: 'zoomOut' }, { label: L('zoomReset'), role: 'resetZoom' },
    ] },
    { label: L('menuWindow'), submenu: [
      { label: L('pos'), accelerator: 'CmdOrCtrl+1', click: go('/pos') },
      { label: L('dashboard'), accelerator: 'CmdOrCtrl+2', click: go('/') },
      { label: L('kitchen'), accelerator: 'CmdOrCtrl+3', click: () => {
        if (!license() || (screen && screen !== 'noconn')) return;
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
      { type: 'separator' },
      { label: L('refreshPrinters'), click: () => buildMenu() },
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
