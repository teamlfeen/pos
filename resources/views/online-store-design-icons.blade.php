{{-- تصميم المتجر ← الأيقونات والشريط العلوي (TAS-2790): أيقونة لكل زر في رأس المتجر من مكتبة المتجر، وعناصر يضيفها التاجر إلى الشريط العلوي، مع معاينة فورية --}}
@php
    $S = \App\Models\OnlineStore::class;
    $icons = $design['icons'];
    $tops = $design['toplinks'];
    $topData = [
        'kinds' => collect($S::TOP_LINK_KINDS)->map(fn ($l) => __($l)),
        'devices' => collect($S::TOP_DEVICES)->map(fn ($l) => __($l)),
        'places' => collect($S::TOP_PLACES)->map(fn ($l) => __($l)),
        'page' => $pages->map(fn ($p) => ['v' => $p->slug, 't' => $p->title.($p->is_active ? '' : ' ('.__('مخفية').')')])->values(),
        'category' => $cats->map(fn ($c) => ['v' => $c['cat'], 't' => $c['path']])->values(),
        'product' => $products->map(fn ($p) => ['v' => $p['pid'], 't' => $p['name']])->values(),
        'names' => collect($S::TOP_LINK_KINDS)->map(fn ($l) => __($l)),
    ];
    $pv = 'grid size-9 shrink-0 place-items-center rounded-full text-slate-700 dark:text-slate-200';
@endphp
<div class="space-y-5" id="panel-icons" data-panel="icons">
    <input type="hidden" name="icons_form" value="1">
    @include('online-store-design-header')

    {{-- المعاينة: رأس المتجر على سطح المكتب والجوال كما سيظهر بعد الحفظ --}}
    <section class="card space-y-3" data-ic-preview>
        <div class="flex items-center justify-between gap-2"><h2 class="text-base font-bold">{{ __('المعاينة') }}</h2><span class="text-xs text-slate-500">{{ __('تتحدث فورًا مع كل تغيير') }}</span></div>
        @foreach (['desktop' => __('سطح المكتب'), 'mobile' => __('الجوال')] as $dev => $devLabel)
            <div>
                <p class="mb-1 text-xs font-medium text-slate-500">{{ $devLabel }}</p>
                <div @class(['flex items-center gap-1 overflow-hidden rounded-xl border border-slate-200 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-900', 'max-w-sm' => $dev === 'mobile']) data-ic-bar="{{ $dev }}">
                    @if ($dev === 'mobile')<span class="{{ $pv }}" data-pv-slot="menu"></span>@endif
                    <span class="flex min-w-0 items-center gap-2">
                        @if ($store->establishment->logoUrl())<img src="{{ $store->establishment->logoUrl() }}" alt="" class="h-7 w-auto max-w-16 object-contain">@endif
                        @if ($dev === 'desktop' || ! $store->establishment->logoUrl())<span class="truncate text-sm font-extrabold">{{ $store->title() }}</span>@endif
                    </span>
                    @if ($dev === 'desktop')<span class="ms-2 flex shrink-0 items-center gap-1 rounded-full px-2 py-1 text-xs font-semibold"><span data-pv-slot="categories" class="[&>svg]:h-4 [&>svg]:w-4"></span>{{ __('الأقسام') }}</span>@endif
                    <span class="flex-1"></span>
                    <span class="flex shrink-0 items-center gap-1" data-pv-links></span>
                    <span class="{{ $pv }}" data-pv-slot="search"></span>
                    @if ($dev === 'desktop')
                        <span class="{{ $pv }}" data-pv-slot="theme"></span>
                        <span class="flex h-9 shrink-0 items-center gap-1.5 rounded-full px-2 text-xs font-semibold"><span data-pv-slot="lang" class="[&>svg]:h-4 [&>svg]:w-4"></span>{{ app()->isLocale('en') ? 'العربية' : 'English' }}</span>
                    @endif
                    <span class="{{ $pv }}" data-pv-slot="account"></span>
                    @if ($dev === 'desktop')
                        <span class="{{ $pv }}" data-pv-slot="branches"></span>
                        <span class="{{ $pv }}" data-pv-slot="favorites"></span>
                    @endif
                    <span class="{{ $pv }}" data-pv-slot="cart"></span>
                </div>
            </div>
        @endforeach
    </section>

    <div class="grid gap-5 lg:grid-cols-5">
        <section class="card lg:col-span-2">
            <h2 class="text-base font-bold">{{ __('أيقونات المتجر') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('اختر أيقونة لكل زر من مكتبة الأيقونات. تظهر في رأس المتجر والقائمة الجانبية وقائمة الحساب.') }}</p>
            <ul class="mt-3 divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-700" data-ic-slots>
                @foreach ($S::ICON_SLOTS as $k => [$label, $default])
                    <li class="flex items-center gap-3 p-2.5" data-ic-slot="{{ $k }}">
                        <details class="relative" data-icon-pick @if ($k === 'lang') data-extra="flag" @endif>
                            <summary class="grid size-10 cursor-pointer list-none place-items-center rounded-lg border border-slate-200 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800 [&::-webkit-details-marker]:hidden" aria-label="{{ __('أيقونة :item', ['item' => __($label)]) }}" data-icon-now>
                                @if ($icons[$k] === 'flag')@include('store.lang-flag', ['lang' => 'en'])@else @include('store.icon', ['icon' => $icons[$k], 'class' => 'h-5 w-5'])@endif
                            </summary>
                            <input type="hidden" name="icons[{{ $k }}]" value="{{ $icons[$k] }}" data-icon-value data-default="{{ $default }}">
                        </details>
                        <span class="min-w-0 flex-1 text-sm font-medium">{{ __($label) }}</span>
                        <button type="button" class="text-xs text-slate-500 underline-offset-2 hover:underline disabled:invisible" data-ic-reset @disabled($icons[$k] === $default)>{{ __('الافتراضية') }}</button>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="card lg:col-span-3">
            <div class="flex items-center justify-between gap-2"><h2 class="text-base font-bold">{{ __('عناصر الشريط العلوي') }}</h2><span class="text-xs text-slate-500"><span data-top-count class="tabular-nums">{{ count($tops) }}</span> / {{ $S::MAX_TOP_LINKS }}</span></div>
            <p class="mt-1 text-xs text-slate-500">{{ __('روابط تظهر في رأس المتجر قبل زر البحث: أيقونة مع اسم أو بدونه، إلى صفحة في متجرك أو رابط خارجي. على الجوال تظهر الأيقونة فقط إن وُجدت.') }}</p>
            <ol id="topLinks" class="mt-3 space-y-2" data-top-list></ol>
            <p class="mt-2 rounded-xl border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500 dark:border-slate-700" data-top-empty @if ($tops) hidden @endif>{{ __('لا توجد عناصر بعد. أضف رابطًا مثل «العروض» أو «تتبع الطلب».') }}</p>
            <button type="button" class="btn btn-ghost mt-2 text-sm" data-top-add>+ {{ __('إضافة عنصر') }}</button>
        </section>

        {{-- الشريط العلوي الخفيف فوق الرأس (TAS-2832) --}}
        @php $st = $design['strip']; @endphp
        <section class="card lg:col-span-3" data-strip-form>
            <h2 class="text-base font-bold">{{ __('الشريط العلوي الخفيف') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('شريط رفيع فوق رأس المتجر لروابط مثل السياسات والمدونة، والتواصل، واللغة والعملة. أضف إليه روابط من «عناصر الشريط العلوي» باختيار مكانها «في الشريط العلوي الخفيف».') }}</p>
            <div class="mt-3 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
                <div class="flex h-9 items-center gap-4 border-b border-slate-200 bg-white px-4 text-xs text-slate-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300" data-strip-pv @if ($st['bg']) style="background:{{ $st['bg'] }};color:{{ $st['fg'] ?? \App\Support\CustomTheme::onColor($st['bg']) }}" @endif>
                    <span class="min-w-0 truncate" data-strip-pv-links></span><span class="ms-auto shrink-0" data-strip-pv-end></span>
                </div>
                <p class="p-3 text-center text-xs text-slate-500" data-strip-empty>{{ __('لا يظهر الشريط حتى تضيف إليه رابطًا أو تختار اللغة أو العملة أو التواصل.') }}</p>
            </div>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="strip[lang]" value="0"><input type="checkbox" name="strip[lang]" value="1" @checked($st['lang'])> {{ __('زر اللغة') }}</label>
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="strip[currency]" value="0"><input type="checkbox" name="strip[currency]" value="1" @checked($st['currency'])> {{ __('العملة') }}</label>
                <div class="rounded-xl border border-slate-200 p-3 sm:col-span-2 dark:border-slate-700" data-head-switches>
                    <p class="text-xs text-slate-500">{{ __('في رأس المتجر نفسه. أطفئ الخيار هنا وفي الشريط معًا ليختفي من المتجر كله.') }}</p>
                    <div class="mt-2 flex flex-wrap gap-x-6 gap-y-2">
                        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="strip[head_lang]" value="0"><input type="checkbox" name="strip[head_lang]" value="1" @checked($st['head_lang'])> {{ __('زر اللغة في الرأس') }}</label>
                        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="strip[head_currency]" value="0"><input type="checkbox" name="strip[head_currency]" value="1" @checked($st['head_currency'])> {{ __('العملة في الرأس') }}</label>
                    </div>
                </div>
                <div class="sm:col-span-2"><label class="label" for="strip-contact">{{ __('التواصل (بريد أو جوال، اختياري)') }}</label><input id="strip-contact" name="strip[contact]" value="{{ $st['contact'] }}" class="input" dir="ltr" maxlength="80" placeholder="info@example.com"></div>
                <div><label class="label" for="strip-dev">{{ __('يظهر على') }}</label><select id="strip-dev" name="strip[devices]" class="input"><option value="desktop" @selected($st['devices'] === 'desktop')>{{ __('سطح المكتب فقط') }}</option><option value="all" @selected($st['devices'] === 'all')>{{ __('الجوال وسطح المكتب') }}</option></select></div>
                <div class="flex flex-wrap items-center gap-3 self-end pb-1.5 text-sm">
                    <label class="flex items-center gap-2"><input type="hidden" name="strip[neutral]" value="0"><input type="checkbox" name="strip[neutral]" value="1" @checked(! $st['bg'])> {{ __('ألوان محايدة') }}</label>
                    <span class="flex items-center gap-3" data-strip-colors @if (! $st['bg']) hidden @endif>
                        <label class="flex items-center gap-1.5">{{ __('الخلفية') }}<input type="color" name="strip[bg]" value="{{ $st['bg'] ?? '#f5efe6' }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-600 dark:bg-slate-900"></label>
                        <label class="flex items-center gap-1.5">{{ __('النص') }}<input type="color" name="strip[fg]" value="{{ $st['fg'] ?? (($st['bg'] ?? null) ? \App\Support\CustomTheme::onColor($st['bg']) : '#334155') }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-600 dark:bg-slate-900"></label>
                    </span>
                </div>
            </div>
        </section>
    </div>
</div>

<template id="topLinkTpl">
    <li class="grid gap-2 rounded-xl border border-slate-200 p-2.5 dark:border-slate-700" data-top-row>
        <div class="flex flex-wrap items-center gap-2">
            <label class="flex items-center"><input type="checkbox" data-t="on" value="1" checked aria-label="{{ __('إظهار') }}"></label>
            <details class="relative" data-icon-pick data-extra="none">
                <summary class="grid size-9 cursor-pointer list-none place-items-center rounded-lg border border-slate-200 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800 [&::-webkit-details-marker]:hidden" aria-label="{{ __('الأيقونة') }}" data-icon-now></summary>
                <input type="hidden" data-t="icon" data-icon-value>
            </details>
            <span class="order-last grid w-full grid-cols-2 gap-2 sm:order-none sm:flex sm:w-auto sm:min-w-0 sm:flex-1">
                <input data-t="label" class="input min-w-0 !py-1.5 text-sm sm:flex-1" maxlength="30" placeholder="{{ __('الاسم') }}" aria-label="{{ __('الاسم') }}">
                <input data-t="label_en" class="input min-w-0 !py-1.5 text-sm sm:flex-1" dir="ltr" maxlength="30" placeholder="Label (English)" aria-label="{{ __('الاسم بالإنجليزية') }}">
            </span>
            <span class="ms-auto flex shrink-0 gap-0.5 sm:ms-0">
                <button type="button" class="icon-btn !h-8 !min-w-8" data-top-move="-1" aria-label="{{ __('أعلى') }}">↑</button>
                <button type="button" class="icon-btn !h-8 !min-w-8" data-top-move="1" aria-label="{{ __('أسفل') }}">↓</button>
                <button type="button" class="icon-btn !h-8 !min-w-8 text-rose-600" data-top-del aria-label="{{ __('حذف') }}">✕</button>
            </span>
        </div>
        <div class="grid gap-2 sm:grid-cols-[10rem_1fr]">
            <select data-t="kind" class="input !py-1.5 text-sm" aria-label="{{ __('الوجهة') }}"></select>
            <div class="min-w-0">
                <select data-t="target-select" class="input !py-1.5 text-sm" aria-label="{{ __('الصفحة') }}"></select>
                <input data-t="target-url" class="input !py-1.5 text-sm" dir="ltr" maxlength="300" placeholder="https://…" aria-label="{{ __('الرابط') }}">
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
            <select data-t="place" class="input !w-auto !py-1.5 text-sm" aria-label="{{ __('المكان') }}"></select>
            <select data-t="devices" class="input !w-auto !py-1.5 text-sm" aria-label="{{ __('يظهر على') }}"></select>
            <label class="flex items-center gap-2"><input type="checkbox" data-t="text" value="1" checked> {{ __('الاسم بجانب الأيقونة') }}</label>
        </div>
    </li>
</template>

<script>
    (() => {
        const D = @json($topData), MAX = {{ $S::MAX_TOP_LINKS }}, saved = @json($tops);
        const panel = document.getElementById('iconPanel'), list = document.getElementById('topLinks'), tpl = document.getElementById('topLinkTpl');
        const lists = {page: D.page, category: D.category, product: D.product};
        const svg = (k) => k === 'flag' ? panel.querySelector('[data-icon=flag] svg').outerHTML : (k ? panel.querySelector(`[data-icon-group] [data-icon="${k}"]`)?.innerHTML || '' : '');
        const esc = (s) => s.replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
        const val = (row, k) => row.querySelector(`[data-t=${k}]`);

        const fill = (row, target) => {
            const kind = val(row, 'kind').value, sel = val(row, 'target-select'), url = val(row, 'target-url');
            sel.hidden = !lists[kind]; url.hidden = kind !== 'url';
            if (lists[kind]) {
                sel.replaceChildren(...(lists[kind].length ? lists[kind] : [{v: '', t: @js(__('لا يوجد بعد'))}]).map((o) => new Option(o.t, o.v)));
                if (target !== undefined) sel.value = target;
            }
            if (kind === 'url' && target !== undefined) url.value = target;
        };
        const syncText = (row) => { const t = val(row, 'text'); t.disabled = !val(row, 'icon').value; if (t.disabled) t.checked = true; };
        const add = (l = {kind: 'products', on: true, text: true, devices: 'all'}) => {
            const row = tpl.content.firstElementChild.cloneNode(true);
            Object.entries(D.kinds).forEach(([v, t]) => val(row, 'kind').add(new Option(t, v)));
            Object.entries(D.devices).forEach(([v, t]) => val(row, 'devices').add(new Option(t, v)));
            Object.entries(D.places).forEach(([v, t]) => val(row, 'place').add(new Option(t, v)));
            val(row, 'kind').value = l.kind; val(row, 'devices').value = l.devices || 'all'; val(row, 'place').value = l.place || 'header';
            val(row, 'on').checked = l.on !== false; val(row, 'text').checked = l.text !== false;
            val(row, 'icon').value = l.icon || ''; val(row, 'label').value = l.label || ''; val(row, 'label_en').value = l.label_en || '';
            row.querySelector('[data-icon-now]').innerHTML = l.icon ? svg(l.icon) : '<span class="text-[10px] text-slate-400">—</span>';
            fill(row, l.target || ''); syncText(row); list.append(row);
        };
        saved.forEach(add);

        const count = () => { const n = list.children.length; document.querySelector('[data-top-count]').textContent = n; document.querySelector('[data-top-empty]').hidden = n > 0; document.querySelector('[data-top-add]').disabled = n >= MAX; };
        document.querySelector('[data-top-add]').addEventListener('click', () => { if (list.children.length < MAX) { add(); count(); preview(); list.lastElementChild.querySelector('[data-t=label]').focus(); } });
        list.addEventListener('click', (e) => {
            const mv = e.target.closest('[data-top-move]'), del = e.target.closest('[data-top-del]');
            if (mv) { const li = mv.closest('li'), up = +mv.dataset.topMove < 0, to = up ? li.previousElementSibling : li.nextElementSibling?.nextElementSibling; if (!up || to) list.insertBefore(li, to || null); }
            if (del) { del.closest('li').remove(); count(); }
            if (mv || del) preview();
        });
        list.addEventListener('change', (e) => { const row = e.target.closest('[data-top-row]'); if (e.target.matches('[data-t=kind]')) fill(row); syncText(row); preview(); });
        list.addEventListener('input', preview);

        // أيقونات الرأس: الرجوع للافتراضية، والمعاينة
        const slots = document.querySelector('[data-ic-slots]');
        slots.addEventListener('change', (e) => { const i = e.target.closest('[data-ic-slot]')?.querySelector('[data-icon-value]'); if (i) i.closest('li').querySelector('[data-ic-reset]').disabled = i.value === i.dataset.default; preview(); });
        slots.addEventListener('click', (e) => {
            const b = e.target.closest('[data-ic-reset]'); if (!b) return;
            const li = b.closest('li'), i = li.querySelector('[data-icon-value]');
            i.value = i.dataset.default; li.querySelector('[data-icon-now]').innerHTML = svg(i.value);
            i.dispatchEvent(new Event('change', {bubbles: true}));
        });

        function preview() {
            slots.querySelectorAll('[data-ic-slot]').forEach((li) => {
                const k = li.dataset.icSlot, html = svg(li.querySelector('[data-icon-value]').value);
                document.querySelectorAll(`[data-pv-slot="${k}"]`).forEach((s) => s.innerHTML = html);
            });
            document.querySelectorAll('[data-ic-bar]').forEach((bar) => {
                const dev = bar.dataset.icBar, box = bar.querySelector('[data-pv-links]');
                box.innerHTML = [...list.children].filter((r) => val(r, 'on').checked && val(r, 'place').value !== 'strip' && [dev, 'all'].includes(val(r, 'devices').value)).map((r) => {
                    const icon = svg(val(r, 'icon').value), kind = val(r, 'kind').value, sel = val(r, 'target-select');
                    const name = val(r, 'label').value.trim() || (lists[kind] ? sel.selectedOptions[0]?.text : '') || (kind === 'url' ? val(r, 'target-url').value : D.names[kind]) || '';
                    const showText = !icon || (val(r, 'text').checked && dev === 'desktop');
                    return `<span class="flex h-9 shrink-0 items-center gap-1.5 rounded-full px-2 text-xs font-semibold [&>svg]:h-5 [&>svg]:w-5" data-pv-link>${icon}${showText ? `<span class="max-w-24 truncate">${esc(name)}</span>` : ''}</span>`;
                }).join('');
            });
        }
        // معاينة الشريط العلوي الخفيف (TAS-2832): عناصره وألوانه وما يظهر فيه
        function stripPreview() {
            const f = document.querySelector('[data-strip-form]'), pv = document.querySelector('[data-strip-pv]');
            if (!f || !pv) return;
            const neutral = f.querySelector('[name="strip[neutral]"]:checked'), bg = f.querySelector('[name="strip[bg]"]').value, fg = f.querySelector('[name="strip[fg]"]').value;
            f.querySelector('[data-strip-colors]').hidden = !!neutral;
            pv.style.background = neutral ? '' : bg; pv.style.color = neutral ? '' : fg;
            const links = [...list.children].filter((r) => val(r, 'on').checked && val(r, 'place').value === 'strip').map((r) => {
                const kind = val(r, 'kind').value, sel = val(r, 'target-select');
                return esc(val(r, 'label').value.trim() || (lists[kind] ? sel.selectedOptions[0]?.text : '') || (kind === 'url' ? val(r, 'target-url').value : D.names[kind]) || '');
            });
            const end = [f.querySelector('[name="strip[lang]"]:checked') ? @js(app()->isLocale('en') ? 'العربية' : 'English') : '', f.querySelector('[name="strip[currency]"]:checked') ? @js(\App\Support\Currency::name(\App\Support\Currency::code($store->establishment->currency))) : '', esc(f.querySelector('[name="strip[contact]"]').value.trim())].filter(Boolean);
            pv.querySelector('[data-strip-pv-links]').innerHTML = links.join('<span class="mx-2 opacity-30">|</span>');
            pv.querySelector('[data-strip-pv-end]').innerHTML = end.join('<span class="mx-2 opacity-30">|</span>');
            pv.hidden = !links.length && !end.length;
            document.querySelector('[data-strip-empty]').hidden = !pv.hidden;
        }
        document.querySelector('[data-strip-form]')?.addEventListener('input', stripPreview);
        document.querySelector('[data-strip-form]')?.addEventListener('change', stripPreview);
        list.addEventListener('change', stripPreview); list.addEventListener('input', stripPreview);
        preview(); count(); stripPreview();

        // الأسماء تُبنى عند الإرسال بالترتيب الظاهر
        document.getElementById('designForm').addEventListener('submit', () => {
            [...list.children].forEach((li, i) => {
                const p = `toplinks[${i}]`, kind = val(li, 'kind').value;
                li.querySelectorAll('[data-t]').forEach((el) => el.removeAttribute('name'));
                ['icon', 'label', 'label_en', 'kind', 'devices', 'place'].forEach((k) => val(li, k).name = `${p}[${k}]`);
                const on = val(li, 'on'), text = val(li, 'text');
                li.insertAdjacentHTML('beforeend', `<input type="hidden" name="${p}[on]" value="${on.checked ? 1 : 0}"><input type="hidden" name="${p}[text]" value="${text.checked ? 1 : 0}">`);
                if (lists[kind]) val(li, 'target-select').name = `${p}[target]`;
                if (kind === 'url') val(li, 'target-url').name = `${p}[target]`;
            });
        });
    })();
</script>
