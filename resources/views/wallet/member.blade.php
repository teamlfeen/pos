@php
    $f = fn ($v) => number_format((float) $v, 2);
    $col = $pass->colors();
    $d = $pass->design();
    $v = $pass->designVersion();
    $e = $c['entries'];
    $show = fn (array $x) => match ($x['type']) { 'int' => number_format($x['value']), 'money' => $f($x['value']).' '.__('ر.س'), default => $x['value'] };
    $hasLogo = $pass->logoPath() || ($est->settings['invoice']['logo'] ?? null);
    // الخلفية (TAS-2966): لون، أو تدرج، أو صورة تحت طبقة من لون البطاقة لتبقى الكتابة مقروءة
    $rgba = fn (string $h, float $a) => 'rgba('.implode(',', array_map(fn ($i) => hexdec(substr($h, $i, 2)), [1, 3, 5])).','.$a.')';
    $bg = match ($d['bg_style']) {
        'gradient' => 'linear-gradient(135deg, '.$col['bg'].', '.\App\Wallet\CardDesign::gradientEnd($d, $col).')',
        'image' => 'linear-gradient('.$rgba($col['bg'], .55).', '.$rgba($col['bg'], .55).'), url("'.route('wallet.bg', [$pass->serial, 'v' => $v]).'") center/cover no-repeat '.$col['bg'],
        default => $col['bg'],
    };
    $font = \App\Support\CustomTheme::FONTS[$d['font']][1];
    $logoH = ['sm' => 'max-h-6 max-w-14', 'md' => 'max-h-9 max-w-20', 'lg' => 'max-h-12 max-w-28'][$d['logo_size']];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    @include('partials.tab-icon', ['est' => $est])
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $c['title'] }} — {{ $est->name }}</title>
    <script>
        if ((localStorage.theme || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : '')) === 'dark') {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-100 p-4 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    <div class="mx-auto max-w-sm space-y-4 py-6">
        <div class="text-center text-sm font-semibold">{{ $est->name }}</div>
        @php($stampStrip = isset($c['stamps']))
        <div @class(['relative flex flex-col rounded-2xl p-5 shadow-xl ring-1 ring-black/10', 'aspect-[1.586]' => ! $stampStrip, 'min-h-52' => $stampStrip]) style="background: {{ $bg }}; color: {{ $col['fg'] }}; font-family: {!! $font !!}">
            @if ($d['strip'] !== 'none' && $d['bg_style'] !== 'image' && ! $stampStrip)
                <img src="{{ route('wallet.strip', [$pass->serial, 'v' => $v.(isset($c['stamps']) ? '-'.$c['stamps']['have'] : '')]) }}" alt="" class="pointer-events-none absolute inset-0 h-full w-full rounded-2xl object-cover opacity-40">
            @endif
            {{-- الرأس: الشعار في مكانه، والعنوان واسم العلامة، وحقول الرأس --}}
            <div @class(['relative flex gap-2', 'flex-col items-center text-center' => $d['logo_place'] === 'center', 'items-start justify-between' => $d['logo_place'] !== 'center', 'flex-row-reverse' => $d['logo_place'] === 'start'])>
                <div @class(['min-w-0', 'order-2' => $d['logo_place'] === 'center'])>
                    <div class="text-lg font-bold leading-tight" dir="auto" style="color: {{ $d['title_color'] ?? $col['fg'] }}">{{ $c['title'] }}</div>
                    @if ($c['brand'])<div class="truncate text-xs opacity-80" dir="auto">{{ $c['brand'] }}</div>@endif
                </div>
                @if ($hasLogo)
                    <img src="{{ route('wallet.mark', [$pass->serial, 'v' => $v]) }}" alt="" class="{{ $logoH }} shrink-0 object-contain">
                @endif
            </div>
            @if ($e['header'] || $c['status'])
                <div @class(['relative mt-2 flex flex-wrap gap-1.5 text-xs', 'justify-center' => $d['logo_place'] === 'center'])>
                    @if ($c['status'])<span class="rounded-full border border-current px-2 py-0.5 opacity-80">{{ $c['status'] }}</span>@endif
                    @foreach ($e['header'] as $x)
                        <span class="rounded-full border border-current px-2 py-0.5"><span style="color: {{ $col['label'] }}">{{ $x['label'] }}</span> <b><bdi>{{ $show($x) }}</bdi></b></span>
                    @endforeach
                </div>
            @endif
            {{-- شريط الأختام يظهر كاملًا وواضحًا كما في المحفظة، لا خلفية مقصوصة (TAS-3944) --}}
            @if ($stampStrip)
                <img src="{{ route('wallet.strip', [$pass->serial, 'v' => $v.'-'.$c['stamps']['have']]) }}" alt="{{ $c['stamps']['have'] }}/{{ $c['stamps']['of'] }}" class="relative -mx-5 my-3 w-[calc(100%+2.5rem)] max-w-none object-contain" data-stamps>
            @endif
            {{-- الرئيسي بخط كبير، وتسميته نص الشريط إن كُتب --}}
            <div class="relative mt-auto">
                @if ($p = $e['primary'][0] ?? null)
                    <div class="text-xs" style="color: {{ $col['label'] }}">{{ $c['strip_text'] ?? $p['label'] }}</div>
                    <div class="text-4xl font-bold tabular-nums"><bdi>{{ $p['field'] === 'points' ? number_format($p['value']) : $show($p) }}</bdi></div>
                @elseif ($c['strip_text'])
                    <div class="text-2xl font-bold" dir="auto">{{ $c['strip_text'] }}</div>
                @endif
            </div>
        </div>
        @if ($e['secondary'])
            <div class="card grid grid-cols-2 gap-3 !p-4">
                @foreach ($e['secondary'] as $x)
                    <div class="min-w-0"><div class="text-xs text-slate-500">{{ $x['label'] }}</div><div @class(['truncate font-semibold', 'tabular-nums' => $x['type'] !== 'text', 'font-mono' => $x['field'] === 'code'])>{{ $show($x) }}</div></div>
                @endforeach
            </div>
        @endif
        {{-- آخر طلب وحالته (TAS-3364) --}}
        @if ($c['order'])
            <div class="card flex items-center justify-between gap-3 !p-4" data-order>
                <div class="min-w-0">
                    <div class="text-xs text-slate-500">{{ __('طلبك') }} <bdi dir="ltr">#{{ ltrim($c['order']['number'], '#') }}</bdi></div>
                    <div class="font-bold">{{ $c['order']['label'] }}</div>
                </div>
                @if ($c['order']['url'])<a href="{{ $c['order']['url'] }}" class="btn btn-ghost shrink-0 !py-1.5 text-sm">{{ __('تتبّع الطلب') }}</a>@endif
            </div>
        @endif
        @if ($c['barcode'] !== 'none')
            <div class="card flex flex-col items-center gap-2 text-center">
                <div class="rounded-xl bg-white p-2 text-slate-900">
                    @if ($c['barcode'] === 'code39' && \App\Wallet\CardDesign::code39Ok($c['code'])){!! \App\Support\Barcode::code39Svg($c['code'], 70) !!}@elseif ($c['barcode'] !== 'qr'){!! \App\Support\Barcode::code128Svg($c['code'], 70) !!}@else{!! \App\Support\Barcode::qrSvg($c['code'], 160) !!}@endif
                    @if ($c['barcode_text'])<div @class(['mt-1 text-xs', 'font-mono' => $c['barcode_text'] === $c['code']]) dir="auto">{{ $c['barcode_text'] }}</div>@endif
                </div>
                <p class="text-sm text-slate-500">{{ __('اعرض الرمز عند الدفع لتُحتسب لك النقاط أو تستبدلها.') }}</p>
            </div>
        @endif
        @include('wallet.buttons', ['pass' => $pass])
        @if ($pass->party)@include('partials.referral-share', ['party' => $pass->party])@endif
        {{-- روابط الخدمة (TAS-3364): التتبّع في صندوق الطلب أعلاه --}}
        @php($links = array_values(array_filter($c['links'], fn ($l) => $l['key'] !== 'track')))
        @if ($links)
            <div class="card divide-y divide-slate-200 !p-0 text-sm dark:divide-slate-800" data-links>
                @foreach ($links as $l)
                    <a href="{{ $l['url'] }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-900">
                        <span class="min-w-0"><span class="block font-medium">{{ $l['label'] }}</span><span class="block truncate text-xs text-slate-500">{{ $l['text'] }}</span></span>
                        <span aria-hidden="true" class="text-slate-400 rtl:rotate-180">›</span>
                    </a>
                @endforeach
            </div>
        @endif
        @if ($e['back'] || $c['contacts'] || $c['footer'])
            <div class="card space-y-3 !p-4 text-sm">
                @if ($c['footer'])<p dir="auto">{{ $c['footer'] }}</p>@endif
                @foreach ($e['back'] as $x)
                    <div class="flex justify-between gap-3"><span class="text-slate-500">{{ $x['label'] }}</span><b @class(['tabular-nums' => $x['type'] !== 'text'])>{{ $show($x) }}</b></div>
                @endforeach
                @if ($c['contacts'])
                    <div class="flex flex-wrap gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                        @foreach ($c['contacts'] as $l)
                            @if ($l['url'])
                                <a href="{{ $l['url'] }}" target="_blank" rel="noopener" class="chip"><span class="text-slate-500">{{ $l['label'] }}</span> <bdi>{{ $l['value'] }}</bdi></a>
                            @else
                                <span class="chip"><span class="text-slate-500">{{ $l['label'] }}</span> <bdi>{{ $l['value'] }}</bdi></span>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
        <p class="text-center text-xs text-slate-500">{{ __('بطاقتك في أي فرع من فروع :name. يتحدث رصيد النقاط في المحفظة تلقائيًا بعد كل عملية.', ['name' => $est->name]) }}</p>
        <x-made-with-lfeen :est="$est" class="text-slate-500" />
    </div>
</body>
</html>
