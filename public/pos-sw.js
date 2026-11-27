// نقطة البيع بدون اتصال: الشاشة تفتح من آخر نسخة محفوظة لو انقطعت الشبكة،
// والفواتير نفسها تنحفظ في localStorage وتتزامن من الصفحة (resources/views/pos.blade.php).
// النطاق /pos فقط — باقي النظام يحتاج اتصال.
const CACHE = 'sabeel-pos-v1';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(
    caches.keys().then(keys => Promise.all(keys.filter(k => k.startsWith('sabeel-pos-') && k !== CACHE).map(k => caches.delete(k))))
        .then(() => self.clients.claim())
));

self.addEventListener('fetch', e => {
    const req = e.request, url = new URL(req.url);
    if (req.method !== 'GET' || url.origin !== location.origin) return;

    // الشاشة نفسها: من الشبكة دائماً (أرصدة وأسعار حية)، والكاش احتياط وقت الانقطاع
    if (req.mode === 'navigate' && (url.pathname === '/pos' || url.pathname === '/pos/display')) {
        e.respondWith(fetch(req).then(res => {
            if (res.ok && !res.redirected) {
                const copy = res.clone();
                caches.open(CACHE).then(c => c.put(req, copy));
            }
            return res;
        }).catch(() => caches.match(req).then(hit => hit || caches.match(url.pathname, {ignoreSearch: true}))
            .then(hit => hit || new Response('<!doctype html><meta charset="utf-8"><body dir="rtl" style="font-family:system-ui;text-align:center;padding:3rem">لا يوجد اتصال، ولم تُفتح نقطة البيع على هذا الجهاز من قبل.</body>', {status: 503, headers: {'Content-Type': 'text/html; charset=utf-8'}}))));
        return;
    }

    // ملفات الواجهة المبنية (أسماؤها فيها hash): من الكاش أولاً
    if (url.pathname.startsWith('/build/')) {
        e.respondWith(caches.match(req).then(hit => hit || fetch(req).then(res => {
            if (res.ok) { const copy = res.clone(); caches.open(CACHE).then(c => c.put(req, copy)); }
            return res;
        })));
    }
});
