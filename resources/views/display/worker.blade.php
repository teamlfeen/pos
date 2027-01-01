// عامل خدمة شاشة العرض (TAS-3379): نطاقه رابط الشاشة وحده.
// الصفحة والبيانات: الشبكة أولًا ثم آخر نسخة محفوظة. الخطوط والأنماط والصور والفيديو: المحفوظ أولًا (أسماؤها ثابتة لكل نسخة).
const CACHE = 'lfeen-display-v1';
// الصفحة نفسها تُحفظ عند التثبيت: أول فتح للرابط يسبق عامل الخدمة
self.addEventListener('install', (e) => {
    const page = new URL(self.registration.scope).pathname;
    e.waitUntil(caches.open(CACHE).then((c) => c.add(page)).catch(() => {}).then(() => self.skipWaiting()));
});
// النسخة المحفوظة تُعلَّم لتعرف الشاشة أنها دون إنترنت
const offline = (hit) => hit ? new Response(hit.body, {status: hit.status, headers: [...hit.headers, ['X-Display-Offline', '1']]}) : Response.error();
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', (e) => {
    const req = e.request, url = new URL(req.url);
    if (req.method !== 'GET' || url.origin !== location.origin) return;
    const fresh = req.mode === 'navigate' || /^\/tv\/[A-Za-z0-9]{32}\/data$/.test(url.pathname);
    const stat = /^\/(build|fonts|media|brand)\//.test(url.pathname) || /^\/tv\/[A-Za-z0-9]{32}\/logo$/.test(url.pathname);
    if (fresh) {
        e.respondWith(fetch(req).then((res) => {
            if (res.ok && !url.searchParams.has('preview')) { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(url.pathname, copy)); }
            return res;
        }).catch(() => caches.match(url.pathname).then(offline)));
    } else if (stat) {
        e.respondWith(caches.match(req.url).then((hit) => hit || fetch(req).then((res) => {
            // الطلب الجزئي للفيديو (206) لا يُحفظ؛ الشاشة نفسها تحفظ الملف كاملًا
            if (res.status === 200) { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(req.url, copy)); }
            return res;
        })));
    }
});
