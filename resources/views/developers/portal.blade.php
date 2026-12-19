{{-- بوابة المطورين العامة (TAS-3371، المرحلة 6): الدليل بفهرسه، والمرجع من المسارات، و«جرّب الطلب»، والأمثلة، وملف OpenAPI --}}
@php
    $en = app()->getLocale() === 'en';
    $brand = \App\Support\Brand::name();
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ __('دليل الواجهة البرمجية العامة لنظام لفين: المفاتيح، وربط التطبيقات بـ OAuth، والموارد، ونقاط Webhooks، وبيئة التجربة.') }}">
    <title>{{ __('بوابة المطورين') }} — {{ $brand }}</title>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        .doc h1 { font-size: 1.6rem; font-weight: 800; margin: 0 0 .75rem; }
        .doc h2 { font-size: 1.3rem; font-weight: 800; margin: 2.25rem 0 .75rem; padding-top: .5rem; border-top: 1px solid rgb(148 163 184 / .35); scroll-margin-top: 1rem; }
        .doc h3 { font-size: 1.05rem; font-weight: 700; margin: 1.5rem 0 .5rem; scroll-margin-top: 1rem; }
        .doc p, .doc ul, .doc ol { margin: .5rem 0; line-height: 1.9; }
        .doc ul { list-style: disc; padding-inline-start: 1.25rem; }
        .doc ol { list-style: decimal; padding-inline-start: 1.25rem; }
        .doc a { text-decoration: underline; }
        .doc code { direction: ltr; unicode-bidi: isolate; font-size: .85em; padding: .05rem .3rem; border-radius: .3rem; background: rgb(148 163 184 / .18); }
        .doc pre { direction: ltr; text-align: left; overflow-x: auto; margin: .75rem 0; padding: .75rem; border-radius: .6rem; border: 1px solid rgb(148 163 184 / .35); font-size: .8rem; line-height: 1.6; }
        .doc :not(pre) > code { overflow-wrap: anywhere; }
        .doc pre code { background: none; padding: 0; font-size: inherit; }
        .doc table { width: 100%; border-collapse: collapse; margin: .75rem 0; font-size: .9rem; display: block; overflow-x: auto; }
        .doc th, .doc td { border: 1px solid rgb(148 163 184 / .35); padding: .4rem .6rem; text-align: start; vertical-align: top; }
        .doc th { font-weight: 700; }
    </style>
</head>
<body class="min-h-screen bg-white font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:start-2 focus:top-2 focus:z-50 focus:rounded-lg focus:bg-white focus:px-3 focus:py-2 focus:text-slate-900">{{ __('تخطَّ إلى المحتوى') }}</a>
<header class="border-b border-slate-200 dark:border-slate-800">
    <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-3 px-4 py-3">
        <a href="{{ route($en ? 'welcome.en' : 'welcome') }}" class="flex items-center gap-2 font-bold">
            <x-lfeen-logo class="h-7 w-auto text-slate-950 dark:text-white" />
            <span class="sr-only">{{ $brand }}</span>
        </a>
        <span class="font-bold">{{ __('بوابة المطورين') }}</span>
        <nav class="ms-auto flex flex-wrap items-center gap-1 text-sm">
            <a href="#guide" class="rounded-full px-3 py-1.5 hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('الدليل') }}</a>
            <a href="#reference" class="rounded-full px-3 py-1.5 hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('المرجع') }}</a>
            <a href="#console" class="rounded-full px-3 py-1.5 hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('جرّب الطلب') }}</a>
            <a href="#examples" class="rounded-full px-3 py-1.5 hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('أمثلة') }}</a>
            <a href="{{ route('developer-portal.openapi') }}" class="rounded-full px-3 py-1.5 hover:bg-slate-100 dark:hover:bg-slate-800" dir="ltr">openapi.json</a>
            <a href="{{ route('developer-portal', $en ? [] : ['lang' => 'en']) }}" hreflang="{{ $en ? 'ar' : 'en' }}" lang="{{ $en ? 'ar' : 'en' }}" class="rounded-full px-3 py-1.5 text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">{{ $en ? 'العربية' : 'English' }}</a>
        </nav>
    </div>
</header>

<main id="main" class="mx-auto max-w-6xl px-4 py-8">
    <section class="mb-8 grid gap-4 md:grid-cols-3">
        <div class="md:col-span-2">
            <h1 class="text-2xl font-extrabold sm:text-3xl">{{ __('اربط نظامك بنظام لفين') }}</h1>
            <p class="mt-2 text-slate-600 dark:text-slate-300">{{ __('واجهة برمجية واحدة لكل نشاط: المنتجات والمخزون، والعملاء، والفواتير والطلبات، والحجوزات، وأوامر العمل، والشحنات، والمطعم. بمفاتيح بنطاقات أو OAuth للتطبيقات، ونقاط Webhooks موقّعة، وبيئة تجربة ببيانات جاهزة.') }}</p>
        </div>
        <div class="card space-y-2 text-sm">
            <div class="font-bold">{{ __('ابدأ في ثلاث خطوات') }}</div>
            <ol class="list-inside list-decimal space-y-1 text-slate-600 dark:text-slate-300">
                <li>{{ __('من الإعدادات ← الواجهة البرمجية أنشئ بيئة التجربة ومفتاح lf_test_.') }}</li>
                <li>{{ __('جرّب الطلبات هنا أو من Postman بملف OpenAPI.') }}</li>
                <li>{{ __('بدّل المفتاح بمفتاح lf_live_ حين تنتقل إلى الإنتاج.') }}</li>
            </ol>
            <code class="block break-all text-xs" dir="ltr">{{ $base }}</code>
        </div>
    </section>

    <div class="grid gap-8 lg:grid-cols-[14rem_1fr]">
        <aside class="hidden lg:block">
            <nav class="sticky top-4 max-h-[calc(100vh-2rem)] space-y-1 overflow-y-auto text-sm" aria-label="{{ __('الفهرس') }}">
                @foreach ($toc as $t)
                    <a href="#{{ $t['id'] }}" @class(['block rounded px-2 py-1 hover:bg-slate-100 dark:hover:bg-slate-800', 'ps-5 text-slate-500' => $t['level'] === 3, 'font-semibold' => $t['level'] === 2])>{{ $t['text'] }}</a>
                @endforeach
            </nav>
        </aside>

        <div class="min-w-0">
            <article id="guide" class="doc" lang="{{ $guideEn ? 'en' : 'ar' }}" dir="{{ $guideEn ? 'ltr' : 'rtl' }}">{!! $html !!}</article>

            <section id="reference" class="mt-12">
                <h2 class="mb-1 text-xl font-extrabold">{{ __('المرجع') }}</h2>
                <p class="mb-4 text-sm text-slate-500">{{ __('كل نقطة بطريقتها ونطاقها، والإنشاء يطلب Idempotency-Key. اضغط «جرّب» لتعبئتها في وحدة الطلب.') }}</p>
                @foreach ($tags as $tag => [$label, $desc])
                    @continue(! isset($ops[$tag]))
                    <h3 class="mb-2 mt-6 font-bold">{{ __($label) }} <span class="text-sm font-normal text-slate-500">{{ __($desc) }}</span></h3>
                    <div class="card !p-0"><div class="overflow-x-auto"><table class="table">
                        <tbody>
                            @foreach ($ops[$tag] as $op)
                                <tr data-op>
                                    <td class="w-16 whitespace-nowrap font-mono text-xs font-bold uppercase" dir="ltr">{{ $op['method'] }}</td>
                                    <td class="whitespace-nowrap font-mono text-xs" dir="ltr">{{ $op['path'] }}</td>
                                    <td class="min-w-40 text-sm">{{ __($op['summary']) }}</td>
                                    <td class="whitespace-nowrap text-xs">@if ($op['scope'])<span class="badge" dir="ltr">{{ $op['scope'] }}</span>@endif @if ($op['idempotent'] && $op['method'] === 'post')<span class="badge" dir="ltr">Idempotency-Key</span>@endif</td>
                                    <td class="text-end"><button type="button" class="btn btn-ghost !py-1" data-try="{{ strtoupper($op['method']) }} {{ $op['path'] }}">{{ __('جرّب') }}</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div></div>
                @endforeach
            </section>

            <section id="console" class="mt-12">
                <h2 class="mb-1 text-xl font-extrabold">{{ __('جرّب الطلب') }}</h2>
                <p class="mb-4 text-sm text-slate-500">{{ __('يُرسل الطلب من متصفحك مباشرة، ولا يُحفظ المفتاح إلا في هذه النافذة. استعمل مفتاح بيئة التجربة lf_test_.') }}</p>
                <form class="card grid gap-3 sm:grid-cols-[8rem_1fr]" data-console>
                    <label class="label sm:col-span-2" for="c-key">{{ __('المفتاح أو رمز الوصول') }}</label>
                    <input id="c-key" class="input sm:col-span-2" dir="ltr" autocomplete="off" spellcheck="false" placeholder="lf_test_…" required>
                    <label class="sr-only" for="c-method">{{ __('الطريقة') }}</label>
                    <select id="c-method" class="input" dir="ltr">@foreach (['GET', 'POST', 'PATCH', 'DELETE'] as $m)<option>{{ $m }}</option>@endforeach</select>
                    <label class="sr-only" for="c-path">{{ __('المسار') }}</label>
                    <input id="c-path" class="input font-mono" dir="ltr" value="/me" required>
                    <label class="label sm:col-span-2" for="c-body">{{ __('البدن (JSON)') }}</label>
                    <textarea id="c-body" class="input font-mono text-xs sm:col-span-2" rows="5" dir="ltr" spellcheck="false" placeholder='{"name": "…"}'></textarea>
                    <div class="flex items-center gap-3 sm:col-span-2">
                        <button class="btn btn-primary">{{ __('إرسال') }}</button>
                        <span class="text-xs text-slate-500" data-meta dir="ltr"></span>
                    </div>
                    <pre class="max-h-96 overflow-auto rounded-lg border border-slate-200 p-3 text-xs sm:col-span-2 dark:border-slate-700" dir="ltr" data-out hidden></pre>
                </form>
            </section>

            <section id="examples" class="mt-12 space-y-4">
                <h2 class="text-xl font-extrabold">{{ __('أمثلة') }}</h2>
                <div>
                    <h3 class="mb-1 font-bold">{{ __('قائمة المنتجات بالترقيم') }}</h3>
                    <pre class="overflow-x-auto rounded-lg border border-slate-200 p-3 text-xs dark:border-slate-700" dir="ltr">curl "{{ $base }}/products?limit=50" -H "Authorization: Bearer lf_test_…"

# {{ __('الصفحة التالية') }}
curl "{{ $base }}/products?limit=50&amp;starting_after=&lt;next_cursor&gt;" -H "Authorization: Bearer lf_test_…"</pre>
                </div>
                <div>
                    <h3 class="mb-1 font-bold">{{ __('إدخال طلب من متجرك (JavaScript)') }}</h3>
                    <pre class="overflow-x-auto rounded-lg border border-slate-200 p-3 text-xs dark:border-slate-700" dir="ltr">const res = await fetch("{{ $base }}/orders", {
  method: "POST",
  headers: {
    "Authorization": `Bearer ${process.env.LFEEN_KEY}`,
    "Content-Type": "application/json",
    "Idempotency-Key": `order-${shopOrder.id}`, // {{ __('إعادة المحاولة بالمفتاح نفسه لا تكرر الطلب') }}
  },
  body: JSON.stringify({
    external_id: String(shopOrder.id), customer_name: shopOrder.name, customer_phone: shopOrder.phone,
    fulfilment: "pickup", paid: true,
    items: shopOrder.lines.map(l => ({ product: l.lfeenId, quantity: l.qty, price: l.price })),
  }),
});
if (!res.ok) { const { error } = await res.json(); console.error(error.code, error.message, error.request_id); }</pre>
                </div>
                <div>
                    <h3 class="mb-1 font-bold">{{ __('التحقق من توقيع Webhook (PHP)') }}</h3>
                    <pre class="overflow-x-auto rounded-lg border border-slate-200 p-3 text-xs dark:border-slate-700" dir="ltr">$body = file_get_contents('php://input');
parse_str(str_replace(',', '&amp;', $_SERVER['HTTP_LFEEN_SIGNATURE'] ?? ''), $sig); // t=…,v1=…
$expected = hash_hmac('sha256', $sig['t'].'.'.$body, getenv('LFEEN_WEBHOOK_SECRET'));
if (! hash_equals($expected, $sig['v1'] ?? '') || abs(time() - (int) $sig['t']) > 300) {
    http_response_code(400); exit;
}
$event = json_decode($body, true); // $event['type'], $event['data']['object']
http_response_code(200);</pre>
                </div>
                <div>
                    <h3 class="mb-1 font-bold">{{ __('التحقق من توقيع Webhook (Node.js)') }}</h3>
                    <pre class="overflow-x-auto rounded-lg border border-slate-200 p-3 text-xs dark:border-slate-700" dir="ltr">import crypto from "node:crypto";
app.post("/lfeen", express.raw({ type: "application/json" }), (req, res) => {
  const sig = Object.fromEntries(req.get("Lfeen-Signature").split(",").map(p => p.split("=")));
  const expected = crypto.createHmac("sha256", process.env.LFEEN_WEBHOOK_SECRET).update(`${sig.t}.${req.body}`).digest("hex");
  const ok = sig.v1 &amp;&amp; crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(sig.v1)) &amp;&amp; Math.abs(Date.now() / 1000 - sig.t) &lt; 300;
  if (!ok) return res.sendStatus(400);
  const event = JSON.parse(req.body); // event.type, event.data.object
  res.sendStatus(200);
});</pre>
                </div>
                <div>
                    <h3 class="mb-1 font-bold">{{ __('OAuth: استبدال رمز التفويض') }}</h3>
                    <pre class="overflow-x-auto rounded-lg border border-slate-200 p-3 text-xs dark:border-slate-700" dir="ltr">curl {{ route('oauth-apps.token') }} -u "$CLIENT_ID:$CLIENT_SECRET" \
  -d grant_type=authorization_code -d code="$CODE" -d redirect_uri="https://app.example.com/callback" -d code_verifier="$VERIFIER"</pre>
                </div>
                <div class="flex flex-wrap items-center gap-1.5 text-sm text-slate-500"><span>{{ __('الأحداث المتاحة:') }}</span> @foreach ($events as $e => $x)<code class="text-xs" dir="ltr">{{ $e }}</code> @endforeach</div>
            </section>
        </div>
    </div>
</main>

<script>
(() => {
    const f = document.querySelector('[data-console]');
    const $ = (s) => f.querySelector(s);
    const key = $('#c-key');
    key.value = sessionStorage.getItem('lf-dev-key') || '';
    document.querySelectorAll('[data-try]').forEach((b) => b.addEventListener('click', () => {
        const [m, p] = b.dataset.try.split(' ');
        $('#c-method').value = m;
        $('#c-path').value = p;
        f.scrollIntoView({ behavior: 'smooth' });
        $('#c-path').focus();
    }));
    f.addEventListener('submit', async (e) => {
        e.preventDefault();
        sessionStorage.setItem('lf-dev-key', key.value.trim());
        const method = $('#c-method').value;
        const headers = { 'Authorization': 'Bearer ' + key.value.trim(), 'Accept': 'application/json', 'Accept-Language': document.documentElement.lang };
        const body = $('#c-body').value.trim();
        if (method !== 'GET' && method !== 'DELETE') {
            headers['Content-Type'] = 'application/json';
            if (method === 'POST') headers['Idempotency-Key'] = 'portal-' + (crypto.randomUUID ? crypto.randomUUID() : Date.now());
        }
        const out = $('[data-out]');
        const meta = $('[data-meta]');
        const t = performance.now();
        try {
            const r = await fetch(@json($base) + $('#c-path').value.trim(), { method, headers, body: body && method !== 'GET' ? body : undefined });
            const text = await r.text();
            let shown = text;
            try { shown = JSON.stringify(JSON.parse(text), null, 2); } catch (_) {}
            meta.textContent = `${r.status} · ${Math.round(performance.now() - t)} ms · ${r.headers.get('X-Request-Id') || ''}`;
            out.textContent = shown;
        } catch (err) {
            meta.textContent = '';
            out.textContent = String(err);
        }
        out.hidden = false;
    });
})();
</script>
</body>
</html>
