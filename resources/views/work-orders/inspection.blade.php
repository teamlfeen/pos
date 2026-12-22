{{-- تقرير الفحص عند الاستلام للعميل (رابط يرسله موظف المعاينة، TAS-3285): السيارة وحالتها وقائمة الفحص والأضرار وصور الاستلام والتوقيع، بلا أسعار ولا الاسم القانوني --}}
@php
    $tz = config('app.display_timezone');
    $in = $order->intake ?? [];
    $checks = \App\Models\WorkOrder::orderedChecks($in['checks'] ?? [], $order->kind);
    $badge = ['ok' => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200', 'attention' => 'border border-slate-900 dark:border-slate-100', 'damaged' => 'wo-bg'];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('تقرير الفحص :number', ['number' => $order->number]) }} — {{ $h['name'] }}</title>
    <script>if ((localStorage.theme || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : '')) === 'dark') document.documentElement.classList.add('dark');</script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    <style>:root { --wo: {{ $h['color'] }}; --wo-on: {{ $h['on'] }}; } :root.dark { --wo: #fafafa; --wo-on: #09090b; } .wo-bg { background: var(--wo); color: var(--wo-on); }</style>
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <main class="mx-auto max-w-2xl space-y-4 p-4">
        <div class="text-center">
            @if ($h['logo'])<img src="{{ $h['logo'] }}" alt="{{ $h['name'] }}" class="mx-auto mb-2 max-h-16 max-w-[50%] rounded bg-white p-1">@endif
            <div class="text-lg font-bold">{{ $h['name'] }}</div>
            <div class="text-sm text-slate-500">{{ $order->branch->name }}</div>
        </div>

        <div class="card space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div><div class="text-xs text-slate-500">{{ __('تقرير الفحص عند الاستلام') }}</div><div class="font-bold" dir="ltr">{{ $order->number }}</div></div>
                <a href="{{ route('work-orders.inspection.pdf', $order->report_token) }}" class="btn-secondary btn-sm">{{ __('تحميل PDF') }}</a>
            </div>
            <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm sm:grid-cols-4">
                <div class="col-span-2"><dt class="text-xs text-slate-500">{{ $order->itemLabel() }}</dt><dd class="font-semibold">{{ $order->item }}</dd></div>
                @if ($order->identifier)<div><dt class="text-xs text-slate-500">{{ $order->identifierLabel() }}</dt><dd class="font-semibold" dir="auto">{{ $order->identifier }}</dd></div>@endif
                <div><dt class="text-xs text-slate-500">{{ __('تاريخ الاستلام') }}</dt><dd class="tabular-nums">{{ $order->created_at->timezone($tz)->format('Y-m-d H:i') }}</dd></div>
                @isset($in['odometer'])<div><dt class="text-xs text-slate-500">{{ __('قراءة العداد (كم)') }}</dt><dd class="tabular-nums">{{ number_format($in['odometer']) }}</dd></div>@endisset
                @isset($in['fuel'])<div><dt class="text-xs text-slate-500">{{ __('مستوى الوقود') }}</dt><dd>{{ __(\App\Models\WorkOrder::FUEL[$in['fuel']]) }}</dd></div>@endisset
            </dl>
            @if ($order->problem)<div class="text-sm"><span class="text-xs text-slate-500">{{ __('المطلوب') }}:</span> <bdi>{{ $order->problem }}</bdi></div>@endif
        </div>

        @if ($checks)
            <div class="card">
                <h2 class="mb-2 font-bold">{{ __('قائمة الفحص') }}</h2>
                <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                    @foreach ($checks as $k => $c)
                        <li class="flex items-center justify-between gap-3 py-1.5">
                            <span>{{ \App\Models\WorkOrder::checkLabel($k, $order->kind) }}@if (! empty($c['note']))<span class="text-slate-500"> — <bdi>{{ $c['note'] }}</bdi></span>@endif</span>
                            <span class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $badge[$c['s']] }}">{{ __(\App\Models\WorkOrder::CHECK_STATES[$c['s']]) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (! empty($in['damage']))
            <div class="card">
                <h2 class="mb-2 font-bold">{{ __('الخدوش والأضرار') }}</h2>
                @include('work-orders._car', ['kind' => $order->kind, 'damage' => $in['damage']])
            </div>
        @endif

        @if (! empty($in['accessories']) || ! empty($in['condition']))
            <div class="card space-y-2 text-sm">
                @if (! empty($in['accessories']))<div><span class="text-xs text-slate-500">{{ __('الملحقات المستلمة') }}:</span> {{ collect($in['accessories'])->map(fn ($a) => __($a))->join(app()->getLocale() === 'ar' ? '، ' : ', ') }}</div>@endif
                @if (! empty($in['condition']))<div><span class="text-xs text-slate-500">{{ __('الحالة عند الاستلام') }}:</span> <bdi>{{ $in['condition'] }}</bdi></div>@endif
            </div>
        @endif

        @if ($photos->isNotEmpty())
            <div class="card">
                <h2 class="mb-2 font-bold">{{ __('صور الاستلام') }}</h2>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    @foreach ($photos as $p)
                        <a href="{{ route('work-orders.inspection.photo', [$order->report_token, $p]) }}" target="_blank" class="block">
                            <img src="{{ route('work-orders.inspection.photo', [$order->report_token, $p]) }}" alt="{{ $p->caption }}" loading="lazy" class="aspect-[4/3] w-full rounded-lg object-cover">
                            @if ($p->caption)<span class="mt-0.5 block truncate text-xs text-slate-500">{{ $p->caption }}</span>@endif
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="card space-y-2 text-sm">
            <h2 class="font-bold">{{ __('إقرار العميل') }}</h2>
            @if ($order->approved_at)
                <p>{{ $order->kind === 'vehicle' ? __('أقرّ :name بحالة المركبة الموضحة أعلاه عند تسليمها للمركز.', ['name' => $order->approved_name]) : __('أقرّ :name بحالة الجهاز الموضحة أعلاه عند تسليمه للمركز.', ['name' => $order->approved_name]) }}</p>
                @if ($order->approved_signature)<img src="{{ route('work-orders.inspection.sign', $order->report_token) }}" alt="{{ __('التوقيع') }}" class="h-24 rounded-lg bg-white p-1">@endif
                <div class="text-xs text-slate-500 tabular-nums">{{ $order->approved_at->timezone($tz)->format('Y-m-d H:i') }}</div>
            @else
                <p class="text-slate-500">{{ __('لم يوقّع العميل على حالة الاستلام بعد.') }}</p>
            @endif
        </div>

        @if ($h['footer'])<p class="whitespace-pre-line text-center text-xs text-slate-500">{{ $h['footer'] }}</p>@endif
        <x-made-with-lfeen :est="$est" class="text-slate-500" />
    </main>
</body>
</html>
