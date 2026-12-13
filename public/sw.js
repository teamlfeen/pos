// النظام كله تطبيقًا مثبّتًا (TAS-3446): عامل خفيف يكفي لتثبيت التطبيق، ويعرض «لا يوجد اتصال» بدل خطأ المتصفح.
// الصفحات من الشبكة دائمًا (لا نسخ قديمة من الأرصدة والأسعار)، وملفات الواجهة المبنية (أسماؤها فيها hash) من الكاش أولًا.
// نقطة البيع لها عاملها الأضيق /pos-sw.js (يفتحها من آخر نسخة وقت الانقطاع)، فلا يمر هذا العامل عليها.
const CACHE = 'lfeen-app-v1';
const OFFLINE = '/offline.html';

self.addEventListener('install', e => e.waitUntil(
    caches.open(CACHE).then(c => c.addAll([OFFLINE, '/brand/icon-192.png'])).then(() => self.skipWaiting())
));
self.addEventListener('activate', e => e.waitUntil(
    caches.keys().then(keys => Promise.all(keys.filter(k => k.startsWith('lfeen-app-') && k !== CACHE).map(k => caches.delete(k))))
        .then(() => self.clients.claim())
));

self.addEventListener('fetch', e => {
    const req = e.request, url = new URL(req.url);
    if (req.method !== 'GET' || url.origin !== location.origin) return;

    if (req.mode === 'navigate') {
        e.respondWith(fetch(req).catch(() => caches.match(OFFLINE)));
        return;
    }

    // أيقونة صفحة «لا يوجد اتصال» وما في مجلد العلامة: من الشبكة، والمحفوظ وقت الانقطاع
    if (url.pathname.startsWith('/brand/')) {
        e.respondWith(fetch(req).catch(() => caches.match(req)));
        return;
    }

    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/fonts/')) {
        e.respondWith(caches.match(req).then(hit => hit || fetch(req).then(res => {
            if (res.ok) { const copy = res.clone(); caches.open(CACHE).then(c => c.put(req, copy)); }
            return res;
        })));
    }
});
