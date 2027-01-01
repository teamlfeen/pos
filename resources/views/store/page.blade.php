@extends('store.layout')
@section('title', $page->label().' — '.$store->title())
@section('description', $page->summary())
@if ($page->hide_chrome)@section('bare', '1')@endif

@section('content')
    {{-- صفحة يبنيها التاجر بالأقسام (TAS-2837): كل قسم بخلفيته ولونه ومحاذاته، والنصوص بلغة الزائر --}}
    @php
        $B = \App\Services\StorePageBlocks::class;
        $t = fn (array $b, string $k) => $B::t($b, $k);
        $base = rtrim(\App\Support\StoreDomain::route('store.show', [$store->slug]), '/');
        // الروابط الداخلية تُكتب نسبية للمتجر (/products) فتعمل على نطاقه أو على /s/{slug}
        $href = fn (?string $l) => $l === null ? null : (str_starts_with($l, '/') ? $base.($l === '/' ? '' : $l) : $l);
        $external = fn (?string $l) => $l && str_starts_with($l, 'http') && ! str_starts_with($l, $base);
        $pads = ['sm' => 'px-4 py-5 sm:px-6', 'md' => 'px-5 py-8 sm:px-8 sm:py-10', 'lg' => 'px-5 py-12 sm:px-10 sm:py-16'];
        $heights = ['sm' => 'min-h-48', 'md' => 'min-h-72 sm:min-h-80', 'lg' => 'min-h-96 sm:min-h-[28rem]'];
        $aligns = ['start' => 'text-start', 'center' => 'text-center', 'end' => 'text-end'];
        // أعمدة الشبكة بحسب عدد العناصر (أسماء كاملة كي يجدها Tailwind)
        $lgCols = [1 => 'lg:grid-cols-1', 2 => 'lg:grid-cols-2', 3 => 'lg:grid-cols-3', 4 => 'lg:grid-cols-4', 5 => 'lg:grid-cols-5', 6 => 'lg:grid-cols-6'];
        $smCols = [2 => 'sm:grid-cols-2', 3 => 'sm:grid-cols-3', 4 => 'sm:grid-cols-4'];
        $bgs = ['' => '', 'soft' => 'bg-slate-100 dark:bg-slate-800/60', 'dark' => 'bg-slate-900 text-white dark:bg-black', 'brand' => 'bg-brand-600 text-on-brand', 'accent' => 'bg-accent-600 text-on-accent', 'custom' => ''];
        $money = fn ($v) => number_format((float) $v, 2);
        $firstHeading = true;
        // زر الشراء الثابت (TAS-2977) خارج تسلسل الأقسام: شريط ملتصق بأسفل الشاشة
        $sticky = collect($blocks)->firstWhere('type', 'sticky_buy');
        $blocks = array_values(array_filter($blocks, fn ($b) => $b['type'] !== 'sticky_buy'));
        $star = '<svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 1.5l2.6 5.4 5.9.8-4.3 4.1 1 5.8L10 14.8l-5.2 2.8 1-5.8L1.5 7.7l5.9-.8z"/></svg>';
    @endphp
    <article class="mx-auto flex max-w-6xl flex-col gap-5 sm:gap-6" data-store-page="{{ $page->slug }}" @if ($page->exists) data-page-id="{{ $page->id }}" @endif>
        @unless ($blocks && in_array($blocks[0]['type'], ['hero', 'scene'], true) && filled($blocks[0]['title']) && ($blocks[0]['type'] !== 'scene' || $blocks[0]['frames'] || $blocks[0]['frames_mobile']))
            <h1 class="text-2xl font-bold sm:text-3xl">{{ $page->label() }}</h1>
            @php $firstHeading = false; @endphp
        @endunless
        @forelse ($blocks as $b)
            {{-- قسم منتجات فارغ (مثل «منتجات العرض» بلا عرض ساري، TAS-2977) لا يظهر للزوار، وتنبيهه في المعاينة فقط --}}
            @continue($b['type'] === 'products' && $b['tiles']->isEmpty() && ! $preview)
            @php
                $h = $firstHeading ? 'h1' : 'h2';
                if ($t($b, 'title')) { $firstHeading = false; }
            @endphp
            @include('store.block', ['b' => $b, 'h' => $h])
        @empty
            @if ($preview)<div class="rounded-2xl border border-dashed border-slate-300 p-10 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('أضف قسمًا من القائمة لتبدأ.') }}</div>@endif
        @endforelse
        @if ($sticky)
            @php
                $st = $sticky['tile'];
                $stPrice = $st ? ($st['offer'] ?? $st['price']) : null;
                $stWas = $st ? ($st['offer'] !== null ? ($st['price'] > $st['offer'] ? $st['price'] : null) : ($st['was'] ?? null)) : null;
                $stOut = $st && $st['stock'] !== null && $st['stock'] <= 0;
            @endphp
            {{-- آخر عنصر في المحتوى وملتصق بأسفل الشاشة (sticky لا fixed، كشريط التنقل) فوق شريط التنقل إن ظهر --}}
            <div class="sticky bottom-[calc(var(--bnav-h,0px)+.75rem)] z-20 -mb-2" data-sticky-buy>
                @if (! $st)
                    @if ($preview)<div class="rounded-2xl border border-dashed border-slate-300 bg-white p-4 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900">{{ __('اختر منتج زر الشراء الثابت.') }}</div>@endif
                @else
                    <div class="mx-auto flex max-w-3xl items-center gap-3 rounded-2xl border border-slate-200 bg-white/95 p-2.5 shadow-lg backdrop-blur dark:border-slate-700 dark:bg-slate-900/95">
                        @if ($st['img'])<img src="{{ $st['img'] }}" alt="" class="h-12 w-12 shrink-0 rounded-xl object-cover">@endif
                        <a href="{{ $st['url'] }}" class="min-w-0 flex-1">
                            @if ($x = $t($sticky, 'text'))<span class="block truncate text-xs text-slate-500">{{ $x }}</span>@endif
                            <span class="block truncate text-sm font-bold">{{ $st['name'] }}</span>
                            <span class="text-sm font-extrabold tabular-nums">{{ $money($stPrice) }} {{ $cur }}</span>@if ($stWas)<s class="ms-1 text-xs text-slate-400 tabular-nums">{{ $money($stWas) }}</s>@endif
                        </a>
                        @if ($stOut)
                            <span class="inline-flex h-11 shrink-0 items-center rounded-xl bg-slate-100 px-4 text-sm font-semibold text-slate-500 dark:bg-slate-800">{{ __('نفدت الكمية') }}</span>
                        @elseif ($st['add'])
                            <button type="button" class="inline-flex h-11 shrink-0 items-center rounded-xl bg-brand-600 px-5 text-sm font-bold text-on-brand hover:bg-brand-700" data-add="{{ $st['add'] }}" data-stock="{{ $st['stock'] }}">{{ $t($sticky, 'button') ?: __('أضف للسلة') }}</button>
                        @else
                            <a href="{{ $st['url'] }}" class="inline-flex h-11 shrink-0 items-center rounded-xl bg-brand-600 px-5 text-sm font-bold text-on-brand hover:bg-brand-700">{{ __('اختر الخيارات') }}</a>
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </article>
    {{-- العدّاد التنازلي يتحدث كل ثانية، وعند الانتهاء تظهر رسالته أو يختفي القسم --}}
    @if (collect($blocks)->contains('type', 'countdown'))
        <script>
            (() => {
                const pad = n => String(n).padStart(2, '0');
                const tick = () => document.querySelectorAll('[data-countdown]').forEach(el => {
                    const left = Math.max(0, +el.dataset.countdown - Math.floor(Date.now() / 1000)), v = {d: Math.floor(left / 86400), h: Math.floor(left % 86400 / 3600), m: Math.floor(left % 3600 / 60), s: left % 60};
                    Object.entries(v).forEach(([k, n]) => { const c = el.querySelector(`[data-cd="${k}"]`); if (c) c.textContent = pad(n); });
                    if (!left && !el.hidden) {
                        el.hidden = true; el.parentElement.querySelector('[data-countdown-ended]')?.removeAttribute('hidden');
                        if (el.dataset.after === 'hide' && !@json($preview)) el.closest('[data-block]').hidden = true;
                    }
                });
                tick(); setInterval(tick, 1000);
            })();
        </script>
    @endif
    @if (! $preview && $page->exists)
        {{-- إحصاءات الصفحة (TAS-2977): نقرة على زر أو منتج تُعد مرة لكل عنصر، والاشتراك بالجوال من قسم الصفحة --}}
        <script>
            (() => {
                const art = document.querySelector('[data-page-id]'), id = +art.dataset.pageId, csrf = document.querySelector('meta[name=csrf-token]').content;
                const post = (url, body) => fetch(url, {method: 'POST', keepalive: true, headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify({page: id, ...body})});
                const seen = new WeakSet();
                art.addEventListener('click', e => {
                    const el = e.target.closest('a[href], [data-add]');
                    if (!el || seen.has(el) || el.closest('summary')) return;
                    seen.add(el);
                    post(@json(\App\Support\StoreDomain::route('store.page-event', $store->slug)), {event: 'click'}).catch(() => {});
                });
                art.querySelectorAll('[data-page-subscribe]').forEach(f => f.addEventListener('submit', async e => {
                    e.preventDefault();
                    const box = f.parentElement, err = box.querySelector('[data-ps-error]'), input = f.querySelector('input[inputmode=tel]'), phone = phoneVal(input);
                    if (!phone) { err.textContent = __('اكتب رقم جوالك.'); err.classList.remove('hidden'); input.focus(); return; }
                    const btn = f.querySelector('[type=submit]'); btn.disabled = true; err.classList.add('hidden');
                    try {
                        const r = await post(@json(\App\Support\StoreDomain::route('store.page-subscribe', $store->slug)), {phone});
                        const j = await r.json().catch(() => ({}));
                        if (!r.ok) throw new Error(j.errors ? Object.values(j.errors)[0][0] : (r.status === 429 ? __('طلبات كثيرة — حاول بعد قليل.') : __('تعذّر الحفظ — حاول مرة أخرى')));
                        f.hidden = true; box.querySelector('[data-ps-done]').classList.remove('hidden');
                    } catch (x) { err.textContent = x.message; err.classList.remove('hidden'); }
                    btn.disabled = false;
                }));
            })();
        </script>
    @endif
    @if ($preview)
        {{-- المعاينة داخل المحرر: الروابط تفتح في نافذة جديدة، والنقر على قسم يفتحه في المحرر --}}
        <base target="_blank">
        <script>
            document.addEventListener('click', (e) => {
                const sec = e.target.closest('[data-block]');
                if (sec && ! e.target.closest('a, summary, button')) parent.postMessage({ pageBlock: sec.id.slice(2) }, location.origin);
            });
        </script>
    @endif
@endsection
