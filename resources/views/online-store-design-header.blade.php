{{-- رأس المتجر (TAS-2923): الخلفية ولون النص في الوضعين الفاتح والداكن، وحجم الشعار وموضعه (TAS-2976)، واسم العلامة بجواره بنصه وحجمه (#75)، مع معاينة فورية --}}
@php
    $L = \App\Services\StoreLook::class;
    $hd = $design['header'];
    $hLogo = $store->establishment->logoUrl();
@endphp
<section class="card" data-header-card>
    <input type="hidden" name="header_form" value="1">
    <h2 class="text-base font-bold">{{ __('ألوان الرأس والشعار') }}</h2>
    <p class="mt-1 text-xs text-slate-500">{{ __('بلا لون مخصص يتبع الرأس «الألوان والخط». لون النص يُحسب تلقائيًا ليبقى مقروءًا إن لم تختره.') }}</p>
    <div class="mt-3 grid gap-2 sm:grid-cols-2" aria-hidden="true">
        @foreach (['light' => __('الوضع الفاتح'), 'dark' => __('الوضع الداكن')] as $mode => $modeLabel)
            <div>
                <p class="mb-1 text-xs font-medium text-slate-500">{{ $modeLabel }}</p>
                <div @class(['flex items-center gap-2 overflow-hidden rounded-xl border px-3', 'border-slate-200 bg-white text-slate-800' => $mode === 'light', 'border-slate-700 bg-slate-900 text-slate-100' => $mode === 'dark']) data-hd-pv="{{ $mode }}">
                    <span class="flex shrink-0 flex-col gap-0.5 opacity-70" data-hd-menu><span class="h-0.5 w-4 rounded bg-current"></span><span class="h-0.5 w-4 rounded bg-current"></span><span class="h-0.5 w-4 rounded bg-current"></span></span>
                    <span class="flex min-w-0 items-center gap-2" data-hd-brand>
                        @if ($hLogo)<img src="{{ $hLogo }}" alt="" class="w-auto object-contain" data-hd-logo>@endif
                        <span class="truncate font-extrabold" data-hd-name data-default="{{ $store->establishment->displayBrand('ar') }}">{{ \App\Services\StoreLook::brandName($hd, $store->title()) }}</span>
                    </span>
                    <span class="flex gap-2 opacity-70" data-hd-icons><span class="size-4 rounded-full border-2 border-current"></span><span class="size-4 rounded border-2 border-current"></span></span>
                </div>
            </div>
        @endforeach
    </div>
    <div class="mt-3 grid gap-x-6 gap-y-1 sm:grid-cols-2">
        <div class="space-y-1">
            @include('online-store-color-field', ['base' => 'header', 'key' => 'bg', 'value' => $hd['bg'], 'label' => __('الخلفية (فاتح)'), 'default' => '#ffffff'])
            @include('online-store-color-field', ['base' => 'header', 'key' => 'fg', 'value' => $hd['fg'], 'label' => __('النص (فاتح)'), 'default' => '#111111'])
        </div>
        <div class="space-y-1">
            @include('online-store-color-field', ['base' => 'header', 'key' => 'bg_dark', 'value' => $hd['bg_dark'], 'label' => __('الخلفية (داكن)'), 'default' => '#111111'])
            @include('online-store-color-field', ['base' => 'header', 'key' => 'fg_dark', 'value' => $hd['fg_dark'], 'label' => __('النص (داكن)'), 'default' => '#ffffff'])
        </div>
        <fieldset class="mt-2">
            <legend class="label">{{ __('حجم الشعار') }}</legend>
            <div class="flex flex-wrap gap-2">@foreach ($L::LOGO_SIZES as $v => $l)<label class="chip"><input type="radio" name="header[logo]" value="{{ $v }}" class="sr-only" @checked($hd['logo'] === $v) data-hd-size>{{ __($l) }}</label>@endforeach</div>
        </fieldset>
        <fieldset class="mt-2">
            <legend class="label">{{ __('لون الشعار') }}</legend>
            <div class="flex flex-wrap gap-2">@foreach ($L::LOGO_TONES as $v => $l)<label class="chip"><input type="radio" name="header[logo_tone]" value="{{ $v }}" class="sr-only" @checked($hd['logo_tone'] === $v) data-hd-tone>{{ __($l) }}</label>@endforeach</div>
            <p class="mt-1 text-xs text-slate-500">{{ __('التلقائي يعكس الشعار أبيض فوق الرأس الداكن وأسود فوق الفاتح إن لم يظهر بلونه.') }}</p>
        </fieldset>
        <fieldset class="mt-2 sm:col-span-2">
            <legend class="label">{{ __('موضع الشعار') }}</legend>
            <div class="flex flex-wrap gap-2">@foreach ($L::LOGO_PLACES as $v => $l)<label class="chip"><input type="radio" name="header[logo_at]" value="{{ $v }}" class="sr-only" @checked($hd['logo_at'] === $v) data-hd-at>{{ __($l) }}</label>@endforeach</div>
            <p class="mt-1 text-xs text-slate-500">{{ __('البداية يمين الصفحة العربية ويسار الإنجليزية. في الوسط يبقى زر القائمة في جانب والأيقونات في الجانب الآخر.') }}</p>
        </fieldset>
        <fieldset class="mt-2">
            <legend class="label">{{ __('حجم الاسم') }}</legend>
            <div class="flex flex-wrap gap-2">@foreach ($L::NAME_SIZES as $v => $l)<label class="chip"><input type="radio" name="header[name_size]" value="{{ $v }}" class="sr-only" @checked($hd['name_size'] === $v) data-hd-name-size>{{ __($l) }}</label>@endforeach</div>
        </fieldset>
    </div>
    {{-- اسم العلامة بجوار الشعار (#75): على هذا الجهاز كله، ونص مختصر لكل لغة حين يطول الاسم --}}
    <div class="mt-4 space-y-3 border-t border-slate-200 pt-4 dark:border-slate-800">
        <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="header[name]" value="1" @checked($hd['name']) data-hd-name-on> {{ __('اسم العلامة بجوار الشعار') }}</label>
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <label class="label" for="hd-name-ar">{{ __('الاسم بالعربية') }}</label>
                <input id="hd-name-ar" name="header[name_text]" value="{{ $hd['name_text'] }}" maxlength="{{ $L::NAME_MAX }}" class="input" dir="rtl" placeholder="{{ $store->establishment->displayBrand('ar') }}" data-hd-name-text>
            </div>
            <div>
                <label class="label" for="hd-name-en">{{ __('الاسم بالإنجليزية') }}</label>
                <input id="hd-name-en" name="header[name_text_en]" value="{{ $hd['name_text_en'] }}" maxlength="{{ $L::NAME_MAX }}" class="input" dir="ltr" placeholder="{{ $store->establishment->displayBrand('en') }}">
            </div>
        </div>
        <p class="text-xs text-slate-500">{{ __('اتركهما فارغين ليظهر اسم العلامة بلغة الصفحة. اكتب اسمًا مختصرًا إن كان الاسم طويلًا على شاشة الجوال.') }}</p>
    </div>
    {{-- أزرار الرأس (#81): البحث، وزر العميل بعد دخوله --}}
    <div class="mt-4 grid gap-3 border-t border-slate-200 pt-4 sm:grid-cols-2 dark:border-slate-800">
        <label class="flex items-center gap-2 text-sm font-medium sm:col-span-2"><input type="checkbox" name="header[search]" value="1" @checked($hd['search'])> {{ __('زر البحث في الرأس') }}</label>
        <fieldset>
            <legend class="label">{{ __('زر العميل بعد الدخول') }}</legend>
            <div class="flex flex-wrap gap-2">@foreach ($L::ACCOUNT_STYLES as $v => $l)<label class="chip"><input type="radio" name="header[account]" value="{{ $v }}" class="sr-only" @checked($hd['account'] === $v)>{{ __($l) }}</label>@endforeach</div>
        </fieldset>
        <fieldset>
            <legend class="label">{{ __('لون دائرة الحرف') }}</legend>
            <div class="flex flex-wrap gap-2">@foreach ($L::ACCOUNT_TONES as $v => $l)<label class="chip"><input type="radio" name="header[account_tone]" value="{{ $v }}" class="sr-only" @checked($hd['account_tone'] === $v)>{{ __($l) }}</label>@endforeach</div>
        </fieldset>
    </div>
</section>
<script>
    (() => {
        const card = document.querySelector('[data-header-card]'); if (!card) return;
        const PX = @js(collect($L::LOGO_PX)->map(fn ($p) => [$p[0], $p[1], $p[2]])), NAME = {sm: 13, md: 16, lg: 19, xl: 22};
        const col = k => { const on = card.querySelector(`[name="header[${k}_on]"]`); return on.checked ? card.querySelector(`[name="header[${k}]"]`).value : null; };
        // لون نص مقروء فوق خلفية: أسود أو أبيض بحسب السطوع
        const onColor = hex => { const n = parseInt(hex.slice(1), 16), l = (0.299 * (n >> 16) + 0.587 * (n >> 8 & 255) + 0.114 * (n & 255)) / 255; return l > 0.6 ? '#111111' : '#ffffff'; };
        const draw = () => {
            const size = PX[card.querySelector('[data-hd-size]:checked')?.value || 'md'];
            [['light', 'bg', 'fg'], ['dark', 'bg_dark', 'fg_dark']].forEach(([m, b, f]) => {
                const box = card.querySelector(`[data-hd-pv="${m}"]`), bg = col(b), fg = col(f) || (bg ? onColor(bg) : null);
                box.style.backgroundColor = bg || ''; box.style.color = fg || ''; box.style.height = (size[2] * 0.75) + 'px';
                const logo = box.querySelector('[data-hd-logo]'); if (logo) { logo.style.height = (size[0] * 0.75) + 'px'; logo.style.maxWidth = (size[1] * 0.75) + 'px'; }
                // موضع الشعار: الوسط بجانبين متساويين، والنهاية بعد الأيقونات
                const at = card.querySelector('[data-hd-at]:checked')?.value || 'start', menu = box.querySelector('[data-hd-menu]'), icons = box.querySelector('[data-hd-icons]'), brand = box.querySelector('[data-hd-brand]');
                menu.style.flex = icons.style.flex = at === 'center' ? '1 1 0' : '';
                icons.style.justifyContent = at === 'center' ? 'flex-end' : '';
                icons.style.marginInlineStart = at === 'start' ? 'auto' : '';
                brand.style.order = at === 'end' ? '1' : ''; brand.style.marginInlineStart = at === 'end' ? 'auto' : '';
                const name = box.querySelector('[data-hd-name]');
                name.hidden = !card.querySelector('[data-hd-name-on]').checked;
                name.textContent = card.querySelector('[data-hd-name-text]').value.trim() || name.dataset.default;
                name.style.fontSize = NAME[card.querySelector('[data-hd-name-size]:checked')?.value || 'md'] + 'px';
            });
        };
        card.addEventListener('input', draw); card.addEventListener('change', draw); draw();
    })();
</script>
