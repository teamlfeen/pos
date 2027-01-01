{{-- تصميم بوابة النادي (TAS-3619): مظهر صفحة الزائر لكل نادٍ كالمتجر الإلكتروني. الإعدادات في أقسام، والمعاينة هي البوابة نفسها
     (تُعاد بعد كل حفظ)، بعرض الجوال أو الكمبيوتر --}}
@php
    $t = $look['theme'];
    $img = fn (?string $path) => $path && $portalStore ? \App\Support\StoreDomain::route('store.page-image', [$portalStore->slug, basename($path)]) : null;
    $icons = \App\Services\GymMemberships::FEATURE_ICONS;
    $swatches = ['#e11d48', '#dc2626', '#ea580c', '#d97706', '#16a34a', '#0d9488', '#2563eb', '#7c3aed', '#db2777', '#0f172a'];
    $features = array_pad($look['features'], 6, []);
    $suggest = [['dumbbell', 'أجهزة حديثة', 'أحدث أجهزة القوة والكارديو لكل المستويات.'], ['coach', 'مدربون معتمدون', 'برامج تدريب شخصية تناسب هدفك.'], ['classes', 'حصص جماعية', 'حصص يومية بإشراف مدربين محترفين.'],
        ['clock', 'ساعات ممتدة', 'تمرّن في الوقت الذي يناسبك.'], ['phone', 'دخول من الجوال', 'رمز دخول يتجدد في بوابتك، بلا بطاقة.'], ['shield', 'خصوصية وأمان', 'بيئة نظيفة وآمنة ومراقبة.']];
@endphp
<x-layouts.app :title="__('تصميم البوابة')">
    @if ($portalUrl)
        <x-slot:actions><a href="{{ $portalUrl }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('فتح البوابة') }}</a></x-slot:actions>
    @endif
    @include('gym._nav')

    <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_26rem] 2xl:grid-cols-[minmax(0,1fr)_32rem]">
        <div class="space-y-4">
            {{-- المظهر --}}
            <form method="POST" action="{{ route('gym.portal.theme') }}" class="card space-y-5" data-gp-theme>
                @csrf @method('PUT')
                <div>
                    <h2 class="font-bold">{{ __('المظهر') }}</h2>
                    <p class="mt-0.5 text-sm text-slate-500">{{ __('لون النادي يظهر في الأزرار والشارات والكلمة المميزة. وبلا لون تبقى البوابة بالأبيض والأسود.') }}</p>
                </div>
                <div>
                    <span class="label">{{ __('لون النادي') }}</span>
                    <div class="flex flex-wrap items-center gap-2">
                        @foreach ($swatches as $c)
                            <button type="button" class="size-9 rounded-full ring-offset-2 ring-offset-white focus:outline-none dark:ring-offset-slate-900" style="background:{{ $c }}" data-swatch="{{ $c }}" aria-label="{{ $c }}"></button>
                        @endforeach
                        <input type="color" name="accent" value="{{ $t['accent'] ?? '#e11d48' }}" class="h-9 w-14 cursor-pointer rounded-lg border border-slate-200 bg-transparent dark:border-slate-700" aria-label="{{ __('لون مخصص') }}" data-accent>
                        <label class="ms-2 flex items-center gap-2 text-sm"><input type="checkbox" name="no_accent" value="1" @checked(! $t['accent']) data-no-accent> {{ __('بلا لون (أبيض وأسود)') }}</label>
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><label class="label" for="gp-mode">{{ __('الوضع') }}</label>
                        <select id="gp-mode" name="mode" class="input" required>@foreach (\App\Services\GymMemberships::MODES as $k => $v)<option value="{{ $k }}" @selected($t['mode'] === $k)>{{ __($v) }}</option>@endforeach</select></div>
                    <div><label class="label" for="gp-font">{{ __('الخط') }}</label>
                        <select id="gp-font" name="font" class="input"><option value="">{{ __('خط النظام') }}</option>@foreach (\App\Support\CustomTheme::FONTS as $k => [$name])<option value="{{ $k }}" @selected($t['font'] === $k)>{{ __($name) }}</option>@endforeach</select></div>
                    <div><span class="label">{{ __('الزوايا') }}</span>
                        <div class="flex gap-1.5">@foreach (\App\Services\GymMemberships::RADII as $k => [$name])<label class="chip cursor-pointer"><input type="radio" name="radius" value="{{ $k }}" class="sr-only" required @checked($t['radius'] === $k)>{{ __($name) }}</label>@endforeach</div></div>
                    <div><span class="label">{{ __('الغلاف') }}</span>
                        <div class="flex gap-1.5">
                            <label class="chip cursor-pointer"><input type="radio" name="hero" value="full" class="sr-only" required @checked($t['hero'] === 'full')>{{ __('بعرض الشاشة') }}</label>
                            <label class="chip cursor-pointer"><input type="radio" name="hero" value="card" class="sr-only" required @checked($t['hero'] === 'card')>{{ __('بطاقة') }}</label>
                        </div></div>
                </div>
                <div>
                    <span class="label">{{ __('أقسام الصفحة وترتيبها') }}</span>
                    <p class="-mt-1 mb-2 text-xs text-slate-500">{{ __('بعد الغلاف مباشرة. أخفِ ما لا تحتاجه، ورتّب الباقي بالسهمين.') }}</p>
                    <ol class="divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-700" data-sections>
                        @foreach ($look['sections'] as $k)
                            <li class="flex items-center gap-3 px-3 py-2" data-sec>
                                <input type="hidden" name="sections[]" value="{{ $k }}">
                                <label class="flex min-w-0 flex-1 items-center gap-2 text-sm"><input type="checkbox" name="shown[]" value="{{ $k }}" @checked(! in_array($k, $look['hidden'], true))> {{ __(\App\Services\GymMemberships::SECTIONS[$k]) }}</label>
                                <button type="button" class="icon-btn !size-8" data-up aria-label="{{ __('أعلى') }}"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 15 6-6 6 6"/></svg></button>
                                <button type="button" class="icon-btn !size-8" data-down aria-label="{{ __('أسفل') }}"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg></button>
                            </li>
                        @endforeach
                    </ol>
                </div>
                <button class="btn btn-primary">{{ __('حفظ المظهر') }}</button>
            </form>

            {{-- الغلاف والعبارة --}}
            <form method="POST" action="{{ route('gym.portal') }}" enctype="multipart/form-data" class="card space-y-4" data-gp-hero>
                @csrf
                <div>
                    <h2 class="font-bold">{{ __('الغلاف والعبارة') }}</h2>
                    <p class="mt-0.5 text-sm text-slate-500">{{ __('صورة أفقية واضحة للصالة أو المتدربين (1600×900 أو أكبر). تظهر عليها العبارة بخط أبيض فوق تظليل داكن.') }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-4">
                    @if ($src = $img($look['cover']))<img src="{{ $src }}" alt="" class="h-20 w-36 rounded-xl object-cover">@endif
                    <div class="min-w-0 flex-1"><label class="label" for="gl-cover">{{ __('صورة الغلاف') }}</label><input id="gl-cover" name="cover" type="file" accept="image/jpeg,image/png,image/webp" class="input">
                        @if ($look['cover'])<label class="mt-1.5 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_cover" value="1"> {{ __('حذف الصورة الحالية') }}</label>@endif</div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><label class="label" for="gl-h">{{ __('العبارة الرئيسية') }}</label><input id="gl-h" name="headline" value="{{ $look['headline'] }}" class="input" maxlength="80" placeholder="{{ __('ابدأ رحلتك اليوم') }}"></div>
                    <div><label class="label" for="gl-hen">{{ __('العبارة الرئيسية بالإنجليزية') }}</label><input id="gl-hen" name="headline_en" value="{{ $look['headline_en'] }}" class="input" dir="ltr" maxlength="80" placeholder="Start your journey today"></div>
                    <div><label class="label" for="gl-m">{{ __('الكلمة الملونة') }}</label><input id="gl-m" name="mark" value="{{ $look['mark'] }}" class="input" maxlength="40" placeholder="{{ __('اليوم') }}">
                        <p class="mt-1 text-xs text-slate-500">{{ __('جزء من العبارة يظهر بلون النادي.') }}</p></div>
                    <div><label class="label" for="gl-men">{{ __('الكلمة الملونة بالإنجليزية') }}</label><input id="gl-men" name="mark_en" value="{{ $look['mark_en'] }}" class="input" dir="ltr" maxlength="40" placeholder="today"></div>
                    <div><label class="label" for="gl-s">{{ __('العبارة الفرعية') }}</label><textarea id="gl-s" name="subline" rows="2" class="input" maxlength="200">{{ $look['subline'] }}</textarea></div>
                    <div><label class="label" for="gl-sen">{{ __('العبارة الفرعية بالإنجليزية') }}</label><textarea id="gl-sen" name="subline_en" rows="2" class="input" dir="ltr" maxlength="200">{{ $look['subline_en'] }}</textarea></div>
                </div>
                <button class="btn btn-primary">{{ __('حفظ الغلاف') }}</button>
            </form>

            {{-- نقاط التميز --}}
            <form method="POST" action="{{ route('gym.portal.features') }}" class="card space-y-4" data-gp-features>
                @csrf @method('PUT')
                <div>
                    <h2 class="font-bold">{{ __('نقاط التميز') }}</h2>
                    <p class="mt-0.5 text-sm text-slate-500">{{ __('حتى ست نقاط تظهر في قسم «لماذا نحن؟». النقطة بلا عنوان لا تظهر.') }}</p>
                </div>
                <div class="grid gap-3 lg:grid-cols-2">
                    @foreach ($features as $i => $f)
                        <fieldset class="grid grid-cols-[auto_1fr] gap-2 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                            <select name="features[{{ $i }}][icon]" class="input !w-auto" aria-label="{{ __('الأيقونة') }}">@foreach ($icons as $k => [$name])<option value="{{ $k }}" @selected(($f['icon'] ?? $suggest[$i][0]) === $k)>{{ __($name) }}</option>@endforeach</select>
                            <input name="features[{{ $i }}][title]" value="{{ $f['title'] ?? '' }}" class="input" maxlength="60" placeholder="{{ __($suggest[$i][1]) }}" aria-label="{{ __('العنوان') }}">
                            <input name="features[{{ $i }}][text]" value="{{ $f['text'] ?? '' }}" class="input col-span-2" maxlength="160" placeholder="{{ __($suggest[$i][2]) }}" aria-label="{{ __('الوصف') }}">
                            <input name="features[{{ $i }}][title_en]" value="{{ $f['title_en'] ?? '' }}" class="input" dir="ltr" maxlength="60" placeholder="Title" aria-label="{{ __('العنوان بالإنجليزية') }}">
                            <input name="features[{{ $i }}][text_en]" value="{{ $f['text_en'] ?? '' }}" class="input" dir="ltr" maxlength="160" placeholder="Description" aria-label="{{ __('الوصف بالإنجليزية') }}">
                        </fieldset>
                    @endforeach
                </div>
                <button class="btn btn-primary">{{ __('حفظ نقاط التميز') }}</button>
            </form>

            {{-- الفئات --}}
            @if ($categories->isNotEmpty())
                <div class="card space-y-3" data-gp-cats>
                    <div>
                        <h2 class="font-bold">{{ __('الفئات') }}</h2>
                        <p class="mt-0.5 text-sm text-slate-500">{{ __('صورة عمودية أو مربعة تعبّر عن الفئة (900×1100 مثلًا)، وعبارتها وشارتها.') }}</p>
                    </div>
                    @foreach ($categories as $category => $categoryName)
                        @php $meta = (array) ($look['categories'][$category] ?? []); @endphp
                        <form method="POST" action="{{ route('gym.portal.category') }}" enctype="multipart/form-data" class="grid items-end gap-3 rounded-xl border border-slate-200 p-3 sm:grid-cols-[4rem_1fr_1fr_10rem_auto] dark:border-slate-700">
                            @csrf <input type="hidden" name="category" value="{{ $category }}">
                            <label class="relative grid size-16 cursor-pointer place-items-center overflow-hidden rounded-xl bg-slate-100 dark:bg-slate-800" title="{{ __('صورة الفئة') }}">
                                @if ($src = $img($meta['image'] ?? null))<img src="{{ $src }}" alt="" class="h-full w-full object-cover">@else<svg class="size-6 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="m21 16-5-5-9 8"/></svg>@endif
                                <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="sr-only">
                            </label>
                            <div><label class="label">{{ $categoryName }}</label><input name="tagline" value="{{ $meta['tagline'] ?? '' }}" class="input" maxlength="120" placeholder="{{ __('العبارة') }}"></div>
                            <div><input name="tagline_en" value="{{ $meta['tagline_en'] ?? '' }}" class="input" dir="ltr" maxlength="120" placeholder="Tagline" aria-label="{{ __('العبارة بالإنجليزية') }}"></div>
                            <select name="audience" class="input" aria-label="{{ __('شارة الفئة') }}"><option value="">{{ __('بلا شارة') }}</option>@foreach (\App\Services\GymMemberships::AUDIENCES as $k => $v)<option value="{{ $k }}" @selected(($meta['audience'] ?? null) === $k)>{{ __($v) }}</option>@endforeach</select>
                            <button class="btn btn-ghost border border-slate-200 dark:border-slate-700">{{ __('حفظ') }}</button>
                        </form>
                    @endforeach
                </div>
            @endif

            {{-- المرافق --}}
            <div class="card space-y-4" data-gp-gallery>
                <div>
                    <h2 class="font-bold">{{ __('صور المرافق') }}</h2>
                    <p class="mt-0.5 text-sm text-slate-500">{{ __('حتى ثماني صور للصالة والأجهزة والمسبح وغيرها. الأولى تظهر كبيرة.') }}</p>
                </div>
                @if ($look['gallery'])
                    <div class="grid grid-cols-3 gap-2 sm:grid-cols-4">
                        @foreach ($look['gallery'] as $i => $g)
                            <form method="POST" action="{{ route('gym.portal.gallery.remove', $i) }}" class="group relative">
                                @csrf @method('DELETE')
                                <img src="{{ $img($g) }}" alt="" class="aspect-[4/3] w-full rounded-xl object-cover">
                                <button class="absolute end-1.5 top-1.5 grid size-7 place-items-center rounded-full bg-black/70 text-white" aria-label="{{ __('حذف الصورة') }}"><svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
                            </form>
                        @endforeach
                    </div>
                @endif
                @if (count($look['gallery']) < 8)
                    <form method="POST" action="{{ route('gym.portal.gallery') }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
                        @csrf
                        <input name="images[]" type="file" multiple accept="image/jpeg,image/png,image/webp" class="input min-w-0 flex-1" required>
                        <button class="btn btn-primary">{{ __('إضافة الصور') }}</button>
                    </form>
                @endif
            </div>
        </div>

        {{-- المعاينة: البوابة نفسها كما يراها الزائر --}}
        <div class="xl:sticky xl:top-20 xl:h-[calc(100vh-6rem)]">
            <div class="card flex h-full flex-col !p-0">
                <div class="flex items-center gap-2 border-b border-slate-200 px-4 py-2.5 dark:border-slate-800">
                    <span class="font-bold">{{ __('المعاينة') }}</span>
                    <div class="ms-auto flex gap-1">
                        <button type="button" class="chip chip-on" data-pv="390">{{ __('جوال') }}</button>
                        <button type="button" class="chip" data-pv="1280">{{ __('كمبيوتر') }}</button>
                    </div>
                </div>
                @if ($portalUrl)
                    <div class="relative min-h-[40rem] flex-1 overflow-hidden bg-slate-100 dark:bg-slate-950" data-pv-box>
                        <iframe src="{{ $portalUrl }}" title="{{ __('المعاينة') }}" class="absolute left-1/2 top-0 origin-top border-0 bg-white" style="width:390px;height:100%;transform:translateX(-50%)" data-pv-frame></iframe>
                    </div>
                @else
                    <p class="p-6 text-sm text-slate-500">{{ __('فعّل البيع من البوابة في «الباقات والإعدادات» لتظهر المعاينة.') }}</p>
                @endif
            </div>
        </div>
    </div>

    <script>
        (() => {
            const f = document.querySelector('[data-gp-theme]'), accent = f.querySelector('[data-accent]'), none = f.querySelector('[data-no-accent]');
            const ring = () => f.querySelectorAll('[data-swatch]').forEach((b) => b.classList.toggle('ring-2', !none.checked && b.dataset.swatch === accent.value.toLowerCase()));
            f.querySelectorAll('[data-swatch]').forEach((b) => b.addEventListener('click', () => { accent.value = b.dataset.swatch; none.checked = false; ring(); }));
            accent.addEventListener('input', () => { none.checked = false; ring(); });
            none.addEventListener('change', ring);
            ring();
            // ترتيب الأقسام بالسهمين
            f.querySelectorAll('[data-sec]').forEach((li) => {
                li.querySelector('[data-up]').addEventListener('click', () => li.previousElementSibling && li.parentNode.insertBefore(li, li.previousElementSibling));
                li.querySelector('[data-down]').addEventListener('click', () => li.nextElementSibling && li.parentNode.insertBefore(li.nextElementSibling, li));
            });
            // صورة الفئة تُرفع فور اختيارها
            document.querySelectorAll('[data-gp-cats] input[type=file]').forEach((i) => i.addEventListener('change', () => i.form.requestSubmit()));
            // المعاينة بعرض الجوال أو الكمبيوتر، مصغّرة لتسع العمود
            const box = document.querySelector('[data-pv-box]'), frame = document.querySelector('[data-pv-frame]');
            if (!frame) return;
            let w = 390;
            const fit = () => { const s = Math.min(1, box.clientWidth / w); frame.style.width = w + 'px'; frame.style.height = (box.clientHeight / s) + 'px'; frame.style.transform = `translateX(-50%) scale(${s})`; };
            document.querySelectorAll('[data-pv]').forEach((b) => b.addEventListener('click', () => {
                w = +b.dataset.pv;
                document.querySelectorAll('[data-pv]').forEach((x) => x.classList.toggle('chip-on', x === b));
                fit();
            }));
            new ResizeObserver(fit).observe(box);
        })();
    </script>
</x-layouts.app>
