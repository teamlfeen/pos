@php
    $f = fn ($v) => number_format((float) $v, 2); $brand = $est->brand_name ?: $est->name; $en = app()->getLocale() === 'en';
    $brand = $en && $est->name_en && ! $est->brand_name ? $est->name_en : $brand;
    $tags = collect(\App\Models\Product::MENU_TAGS)->map(fn ($t) => __($t));
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>{{ $brand }} — {{ __('قائمة الطعام') }}</title>
    @php $shareText = $table ? __('اطلب من طاولتك مباشرة، وتابع طلبك حتى يصل.') : __('تصفح قائمة الطعام والأسعار والإضافات.').($address ? ' '.$address : ''); @endphp
    <meta name="description" content="{{ $shareText }}">
    <meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0f172a" media="(prefers-color-scheme: dark)">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $brand }}">
    <meta property="og:title" content="{{ $brand }} — {{ __('قائمة الطعام') }}">
    <meta property="og:description" content="{{ $shareText }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ $shareImage }}">
    <meta property="og:image:width" content="600">
    <meta property="og:image:height" content="600">
    <meta property="og:locale" content="{{ app()->getLocale() === 'en' ? 'en_US' : 'ar_SA' }}">
    <meta name="twitter:card" content="summary">
    <link rel="icon" href="{{ $shareImage }}">
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-100 {{ $table || $contact ? 'pb-28' : 'pb-8' }} font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    <header class="sticky top-0 z-20 border-b border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95">
        <div class="mx-auto flex max-w-3xl items-center gap-3 px-4 py-3">
            @if ($logo)
                <img src="{{ $logo }}" alt="" class="size-10 shrink-0 rounded-xl bg-white object-contain p-0.5">
            @else
                <div class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-900 text-lg font-bold text-white dark:bg-white dark:text-slate-900">{{ mb_substr($brand, 0, 1) }}</div>
            @endif
            <div class="min-w-0 flex-1">
                <h1 class="truncate text-lg font-bold leading-6">{{ $brand }}</h1>
                <div class="truncate text-xs text-slate-500">@if ($table){{ $tableName }}@if ($table->area) · {{ __($table->area) }}@endif @else{{ __($branch->name) }}@endif</div>
            </div>
            <a href="{{ request()->url() }}?lang={{ $en ? 'ar' : 'en' }}" class="btn btn-ghost !px-3 text-sm font-bold" lang="{{ $en ? 'ar' : 'en' }}" hreflang="{{ $en ? 'ar' : 'en' }}">{{ $en ? 'عربي' : 'EN' }}</a>
            <button type="button" class="btn btn-ghost !px-3" onclick="document.documentElement.classList.toggle('dark'); localStorage.theme = document.documentElement.classList.contains('dark') ? 'dark' : 'light'" aria-label="{{ __('الوضع الداكن') }}">◐</button>
        </div>
        <div class="mx-auto max-w-3xl px-4 pb-2">
            <label class="sr-only" for="mQ">{{ __('ابحث في القائمة') }}</label>
            <input id="mQ" type="text" inputmode="search" class="input !rounded-full !py-2" placeholder="{{ __('ابحث في القائمة') }}" autocomplete="off" enterkeyhint="search">
        </div>
        @if (count($menu) > 1)
            <nav class="mx-auto flex max-w-3xl gap-2 overflow-x-auto px-4 pb-3" aria-label="{{ __('التصنيفات') }}" id="mCats">
                @foreach ($menu as $i => $c)
                    <a href="#c{{ $i }}" data-cat="{{ $i }}" class="shrink-0 whitespace-nowrap rounded-full border border-slate-300 px-3 py-1 text-sm font-semibold dark:border-slate-700">{{ $c['name'] }}</a>
                @endforeach
            </nav>
        @endif
    </header>

    <main class="mx-auto max-w-3xl px-4 py-4">
        <section id="mStatus" class="mb-4 hidden space-y-2" aria-live="polite"></section>
        <p id="mNone" class="mb-4 hidden rounded-2xl bg-white p-8 text-center text-slate-500 dark:bg-slate-900">{{ __('لا يوجد صنف بهذا الاسم.') }}</p>

        @if ($popular)
            <section id="mTop" class="mb-6">
                <h2 class="mb-2 text-lg font-bold">{{ __('الأكثر طلبًا') }}</h2>
                <div class="-mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-1">
                    @foreach ($popular as $p)
                        <button type="button" data-p="{{ $p['id'] }}" class="w-36 shrink-0 snap-start overflow-hidden rounded-2xl bg-white text-start dark:bg-slate-900">
                            @if ($p['img'])<img src="{{ $p['thumb'] }}" alt="" loading="lazy" decoding="async" class="h-24 w-full object-cover">@else<div class="grid h-24 place-items-center bg-slate-200 text-2xl font-bold text-slate-500 dark:bg-slate-800">{{ mb_substr($p['name'], 0, 1) }}</div>@endif
                            <div class="p-2.5"><div class="truncate text-sm font-semibold">{{ $p['name'] }}</div><b class="text-sm tabular-nums">{{ $f($p['price']) }} ⃁</b></div>
                        </button>
                    @endforeach
                </div>
            </section>
        @endif

        @forelse ($menu as $i => $c)
            <section id="c{{ $i }}" class="mb-6 scroll-mt-32">
                <h2 class="mb-2 text-lg font-bold">{{ $c['name'] }}</h2>
                <div class="divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white dark:divide-slate-800 dark:bg-slate-900">
                    @foreach ($c['items'] as $p)
                        <button type="button" data-p="{{ $p['id'] }}" @disabled($p['out'] && $ordering) class="flex w-full items-start gap-3 p-3 text-start enabled:hover:bg-slate-50 disabled:cursor-default dark:enabled:hover:bg-slate-800/60 {{ $p['out'] ? 'opacity-50' : '' }}">
                            <div class="min-w-0 flex-1">
                                <div class="font-semibold">{{ $p['name'] }}</div>
                                @if ($p['tags'])<div class="mt-1 flex flex-wrap gap-1">@foreach ($p['tags'] as $t)<span @class(['rounded-full px-2 py-0.5 text-[11px] font-bold leading-4', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => in_array($t, ['new', 'chef'], true), 'border border-slate-300 text-slate-600 dark:border-slate-600 dark:text-slate-300' => ! in_array($t, ['new', 'chef'], true)])>{{ $tags[$t] }}</span>@endforeach</div>@endif
                                @if ($p['desc'])<p class="mt-0.5 line-clamp-2 text-sm text-slate-500">{{ $p['desc'] }}</p>@endif
                                <div class="mt-1.5 flex items-center gap-2 text-sm">
                                    <b class="tabular-nums">{{ $f($p['price']) }} ⃁</b>
                                    @if ($p['cal'])<span class="text-xs text-slate-500">{{ __(':n سعرة', ['n' => $p['cal']]) }}</span>@endif
                                    @if ($p['out'])<span class="badge">{{ __('نفد اليوم') }}</span>@elseif ($p['mods'])<span class="text-xs text-slate-500">{{ __('بخيارات') }}</span>@endif
                                </div>
                            </div>
                            @if ($p['img'])<img src="{{ $p['thumb'] }}" alt="" loading="lazy" decoding="async" class="size-20 shrink-0 rounded-xl object-cover">@endif
                            @if ($ordering && ! $p['out'])<span class="grid size-8 shrink-0 place-items-center self-center rounded-full bg-slate-900 text-lg font-bold text-white dark:bg-white dark:text-slate-900" aria-hidden="true">+</span>@endif
                        </button>
                    @endforeach
                </div>
            </section>
        @empty
            <div class="rounded-2xl bg-white p-10 text-center text-slate-500 dark:bg-slate-900">{{ __('القائمة غير متاحة الآن.') }}</div>
        @endforelse
        <p class="text-center text-xs text-slate-500">{{ __('الأسعار بالريال السعودي شاملة ضريبة القيمة المضافة.') }}</p>
        @if (! empty($contact['address']))<p class="mt-1 text-center text-xs text-slate-500">{{ $branch->name }} — {{ $contact['address'] }}</p>@endif
    </main>

    {{-- الشريط السفلي: استدعاء النادل وطلب الحساب والسلة (الطاولة)، أو الاتصال والموقع والطلب أونلاين (قائمة الفرع) --}}
    @if (! $table)
        @if ($contact)
            <div class="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95" style="padding-bottom: env(safe-area-inset-bottom)">
                <div class="mx-auto flex max-w-3xl items-center gap-2 px-4 py-3">
                    @if (! empty($contact['phone']))<a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact['phone']) }}" class="btn btn-ghost flex-1 !px-2 text-sm">{{ __('اتصل بنا') }}</a>@endif
                    @if (! empty($contact['map']))<a href="{{ $contact['map'] }}" target="_blank" rel="noopener" class="btn btn-ghost flex-1 !px-2 text-sm">{{ __('الموقع') }}</a>@endif
                    @if (! empty($contact['store']))<a href="{{ $contact['store'] }}" class="btn btn-primary flex-[1.4] !px-3 text-sm">{{ __('اطلب أونلاين') }}</a>@endif
                </div>
            </div>
        @endif
    @else
    <div class="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 backdrop-blur dark:border-slate-800 dark:bg-slate-900/95" style="padding-bottom: env(safe-area-inset-bottom)">
        <div class="mx-auto flex max-w-3xl items-center gap-2 px-4 py-3">
            <button type="button" class="btn btn-ghost flex-1 whitespace-nowrap !px-2 text-sm" data-call="waiter">{{ __('استدعاء النادل') }}</button>
            <button type="button" class="btn btn-ghost flex-1 whitespace-nowrap !px-2 text-sm" data-call="bill">{{ __('اطلب الحساب') }}</button>
            @if ($ordering)
                <button type="button" id="mCartBtn" class="btn btn-primary hidden flex-[1.4] justify-between !px-3" onclick="M.cart()">
                    <span>{{ __('السلة') }} <span id="mCount" class="tabular-nums">0</span></span><b id="mSum" class="tabular-nums"></b>
                </button>
            @endif
        </div>
    </div>
    @endif

    {{-- الصنف: الإضافات والكمية والملاحظة --}}
    <dialog id="mItem" class="m-auto w-full max-w-md rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/50 max-sm:mb-0 max-sm:max-w-none max-sm:rounded-b-none dark:bg-slate-900 dark:text-slate-100" aria-labelledby="mItemName">
        <form method="dialog" id="mItemForm">
            <img id="mItemImg" alt="" class="hidden h-52 w-full object-cover">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                <div class="min-w-0"><h3 id="mItemName" class="text-lg font-bold"></h3><div id="mItemTags" class="mt-1 flex flex-wrap gap-1 empty:hidden"></div><p id="mItemDesc" class="text-sm text-slate-500"></p><p id="mItemCal" class="mt-0.5 text-xs text-slate-500"></p></div>
                <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            </div>
            <div id="mItemBody" class="max-h-[60vh] space-y-4 overflow-y-auto px-5 py-4">
                <div id="mMods" class="space-y-4"></div>
                <div @class(['hidden' => ! $ordering])><label class="label" for="mNote">{{ __('ملاحظة للمطبخ (اختياري)') }}</label><input id="mNote" class="input" maxlength="120" placeholder="{{ __('بدون بصل، حار…') }}"></div>
                <p id="mItemErr" class="hidden text-sm font-semibold text-rose-600" role="alert"></p>
            </div>
            <div class="flex items-center gap-3 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                <div @class(['flex items-center rounded-xl border border-slate-300 dark:border-slate-700', '!hidden' => ! $ordering])>
                    <button type="button" class="size-10 text-lg" data-q="-1" aria-label="{{ __('إنقاص') }}">−</button>
                    <span id="mQty" class="w-8 text-center font-bold tabular-nums">1</span>
                    <button type="button" class="size-10 text-lg" data-q="1" aria-label="{{ __('زيادة') }}">+</button>
                </div>
                @if ($ordering)<button class="btn btn-primary flex-1 justify-between"><span>{{ __('أضف إلى السلة') }}</span><b id="mItemSum" class="tabular-nums"></b></button>@else<span id="mViewHint" class="flex-1 text-sm text-slate-500"></span><b class="text-lg tabular-nums" id="mItemSum"></b>@endif
            </div>
        </form>
    </dialog>

    {{-- السلة والإرسال --}}
    @if ($ordering)
    <dialog id="mCart" class="m-auto w-full max-w-md rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/50 max-sm:mb-0 max-sm:max-w-none max-sm:rounded-b-none dark:bg-slate-900 dark:text-slate-100" aria-labelledby="mCartTitle">
        <form method="dialog" id="mCartForm">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                <h3 id="mCartTitle" class="text-lg font-bold">{{ __('طلبك — :t', ['t' => $tableName]) }}</h3>
                <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            </div>
            <div class="max-h-[60vh] overflow-y-auto px-5 py-3">
                <ul id="mLines" class="divide-y divide-slate-100 dark:divide-slate-800"></ul>
                <div class="mt-3 grid grid-cols-3 gap-3">
                    <div><label class="label" for="mGuests">{{ __('عدد الأشخاص') }}</label><input id="mGuests" type="number" min="1" max="50" class="input" dir="ltr" inputmode="numeric"></div>
                    <div class="col-span-2"><label class="label" for="mNotes">{{ __('ملاحظة (اختياري)') }}</label><input id="mNotes" class="input" maxlength="300"></div>
                </div>
                <p class="mt-3 text-xs text-slate-500">{{ $direct ? __('يصل طلبك إلى المطبخ مباشرة ويُحضَر إلى طاولتك، والدفع عند الصندوق أو مع النادل.') : __('يصل طلبك إلى المطبخ بعد أن يؤكده الموظف، والدفع عند الصندوق أو مع النادل.') }}</p>
                <p id="mCartErr" class="mt-2 hidden text-sm font-semibold text-rose-600" role="alert"></p>
            </div>
            <div class="border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                <button id="mSend" class="btn btn-primary w-full justify-between"><span>{{ __('إرسال الطلب') }}</span><b id="mCartSum" class="tabular-nums"></b></button>
            </div>
        </form>
    </dialog>
    @endif

    <div id="mToast" class="pointer-events-none fixed inset-x-4 top-4 z-50 mx-auto hidden max-w-sm rounded-xl bg-slate-900 px-4 py-3 text-center text-sm font-semibold text-white shadow-lg dark:bg-white dark:text-slate-900" role="status"></div>

    <script>
        const M = (() => {
            const MENU = @js(collect($menu)->pluck('items')->flatten(1)->keyBy('id'));
            const URL = @js($table ? ['order' => route('table.order', $table->qr_token), 'call' => route('table.call', $table->qr_token), 'status' => route('table.status', $table->qr_token)] : null);
            const T = @js([
                'pending' => __('طلبك بانتظار تأكيد الموظف'), 'accepted' => __('وصل طلبك إلى المطبخ ويُحضَّر الآن'), 'rejected' => __('اعتذر المطعم عن طلبك. اسأل النادل.'),
                'waiter' => __('أُبلغ النادل، وسيأتيك قريبًا'), 'bill' => __('طلبت الحساب، وسيحضره النادل'), 'sent' => $direct ? __('وصل طلبك إلى المطبخ') : __('أُرسل طلبك'), 'called' => __('وصل طلبك إلى الموظفين'),
                'pick' => __('اختر «:g».'), 'max' => __('«:g»: :n على الأكثر.'), 'one' => __('اختر واحدًا'), 'upto' => __('حتى :n'), 'req' => __('إجباري'), 'opt' => __('اختياري'),
                'table' => __('طلب الطاولة رقم :n'), 'total' => __('الإجمالي حتى الآن'), 'remove' => __('حذف'), 'net' => __('تعذّر الاتصال. أعد المحاولة.'),
                'empty' => __('السلة فارغة.'), 'cal' => __(':n سعرة'), 'out' => __('نفد اليوم'), 'ask' => $table ? __('اطلبه من النادل') : (empty($contact['store']) ? __('اطلبه عند الصندوق') : __('اطلبه أونلاين أو عند الصندوق')), 'held' => __('سُجّل طلبك على الطاولة، ويصل المطبخ بعد الدفع عند الصندوق.'),
            ]);
            const TAGS = @js($tags);
            const SK = 'tq.' + @js($table?->qr_token ?? 'm'.$branch->menu_token), CK = SK + '.cart';
            const csrf = document.querySelector('meta[name=csrf-token]').content;
            const $ = id => document.getElementById(id);
            const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
            const money = v => (+v).toFixed(2) + ' ⃁';
            let cart = JSON.parse(localStorage.getItem(CK) || '[]').filter(l => MENU[l.id] && !MENU[l.id].out);
            let mine = JSON.parse(localStorage.getItem(SK) || '[]'); // [{id, kind, at}] طلبات هذا الجهاز
            let cur = null, qty = 1;
            const toast = t => { const el = $('mToast'); el.textContent = t; el.classList.remove('hidden'); clearTimeout(toast.t); toast.t = setTimeout(() => el.classList.add('hidden'), 3500); };
            const save = () => { localStorage.setItem(CK, JSON.stringify(cart)); localStorage.setItem(SK, JSON.stringify(mine.slice(-20))); };
            const lineSum = l => (MENU[l.id].price + l.mods.reduce((s, o) => s + o.price, 0)) * l.qty;

            function paintCart() {
                const n = cart.reduce((s, l) => s + l.qty, 0), sum = cart.reduce((s, l) => s + lineSum(l), 0);
                const btn = $('mCartBtn'); if (!btn) return;
                btn.classList.toggle('hidden', !n); btn.classList.toggle('flex', !!n);
                $('mCount').textContent = n; $('mSum').textContent = money(sum); $('mCartSum').textContent = money(sum);
                $('mLines').innerHTML = cart.map((l, i) => `<li class="flex items-start gap-3 py-2.5">
                    <div class="min-w-0 flex-1"><div class="font-semibold">${esc(MENU[l.id].name)}</div>${l.mods.length ? `<div class="text-xs text-slate-500">${esc(l.mods.map(o => o.name).join(@js(__('، '))))}</div>` : ''}${l.note ? `<div class="text-xs text-slate-500">${esc(l.note)}</div>` : ''}<b class="text-sm tabular-nums">${money(lineSum(l))}</b></div>
                    <div class="flex items-center rounded-lg border border-slate-300 dark:border-slate-700"><button type="button" class="size-8" data-l="${i}" data-d="-1" aria-label="${l.qty > 1 ? '−' : T.remove}">${l.qty > 1 ? '−' : '✕'}</button><span class="w-6 text-center text-sm font-bold tabular-nums">${l.qty}</span><button type="button" class="size-8" data-l="${i}" data-d="1" aria-label="+">+</button></div>
                </li>`).join('');
            }
            $('mLines')?.addEventListener('click', e => {
                const b = e.target.closest('[data-l]'); if (!b) return;
                const l = cart[+b.dataset.l]; l.qty = Math.min(50, l.qty + +b.dataset.d);
                if (l.qty < 1) cart.splice(+b.dataset.l, 1);
                save(); paintCart(); if (!cart.length) $('mCart').close();
            });

            // نافذة الصنف: كل مجموعة إضافات بخياراتها (واحد فقط = اختيار واحد، وإلا مربعات)
            function openItem(id) {
                cur = MENU[id]; qty = 1;
                $('mItemName').textContent = cur.name; $('mItemDesc').textContent = cur.desc || '';
                $('mItemTags').innerHTML = (cur.tags || []).map(t => `<span class="rounded-full border border-slate-300 px-2 py-0.5 text-[11px] font-bold dark:border-slate-600">${esc(TAGS[t])}</span>`).join('');
                $('mItemCal').textContent = cur.cal ? T.cal.replace(':n', cur.cal) : '';
                if ($('mViewHint')) $('mViewHint').textContent = cur.out ? T.out : T.ask;
                $('mItemImg').classList.toggle('hidden', !cur.img); if (cur.img) $('mItemImg').src = cur.img; else $('mItemImg').removeAttribute('src'); $('mNote').value = ''; $('mItemErr').classList.add('hidden');
                $('mMods').innerHTML = cur.mods.map(g => {
                    const single = g.max === 1;
                    return `<fieldset data-g="${g.id}"><legend class="mb-1.5 flex w-full items-center justify-between text-sm font-bold"><span>${esc(g.name)}</span><span class="text-xs font-normal text-slate-500">${g.min ? T.req : T.opt}${single ? ' · ' + T.one : g.max ? ' · ' + T.upto.replace(':n', g.max) : ''}</span></legend>
                        ${g.options.map(o => `<label class="flex items-center gap-3 rounded-lg px-1 py-1.5"><input type="${single ? 'radio' : 'checkbox'}" name="g${g.id}" value="${o.id}" ${o.def ? 'checked' : ''} class="size-4"><span class="flex-1">${esc(o.name)}</span>${o.price ? `<span class="text-sm tabular-nums text-slate-500">+${money(o.price)}</span>` : ''}</label>`).join('')}</fieldset>`;
                }).join('');
                $('mItemBody').classList.toggle('hidden', !cur.mods.length && !$('mCartBtn')); // العرض فقط بلا إضافات: لا شيء يُختار
                paintItem(); $('mItem').showModal();
            }
            const picked = () => cur.mods.flatMap(g => [...$('mMods').querySelectorAll(`[name=g${g.id}]:checked`)].map(i => g.options.find(o => o.id === +i.value)));
            function paintItem() {
                $('mQty').textContent = qty;
                $('mItemSum').textContent = money((cur.price + picked().reduce((s, o) => s + o.price, 0)) * qty);
            }
            $('mMods').addEventListener('change', paintItem);
            $('mItem').addEventListener('click', e => { const b = e.target.closest('[data-q]'); if (b) { qty = Math.max(1, Math.min(50, qty + +b.dataset.q)); paintItem(); } });
            $('mItemForm').addEventListener('submit', e => {
                for (const g of cur.mods) {
                    const n = $('mMods').querySelectorAll(`[name=g${g.id}]:checked`).length;
                    const err = n < g.min ? T.pick.replace(':g', g.name) : g.max && n > g.max ? T.max.replace(':g', g.name).replace(':n', g.max) : '';
                    if (err) { e.preventDefault(); $('mItemErr').textContent = err; $('mItemErr').classList.remove('hidden'); return; }
                }
                const mods = picked().map(o => ({id: o.id, name: o.name, price: o.price})), note = $('mNote').value.trim();
                const key = cur.id + '|' + mods.map(o => o.id).sort().join(',') + '|' + note;
                const same = cart.find(l => l.key === key);
                same ? same.qty = Math.min(50, same.qty + qty) : cart.push({key, id: cur.id, qty, mods, note});
                save(); paintCart(); toast(cur.name + ' ✓');
            });
            document.querySelectorAll('[data-p]').forEach(b => b.addEventListener('click', () => openItem(+b.dataset.p)));

            async function post(url, body) {
                const r = await fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(body)});
                const d = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(d.errors ? Object.values(d.errors).flat()[0] : (d.message || T.net));
                return d;
            }
            $('mCartForm')?.addEventListener('submit', async e => {
                e.preventDefault();
                if (!cart.length) return toast(T.empty);
                $('mSend').disabled = true; $('mCartErr').classList.add('hidden');
                try {
                    const d = await post(URL.order, {items: cart.map(l => ({product_id: l.id, quantity: l.qty, modifiers: l.mods.map(o => o.id), note: l.note || undefined})), guests: +$('mGuests').value || undefined, notes: $('mNotes').value.trim() || undefined});
                    mine.push({id: d.id, kind: 'order', at: Date.now()}); cart = []; save(); paintCart();
                    $('mCart').close(); $('mNotes').value = ''; toast(T.sent); status();
                } catch (err) { $('mCartErr').textContent = err.message; $('mCartErr').classList.remove('hidden'); }
                finally { $('mSend').disabled = false; }
            });
            document.querySelectorAll('[data-call]').forEach(b => b.addEventListener('click', async () => {
                b.disabled = true;
                try { const d = await post(URL.call, {kind: b.dataset.call}); if (!mine.some(x => x.id === d.id)) mine.push({id: d.id, kind: b.dataset.call, at: Date.now()}); save(); toast(T.called); status(); }
                catch (err) { toast(err.message); }
                finally { setTimeout(() => b.disabled = false, 4000); }
            }));

            // الحالة: طلبات هذا الجهاز في آخر 4 ساعات، وأصناف طلب الطاولة المفتوح
            async function status() {
                if (!URL) return;
                mine = mine.filter(x => Date.now() - x.at < 4 * 3600e3);
                let d;
                try { const r = await fetch(URL.status + '?ids=' + mine.map(x => x.id).join(','), {headers: {Accept: 'application/json'}, cache: 'no-store'}); if (!r.ok) return; d = await r.json(); } catch { return; }
                const st = Object.fromEntries(d.requests.map(x => [x.id, x]));
                const rows = mine.filter(x => st[x.id] && !(x.kind !== 'order' && st[x.id].status !== 'pending') && !(x.kind === 'order' && st[x.id].status === 'accepted' && Date.now() - x.at > 1800e3)).slice(-3).map(x => {
                    const s = st[x.id].status, text = x.kind === 'order' ? (s === 'accepted' && d.order?.held ? T.held : T[s]) : T[x.kind];
                    return `<div class="flex items-center gap-2 rounded-xl border px-3 py-2 text-sm font-semibold ${s === 'rejected' ? 'border-rose-300 text-rose-700 dark:border-rose-800 dark:text-rose-300' : 'border-slate-300 bg-white dark:border-slate-700 dark:bg-slate-900'}">${s === 'pending' ? '<span class="size-2 shrink-0 animate-pulse rounded-full bg-current"></span>' : ''}${esc(text)}</div>`;
                });
                const o = d.order;
                if (o?.items?.length) rows.push(`<details class="rounded-xl bg-white px-3 py-2 text-sm dark:bg-slate-900"><summary class="flex cursor-pointer items-center justify-between font-semibold"><span>${esc(T.table.replace(':n', o.number))}</span><span class="tabular-nums">${esc(T.total)}: ${money(o.total)}</span></summary>
                    <ul class="mt-2 space-y-1 text-slate-600 dark:text-slate-300">${o.items.map(i => `<li>${+i.quantity} × ${esc(i.name)}${i.mods ? ` <span class="text-xs text-slate-500">(${esc(i.mods)})</span>` : ''}</li>`).join('')}</ul></details>`);
                $('mStatus').innerHTML = rows.join(''); $('mStatus').classList.toggle('hidden', !rows.length);
                save();
            }
            // التصنيف الظاهر يُعلَّم في الشريط العلوي
            const chips = document.querySelectorAll('[data-cat]');
            const io = chips.length ? new IntersectionObserver(es => es.forEach(en => {
                if (!en.isIntersecting) return;
                chips.forEach(c => {
                    const on = c.getAttribute('href') === '#' + en.target.id;
                    ['bg-slate-900', 'text-white', 'border-slate-900', 'dark:bg-white', 'dark:text-slate-900', 'dark:border-white'].forEach(k => c.classList.toggle(k, on));
                    if (on) c.parentNode.scrollTo({left: c.offsetLeft - c.parentNode.clientWidth / 2 + c.clientWidth / 2, behavior: 'smooth'});
                });
            }), {rootMargin: '-140px 0px -60% 0px'}) : null;
            document.querySelectorAll('main section[id^=c]').forEach(s => io?.observe(s));
            // البحث: يطابق الكلمات بأي ترتيب في الاسم والوصف (بتوحيد الهمزات والتاء المربوطة والألف المقصورة)
            const norm = t => String(t || '').toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/[\u064B-\u0652\u0640]/g, '').replace(/\s+/g, ' ').trim();
            $('mQ').addEventListener('input', () => {
                const words = norm($('mQ').value).split(' ').filter(Boolean);
                let any = false;
                document.querySelectorAll('main section[id^=c]').forEach(sec => {
                    let shown = 0;
                    sec.querySelectorAll('[data-p]').forEach(b => { const p = MENU[b.dataset.p], hay = norm(p.name + ' ' + (p.desc || '') + ' ' + (p.tags || []).map(t => TAGS[t]).join(' ')), ok = words.every(w => hay.includes(w)); b.classList.toggle('hidden', !ok); b.classList.toggle('flex', ok); shown += ok; });
                    sec.classList.toggle('hidden', !shown); any ||= shown > 0;
                });
                $('mTop')?.classList.toggle('hidden', words.length > 0);
                $('mNone').classList.toggle('hidden', any);
            });
            paintCart(); status();
            setInterval(() => { if (!document.hidden) status(); }, 15000);
            return {cart: () => { paintCart(); $('mCart').showModal(); }};
        })();
    </script>
</body>
</html>
