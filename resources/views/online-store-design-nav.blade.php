{{-- تصميم المتجر ← شريط التنقل (TAS-2804): شريط ثابت أسفل شاشة الجوال، يرتب التاجر عناصره ويسميها ويختار أيقوناتها وشكله --}}
@php
    $S = \App\Models\OnlineStore::class;
    $nav = $design['bottomnav'];
@endphp
<div class="grid gap-5 lg:grid-cols-5" role="tabpanel" id="panel-nav" aria-labelledby="tab-nav" data-panel="nav" @if ($tab !== 'nav') hidden @endif>
    <input type="hidden" name="bnav_form" value="1">
    <div class="space-y-5 lg:col-span-2">
    <section class="card space-y-4" data-bnav-form>
        <div>
            <h2 class="text-base font-bold">{{ __('شريط التنقل السفلي') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('يظهر ثابتًا أسفل الشاشة في الجوال والأجهزة اللوحية، والعنصر النشط بلون متجرك. يرتفع فوقه زر واتساب وزر الإضافة للسلة.') }}</p>
        </div>
        <label class="flex items-center gap-2 text-sm font-medium"><input type="hidden" name="bnav[on]" value="0"><input type="checkbox" name="bnav[on]" value="1" @checked($nav['on']) data-bnav-on> {{ __('إظهار الشريط') }}</label>
        <fieldset>
            <legend class="label">{{ __('الشكل') }}</legend>
            <div class="flex flex-wrap gap-2">
                @foreach ($S::NAV_STYLES as $k => $l)
                    <label class="chip"><input type="radio" name="bnav[style]" value="{{ $k }}" class="sr-only" @checked($nav['style'] === $k)>{{ __($l) }}</label>
                @endforeach
            </div>
        </fieldset>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="bnav[labels]" value="0"><input type="checkbox" name="bnav[labels]" value="1" @checked($nav['labels'])> {{ __('الأسماء تحت الأيقونات') }}</label>
        {{-- TAS-2835: إبراز النشط، والارتفاع والحواف، والألوان والشفافية، والشعار --}}
        <fieldset>
            <legend class="label">{{ __('إبراز العنصر النشط') }}</legend>
            <div class="flex flex-wrap gap-2">
                @foreach ($S::NAV_ACTIVE as $k => $l)
                    <label class="chip"><input type="radio" name="bnav[active]" value="{{ $k }}" class="sr-only" @checked($nav['active'] === $k)>{{ __($l) }}</label>
                @endforeach
            </div>
        </fieldset>
        <div class="grid gap-3 sm:grid-cols-2">
            <div><label class="label" for="bnavHeight">{{ __('الارتفاع') }}</label><select id="bnavHeight" name="bnav[height]" class="input !py-1.5 text-sm">@foreach ($S::NAV_HEIGHTS as $k => $l)<option value="{{ $k }}" @selected($nav['height'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
            <div data-bnav-radius><label class="label" for="bnavRadius">{{ __('استدارة الحواف') }} <span class="tabular-nums text-slate-500" data-out="radius">{{ $nav['radius'] }}</span></label><input id="bnavRadius" type="range" name="bnav[radius]" min="0" max="32" step="2" value="{{ $nav['radius'] }}" class="w-full"></div>
        </div>
        <fieldset class="space-y-2">
            <legend class="label">{{ __('الألوان') }}</legend>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="bnav[theme_colors]" value="0"><input type="checkbox" name="bnav[theme_colors]" value="1" @checked(! $nav['bg']) data-bnav-theme> {{ __('خلفية المظهر (فاتح وداكن تلقائيًا)') }}</label>
            <label class="flex items-center gap-2 text-sm" data-bnav-bg @if (! $nav['bg']) hidden @endif>{{ __('لون الخلفية') }}<input type="color" name="bnav[bg]" value="{{ $nav['bg'] ?? '#ffffff' }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-600 dark:bg-slate-900"></label>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="bnav[brand_active]" value="0"><input type="checkbox" name="bnav[brand_active]" value="1" @checked(! $nav['accent']) data-bnav-brand> {{ __('العنصر النشط بلون المتجر') }}</label>
            <label class="flex items-center gap-2 text-sm" data-bnav-accent @if (! $nav['accent']) hidden @endif>{{ __('لون العنصر النشط') }}<input type="color" name="bnav[accent]" value="{{ $nav['accent'] ?? '#2563eb' }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-600 dark:bg-slate-900"></label>
            <div><label class="label" for="bnavOpacity">{{ __('عتامة الخلفية') }} <span class="tabular-nums text-slate-500" data-out="opacity">{{ $nav['opacity'] }}%</span></label><input id="bnavOpacity" type="range" name="bnav[opacity]" min="30" max="100" step="5" value="{{ $nav['opacity'] }}" class="w-full"><p class="text-xs text-slate-500">{{ __('أقل من 100% يجعل المحتوى يظهر خلف الشريط مموّهًا، وهو أوضح في النمط الزجاجي.') }}</p></div>
        </fieldset>
        <fieldset>
            <legend class="label">{{ __('شعار المتجر في الشريط') }}</legend>
            <div class="flex flex-wrap gap-2">
                @foreach ($S::NAV_LOGO as $k => $l)
                    <label class="chip"><input type="radio" name="bnav[logo]" value="{{ $k }}" class="sr-only" @checked($nav['logo'] === $k)>{{ __($l) }}</label>
                @endforeach
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ __('يفتح الرئيسية، ولا يُحسب من حد العناصر.') }}</p>
        </fieldset>
        <fieldset>
            <legend class="label">{{ __('مكان السلة في الجوال') }}</legend>
            <div class="flex flex-wrap gap-2">
                @foreach ($S::NAV_CART_PLACES as $k => $l)
                    <label class="chip"><input type="radio" name="bnav[cart_place]" value="{{ $k }}" class="sr-only" @checked($nav['cart_place'] === $k)>{{ __($l) }}</label>
                @endforeach
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ __('أيقونتها واحدة في المكانين، وتغيّرها من «أيقونات المتجر».') }}</p>
        </fieldset>
    </section>

    <section class="card space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-bold">{{ __('المعاينة') }}</h2>
            <button type="button" class="chip" aria-pressed="false" data-bnav-dark>{{ __('داكن') }}</button>
        </div>
        <div class="grid place-items-center rounded-2xl bg-slate-100 p-4 dark:bg-slate-950">
            <div class="relative h-[26rem] w-[17rem] overflow-hidden rounded-[2rem] border-4 border-slate-800 bg-white" data-bnav-phone>
                <div class="space-y-2 p-3" aria-hidden="true"><div class="h-8 rounded bg-slate-200"></div><div class="h-28 rounded bg-gradient-to-br from-rose-300 via-amber-200 to-sky-300"></div><div class="grid grid-cols-2 gap-2"><div class="h-28 rounded bg-sky-200"></div><div class="h-28 rounded bg-emerald-200"></div><div class="h-28 rounded bg-amber-200"></div><div class="h-28 rounded bg-violet-200"></div></div></div>
                <div class="absolute inset-x-0 bottom-0" data-bnav-preview></div>
            </div>
        </div>
    </section>
    </div>

    <section class="card lg:col-span-3">
        <div class="flex items-center justify-between gap-2"><h2 class="text-base font-bold">{{ __('العناصر') }}</h2><span class="text-xs text-slate-500"><span data-bnav-count class="tabular-nums">{{ collect($nav['items'])->where('on')->count() }}</span> / {{ $S::MAX_NAV_ITEMS }}</span></div>
        <p class="mt-1 text-xs text-slate-500">{{ __('بالترتيب الذي تظهر به من البداية. اختر حتى :n عناصر، واترك الاسم فارغًا للاسم الافتراضي.', ['n' => $S::MAX_NAV_ITEMS]) }}</p>
        <ol id="bnavItems" class="mt-3 divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-700">
            @foreach ($nav['items'] as $i => $it)
                <li class="flex flex-wrap items-center gap-2 p-2.5" data-bnav-row="{{ $it['key'] }}">
                    <input type="hidden" data-bn="key" name="bnav[items][{{ $i }}][key]" value="{{ $it['key'] }}">
                    <label class="flex items-center gap-2"><input type="hidden" data-bn="on" name="bnav[items][{{ $i }}][on]" value="0"><input type="checkbox" data-bn="on" name="bnav[items][{{ $i }}][on]" value="1" @checked($it['on']) aria-label="{{ __('إظهار :item', ['item' => __($S::NAV_ITEMS[$it['key']]['label'])]) }}"></label>
                    @if ($it['key'] === 'cart')
                    <span class="grid size-9 place-items-center rounded-lg border border-dashed border-slate-200 text-slate-500 dark:border-slate-700" title="{{ __('أيقونة السلة من «أيقونات المتجر»') }}" data-icon-now>@include('store.nav-icon', ['icon' => $design['icons']['cart'], 'class' => 'h-5 w-5'])</span>
                    <input type="hidden" data-bn="icon" name="bnav[items][{{ $i }}][icon]" value="{{ $design['icons']['cart'] }}">
                    @else
                    <details class="relative" data-icon-pick>
                        <summary class="grid size-9 cursor-pointer list-none place-items-center rounded-lg border border-slate-200 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800 [&::-webkit-details-marker]:hidden" aria-label="{{ __('الأيقونة') }}" data-icon-now>@include('store.nav-icon', ['icon' => $it['icon'], 'class' => 'h-5 w-5'])</summary>
                        <input type="hidden" data-bn="icon" data-icon-value name="bnav[items][{{ $i }}][icon]" value="{{ $it['icon'] }}">
                    </details>
                    @endif
                    <span class="w-20 shrink-0 text-sm font-medium">{{ __($S::NAV_ITEMS[$it['key']]['label']) }}</span>
                    <input data-bn="label" name="bnav[items][{{ $i }}][label]" value="{{ $it['label'] }}" class="input min-w-0 flex-1 !py-1.5 text-sm" dir="rtl" lang="ar" maxlength="20" placeholder="{{ $S::NAV_ITEMS[$it['key']]['label'] }}" aria-label="{{ __('الاسم') }}">
                    <input data-bn="label_en" name="bnav[items][{{ $i }}][label_en]" value="{{ $it['label_en'] }}" class="input min-w-0 flex-1 !py-1.5 text-sm" dir="ltr" maxlength="20" placeholder="{{ __($S::NAV_ITEMS[$it['key']]['label'], [], 'en') }}" aria-label="{{ __('الاسم بالإنجليزية') }}">
                    <span class="flex shrink-0 gap-0.5">
                        <button type="button" class="icon-btn !min-w-8 !h-8" data-bn-move="-1" aria-label="{{ __('أعلى') }}">↑</button>
                        <button type="button" class="icon-btn !min-w-8 !h-8" data-bn-move="1" aria-label="{{ __('أسفل') }}">↓</button>
                    </span>
                </li>
            @endforeach
        </ol>
        <p class="mt-2 text-xs text-slate-500">{{ __('الأقسام تفتح قائمة الأقسام، والبحث يفتح نافذة البحث. لا يظهر عنصر لا يناسب متجرك، مثل الحساب حين يكون الدخول متوقفًا أو الفروع بلا خريطة.') }}</p>
    </section>
</div>
@include('store.bnav-css')
<script>
    (() => {
        const list = document.getElementById('bnavItems'), MAX = {{ $S::MAX_NAV_ITEMS }};
        const count = () => list.querySelectorAll('input[type=checkbox][data-bn=on]:checked').length;
        list.addEventListener('click', (e) => {
            const mv = e.target.closest('[data-bn-move]');
            if (mv) {
                const li = mv.closest('li'), up = +mv.dataset.bnMove < 0;
                const to = up ? li.previousElementSibling : li.nextElementSibling?.nextElementSibling;
                if (up && !to) return;
                list.insertBefore(li, to || null);
                return;
            }
        });
        list.addEventListener('change', (e) => {
            if (e.target.matches('input[type=checkbox]') && e.target.checked && count() > MAX) {
                e.target.checked = false;
                window.toast(@js(__('الحد :n عناصر في الشريط.', ['n' => $S::MAX_NAV_ITEMS])), 'warning');
            }
            document.querySelector('[data-bnav-count]').textContent = count();
        });
        // المعاينة (TAS-2835): نفس أصناف ومتغيرات شريط المتجر (store.bnav-css)
        const form = document.querySelector('[data-bnav-form]'), panel = document.getElementById('panel-nav'), LOGO = @json(auth()->user()->establishment->logoUrl()), NAME = @json($store->title());
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
        const on = (c, b) => { const h = (c.slice(1).match(/../g) || []).map(x => parseInt(x, 16)); return (h[0] * 299 + h[1] * 587 + h[2] * 114) / 1000 > 150 ? '#0f172a' : '#ffffff'; };
        function preview() {
            const f = new FormData(document.getElementById('designForm')), g = k => f.getAll('bnav[' + k + ']').pop();
            const style = g('style') || 'docked', themed = panel.querySelector('[data-bnav-theme]').checked, brand = panel.querySelector('[data-bnav-brand]').checked;
            panel.querySelector('[data-bnav-bg]').hidden = themed; panel.querySelector('[data-bnav-accent]').hidden = brand;
            panel.querySelector('[data-bnav-radius]').hidden = style === 'docked';
            panel.querySelector('[data-out=radius]').textContent = g('radius'); panel.querySelector('[data-out=opacity]').textContent = g('opacity') + '%';
            const h = {compact: 3.5, normal: 4, tall: 4.75}[g('height')] || 4, labels = g('labels') === '1', logo = g('logo') || 'none';
            let vars = `--bn-h:${h}rem;--bn-r:${g('radius')}px;--bn-op:${g('opacity')}%`;
            if (!themed) { const fg = on(g('bg')); vars += `;--bn-base:${g('bg')};--bn-fg:color-mix(in srgb,${fg} 68%,transparent);--bn-line:color-mix(in srgb,${fg} 14%,transparent)` + (brand ? `;--bn-active:${fg}` : ''); }
            if (!brand) vars += `;--bn-active:${g('accent')}`;
            const items = [...list.children].filter(li => li.querySelector('input[type=checkbox][data-bn=on]').checked && !(li.dataset.bnavRow === 'cart' && g('cart_place') === 'top')).map(li => ({
                icon: li.querySelector('[data-icon-now]').innerHTML, label: li.querySelector('[data-bn=label]').value.trim() || li.querySelector('[data-bn=label]').placeholder}));
            if (logo !== 'none') items.splice(Math.floor(items.length / 2), 0, {logo: true});
            const cell = (it, i) => it.logo ? `<li class="min-w-0"><span class="store-bnav-item store-bnav-logo"><b>${LOGO ? `<img src="${esc(LOGO)}" alt="">` : `<span>${esc(NAME.slice(0, 1))}</span>`}</b></span></li>`
                : `<li class="min-w-0"><span class="store-bnav-item" ${i === 0 ? 'aria-current="page"' : ''}><span class="relative">${it.icon}</span>${labels ? `<span class="store-bnav-label">${esc(it.label)}</span>` : ''}</span></li>`;
            panel.querySelector('[data-bnav-preview]').innerHTML = `<nav class="store-bnav store-bnav-${style} store-bnav-ind-${g('active')} ${logo === 'raised' ? 'store-bnav-raised' : ''} ${labels ? '' : 'store-bnav-icons'}" style="${vars}"><ul class="store-bnav-bar grid" style="grid-template-columns:repeat(${items.length},minmax(0,1fr))">${items.map(cell).join('')}</ul></nav>`;
        }
        panel.addEventListener('input', preview); panel.addEventListener('change', preview); panel.addEventListener('click', e => { if (e.target.closest('[data-bn-move]')) setTimeout(preview); });
        panel.querySelector('[data-bnav-dark]').addEventListener('click', e => { const b = e.currentTarget, d = b.getAttribute('aria-pressed') !== 'true'; b.setAttribute('aria-pressed', d); const ph = panel.querySelector('[data-bnav-phone]'); ph.classList.toggle('dark', d); ph.classList.toggle('bg-white', !d); ph.classList.toggle('bg-slate-900', d); });
        new MutationObserver(preview).observe(list, {subtree: true, childList: true, attributes: true, attributeFilter: ['value']});
        preview();
        // الأسماء تُبنى عند الإرسال بالترتيب الظاهر
        document.getElementById('designForm').addEventListener('submit', () => {
            [...list.children].forEach((li, i) => li.querySelectorAll('[data-bn]').forEach((el) => el.name = `bnav[items][${i}][${el.dataset.bn}]`));
        });
    })();
</script>
