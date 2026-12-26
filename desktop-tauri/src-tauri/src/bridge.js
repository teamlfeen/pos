// يُحقن في كل صفحة وإطار قبل سكربتاتها (TAS-3610، بدل preload.js في Electron). لأصل الخادم فقط: window.sabeelDesktop
// (الربط، ونسخة الطابور، والدرج) وتحويل window.print إلى طباعة التطبيق. لا يُكشف شيء لأي أصل آخر، والأوامر نفسها
// ترفض في Rust أي نداء من غير أصل الخادم.
(() => {
  const ORIGIN = __ORIGIN__, VERSION = __VERSION__, PLATFORM = __PLATFORM__;
  if (location.origin !== ORIGIN) return;
  const page = () => String(document.documentElement?.dataset.printPage || '');

  if (window !== window.top) {
    // إطار (إيصال مخفي أو معاينة): يُطبع رابطه في نافذة مخفية بمقاسه الحقيقي
    window.print = () => { try { window.top.__lfeenPrintFrame(location.href, page()); } catch {} };
    return;
  }

  const internals = () => window.__TAURI_INTERNALS__;
  const invoke = (cmd, args) => (internals() ? internals().invoke(cmd, args || {}) : Promise.reject(new Error('ipc')));
  const label = () => internals()?.metadata?.currentWindow?.label || '';

  // نافذة الطباعة المخفية: تقيس الإيصال بعد تحميل الخطوط وتطلب طباعتها مرة واحدة، وطباعتها الذاتية لا تتكرر
  if (label().startsWith('print-')) {
    window.print = () => {};
    const ready = () => (document.fonts ? document.fonts.ready : Promise.resolve()).then(() => invoke('print_ready', { page: page() }));
    if (document.readyState === 'complete') ready(); else addEventListener('load', ready, { once: true });
    return;
  }

  Object.defineProperty(window, 'sabeelDesktop', {
    configurable: false,
    value: Object.freeze({
      version: VERSION,
      platform: PLATFORM,
      engine: 'tauri',
      activated: (token, next) => invoke('activated', { token: String(token), next: String(next || '') }),
      // نسخة احتياطية لطابور البيع دون اتصال في ملف على الجهاز
      queue: Object.freeze({
        save: (key, json) => invoke('queue_save', { key: String(key), json: String(json) }),
        load: (key) => invoke('queue_load', { key: String(key) }),
      }),
      // فتح درج النقود بنبضة ESC/POS عبر طابعة الإيصالات، و raw لأوامر خام (base64) إلى طابعة الدور
      drawer: () => invoke('drawer'),
      raw: (base64, kind) => invoke('raw_print', { data: String(base64), kind: kind === 'kitchen' ? 'kitchen' : 'receipt' }),
    }),
  });
  window.print = () => invoke('print', { url: location.href, page: page(), frame: false });
  Object.defineProperty(window, '__lfeenPrintFrame', { value: (url, p) => invoke('print', { url: String(url), page: String(p || ''), frame: true }) });

  // علامة أن الصفحة صفحة البوابة فعلًا (لا صفحة خطأ المحرك عند انقطاع الاتصال): كل صفحاتها تحمّل ملفات build/
  const alive = () => invoke('alive', { url: location.href, portal: Boolean(document.querySelector('script[src*="/build/"],link[href*="/build/"]')) }).catch(() => {});
  if (document.readyState === 'loading') addEventListener('DOMContentLoaded', alive, { once: true }); else alive();
})();
