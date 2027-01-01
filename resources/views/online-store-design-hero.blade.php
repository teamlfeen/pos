{{-- البنرات ومقاسها وشكلها، وأشرطة الإعلان (TAS-2802). الأوقات بتوقيت الرياض --}}
@use('App\Models\OnlineStore')
@php
    $hero = $design['hero'];
    $now = now('Asia/Riyadh')->format('Y-m-d H:i');
    $local = fn ($v) => $v ? str_replace(' ', 'T', $v) : '';
    // حالة البنر أو الشريط بحسب مدته
    $state = fn ($x) => blank($x['starts_at']) && blank($x['ends_at']) ? ['always', __('دائم')]
        : (OnlineStore::isLive($x, $now) ? ['live', __('ظاهر الآن')] : (filled($x['starts_at']) && $x['starts_at'] > $now ? ['soon', __('مجدول')] : ['ended', __('انتهى')]));
    $badge = 'rounded-full px-2 py-0.5 text-[11px] font-medium';
    $badges = ['always' => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300', 'live' => 'bg-slate-900 text-white dark:bg-white dark:text-slate-900', 'soon' => 'border border-slate-300 text-slate-600 dark:border-slate-600 dark:text-slate-300', 'ended' => 'bg-slate-100 text-slate-400 line-through dark:bg-slate-800'];
@endphp
<section class="card" data-hero-card>
    <h2 class="text-base font-bold">{{ __('البنرات') }}</h2>
    <p class="mt-1 text-xs text-slate-500">{{ __('حتى :n بنرات تتبدّل تلقائيًا. المقاس المناسب 1600×600 بكسل، أو اختر «الصورة كاملة بلا قص» عند الرفع مع الارتفاع «تلقائي» فيظهر تصميمك كما هو.', ['n' => OnlineStore::MAX_BANNERS]) }}</p>

    <input type="hidden" name="hero_form" value="1">
    <div class="mt-4 rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-hero-settings>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-sm font-bold">{{ __('مقاس البنر وشكله') }}</h3>
            <div class="flex rounded-lg border border-slate-200 p-0.5 text-xs dark:border-slate-700" role="group" aria-label="{{ __('المعاينة') }}">
                <button type="button" class="rounded-md px-2.5 py-1 aria-pressed:bg-slate-900 aria-pressed:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" aria-pressed="true" data-hp-screen="desktop">{{ __('سطح المكتب') }}</button>
                <button type="button" class="rounded-md px-2.5 py-1 aria-pressed:bg-slate-900 aria-pressed:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" aria-pressed="false" data-hp-screen="mobile">{{ __('الجوال') }}</button>
            </div>
        </div>

        {{-- معاينة فورية بنسبة الشاشة الحقيقية --}}
        <div class="mt-3 flex justify-center rounded-lg bg-slate-100 p-3 dark:bg-slate-800/60">
            <div class="w-full overflow-hidden rounded-md bg-white shadow-sm transition-all dark:bg-slate-950" data-hp-frame>
                <div class="h-3 bg-slate-200 dark:bg-slate-800" data-hp-head></div>
                <div data-hp-pad>
                    <div class="relative overflow-hidden" data-hp-box>
                        <img alt="" class="block w-full" data-hp-img @if (count($design['banners'])) src="{{ $store->bannerUrl($design['banners'][0]['image']) }}" @endif>
                        <span class="absolute inset-x-0 bottom-1 flex justify-center gap-0.5" data-hp-dots-over aria-hidden="true"><i class="h-1 w-2.5 rounded-full bg-white"></i><i class="h-1 w-1 rounded-full bg-white/60"></i><i class="h-1 w-1 rounded-full bg-white/60"></i></span>
                        <span class="absolute inset-y-0 start-1 flex items-center text-[10px] text-white" data-hp-arrows-over aria-hidden="true">‹</span><span class="absolute inset-y-0 end-1 flex items-center text-[10px] text-white" data-hp-arrows-over aria-hidden="true">›</span>
                    </div>
                    <div class="mt-1 flex items-center justify-center gap-1 text-[10px] text-slate-500" data-hp-below aria-hidden="true">
                        <span data-hp-arrows-below>‹</span>
                        <span class="flex gap-0.5" data-hp-dots-below><i class="h-1 w-2.5 rounded-full bg-slate-700 dark:bg-slate-200"></i><i class="h-1 w-1 rounded-full bg-slate-400"></i><i class="h-1 w-1 rounded-full bg-slate-400"></i></span>
                        <span data-hp-arrows-below>›</span>
                    </div>
                    <div class="mt-1.5 grid grid-cols-4 gap-1 opacity-60" aria-hidden="true">@for ($k = 0; $k < 4; $k++)<div class="aspect-[3/2] rounded bg-slate-100 dark:bg-slate-800"></div>@endfor</div>
                </div>
            </div>
        </div>
        <p class="mt-1 text-center text-[11px] text-slate-500" dir="ltr" data-hp-caption></p>
        <p class="mt-2 rounded-lg bg-slate-100 px-3 py-2 text-xs text-slate-700 dark:bg-slate-800 dark:text-slate-200" data-hp-crop-warn hidden>{{ __('نسبة الإطار تختلف عن نسبة الصورة، فيُقص جزء منها. اختر «تلقائي» ليظهر البنر بنسبته كاملًا بلا قص ولا فراغ، أو «الصورة كاملة بخلفية».') }}</p>

        <div class="mt-3 grid gap-3 sm:grid-cols-2">
            @foreach (['desktop' => __('المقاس على سطح المكتب'), 'mobile' => __('المقاس على الجوال')] as $screen => $label)
                <div>
                    <label class="label" for="hero-{{ $screen }}">{{ $label }}</label>
                    <div class="flex gap-2">
                        <select id="hero-{{ $screen }}" name="hero_{{ $screen }}" class="input" data-hp="{{ $screen }}">
                            @foreach (OnlineStore::HERO_SIZES as $k => $v)
                                <option value="{{ $k }}" @selected($hero[$screen] === $k)>{{ __($v) }}@isset(OnlineStore::HERO_HEIGHTS[$k]) ({{ OnlineStore::HERO_HEIGHTS[$k][$screen === 'mobile' ? 0 : 1] }} px)@endisset</option>
                            @endforeach
                        </select>
                        <label class="flex shrink-0 items-center gap-1 text-xs" data-hp-px="{{ $screen }}" @if ($hero[$screen] !== 'custom') hidden @endif>
                            <input type="number" name="hero_{{ $screen }}_px" value="{{ $hero[$screen.'_px'] }}" min="{{ OnlineStore::HERO_LIMITS[$screen][0] }}" max="{{ OnlineStore::HERO_LIMITS[$screen][1] }}" step="10" class="input !w-24 tabular-nums" dir="ltr" aria-label="{{ __('الارتفاع بالبكسل') }}" data-hp="{{ $screen }}_px"> px
                        </label>
                    </div>
                </div>
            @endforeach
            <div>
                <label class="label" for="hero-fit">{{ __('عرض الصورة') }}</label>
                <select id="hero-fit" name="hero_fit" class="input" data-hp="fit">@foreach (OnlineStore::HERO_FITS as $k => $v)<option value="{{ $k }}" @selected($hero['fit'] === $k)>{{ __($v) }}</option>@endforeach</select>
            </div>
            <div>
                <label class="label" for="hero-position">{{ __('موضع الصورة') }}</label>
                <select id="hero-position" name="hero_position" class="input" data-hp="position">@foreach (OnlineStore::HERO_POSITIONS as $k => $v)<option value="{{ $k }}" @selected($hero['position'] === $k)>{{ __($v) }}</option>@endforeach</select>
            </div>
            <div>
                <label class="label" for="hero-radius">{{ __('استدارة الحواف') }}</label>
                <select id="hero-radius" name="hero_radius" class="input" data-hp="radius">@foreach (OnlineStore::HERO_RADII as $k => $v)<option value="{{ $k }}" @selected($hero['radius'] === $k)>{{ __($v) }}</option>@endforeach</select>
            </div>
            <div>
                <label class="label" for="hero-width">{{ __('عرض البنر') }}</label>
                <select id="hero-width" name="hero_width" class="input" data-hp="width">@foreach (OnlineStore::HERO_WIDTHS as $k => $v)<option value="{{ $k }}" @selected($hero['width'] === $k)>{{ __($v) }}</option>@endforeach</select>
            </div>
            <div>
                <label class="label" for="hero-cols">{{ __('بنرات ظاهرة معًا') }}</label>
                <select id="hero-cols" name="hero_cols" class="input" data-hp="cols">@foreach (\App\Services\StoreLook::BANNER_COLS as $n)<option value="{{ $n }}" @selected($hero['cols'] === $n)>{{ $n === 1 ? __('بنر واحد بعرض كامل') : __(':n بنرات جنبًا إلى جنب', ['n' => $n]) }}</option>@endforeach</select>
            </div>
            <div>
                <label class="label" for="hero-dots">{{ __('نقاط التنقل') }}</label>
                <select id="hero-dots" name="hero_dots" class="input" data-hp="dots">@foreach (OnlineStore::HERO_DOTS as $k => $v)<option value="{{ $k }}" @selected($hero['dots'] === $k)>{{ __($v) }}</option>@endforeach</select>
            </div>
            <div>
                <label class="label" for="hero-arrows">{{ __('أسهم التنقل') }}</label>
                <select id="hero-arrows" name="hero_arrows" class="input" data-hp="arrows">@foreach (OnlineStore::HERO_ARROWS as $k => $v)<option value="{{ $k }}" @selected($hero['arrows'] === $k)>{{ __($v) }}</option>@endforeach</select>
            </div>
            <div>
                <label class="label" for="hero-interval">{{ __('التبديل التلقائي') }}</label>
                <select id="hero-interval" name="hero_interval" class="input">@foreach (OnlineStore::HERO_INTERVALS as $n)<option value="{{ $n }}" @selected($hero['interval'] === $n)>{{ $n ? __('كل :n ثوانٍ', ['n' => $n]) : __('متوقف (يدوي فقط)') }}</option>@endforeach</select>
            </div>
            <div class="sm:col-span-2" data-hp-bg-row @if ($hero['fit'] !== 'contain') hidden @endif>
                <span class="label">{{ __('خلفية الصورة الكاملة') }}</span>
                <div class="flex flex-wrap items-center gap-3 text-sm">
                    <label class="flex items-center gap-2"><input type="checkbox" name="hero_bg_auto" value="1" @checked(! $hero['bg']) data-hp="bg_auto"> {{ __('لون السطح (فاتح وداكن)') }}</label>
                    <input type="color" name="hero_bg" value="{{ $hero['bg'] ?? '#f1f5f9' }}" class="h-9 w-14 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-600 dark:bg-slate-900" aria-label="{{ __('لون الخلفية') }}" data-hp="bg" @if (! $hero['bg']) hidden @endif>
                </div>
            </div>
        </div>
    </div>

    <div id="banners" class="mt-3 space-y-3">
        @foreach ($design['banners'] as $i => $b)
            @php [$st, $stLabel] = $state($b); @endphp
            <div class="grid gap-3 rounded-xl border border-slate-200 p-3 sm:grid-cols-[10rem_1fr] dark:border-slate-700" data-banner>
                <div class="space-y-1.5">
                    <img src="{{ $store->bannerUrl($b['image']) }}" alt="" class="aspect-[16/9] w-full rounded-lg bg-slate-100 object-cover dark:bg-slate-800" data-banner-img>
                    <span class="{{ $badge }} {{ $badges[$st] }}" data-banner-state="{{ $st }}">{{ $stLabel }}</span>
                    @include('online-store-design-banner-mobile', ['name' => "banners[$i]", 'mobile' => $b['mobile_image'] ?? null])
                </div>
                <div class="grid gap-2 sm:grid-cols-2">
                    <input type="hidden" name="banners[{{ $i }}][keep]" value="{{ basename($b['image']) }}">
                    <input name="banners[{{ $i }}][title]" value="{{ $b['title'] ?? '' }}" class="input !py-1.5 text-sm" maxlength="80" placeholder="{{ __('العنوان (اختياري)') }}" aria-label="{{ __('العنوان') }}">
                    <input name="banners[{{ $i }}][subtitle]" value="{{ $b['subtitle'] ?? '' }}" class="input !py-1.5 text-sm" maxlength="140" placeholder="{{ __('النص الفرعي (اختياري)') }}" aria-label="{{ __('النص الفرعي') }}">
                    <input name="banners[{{ $i }}][link]" value="{{ $b['link'] ?? '' }}" class="input !py-1.5 text-sm" dir="ltr" maxlength="300" placeholder="https://… {{ __('أو') }} /s/{{ $store->slug }}/products" aria-label="{{ __('الرابط') }}">
                    <label class="flex items-center gap-3 text-xs"><span class="btn btn-ghost !py-1 text-xs">{{ __('تغيير الصورة') }}<input type="file" name="banners[{{ $i }}][file]" accept="image/*" class="sr-only" data-crop="1920x1080,1600x600,1080x1350" data-crop-original data-crop-title="{{ __('صورة الواجهة') }}"></span>
                        <span class="flex items-center gap-1"><input type="checkbox" name="banners[{{ $i }}][remove]" value="1"> {{ __('حذف') }}</span></label>
                    <label class="text-xs text-slate-500">{{ __('يبدأ (فارغ = الآن)') }}<input type="datetime-local" name="banners[{{ $i }}][starts_at]" value="{{ $local($b['starts_at']) }}" class="input mt-0.5 !py-1.5 text-sm" dir="ltr"></label>
                    <label class="text-xs text-slate-500">{{ __('ينتهي (فارغ = دائم)') }}<input type="datetime-local" name="banners[{{ $i }}][ends_at]" value="{{ $local($b['ends_at']) }}" class="input mt-0.5 !py-1.5 text-sm" dir="ltr"></label>
                </div>
            </div>
        @endforeach
    </div>
    <button type="button" class="btn btn-ghost mt-3 !py-1.5 text-sm" id="addBanner">+ {{ __('بنر') }}</button>
    <p class="mt-2 text-xs text-slate-500">{{ __('الأوقات بتوقيت الرياض، ويختفي البنر وحده بعد انتهاء مدته.') }} {{ __('وصورة الجوال اختيارية: تظهر على الشاشات الضيقة بدل صورة سطح المكتب، وبدونها تظهر الصورة نفسها على كل الشاشات.') }}</p>
</section>

<section class="card" data-announce-card>
    <h2 class="text-base font-bold">{{ __('شريط الإعلان') }}</h2>
    <p class="mt-1 text-xs text-slate-500">{{ __('حتى :n أشرطة أعلى الرئيسية، مثل «توصيل مجاني فوق 200 ريال». تظهر حين يكون قسمها مفعّلًا، ويُخفى المنتهي منها تلقائيًا.', ['n' => OnlineStore::MAX_ANNOUNCEMENTS]) }}</p>
    <input type="hidden" name="an_form" value="1">
    <div class="mt-3 grid gap-3 sm:grid-cols-3">
        <div>
            <label class="label" for="an-mode">{{ __('طريقة العرض') }}</label>
            <select id="an-mode" name="announce_mode" class="input">@foreach (OnlineStore::ANNOUNCE_MODES as $k => $v)<option value="{{ $k }}" @selected($design['announce_mode'] === $k)>{{ __($v) }}</option>@endforeach</select>
        </div>
        <div>
            <label class="label" for="an-shape">{{ __('الشكل') }}</label>
            <select id="an-shape" name="announce_shape" class="input">@foreach (OnlineStore::ANNOUNCE_SHAPES as $k => $v)<option value="{{ $k }}" @selected($design['announce_shape'] === $k)>{{ __($v) }}</option>@endforeach</select>
        </div>
        <label class="flex items-center gap-2 self-end pb-2.5 text-sm"><input type="hidden" name="announce_close" value="0"><input type="checkbox" name="announce_close" value="1" @checked($design['announce_close'])> {{ __('زر إغلاق للزائر') }}</label>
    </div>
    <p class="mt-1 text-xs text-slate-500">{{ __('زر الدعوة يظهر بجانب النص حين تكتب نصه ورابطه، بلون معاكس للشريط. والإغلاق يتذكره متصفح الزائر حتى تغيّر نص الشريط.') }}</p>
    <div id="announcements" class="mt-3 space-y-3">
        @foreach ($design['announcements'] as $a)
            @include('online-store-design-announce', ['a' => $a, 'stateOf' => $state($a)])
        @endforeach
    </div>
    <button type="button" class="btn btn-ghost mt-3 !py-1.5 text-sm" id="addAnnounce">+ {{ __('شريط') }}</button>
</section>

<template id="bannerTpl">
    <div class="grid gap-3 rounded-xl border border-dashed border-slate-300 p-3 sm:grid-cols-[10rem_1fr] dark:border-slate-600" data-banner>
        <label class="flex aspect-[16/9] cursor-pointer items-center justify-center rounded-lg bg-slate-100 text-xs text-slate-500 dark:bg-slate-800"><img alt="" class="hidden h-full w-full rounded-lg object-cover" data-banner-img><span>{{ __('اختر صورة') }}</span><input type="file" data-n="file" accept="image/*" class="sr-only" required data-crop="1920x1080,1600x600,1080x1350" data-crop-original data-crop-title="{{ __('صورة الواجهة') }}"></label>
        <div class="grid gap-2 sm:grid-cols-2">
            <div class="sm:col-span-2">@include('online-store-design-banner-mobile', ['name' => null, 'mobile' => null])</div>
            <input data-n="title" class="input !py-1.5 text-sm" maxlength="80" placeholder="{{ __('العنوان (اختياري)') }}" aria-label="{{ __('العنوان') }}">
            <input data-n="subtitle" class="input !py-1.5 text-sm" maxlength="140" placeholder="{{ __('النص الفرعي (اختياري)') }}" aria-label="{{ __('النص الفرعي') }}">
            <input data-n="link" class="input !py-1.5 text-sm" dir="ltr" maxlength="300" placeholder="https://…" aria-label="{{ __('الرابط') }}">
            <button type="button" class="justify-self-start text-xs text-slate-500 underline" onclick="this.closest('[data-banner]').remove(); syncLists()">{{ __('إلغاء') }}</button>
            <label class="text-xs text-slate-500">{{ __('يبدأ (فارغ = الآن)') }}<input type="datetime-local" data-n="starts_at" class="input mt-0.5 !py-1.5 text-sm" dir="ltr"></label>
            <label class="text-xs text-slate-500">{{ __('ينتهي (فارغ = دائم)') }}<input type="datetime-local" data-n="ends_at" class="input mt-0.5 !py-1.5 text-sm" dir="ltr"></label>
        </div>
    </div>
</template>
<template id="announceTpl">@include('online-store-design-announce', ['a' => null, 'stateOf' => null])</template>

<script>
    (() => {
        const MAXB = {{ OnlineStore::MAX_BANNERS }}, MAXA = {{ OnlineStore::MAX_ANNOUNCEMENTS }};
        window.syncLists = () => {
            document.getElementById('addBanner').hidden = document.querySelectorAll('#banners [data-banner]').length >= MAXB;
            document.getElementById('addAnnounce').hidden = document.querySelectorAll('#announcements [data-announce-row]').length >= MAXA;
        };
        document.getElementById('addBanner').onclick = () => {
            const el = document.getElementById('bannerTpl').content.firstElementChild.cloneNode(true);
            el.querySelector('input[type=file]').addEventListener('change', e => {
                const f = e.target.files[0]; if (!f) return;
                const img = el.querySelector('img'); img.src = URL.createObjectURL(f); img.classList.remove('hidden'); img.nextElementSibling.classList.add('hidden');
                preview();
            });
            document.getElementById('banners').append(el); syncLists();
        };
        // معاينة صورة الجوال المختارة (TAS-3771)
        document.getElementById('banners').addEventListener('change', e => {
            if (!e.target.matches('[data-mobile-file]') || !e.target.files[0]) return;
            const box = e.target.closest('[data-banner-mobile]'), img = box.querySelector('[data-mobile-img]');
            img.src = URL.createObjectURL(e.target.files[0]); img.hidden = false;
            box.querySelector('[data-mobile-label]').textContent = box.dataset.changeLabel;
        });
        document.getElementById('addAnnounce').onclick = () => {
            document.getElementById('announcements').append(document.getElementById('announceTpl').content.firstElementChild.cloneNode(true)); syncLists();
        };
        // ألوان الشريط: «ألوان الهوية» تخفي اللونين، والعينة تتبع الاختيار
        document.getElementById('announcements').addEventListener('input', e => {
            const row = e.target.closest('[data-announce-row]'); if (!row) return;
            const brand = row.querySelector('[data-n="brand"]').checked, sample = row.querySelector('[data-an-sample]');
            row.querySelector('[data-an-colors]').hidden = brand; row.querySelector('[data-an-tone]').hidden = !brand;
            const accent = brand && row.querySelector('[data-n="tone"]').value === 'accent';
            sample.style.background = brand ? '' : row.querySelector('[data-n="bg"]').value;
            sample.style.color = brand ? '' : row.querySelector('[data-n="fg"]').value;
            sample.classList.toggle('bg-slate-900', brand && !accent); sample.classList.toggle('text-white', brand && !accent);
            sample.classList.toggle('bg-accent-600', accent); sample.classList.toggle('text-on-accent', accent);
            sample.textContent = row.querySelector('[data-n="text"]').value || sample.dataset.empty;
        });
        document.getElementById('announcements').addEventListener('click', e => {
            if (e.target.closest('[data-an-remove]')) { e.target.closest('[data-announce-row]').remove(); syncLists(); }
            const mv = e.target.closest('[data-an-move]'); if (!mv) return;
            const row = mv.closest('[data-announce-row]'), to = +mv.dataset.anMove < 0 ? row.previousElementSibling : row.nextElementSibling?.nextElementSibling;
            if (+mv.dataset.anMove < 0 && !to) return;
            row.parentNode.insertBefore(row, to || null);
        });
        syncLists();

        // معاينة البنر: عرض الشاشة الحقيقي (1280 لسطح المكتب و390 للجوال) مصغّرًا داخل الإطار
        const card = document.querySelector('[data-hero-settings]'), frame = card.querySelector('[data-hp-frame]'), pad = card.querySelector('[data-hp-pad]'),
            box = card.querySelector('[data-hp-box]'), img = card.querySelector('[data-hp-img]'), caption = card.querySelector('[data-hp-caption]');
        const PX = @json(collect(OnlineStore::HERO_HEIGHTS)->map(fn ($h) => ['mobile' => $h[0], 'desktop' => $h[1]]));
        const SCREEN = {desktop: {w: 1280, h: 800, pad: 32, ratio: 21 / 8}, mobile: {w: 390, h: 844, pad: 16, ratio: 16 / 9}};
        // «تلقائي» بنسبة الصورة نفسها (TAS-3765)، وقبل تحميلها النسبة الافتراضية للشاشة
        const ratioOf = s => img.naturalWidth && img.naturalHeight ? img.naturalWidth / img.naturalHeight : s.ratio;
        img.addEventListener('load', () => preview());
        const RADIUS = {none: 0, sm: 8, md: 16, lg: 24}, POS = {top: 'top', center: 'center', bottom: 'bottom'};
        const dark = () => document.documentElement.classList.contains('dark');
        let screen = 'desktop';
        const val = k => card.querySelector(`[data-hp="${k}"]`);
        function preview() {
            const first = document.querySelector('#banners [data-banner-img][src]:not([src=""])');
            if (first && img.src !== first.src) img.src = first.src;
            const s = SCREEN[screen], size = val(screen).value;
            frame.style.width = screen === 'mobile' ? '11rem' : '100%';
            const scale = frame.clientWidth / s.w;
            const w = s.w - (val('width').value === 'full' ? 0 : 2 * s.pad);
            const h = size === 'auto' ? w / ratioOf(s)
                : size === 'full' ? s.h - 64 - (screen === 'mobile' ? 64 : 0) : size === 'custom' ? +val(screen + '_px').value || 0 : PX[size][screen];
            const full = val('width').value === 'full';
            pad.style.padding = full ? `${8 * scale}px 0` : `${8 * scale}px ${s.pad * scale}px`;
            box.style.borderRadius = RADIUS[val('radius').value] * Math.max(scale, .5) + 'px';
            img.style.height = Math.max(h * scale, 8) + 'px';
            img.style.objectFit = val('fit').value;
            img.style.objectPosition = 'center ' + POS[val('position').value];
            img.style.background = val('fit').value === 'contain' ? (val('bg_auto').checked ? (dark() ? '#0f172a' : '#f1f5f9') : val('bg').value) : '';
            if (!img.getAttribute('src')) img.style.background = 'linear-gradient(135deg,#94a3b8,#334155)';
            card.querySelector('[data-hp-bg-row]').hidden = val('fit').value !== 'contain';
            val('bg').hidden = val('bg_auto').checked;
            card.querySelectorAll('[data-hp-px]').forEach(l => l.hidden = val(l.dataset.hpPx).value !== 'custom');
            // نقاط السلايدر وأسهمه (TAS-3771) في موضعها المختار
            const dots = val('dots').value, arrows = val('arrows').value;
            card.querySelectorAll('[data-hp-dots-over]').forEach(e => e.hidden = dots !== 'over');
            card.querySelectorAll('[data-hp-dots-below]').forEach(e => e.hidden = dots !== 'below');
            card.querySelectorAll('[data-hp-arrows-over]').forEach(e => e.hidden = arrows !== 'over');
            card.querySelectorAll('[data-hp-arrows-below]').forEach(e => e.hidden = arrows !== 'below');
            card.querySelector('[data-hp-below]').hidden = dots !== 'below' && arrows !== 'below';
            caption.textContent = `${s.w} × ${Math.round(h)} px` + (size === 'auto' ? ' · ' + @js(__('تلقائي')) : '');
            // تنبيه القص: إطار ثابت يملؤه البنر بنسبة تختلف عن صورته بأكثر من 8%
            card.querySelector('[data-hp-crop-warn]').hidden = !(img.naturalWidth && size !== 'auto' && val('fit').value === 'cover' && h > 0 && Math.abs((w / h) / ratioOf(s) - 1) > .08);
        }
        card.addEventListener('input', preview); card.addEventListener('change', preview);
        card.querySelectorAll('[data-hp-screen]').forEach(b => b.addEventListener('click', () => {
            screen = b.dataset.hpScreen; card.querySelectorAll('[data-hp-screen]').forEach(x => x.setAttribute('aria-pressed', x === b ? 'true' : 'false')); preview();
        }));
        addEventListener('resize', preview);
        new ResizeObserver(preview).observe(card);
        preview();
    })();
</script>
