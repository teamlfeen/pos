{{--
    دليل الفروع المشترك (TAS-2777، TAS-2917، TAS-3204): خريطة Google وقائمة الفروع، و«الأقرب إليّ»، وحالة الدوام، وأزرار كل فرع.
    يستخدمه المتجر الإلكتروني (store.branches) وصفحة الفروع العامة (branches-page.show).
    المعاملات: $branches (BranchesPage::locations)، و$mapsKey، و$view (both|list|map)، و$logo، و$title (الاسم الظاهر)، و$brand (يسبق اسم الفرع على علامة الخريطة)،
    و$heading، و$badge (شارة الفرع المتصدر)، و$details (fn (array $b) => رابط صفحة الفرع، أو null).
    واختياريًا (صفحة الفروع، TAS-3217): $pin (logo = الشعار فقط والاسم عند الضغط، أو name)، و$mapType (نمط الخريطة الافتراضي)،
    و$qr (['img', 'download', 'poster']: زر رمز QR في الأدوات وعلى الخريطة، ونافذة بالرمز والتنزيل وملصق الطباعة).
--}}
@php
    $details ??= null;
    $badge ??= null;
    $pin ??= 'name';
    $mapType ??= 'roadmap';
    $qr ??= null;
    $n = count($branches);
    $view = $mapsKey ? $view : 'list';
    $icons = [
        'dir' => '<svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11l18-8-8 18-2-8z"/></svg>',
        'call' => '<svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2z"/></svg>',
        'wa' => '<svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 00-8.6 15.1L2 22l5-1.3A10 10 0 1012 2zm0 18.2a8.2 8.2 0 01-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1112 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 01-3.3-2.9c-.3-.4.3-.4.7-1.4.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 00-.7.3 3 3 0 00-.9 2.2 5.2 5.2 0 001.1 2.7 11.8 11.8 0 004.5 4c1.7.7 2.3.8 3.2.6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.5-.3z"/></svg>',
    ];
    $icons['menu'] = '<svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12v18H6zM9 7h6M9 11h6M9 15h3"/></svg>';
@endphp
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">{{ $heading }}</h1>
            <p class="mt-1 text-sm text-slate-500 tabular-nums">{{ app()->isLocale('en') ? $n.' '.($n === 1 ? 'branch' : 'branches') : ($n === 1 ? 'فرع واحد' : ($n === 2 ? 'فرعان' : $n.' '.($n <= 10 ? 'فروع' : 'فرعًا'))) }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($view === 'both')
                {{-- التبديل بين العرضين، ويُحفظ اختيار العميل على جهازه --}}
                <div class="flex rounded-xl border border-slate-200 p-0.5 text-sm dark:border-slate-700" role="group" aria-label="{{ __('طريقة العرض') }}" data-view-switch>
                    @foreach (['both' => __('الكل'), 'list' => __('عرض القائمة'), 'map' => __('الخريطة')] as $k => $label)
                        <button type="button" class="rounded-lg px-3 py-1.5 font-medium text-slate-600 hover:text-slate-900 aria-pressed:bg-slate-900 aria-pressed:text-white dark:text-slate-300 dark:hover:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-view-btn="{{ $k }}" aria-pressed="{{ $k === 'both' ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                </div>
            @endif
            @if ($qr)
                <button type="button" class="btn btn-ghost gap-2 text-sm" data-qr-open>
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h3v3h-3zM20 14v.01M14 20h.01M17 17h4v4"/></svg>{{ __('رمز QR') }}
                </button>
            @endif
            {{-- «الأقرب إليّ» على الخريطة نفسها مكان زر ملء الشاشة (طلب حسن، TAS-3964)، وفي الأدوات حين لا خريطة --}}
            @if (count($branches) > 1 && ! $mapsKey)
                <button type="button" class="btn btn-ghost gap-2 text-sm" data-nearest>
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/><circle cx="12" cy="12" r="7"/><circle cx="12" cy="12" r="2.5"/></svg>{{ __('الأقرب إليّ') }}
                </button>
            @endif
        </div>
    </div>

    {{-- أدوات الصفحة المستضيفة تحت العنوان (بحث صفحة الفروع العامة) --}}
    @yield('branch-tools')
    <div class="group grid gap-4 lg:data-[view=both]:grid-cols-[minmax(22rem,2fr)_minmax(0,3fr)] 2xl:data-[view=both]:grid-cols-[minmax(24rem,1fr)_minmax(0,2fr)]" data-view="{{ $view }}" data-branches>
        @if ($mapsKey)
            {{-- الخريطة: فوق القائمة على الجوال، وبجانبها على الشاشات الواسعة --}}
            {{-- التثبيت على الغلاف: Google تضع position: relative على حاوية الخريطة --}}
            {{-- الجوال (TAS-2803): الخريطة ثابتة تحت الرأس والقائمة تمر تحتها، فيبقى الفرع المحدد ظاهرًا على الخريطة --}}
            {{-- «خريطة فقط»: الخريطة بعرض الصفحة وارتفاعها، والضغط على علامة الفرع يفتح نافذته (TAS-2917) --}}
            <div class="sticky top-[calc(4rem+var(--closed-h,0px))] z-10 -mx-4 bg-slate-50 px-4 pb-3 group-data-[view=list]:hidden group-data-[view=map]:static group-data-[view=map]:mx-0 group-data-[view=map]:p-0 lg:top-[calc(6rem+var(--closed-h,0px))] lg:order-last lg:mx-0 lg:self-start lg:bg-transparent lg:p-0 dark:bg-slate-950 lg:dark:bg-transparent" data-map-wrap>
                <div class="relative">
                    <div id="branchMap" class="h-56 overflow-hidden rounded-2xl border border-slate-200 bg-slate-100 group-data-[view=map]:h-[calc(100dvh-14rem)] group-data-[view=map]:min-h-96 sm:h-80 lg:h-[calc(100vh-8rem)] dark:border-slate-800 dark:bg-slate-900" role="region" aria-label="{{ __('خريطة الفروع') }}"></div>
                    <div class="absolute inset-x-2 top-2 z-20 mx-auto hidden max-w-sm lg:top-16 rounded-2xl border border-slate-200 bg-white p-4 shadow-xl dark:border-slate-700 dark:bg-slate-900" role="dialog" aria-modal="false" aria-labelledby="bpName" tabindex="-1" data-branch-pop>
                        <button type="button" class="absolute end-2 top-2 grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-white" aria-label="{{ __('إغلاق') }}" data-pop-close>✕</button>
                        <div class="pe-8"><h2 id="bpName" class="font-bold"></h2><p class="mt-1 hidden text-sm leading-6 text-slate-600 dark:text-slate-300" data-pop-address></p></div>
                        <div class="mt-1 flex flex-wrap items-center gap-2 text-xs" data-pop-meta></div>
                        <div class="mt-3 flex flex-wrap gap-2" data-pop-actions></div>
                    </div>
                </div>
            </div>
        @endif
        <ul class="space-y-3 group-data-[view=map]:hidden group-data-[view=list]:grid group-data-[view=list]:gap-3 group-data-[view=list]:space-y-0 sm:group-data-[view=list]:grid-cols-2 xl:group-data-[view=list]:grid-cols-3" data-branch-list>
            @foreach ($branches as $b)
                <li class="card cursor-pointer !p-4 transition @if ($mapsKey) group-data-[view=both]:max-lg:scroll-mt-[19rem] sm:group-data-[view=both]:max-lg:scroll-mt-[25rem] @endif lg:scroll-mt-24 hover:border-slate-400 aria-selected:border-slate-900 aria-selected:ring-1 aria-selected:ring-slate-900 dark:hover:border-slate-600 dark:aria-selected:border-white dark:aria-selected:ring-white" data-branch="{{ $b['id'] }}" aria-selected="false" tabindex="0">
                    <div class="flex items-start gap-3">
                        <span class="grid h-10 w-10 shrink-0 place-items-center overflow-hidden rounded-full border border-slate-200 bg-white dark:border-slate-700">
                            @if ($logo)<img src="{{ $logo }}" alt="" class="h-full w-full object-contain p-1">@else<span class="text-sm font-bold text-slate-900">{{ mb_substr(trim($title), 0, 1) }}</span>@endif
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-bold">@if ($details && $details($b))<a href="{{ $details($b) }}" class="hover:underline" data-details>{{ $b['name'] }}</a>@else{{ $b['name'] }}@endif</h2>
                                {{-- نقطة استلام الفرع السحابي (TAS-3771) --}}
                                @if ($b['point'] ?? false)<span class="rounded-full border border-slate-300 px-2 py-0.5 text-[11px] font-semibold text-slate-600 dark:border-slate-600 dark:text-slate-300">{{ __('نقطة استلام') }}</span>@endif
                                @if ($b['store'])<span class="rounded-full bg-slate-900 px-2 py-0.5 text-[11px] font-semibold text-white dark:bg-white dark:text-slate-900">{{ $badge }}</span>@endif
                            </div>
                            @if ($b['address'])<p class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ $b['address'] }}</p>@endif
                            @if (($b['point'] ?? false) && $b['hours'])<p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ __('ساعات الاستلام:') }} <span dir="auto">{{ $b['hours'] }}</span></p>@endif
                            {{-- حالة الدوام من ساعات الفرع إن حُددت --}}
                            @if ($b['open'] !== null)
                                <p class="mt-1 flex flex-wrap items-center gap-x-2 text-xs"><span @class(['inline-flex items-center gap-1 font-semibold', 'text-emerald-700 dark:text-emerald-400' => $b['open'], 'text-rose-600 dark:text-rose-400' => ! $b['open']])><span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>{{ $b['open'] ? __('مفتوح الآن') : __('مغلق الآن') }}</span><span class="text-slate-500">{{ $b['hours'] }}</span></p>
                            @endif
                        </div>
                        <span class="hidden shrink-0 text-xs font-semibold tabular-nums text-slate-500" data-distance></span>
                    </div>
                    {{-- الأزرار: الاتجاهات، والاتصال إن كان للفرع رقم، وواتساب برسالة جاهزة إن كان له رقم واتساب، والمنيو إن كان للفرع منيو (TAS-3204)، واسم الفرع رابط صفحته --}}
                    @if ($b['map'] || $b['phone'] || $b['whatsapp'] || $b['menu'])
                        <div class="mt-3 flex flex-wrap gap-2 ps-[3.25rem]">
                            @if ($b['map'])<a href="{{ $b['map'] }}" target="_blank" rel="noopener" class="btn btn-ghost gap-1.5 !px-3 !py-1.5 text-sm" data-directions>{!! $icons['dir'] !!}{{ __('الاتجاهات') }}</a>@endif
                            @if ($b['phone'])<a href="tel:{{ preg_replace('/[^0-9+]/', '', $b['phone']) }}" class="btn btn-ghost gap-1.5 !px-3 !py-1.5 text-sm" data-call aria-label="{{ __('اتصال') }} {{ $b['phone'] }}">{!! $icons['call'] !!}{{ __('اتصال') }}</a>@endif
                            @if ($b['whatsapp'])<a href="{{ $b['whatsapp'] }}" target="_blank" rel="noopener" class="btn btn-ghost gap-1.5 !px-3 !py-1.5 text-sm" data-wa>{!! $icons['wa'] !!}{{ __('واتساب') }}</a>@endif
                            @if ($b['menu'])<a href="{{ $b['menu'] }}" class="btn btn-ghost gap-1.5 !px-3 !py-1.5 text-sm" data-menu>{!! $icons['menu'] !!}{{ __('المنيو') }}</a>@endif
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
    @if ($qr)
        {{-- رمز QR للصفحة (TAS-3217): يعرضه التاجر في المحل فيفتح العميل الفروع بجواله، مع التنزيل وملصق الطباعة --}}
        <dialog class="m-auto w-[min(22rem,calc(100vw-2rem))] rounded-2xl border border-slate-200 bg-white p-5 text-center text-slate-900 shadow-2xl backdrop:bg-black/50 dark:border-slate-700 dark:bg-slate-900 dark:text-white" aria-labelledby="qrTitle" data-qr-dialog>
            <form method="dialog" class="absolute end-2 top-2"><button class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-white" aria-label="{{ __('إغلاق') }}">✕</button></form>
            <h2 id="qrTitle" class="font-bold">{{ __('امسح الرمز لتصل إلى فروعنا') }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ __('اعرضه في المحل، فيفتح العميل هذه الصفحة بكاميرا جواله.') }}</p>
            <img src="{{ $qr['img'] }}" alt="{{ __('رمز QR لصفحة الفروع') }}" class="mx-auto mt-4 aspect-square w-56 rounded-xl bg-white p-2" loading="lazy">
            <div class="mt-4 grid grid-cols-2 gap-2">
                <a href="{{ $qr['poster'] }}" target="_blank" rel="noopener" class="btn btn-primary justify-center" data-qr-poster>{{ __('ملصق للطباعة') }}</a>
                <a href="{{ $qr['download'] }}" class="btn btn-ghost justify-center" data-qr-download>{{ __('تنزيل الرمز') }}</a>
            </div>
        </dialog>
    @endif
@push('scripts')
@if ($mapsKey)
{{-- أزرار نمط الخريطة: تُضاف داخل الخريطة كعنصر تحكم، بألوان الوضعين --}}
<template id="mapTypes">
    <div class="m-2.5 flex rounded-xl bg-white p-0.5 text-xs font-semibold shadow-md ring-1 ring-black/5 dark:bg-slate-900 dark:ring-white/10" role="group" aria-label="{{ __('نمط الخريطة') }}" data-map-types>
        @foreach (['roadmap' => __('خريطة'), 'satellite' => __('قمر صناعي'), 'terrain' => __('تضاريس'), 'hybrid' => __('مختلط')] as $k => $label)
            <button type="button" class="rounded-lg px-2.5 py-1.5 text-slate-600 hover:text-slate-900 aria-pressed:bg-slate-900 aria-pressed:text-white dark:text-slate-300 dark:hover:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-map-type="{{ $k }}" aria-pressed="false">{{ $label }}</button>
        @endforeach
    </div>
</template>
@if (count($branches) > 1)
<template id="mapNearest">
    <button type="button" class="m-2.5 flex items-center gap-1.5 rounded-xl bg-white px-3 py-2 text-sm font-semibold text-slate-800 shadow-md ring-1 ring-black/5 hover:bg-slate-50 disabled:opacity-60 dark:bg-slate-900 dark:text-slate-100 dark:ring-white/10 dark:hover:bg-slate-800" data-nearest>
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/><circle cx="12" cy="12" r="7"/><circle cx="12" cy="12" r="2.5"/></svg>{{ __('الأقرب إليّ') }}
    </button>
</template>
@endif
@if ($qr)
{{-- رمز QR مصغّر في زاوية الخريطة، والضغط عليه يكبّره --}}
<template id="mapQr">
    <button type="button" class="m-2.5 hidden flex-col items-center gap-1 rounded-xl bg-white p-1.5 sm:flex text-[11px] font-semibold text-slate-700 shadow-md ring-1 ring-black/5 dark:bg-slate-900 dark:text-slate-200 dark:ring-white/10" aria-label="{{ __('رمز QR لصفحة الفروع') }}" data-qr-open>
        <img src="{{ $qr['img'] }}" alt="" class="size-16 rounded bg-white" loading="lazy"><span>{{ __('امسح الرمز') }}</span>
    </button>
</template>
@endif
@endif
<script>
(() => {
    const B = {{ Illuminate\Support\Js::from(collect($branches)->map(fn ($b) => ['id' => $b['id'], 'name' => $b['name'], 'address' => $b['address'], 'city' => $b['city'], 'map' => $b['map'], 'lat' => $b['lat'], 'lng' => $b['lng'],
        'phone' => $b['phone'] ? preg_replace('/[^0-9+]/', '', $b['phone']) : null, 'wa' => $b['whatsapp'], 'open' => $b['open'], 'hours' => $b['hours'],
        'menu' => $b['menu'] ?? null, 'page' => $details ? $details($b) : null])) }};
    const ICONS = @json($icons), WRAP = document.querySelector('[data-branches]'), VIEW = @json($view);
    const LOGO = @json($logo), INITIAL = @json(mb_substr(trim($title), 0, 1)), BRAND = @json($brand ?? null), PIN = @json($pin), MAP_TYPE = @json($mapType);
    // رمز QR: من زر الأدوات أو من الخريطة
    const qrDialog = document.querySelector('[data-qr-dialog]');
    document.addEventListener('click', e => { if (qrDialog && e.target.closest('[data-qr-open]')) qrDialog.showModal(); });
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
    const items = id => document.querySelector(`[data-branch="${id}"]`);
    // تنبيه الموقع: تنبيه المتجر، وفي الصفحات الأخرى التنبيه العائم
    const notify = m => (window.Cart?.toast ?? window.toast ?? alert)(m);
    let map = null, markers = {}, me = null, popFor = null, shown = null;
    const dists = {};
    const visible = () => B.filter(b => markers[b.id] && (!shown || shown.has(b.id)));

    // التبديل بين العرضين (TAS-2917): الكل، والقائمة، والخريطة، ويُحفظ اختيار العميل
    const switcher = document.querySelector('[data-view-switch]');
    function setView(v) {
        WRAP.dataset.view = v;
        switcher?.querySelectorAll('[data-view-btn]').forEach(b => b.setAttribute('aria-pressed', b.dataset.viewBtn === v ? 'true' : 'false'));
        if (v === 'list') closePop();
        if (map && v !== 'list') requestAnimationFrame(fit);
    }
    if (switcher) {
        const saved = localStorage.getItem('store.branchView');
        if (['both', 'list', 'map'].includes(saved)) setView(saved);
        switcher.addEventListener('click', e => { const b = e.target.closest('[data-view-btn]'); if (b) { setView(b.dataset.viewBtn); localStorage.setItem('store.branchView', b.dataset.viewBtn); } });
    }

    // أزرار الفرع نفسها في البطاقة والنافذة: الاتجاهات، والاتصال، وواتساب
    const actions = b => [
        b.map ? `<a href="${esc(b.map)}" target="_blank" rel="noopener" class="btn btn-ghost gap-1.5 !px-3 !py-1.5 text-sm">${ICONS.dir}${esc(__('الاتجاهات'))}</a>` : '',
        b.phone ? `<a href="tel:${esc(b.phone)}" class="btn btn-ghost gap-1.5 !px-3 !py-1.5 text-sm">${ICONS.call}${esc(__('اتصال'))}</a>` : '',
        b.wa ? `<a href="${esc(b.wa)}" target="_blank" rel="noopener" class="btn btn-ghost gap-1.5 !px-3 !py-1.5 text-sm">${ICONS.wa}${esc(__('واتساب'))}</a>` : '',
        b.menu ? `<a href="${esc(b.menu)}" class="btn btn-ghost gap-1.5 !px-3 !py-1.5 text-sm">${ICONS.menu}${esc(__('المنيو'))}</a>` : '',
        b.page ? `<a href="${esc(b.page)}" class="btn btn-ghost !px-3 !py-1.5 text-sm">${esc(__('صفحة الفرع'))}</a>` : '',
    ].join('');
    // نافذة الفرع على الخريطة: تُغلق بـ Esc أو بزر الإغلاق أو بالضغط خارجها، ويعود التركيز إلى العلامة
    const pop = document.querySelector('[data-branch-pop]');
    function openPop(b) {
        if (!pop) return;
        popFor = b.id;
        pop.querySelector('#bpName').textContent = b.name;
        const addr = pop.querySelector('[data-pop-address]'); addr.textContent = b.address || ''; addr.classList.toggle('hidden', !b.address);
        pop.querySelector('[data-pop-meta]').innerHTML = [
            dists[b.id] ? `<span class="font-semibold tabular-nums text-slate-500">${esc(dists[b.id])}</span>` : '',
            b.open !== null ? `<span class="inline-flex items-center gap-1 font-semibold ${b.open ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'}"><span class="size-1.5 rounded-full bg-current"></span>${esc(b.open ? __('مفتوح الآن') : __('مغلق الآن'))}</span><span class="text-slate-500">${esc(b.hours)}</span>` : '',
        ].join('');
        pop.querySelector('[data-pop-actions]').innerHTML = actions(b);
        pop.classList.remove('hidden'); pop.focus({preventScroll: true});
    }
    function closePop(refocus = false) {
        if (!pop || pop.classList.contains('hidden')) return;
        pop.classList.add('hidden');
        if (refocus && popFor !== null) markers[popFor]?.el.focus();
        popFor = null;
    }
    pop?.querySelector('[data-pop-close]').addEventListener('click', () => closePop(true));
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && popFor !== null) { e.preventDefault(); closePop(true); } });
    document.addEventListener('pointerdown', e => { if (popFor !== null && !e.target.closest('[data-branch-pop], .branch-pin')) closePop(); });

    function select(id, pan = true) {
        document.querySelectorAll('[data-branch]').forEach(li => li.setAttribute('aria-selected', +li.dataset.branch === id ? 'true' : 'false'));
        Object.entries(markers).forEach(([k, m]) => m.active(+k === id));
        const b = B.find(x => x.id === id);
        // من البطاقة: الخريطة تتحرك إلى الفرع وتنبض علامته
        if (map && pan && b?.lat != null) { map.panTo({lat: b.lat, lng: b.lng}); if (map.getZoom() < 14) map.setZoom(15); markers[id]?.pulse(); }
    }
    // البحث وتصفية المدينة في صفحة الفروع (branches:filter بالفروع الظاهرة): تُخفى علامات الباقي وتقترب الخريطة من الظاهر
    document.addEventListener('branches:filter', e => {
        shown = new Set(e.detail.ids);
        Object.entries(markers).forEach(([k, m]) => m.show(shown.has(+k)));
        if (popFor !== null && !shown.has(popFor)) closePop();
        const first = visible()[0];
        if (first && !shown.has(+document.querySelector('[data-branch][aria-selected=true]')?.dataset.branch)) select(first.id, false);
        if (map) fit();
    });
    document.querySelectorAll('[data-branch]').forEach(li => {
        const go = e => { if (e.target.closest('a')) return; select(+li.dataset.branch); };
        li.addEventListener('click', go); li.addEventListener('keydown', e => (e.key === 'Enter' || e.key === ' ') && (e.preventDefault(), go(e)));
    });

    // الأقرب إليّ: المسافة لكل فرع له موقع في بطاقته وعلامته على الخريطة، وترتيب القائمة بها (#121)
    const km = (a, b) => { const r = x => x * Math.PI / 180, d = Math.sin(r(b.lat - a.lat) / 2) ** 2 + Math.cos(r(a.lat)) * Math.cos(r(b.lat)) * Math.sin(r(b.lng - a.lng) / 2) ** 2; return 12742 * Math.asin(Math.sqrt(d)); };
    const dist = d => d < 1 ? Math.round(d * 1000) + ' ' + __('م') : d.toFixed(d < 10 ? 1 : 0) + ' ' + __('كم');
    let meMarker = null;
    function placed(selectFirst) {
        if (!me) return;
        const list = document.querySelector('[data-branch-list]');
        B.filter(b => b.lat != null).map(b => ({b, d: km(me, b)})).sort((x, y) => x.d - y.d).reverse().forEach(({b, d}) => {
            const li = items(b.id), el = li.querySelector('[data-distance]');
            el.textContent = dists[b.id] = dist(d); el.classList.remove('hidden');
            markers[b.id]?.km(dist(d));
            list.prepend(li);
        });
        if (selectFirst) { const first = list.querySelector('[data-branch]'); if (first) select(+first.dataset.branch); }
        if (map && !meMarker) meMarker = new google.maps.Marker({map, position: me, title: __('موقعي'), icon: {path: google.maps.SymbolPath.CIRCLE, scale: 7, fillColor: '#2563eb', fillOpacity: 1, strokeColor: '#fff', strokeWeight: 2}});
    }
    function locate(btn, selectFirst) {
        if (!navigator.geolocation) return btn && notify(__('المتصفح لا يدعم تحديد الموقع'));
        if (btn) btn.disabled = true;
        navigator.geolocation.getCurrentPosition(p => {
            if (btn) btn.disabled = false;
            me = {lat: p.coords.latitude, lng: p.coords.longitude}; placed(selectFirst);
        }, () => { if (btn) { btn.disabled = false; notify(__('تعذّر تحديد موقعك — اسمح للمتصفح بالوصول إلى الموقع')); } }, {enableHighAccuracy: true, timeout: 10000, maximumAge: 300000});
    }
    // الزر في الأدوات أو على الخريطة (يُضاف بعد تحميلها)
    document.addEventListener('click', e => { const b = e.target.closest('[data-nearest]'); if (b) locate(b, true); });
    // المسافة تظهر من أول فتح: الموقع بلا سؤال إن سمح به العميل من قبل، وإلا يسأله المتصفح مرة
    if (B.some(b => b.lat != null || b.address)) {
        navigator.permissions?.query({name: 'geolocation'}).then(st => st.state !== 'denied' && locate(null, false)).catch(() => locate(null, false)) ?? locate(null, false);
    }

    @if ($mapsKey)
    // خريطة Google: علامة لكل فرع بشعار المنشأة واسم الفرع، والنقر عليها يحدد بطاقته
    const DARK = [{elementType: 'geometry', stylers: [{color: '#1f2937'}]}, {elementType: 'labels.text.fill', stylers: [{color: '#cbd5e1'}]}, {elementType: 'labels.text.stroke', stylers: [{color: '#0f172a'}]},
        {featureType: 'road', elementType: 'geometry', stylers: [{color: '#334155'}]}, {featureType: 'water', elementType: 'geometry', stylers: [{color: '#0f172a'}]}, {featureType: 'poi', stylers: [{visibility: 'off'}]}];
    function fit() {
        const vis = visible();
        if (vis.length > 1) {
            const bounds = new google.maps.LatLngBounds();
            vis.forEach(b => bounds.extend({lat: b.lat, lng: b.lng}));
            map.fitBounds(bounds, {top: 70, bottom: 30, left: 110, right: 110});
        } else if (vis.length === 1) { map.setCenter({lat: vis[0].lat, lng: vis[0].lng}); map.setZoom(15); }
    }
    window.initBranchMap = async () => {
        class Pin extends google.maps.OverlayView {
            constructor(b) {
                super(); this.b = b; this.el = document.createElement('button'); this.el.type = 'button';
                this.el.className = 'branch-pin' + (PIN === 'logo' ? ' branch-pin--logo' : ''); this.el.setAttribute('aria-label', b.name); this.el.title = b.name;
                // الشعار، ثم العلامة التجارية (إن وُجدت) واسم الفرع، ثم المسافة حين يُعرف موقع العميل (#121)
                this.el.innerHTML = `<span class="branch-pin__logo">${LOGO ? `<img src="${esc(LOGO)}" alt="">` : esc(INITIAL)}</span><span class="branch-pin__name">${BRAND ? `<b>${esc(BRAND)}</b> ` : ''}${esc(b.name)}</span><span class="branch-pin__km" hidden></span>`;
                // من العلامة: تُحدد البطاقة (وتُمرر إليها في عرض «الكل»، تحت الخريطة الثابتة في الجوال) وتفتح نافذة الفرع فوق الخريطة (TAS-2917)
                this.el.addEventListener('click', e => {
                    e.stopPropagation(); select(b.id, false);
                    if (WRAP.dataset.view === 'both') items(b.id).scrollIntoView({behavior: 'smooth', block: innerWidth < 1024 ? 'start' : 'center'});
                    openPop(b);
                });
            }
            onAdd() { this.getPanes().overlayMouseTarget.appendChild(this.el); }
            draw() { const p = this.getProjection().fromLatLngToDivPixel(new google.maps.LatLng(this.b.lat, this.b.lng)); if (p) { this.el.style.left = p.x + 'px'; this.el.style.top = p.y + 'px'; } }
            onRemove() { this.el.remove(); }
            km(text) { const el = this.el.querySelector('.branch-pin__km'); el.textContent = text; el.hidden = false; }
            show(on) { this.el.style.display = on ? '' : 'none'; }
            active(on) { this.el.classList.toggle('is-active', on); this.el.style.zIndex = on ? 10 : ''; this.el.setAttribute('aria-pressed', on ? 'true' : 'false'); }
            pulse() { this.el.classList.remove('is-pulse'); void this.el.offsetWidth; this.el.classList.add('is-pulse'); }
        }
        const dark = document.documentElement.classList.contains('dark');
        // نمط الخريطة (TAS-2803): خريطة، وقمر صناعي، وتضاريس، ومختلط، ويُحفظ اختيار العميل
        const TYPES = ['roadmap', 'satellite', 'terrain', 'hybrid'];
        let type = TYPES.includes(localStorage.getItem('store.mapType')) ? localStorage.getItem('store.mapType') : (TYPES.includes(MAP_TYPE) ? MAP_TYPE : 'roadmap');
        map = new google.maps.Map(document.getElementById('branchMap'), {center: {lat: 24.7136, lng: 46.6753}, zoom: 6, mapTypeId: type, styles: dark ? DARK : null, mapTypeControl: false, streetViewControl: false, fullscreenControl: false, keyboardShortcuts: false, clickableIcons: false});
        const types = document.getElementById('mapTypes').content.firstElementChild.cloneNode(true);
        const mark = () => types.querySelectorAll('[data-map-type]').forEach(b => b.setAttribute('aria-pressed', b.dataset.mapType === type ? 'true' : 'false'));
        types.addEventListener('click', e => {
            const b = e.target.closest('[data-map-type]'); if (!b) return;
            type = b.dataset.mapType; map.setMapTypeId(type); localStorage.setItem('store.mapType', type); mark();
        });
        mark(); map.controls[google.maps.ControlPosition.TOP_LEFT].push(types);
        const nearTpl = document.getElementById('mapNearest');
        if (nearTpl) map.controls[google.maps.ControlPosition.TOP_RIGHT].push(nearTpl.content.firstElementChild.cloneNode(true));
        const qrTpl = document.getElementById('mapQr');
        if (qrTpl) map.controls[google.maps.ControlPosition.LEFT_BOTTOM].push(qrTpl.content.firstElementChild.cloneNode(true));
        // الفرع بلا إحداثيات: يُبحث عن عنوانه (للعرض فقط)
        const geocoder = new google.maps.Geocoder();
        await Promise.all(B.filter(b => b.lat == null && b.address).map(b => geocoder.geocode({address: b.address + '، ' + (b.city || '') + '، السعودية'}).then(r => { const l = r.results[0]?.geometry.location; if (l) { b.lat = l.lat(); b.lng = l.lng(); } }).catch(() => {})));
        B.filter(b => b.lat != null).forEach(b => { const m = new Pin(b); m.setMap(map); m.show(!shown || shown.has(b.id)); markers[b.id] = m; });
        map.addListener('click', () => closePop());
        fit();
        if (visible().length) select(visible()[0].id, false);
        placed(false);
    };
    const s = document.createElement('script');
    s.src = 'https://maps.googleapis.com/maps/api/js?' + new URLSearchParams({key: @json($mapsKey), callback: 'initBranchMap', language: LANG, region: 'SA', loading: 'async'});
    s.async = true; document.head.appendChild(s);
    @endif
})();
</script>
<style>
    .branch-pin { position: absolute; transform: translate(-50%, -100%); display: flex; align-items: center; gap: .375rem; padding: .25rem .625rem .25rem .25rem; border-radius: 9999px; background: #fff; color: #0f172a; font: 600 12px/1.2 inherit; white-space: nowrap; box-shadow: 0 2px 10px rgb(0 0 0 / .22); border: 0; cursor: pointer; }
    [dir=rtl] .branch-pin { padding: .25rem .25rem .25rem .625rem; }
    .branch-pin::after { content: ''; position: absolute; inset-inline-start: 50%; bottom: -6px; width: 10px; height: 10px; background: inherit; transform: translateX(-50%) rotate(45deg); }
    [dir=rtl] .branch-pin::after { transform: translateX(50%) rotate(45deg); }
    .branch-pin__logo { display: grid; place-items: center; width: 28px; height: 28px; border-radius: 9999px; overflow: hidden; background: #fff; color: #0f172a; font-size: 13px; }
    .branch-pin__logo img { width: 100%; height: 100%; object-fit: contain; padding: 2px; }
    .branch-pin__name b { font-weight: 800; }
    .branch-pin__km { font-weight: 500; opacity: .7; font-variant-numeric: tabular-nums; }
    /* الشعار فقط (TAS-3217): الاسم والمسافة في نافذة الفرع عند الضغط */
    .branch-pin--logo, [dir=rtl] .branch-pin--logo { padding: 3px; }
    .branch-pin--logo .branch-pin__name, .branch-pin--logo .branch-pin__km { display: none !important; }
    .branch-pin--logo .branch-pin__logo { width: 34px; height: 34px; }
    .branch-pin__km::before { content: '· '; }
    .branch-pin.is-active { background: #0f172a; color: #fff; }
    .branch-pin.is-pulse { animation: branch-pin-pulse .9s ease-out 2; }
    @keyframes branch-pin-pulse { 0% { box-shadow: 0 0 0 0 rgb(15 23 42 / .55); } 100% { box-shadow: 0 0 0 16px rgb(15 23 42 / 0); } }
    .dark .branch-pin.is-pulse { animation-name: branch-pin-pulse-dark; }
    @keyframes branch-pin-pulse-dark { 0% { box-shadow: 0 0 0 0 rgb(255 255 255 / .6); } 100% { box-shadow: 0 0 0 16px rgb(255 255 255 / 0); } }
    @media (prefers-reduced-motion: reduce) { .branch-pin.is-pulse { animation: none; } }
    .dark .branch-pin.is-active { background: #fff; color: #0f172a; }
</style>
@endpush

