{{-- الشاشة الافتتاحية (TAS-3838): تشغيل، والشعار (شعار المتجر أو صورة خاصة) ومقاسه، واللون، وعبارة، والمدة، والتكرار، وزر «تخطي»، مع معاينة فورية --}}
@php
    $L = \App\Services\StoreLook::class;
    $sp = $design['splash'];
    $spImg = $sp['image'] ? $store->bannerUrl($sp['image']) : null;
    $spLogo = $spImg ?? ($store->establishment->logoFill()['url'] ?? $store->establishment->logoUrl());
    $spBg = $L::splashColor($design, $store->establishment);
@endphp
<section class="card" data-splash-card>
    <input type="hidden" name="splash_form" value="1">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-base font-bold">{{ __('الشاشة الافتتاحية') }}</h2>
        <label class="flex items-center gap-2 text-sm font-medium"><input type="hidden" name="splash[on]" value="0"><input type="checkbox" name="splash[on]" value="1" @checked($sp['on']) data-sp="on"> {{ __('تظهر عند فتح المتجر') }}</label>
    </div>
    <p class="mt-1 text-xs text-slate-500">{{ __('شاشة كاملة بلون هويتك وشعارك تظهر للزائر عند فتح المتجر، ثم تختفي وحدها بعد المدة التي تختارها. وإعدادها واحد للجوال وسطح المكتب.') }}</p>

    {{-- معاينة فورية --}}
    <div class="mt-3 rounded-xl bg-slate-100 p-3 dark:bg-slate-800/60">
        <div class="relative grid aspect-[16/9] place-items-center overflow-hidden rounded-2xl sm:aspect-[21/9]" style="background:{{ $spBg }};color:{{ \App\Support\CustomTheme::onColor($spBg) }}" data-sp-box data-brand="{{ $L::splashColor(['splash' => ['bg' => null]] + $design, $store->establishment) }}">
            <span class="absolute end-3 top-3 rounded-full px-3 py-1 text-xs font-semibold" style="background:color-mix(in srgb,currentColor 18%,transparent)" data-sp-skip @if (! $sp['skip']) hidden @endif>{{ __('تخطي') }}</span>
            <div class="flex flex-col items-center gap-2 p-4 text-center">
                @if ($spLogo)
                    <img src="{{ $spLogo }}" alt="" class="object-contain" style="width:{{ $L::SPLASH_PX[$sp['size']] / 2 }}px;max-height:7rem" data-sp-logo>
                @else
                    <span class="text-2xl font-extrabold">{{ $store->title() }}</span>
                @endif
                <span class="text-xs opacity-85" data-sp-text>{{ $sp['text'] }}</span>
            </div>
        </div>
        @if ($sp['on'])
            <a href="{{ $store->url() }}?splash=1" target="_blank" rel="noopener" class="mt-2 inline-flex text-xs font-semibold underline underline-offset-2" data-sp-preview>{{ __('شاهدها في المتجر') }}</a>
        @endif
    </div>

    <div class="mt-4 grid gap-3 sm:grid-cols-2">
        <div>
            <span class="label">{{ __('الشعار') }}</span>
            <div class="flex flex-wrap items-center gap-2">
                <label class="btn btn-ghost !py-1.5 text-sm">{{ $spImg ? __('تغيير الصورة') : __('صورة خاصة') }}<input type="file" name="splash[file]" accept="image/jpeg,image/png,image/webp" class="sr-only" data-sp="file"></label>
                @if ($spImg)<label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="splash[remove_image]" value="1"> {{ __('حذف الصورة') }}</label>@endif
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ __('بلا صورة خاصة يظهر شعار المتجر. الأنسب صورة PNG بخلفية شفافة.') }}</p>
        </div>
        <fieldset>
            <legend class="label">{{ __('مقاس الشعار') }}</legend>
            <div class="flex flex-wrap gap-2">@foreach ($L::SPLASH_SIZES as $v => $l)<label class="chip"><input type="radio" name="splash[size]" value="{{ $v }}" class="sr-only" @checked($sp['size'] === $v) data-sp="size" data-px="{{ $L::SPLASH_PX[$v] }}">{{ __($l) }}</label>@endforeach</div>
        </fieldset>
        <div>
            <label class="label" for="splash-text">{{ __('عبارة تحت الشعار') }}</label>
            <input id="splash-text" name="splash[text]" value="{{ $sp['text'] }}" maxlength="60" class="input" placeholder="{{ __('اختياري') }}" data-sp="text">
        </div>
        <div>
            <label class="label" for="splash-text-en">{{ __('عبارة تحت الشعار') }} ({{ __('بالإنجليزية') }})</label>
            <input id="splash-text-en" name="splash[text_en]" value="{{ $sp['text_en'] }}" maxlength="60" class="input" dir="ltr" placeholder="{{ __('اختياري') }}">
        </div>
        <div>
            <label class="label" for="splash-seconds">{{ __('مدة الظهور') }}</label>
            <select id="splash-seconds" name="splash[seconds]" class="input">@foreach ($L::SPLASH_SECONDS as $s)<option value="{{ $s }}" @selected($sp['seconds'] === $s)>{{ [1 => __('ثانية واحدة'), 2 => __('ثانيتان')][$s] ?? __(':n ثوانٍ', ['n' => $s]) }}</option>@endforeach</select>
        </div>
        <div>
            <label class="label" for="splash-every">{{ __('تظهر للزائر') }}</label>
            <select id="splash-every" name="splash[every]" class="input">@foreach ($L::SPLASH_EVERY as $k => $v)<option value="{{ $k }}" @selected($sp['every'] === $k)>{{ __($v) }}</option>@endforeach</select>
        </div>
        <div class="space-y-1">
            @include('online-store-color-field', ['base' => 'splash', 'key' => 'bg', 'value' => $sp['bg'], 'label' => __('لون الخلفية'), 'default' => $spBg, 'auto' => __('لون المتجر')])
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="splash[skip]" value="0"><input type="checkbox" name="splash[skip]" value="1" @checked($sp['skip']) data-sp="skip"> {{ __('زر «تخطي»') }}</label>
    </div>
</section>
<script>
    (() => {
        const card = document.querySelector('[data-splash-card]');
        const box = card.querySelector('[data-sp-box]');
        const logo = card.querySelector('[data-sp-logo]');
        const on = (hex) => { const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255).map((c) => c <= .03928 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4); return .2126 * r + .7152 * g + .0722 * b > .45 ? '#09090b' : '#ffffff'; };
        const paint = () => {
            const field = card.querySelector('[data-color-field]');
            const custom = field.querySelector('[data-color-on]').checked;
            const bg = custom ? field.querySelector('[data-color-input]').value : box.dataset.brand;
            box.style.background = bg;
            box.style.color = on(bg);
            card.querySelector('[data-sp-text]').textContent = card.querySelector('[data-sp="text"]').value;
            card.querySelector('[data-sp-skip]').hidden = !card.querySelector('[data-sp="skip"]').checked;
            const size = card.querySelector('[data-sp="size"]:checked');
            if (logo && size) logo.style.width = (size.dataset.px / 2) + 'px';
        };
        card.addEventListener('input', paint);
        card.addEventListener('change', (e) => {
            if (e.target.matches('[data-sp="file"]') && e.target.files[0] && logo) logo.src = URL.createObjectURL(e.target.files[0]);
            paint();
        });
    })();
</script>
