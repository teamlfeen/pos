{{-- تصميم المتجر ← شريط التنقل (TAS-2804): شريط ثابت أسفل شاشة الجوال، يرتب التاجر عناصره ويسميها ويختار أيقوناتها وشكله --}}
@php
    $S = \App\Models\OnlineStore::class;
    $nav = $design['bottomnav'];
@endphp
<div class="grid gap-5 lg:grid-cols-5" id="panel-nav" data-panel="nav">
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
        <div><label class="label" for="bnavIcon">{{ __('حجم الأيقونات') }}</label><select id="bnavIcon" name="bnav[icon_size]" class="input !py-1.5 text-sm">@foreach ($S::NAV_ICON_SIZES as $k => $l)<option value="{{ $k }}" @selected($nav['icon_size'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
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
            {{-- TAS-2870: المسافة من حواف الشاشة للأشكال العائمة، والظل والحدود --}}
            <div data-bnav-inset><label class="label" for="bnavInset">{{ __('المسافة من الحواف') }} <span class="tabular-nums text-slate-500" data-out="inset">{{ $nav['inset'] }}</span></label><input id="bnavInset" type="range" name="bnav[inset]" min="0" max="32" step="2" value="{{ $nav['inset'] }}" class="w-full"></div>
            <div><label class="label" for="bnavShadow">{{ __('الظل') }}</label><select id="bnavShadow" name="bnav[shadow]" class="input !py-1.5 text-sm">@foreach ($S::NAV_SHADOWS as $k => $l)<option value="{{ $k }}" @selected($nav['shadow'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="bnav[border]" value="0"><input type="checkbox" name="bnav[border]" value="1" @checked($nav['border'])> {{ __('حد رفيع حول الشريط') }}</label>
        <fieldset class="space-y-2">
            <legend class="label">{{ __('الألوان') }}</legend>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="bnav[theme_colors]" value="0"><input type="checkbox" name="bnav[theme_colors]" value="1" @checked(! $nav['bg']) data-bnav-theme> {{ __('خلفية المظهر (فاتح وداكن تلقائيًا)') }}</label>
            <label class="flex items-center gap-2 text-sm" data-bnav-bg @if (! $nav['bg']) hidden @endif>{{ __('لون الخلفية') }}<input type="color" name="bnav[bg]" value="{{ $nav['bg'] ?? '#ffffff' }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-600 dark:bg-slate-900"></label>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="bnav[brand_active]" value="0"><input type="checkbox" name="bnav[brand_active]" value="1" @checked(! $nav['accent'] || $nav['accent'] === 'secondary') data-bnav-brand> {{ __('العنصر النشط بلون المتجر') }}</label>
            <select name="bnav[brand_tone]" class="input !w-auto !py-1 text-sm" aria-label="{{ __('لون الهوية') }}" data-bnav-tone @if ($nav['accent'] && $nav['accent'] !== 'secondary') hidden @endif>
                <option value="">{{ __('الأساسي') }}</option>
                <option value="secondary" @selected($nav['accent'] === 'secondary')>{{ __('الثانوي') }}</option>
            </select>
            <label class="flex items-center gap-2 text-sm" data-bnav-accent @if (! $nav['accent'] || $nav['accent'] === 'secondary') hidden @endif>{{ __('لون العنصر النشط') }}<input type="color" name="bnav[accent]" value="{{ $nav['accent'] && $nav['accent'] !== 'secondary' ? $nav['accent'] : '#2563eb' }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-600 dark:bg-slate-900"></label>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="bnav[auto_fg]" value="0"><input type="checkbox" name="bnav[auto_fg]" value="1" @checked(! $nav['fg']) data-bnav-autofg> {{ __('لون الأيقونات تلقائي حسب الخلفية') }}</label>
            <label class="flex items-center gap-2 text-sm" data-bnav-fg @if (! $nav['fg']) hidden @endif>{{ __('لون الأيقونات') }}<input type="color" name="bnav[fg]" value="{{ $nav['fg'] ?? '#64748b' }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-600 dark:bg-slate-900"></label>
            <div><label class="label" for="bnavOpacity">{{ __('عتامة الخلفية') }} <span class="tabular-nums text-slate-500" data-out="opacity">{{ $nav['opacity'] }}%</span></label><input id="bnavOpacity" type="range" name="bnav[opacity]" min="30" max="100" step="5" value="{{ $nav['opacity'] }}" class="w-full"><p class="text-xs text-slate-500">{{ __('أقل من 100% يجعل المحتوى يظهر خلف الشريط مموّهًا، وهو أوضح في النمط الزجاجي.') }}</p></div>
        </fieldset>
        <fieldset>
            <legend class="label">{{ __('الزر الأوسط') }}</legend>
            <div class="flex flex-wrap gap-2" data-bnav-logo>
                @foreach ($S::NAV_LOGO as $k => $l)
                    <label class="chip"><input type="radio" name="bnav[logo]" value="{{ $k }}" class="sr-only" @checked($nav['logo'] === $k)>{{ __($l) }}</label>
                @endforeach
            </div>
            <div class="mt-2 flex flex-wrap items-center gap-2" data-bnav-center>
                <span class="text-sm">{{ __('محتواه') }}</span>
                @foreach ($S::NAV_CENTER as $k => $l)
                    <label class="chip"><input type="radio" name="bnav[center]" value="{{ $k }}" class="sr-only" @checked($nav['center'] === $k)>{{ __($l) }}</label>
                @endforeach
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ __('لا يُحسب من حد العناصر، والعنصر الذي تضعه فيه لا يتكرر في الشريط. الشكل المنحني يجعله بارزًا دائمًا.') }}</p>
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

    {{-- قائمة الجوال (TAS-3950): لوحة سفلية أو جانبية، وزر بارز في أعلاها إلى ما يختاره التاجر --}}
    @php
        $menu = $design['menu'];
        $menuLists = [
            'page' => ($pages ?? collect())->map(fn ($p) => ['v' => $p->slug, 't' => $p->title])->values(),
            'category' => ($cats ?? collect())->map(fn ($c) => ['v' => $c['cat'], 't' => $c['path']])->values(),
            'product' => ($products ?? collect())->map(fn ($p) => ['v' => $p['pid'], 't' => $p['name']])->values(),
        ];
    @endphp
    <section class="card space-y-4" data-menu-form>
        <div>
            <h2 class="text-base font-bold">{{ __('قائمة الجوال') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('تفتح من زر القائمة في رأس المتجر: الأقسام وفروعها داخلها، والروابط، واللغة في آخرها.') }}</p>
        </div>
        <fieldset>
            <legend class="label">{{ __('الشكل') }}</legend>
            <div class="flex flex-wrap gap-2">
                @foreach ($S::MENU_STYLES as $k => $l)
                    <label class="chip"><input type="radio" name="menu[style]" value="{{ $k }}" class="sr-only" @checked($menu['style'] === $k)>{{ __($l) }}</label>
                @endforeach
            </div>
        </fieldset>
        <label class="flex items-center gap-2 text-sm font-medium"><input type="hidden" name="menu[cta_on]" value="0"><input type="checkbox" name="menu[cta_on]" value="1" @checked($menu['cta_on']) data-menu-cta-on> {{ __('زر بارز في أعلى القائمة') }}</label>
        <div class="space-y-3" data-menu-cta @if (! $menu['cta_on']) hidden @endif>
            <div class="grid gap-3 sm:grid-cols-2">
                <div><label class="label" for="menuCtaLabel">{{ __('نص الزر') }}</label><input id="menuCtaLabel" name="menu[cta_label]" value="{{ $menu['cta_label'] }}" class="input" maxlength="40" placeholder="{{ __('مثل: عروض نهاية الموسم') }}"></div>
                <div><label class="label" for="menuCtaLabelEn">{{ __('النص بالإنجليزية') }}</label><input id="menuCtaLabelEn" name="menu[cta_label_en]" value="{{ $menu['cta_label_en'] }}" class="input" dir="ltr" maxlength="40" placeholder="Season sale"></div>
            </div>
            <div class="grid gap-3 sm:grid-cols-[10rem_1fr]">
                <div><label class="label" for="menuCtaKind">{{ __('الوجهة') }}</label><select id="menuCtaKind" name="menu[cta_kind]" class="input" data-menu-kind>@foreach ($S::TOP_LINK_KINDS as $k => $l)<option value="{{ $k }}" @selected($menu['cta_kind'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
                <div class="min-w-0"><label class="label" for="menuCtaTarget">{{ __('اختر') }}</label>
                    <select id="menuCtaTarget" class="input" data-menu-target-select></select>
                    <input class="input" dir="ltr" maxlength="300" placeholder="https://…" value="{{ $menu['cta_kind'] === 'url' ? $menu['cta_target'] : '' }}" aria-label="{{ __('الرابط') }}" data-menu-target-url>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-4 text-sm">
                <label class="flex items-center gap-2"><input type="hidden" name="menu[brand_color]" value="0"><input type="checkbox" name="menu[brand_color]" value="1" @checked(! $menu['cta_color']) data-menu-brand> {{ __('بلون المتجر') }}</label>
                <label class="flex items-center gap-2" data-menu-color @if (! $menu['cta_color']) hidden @endif>{{ __('لون الزر') }}<input type="color" name="menu[cta_color]" value="{{ $menu['cta_color'] ?? '#c2410c' }}" class="h-8 w-12 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-600 dark:bg-slate-900"></label>
            </div>
        </div>
        <script>
            (() => {
                const f = document.querySelector('[data-menu-form]'), lists = @json($menuLists), saved = @json($menu['cta_target']);
                const kind = f.querySelector('[data-menu-kind]'), sel = f.querySelector('[data-menu-target-select]'), url = f.querySelector('[data-menu-target-url]');
                const fill = (first) => {
                    const k = kind.value, l = lists[k];
                    sel.hidden = !l; url.hidden = k !== 'url'; sel.removeAttribute('name'); url.removeAttribute('name');
                    sel.closest('div').hidden = !l && k !== 'url';
                    if (l) { sel.replaceChildren(...(l.length ? l : [{v: '', t: @js(__('لا يوجد بعد'))}]).map((o) => new Option(o.t, o.v))); if (first && saved) sel.value = saved; sel.name = 'menu[cta_target]'; }
                    if (k === 'url') url.name = 'menu[cta_target]';
                };
                kind.addEventListener('change', () => fill(false)); fill(true);
                f.querySelector('[data-menu-cta-on]').addEventListener('change', (e) => { f.querySelector('[data-menu-cta]').hidden = !e.target.checked; });
                f.querySelector('[data-menu-brand]').addEventListener('change', (e) => { f.querySelector('[data-menu-color]').hidden = e.target.checked; });
            })();
        </script>
    </section>

    <section class="card space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-bold">{{ __('المعاينة') }}</h2>
            <button type="button" class="chip" aria-pressed="false" data-bnav-dark>{{ __('داكن') }}</button>
        </div>
        <div class="grid place-items-center rounded-2xl bg-slate-100 p-4 dark:bg-slate-950">
            <div class="relative h-[26rem] w-[17rem] overflow-hidden rounded-[2rem] border-4 border-slate-800 bg-white" data-bnav-phone>
                <div class="space-y-2 p-3" aria-hidden="true"><div class="h-8 rounded bg-slate-200"></div><div class="h-28 rounded bg-gradient-to-br from-rose-300 via-amber-200 to-sky-300"></div><div class="grid grid-cols-2 gap-2"><div class="h-28 rounded bg-sky-200"></div><div class="h-28 rounded bg-emerald-200"></div><div class="h-28 rounded bg-amber-200"></div><div class="h-28 rounded bg-violet-200"></div></div></div>
                {{-- المعاينة بعرض جوال حقيقي (390) مصغّرة إلى الإطار، فتطابق المتجر (الكبسولة الممتدة كانت تفيض من 264px) --}}
                <div class="absolute bottom-0 left-0 w-[390px] origin-bottom-left scale-[.677]" data-bnav-preview></div>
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
            panel.querySelector('[data-bnav-bg]').hidden = themed; panel.querySelector('[data-bnav-accent]').hidden = brand; panel.querySelector('[data-bnav-tone]').hidden = !brand;
            const secondary = brand && g('brand_tone') === 'secondary';
            const autoFg = panel.querySelector('[data-bnav-autofg]').checked, edge = style === 'docked' || style === 'notch';
            panel.querySelector('[data-bnav-fg]').hidden = autoFg;
            panel.querySelector('[data-bnav-radius]').hidden = style === 'docked'; panel.querySelector('[data-bnav-inset]').hidden = edge;
            panel.querySelector('[data-out=radius]').textContent = g('radius'); panel.querySelector('[data-out=opacity]').textContent = g('opacity') + '%'; panel.querySelector('[data-out=inset]').textContent = g('inset');
            const h = {compact: 3.5, normal: 4, tall: 4.75}[g('height')] || 4, active = g('active') || 'line', expand = active === 'expand', labels = g('labels') === '1';
            const logo = style === 'notch' ? 'raised' : (g('logo') || 'none'), center = logo === 'none' ? null : (g('center') || 'logo');
            panel.querySelector('[data-bnav-logo]').hidden = style === 'notch'; panel.querySelector('[data-bnav-center]').hidden = !center;
            let vars = `--bn-h:${h}rem;--bn-r:${g('radius')}px;--bn-op:${g('opacity')}%`;
            if (!themed) { const fg = on(g('bg')); vars += `;--bn-base:${g('bg')};--bn-fg:color-mix(in srgb,${fg} 68%,transparent);--bn-line:color-mix(in srgb,${fg} 14%,transparent)` + (brand && !secondary ? `;--bn-active:${fg};--bn-on:${g('bg')}` : ''); }
            if (secondary) vars += ';--bn-active:var(--color-accent-600);--bn-on:var(--color-on-accent)';
            if (!brand) vars += `;--bn-active:${g('accent')};--bn-on:${on(g('accent'))}`;
            if (!autoFg) vars += `;--bn-fg:${g('fg')}`;
            vars += `;--bn-ic:${{sm: '1.25rem', md: '1.5rem', lg: '1.75rem'}[g('icon_size')] || '1.5rem'};--bn-in:${g('inset')}px`;
            const action = center && center !== 'logo' && !(center === 'cart' && g('cart_place') === 'top') ? center : null, row = k => list.querySelector(`[data-bnav-row="${k}"]`);
            const meta = li => ({key: li.dataset.bnavRow, icon: li.querySelector('[data-icon-now]').innerHTML, label: li.querySelector('[data-bn=label]').value.trim() || li.querySelector('[data-bn=label]').placeholder});
            const items = [...list.children].filter(li => li.querySelector('input[type=checkbox][data-bn=on]').checked && li.dataset.bnavRow !== action && !(li.dataset.bnavRow === 'cart' && g('cart_place') === 'top')).map(meta);
            const mid = Math.floor(items.length / 2);
            if (logo !== 'none') items.splice(mid, 0, {logo: true, action: action && meta(row(action))});
            let cols = `repeat(${items.length},${style === 'island' ? 'var(--bn-cell)' : 'minmax(0,1fr)'})`;
            if (logo !== 'none' && style !== 'island') { const a = mid, b = items.length - 1 - mid; cols = [a ? `repeat(${a},minmax(0,${Math.max(b, 1)}fr))` : '', 'var(--bn-cw)', b ? `repeat(${b},minmax(0,${Math.max(a, 1)}fr))` : ''].join(' ').trim(); }
            const cell = (it, i) => it.logo ? (it.action ? `<li class="min-w-0"><span class="store-bnav-item store-bnav-logo store-bnav-center"><b>${it.action.icon}</b></span></li>`
                    : `<li class="min-w-0"><span class="store-bnav-item store-bnav-logo"><b>${LOGO ? `<img src="${esc(LOGO)}" alt="">` : `<span>${esc(NAME.slice(0, 1))}</span>`}</b></span></li>`)
                : `<li class="min-w-0"><span class="store-bnav-item" ${i === 0 ? 'aria-current="page"' : ''}><span class="relative">${it.icon}</span>${labels || expand ? `<span class="store-bnav-label">${esc(it.label)}</span>` : ''}</span></li>`;
            const cls = ['store-bnav', 'store-bnav-' + style, 'store-bnav-ind-' + active, 'store-bnav-shadow-' + (g('shadow') || 'none'), logo === 'raised' ? 'store-bnav-raised' : '', labels || expand ? '' : 'store-bnav-icons', g('border') === '1' ? '' : 'store-bnav-noborder'].join(' ');
            panel.querySelector('[data-bnav-preview]').innerHTML = `<nav class="${cls}" style="${vars}"><ul class="store-bnav-bar grid" style="grid-template-columns:${cols}">${items.map(cell).join('')}</ul></nav>`;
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
