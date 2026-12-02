{{-- رأس المتجر (TAS-2923): الخلفية ولون النص في الوضعين الفاتح والداكن، وحجم الشعار، وإظهار الاسم بجواره، مع معاينة فورية --}}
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
                    @if ($hLogo)<img src="{{ $hLogo }}" alt="" class="w-auto object-contain" data-hd-logo>@endif
                    <span class="truncate font-extrabold" data-hd-name>{{ $store->title() }}</span>
                    <span class="ms-auto flex gap-2 opacity-70"><span class="size-4 rounded-full border-2 border-current"></span><span class="size-4 rounded border-2 border-current"></span></span>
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
        <div class="mt-2 flex items-end">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="header[name]" value="1" @checked($hd['name']) data-hd-name-on> {{ __('اسم المتجر بجوار الشعار على الشاشات الواسعة') }}</label>
        </div>
    </div>
</section>
<script>
    (() => {
        const card = document.querySelector('[data-header-card]'); if (!card) return;
        const PX = @js(collect($L::LOGO_PX)->map(fn ($p) => [$p[0], $p[1], $p[2]]));
        const col = k => { const on = card.querySelector(`[name="header[${k}_on]"]`); return on.checked ? card.querySelector(`[name="header[${k}]"]`).value : null; };
        // لون نص مقروء فوق خلفية: أسود أو أبيض بحسب السطوع
        const onColor = hex => { const n = parseInt(hex.slice(1), 16), l = (0.299 * (n >> 16) + 0.587 * (n >> 8 & 255) + 0.114 * (n & 255)) / 255; return l > 0.6 ? '#111111' : '#ffffff'; };
        const draw = () => {
            const size = PX[card.querySelector('[data-hd-size]:checked')?.value || 'md'];
            [['light', 'bg', 'fg'], ['dark', 'bg_dark', 'fg_dark']].forEach(([m, b, f]) => {
                const box = card.querySelector(`[data-hd-pv="${m}"]`), bg = col(b), fg = col(f) || (bg ? onColor(bg) : null);
                box.style.backgroundColor = bg || ''; box.style.color = fg || ''; box.style.height = (size[2] * 0.75) + 'px';
                const logo = box.querySelector('[data-hd-logo]'); if (logo) { logo.style.height = (size[0] * 0.75) + 'px'; logo.style.maxWidth = (size[1] * 0.75) + 'px'; }
                box.querySelector('[data-hd-name]').hidden = !card.querySelector('[data-hd-name-on]').checked;
            });
        };
        card.addEventListener('input', draw); card.addEventListener('change', draw); draw();
    })();
</script>
