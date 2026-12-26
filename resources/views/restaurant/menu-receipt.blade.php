@php
    $f = fn ($v) => number_format((float) $v, 2);
    $title = $number ? __('طلب رقم :n', ['n' => $number]) : ($state === 'rejected' ? __('لم يُقبل طلبك') : __('تم إرسال طلبك'));
    $tone = match ($state) {
        'rejected' => 'border-rose-300 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300',
        'pending', 'unpaid', 'expired' => 'border-slate-300 bg-slate-50 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200',
        default => 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900',
    };
    $live = in_array($state, ['unpaid', 'pending', 'accepted', 'held'], true);
    // طلب لم يُقبل أو انتهت مهلة دفعه (طلب حسن 25/12): لا متابعة ولا طباعة، بل «أعد الطلب» بأصنافه في سلة المنيو
    $closed = in_array($state, ['rejected', 'expired'], true);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    @if ($embed ?? false)<base target="_top">@endif
    <title>{{ $brand }} — {{ $title }}</title>
    @if ($theme === 'toggle')
    <meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0f172a" media="(prefers-color-scheme: dark)">
    @else
    <meta name="theme-color" content="{{ $theme === 'dark' ? '#0f172a' : '#ffffff' }}">
    @endif
    <link rel="icon" href="{{ route('branch.menu.logo', $branch->menuKey()) }}">
    <script>
        {{-- مظهر المنيو نفسه (TAS-3401): الفاتح دائمًا لا يتحول داكنًا مع الجهاز، وداخل المنيو يتبع مظهره الحالي --}}
        @if ($theme === 'dark')
        document.documentElement.classList.add('dark');
        @elseif ($theme === 'toggle')
        if ((localStorage.theme || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : '')) === 'dark') document.documentElement.classList.add('dark');
        @endif
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    @include('partials.surface-theme', ['surface' => 'menu'])
    @if ($css = \App\Support\BranchBrand::css($branch))<style id="branch-brand">{!! $css !!}</style>@endif
    <style>
        @media print {
            @page { margin: 8mm; }
            html, body { background: #fff !important; color: #000 !important; }
            html.dark { color-scheme: light; }
            .rc-card { border: 0 !important; box-shadow: none !important; background: #fff !important; color: #000 !important; }
            .rc-card * { color: #000 !important; border-color: #999 !important; }
        }
    </style>
</head>
<body class="min-h-dvh {{ ($embed ?? false) ? 'bg-white dark:bg-slate-900' : 'bg-slate-100 dark:bg-slate-950' }} text-slate-900 antialiased dark:text-slate-100 print:bg-white">
<main class="mx-auto max-w-md px-3 {{ ($embed ?? false) ? 'py-4' : 'py-5 sm:py-8' }}">
    {{-- التأكيد --}}
    <section class="mb-3 text-center print:hidden">
        <div class="mx-auto mb-2 grid size-14 place-items-center rounded-full border {{ $tone }}">
            @if ($state === 'rejected')
                <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
            @elseif ($state === 'expired')
                <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/></svg>
            @elseif ($state === 'pending' || $state === 'unpaid')
                <svg class="size-7 {{ $state === 'pending' ? 'animate-pulse' : '' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
            @else
                <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>
            @endif
        </div>
        <h1 class="text-xl font-bold">{{ match ($state) { 'pending' => __('تم إرسال طلبك'), 'unpaid' => __('أكمل الدفع لإرسال طلبك'), 'expired' => __('لم يُرسل طلبك'), 'rejected' => __('لم يُقبل طلبك'), default => $title } }}</h1>
        <p id="rcState" class="mt-1 inline-flex items-center gap-1.5 rounded-full border px-3 py-0.5 text-sm font-semibold {{ $tone }}">
            @if ($state === 'pending')<span class="size-2 animate-pulse rounded-full bg-current"></span>@endif{{ $stateLabel }}
        </p>
        @if ($state === 'pending')<p class="mt-2 text-sm text-slate-500 dark:text-slate-400">{{ __('يصدر رقم الطلب بعد تأكيد المطعم، وتتحدث هذه الصفحة تلقائيًا.') }}</p>@endif
        @if ($state === 'unpaid')<p class="mt-2 text-sm text-slate-500 dark:text-slate-400">{{ __('يصل طلبك إلى المطعم بعد إتمام الدفع.') }}</p>@endif
        @if ($state === 'expired')<p class="mt-2 text-sm text-slate-500 dark:text-slate-400">{{ __('انتهت مهلة الدفع. أرسل الطلب من المنيو من جديد.') }}</p>@endif
        @if ($closed && ! empty($lines))<a href="{{ $menuUrl }}?again={{ $request->public_id }}" @if ($embed ?? false) target="_top" @endif class="btn btn-primary mt-3 w-full justify-center" data-order-again>{{ __('أعد الطلب') }}</a>@endif
        @if ($payUrl && ! ($embed ?? false))<a href="{{ $payUrl }}" class="btn btn-primary mt-3 w-full justify-center" data-pay-now>{{ __('أكمل الدفع') }}</a>@endif
    </section>

    {{-- بطاقة الطلب في محفظة الجوال بدل البيجر (TAS-3936): تُصدر عند الضغط، وتنادي الزبون بإشعار حين يجهز طلبه --}}
    @if (in_array($state, ['pending', 'accepted', 'held'], true) && \App\Wallet\OrderPass::on($est))
        <section class="rounded-2xl border border-slate-200 bg-white p-4 text-center shadow-sm dark:border-slate-800 dark:bg-slate-900" data-order-wallet>
            <div class="font-semibold">{{ __('نُنبّهك حين يجهز طلبك') }}</div>
            <p class="mt-1 mb-3 text-sm text-slate-500 dark:text-slate-400">{{ __('أضف الطلب إلى محفظة جوالك، وسيصلك إشعار على شاشة القفل حين يجهز.') }}</p>
            @include('wallet.buttons', ['appleUrl' => route('branch.menu.wallet', [$branch->menuKey(), $request->public_id, 'apple']), 'googleUrl' => route('branch.menu.wallet', [$branch->menuKey(), $request->public_id, 'google']), 'target' => ($embed ?? false) ? '_top' : null])
        </section>
    @endif

    @isset($changes)@include('restaurant.partials.menu-order-change')@endisset

    {{-- الإيصال --}}
    <article class="rc-card rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-5">
        <header class="flex items-center gap-3 border-b border-dashed border-slate-300 pb-3 dark:border-slate-700">
            <img src="{{ route('branch.menu.logo', [$branch->menuKey(), 'clear' => 1]) }}" alt="" class="size-12 shrink-0 rounded-xl object-cover" width="48" height="48">
            <div class="min-w-0">
                <div class="truncate text-lg font-bold">{{ $brand }}</div>
                <div class="truncate text-sm text-slate-500 dark:text-slate-400">{{ $branchName }}</div>
            </div>
        </header>

        <div class="grid grid-cols-2 gap-x-3 gap-y-2 border-b border-dashed border-slate-300 py-3 text-sm dark:border-slate-700">
            <div><div class="text-xs text-slate-500 dark:text-slate-400">{{ __('رقم الطلب') }}</div><div class="text-lg font-bold tabular-nums">{{ $number ? '#'.$number : '—' }}</div></div>
            <div><div class="text-xs text-slate-500 dark:text-slate-400">{{ __('مرجع الطلب') }}</div><div class="font-mono text-base font-bold" dir="ltr">{{ $ref }}</div></div>
            <div><div class="text-xs text-slate-500 dark:text-slate-400">{{ __('الحالة') }}</div><div class="font-semibold">{{ $stateLabel }}</div></div>
            <div><div class="text-xs text-slate-500 dark:text-slate-400">{{ __('طريقة الاستلام') }}</div><div class="font-semibold">{{ $method }}</div></div>
            <div><div class="text-xs text-slate-500 dark:text-slate-400">{{ __('الموعد') }}</div><div class="font-semibold">{{ $at ?: __('في أقرب وقت') }}</div></div>
            <div><div class="text-xs text-slate-500 dark:text-slate-400">{{ __('وقت الطلب') }}</div><div class="font-semibold tabular-nums" dir="ltr">{{ $placed->format('Y-m-d H:i') }}</div></div>
            <div class="col-span-2" data-pay-line><div class="text-xs text-slate-500 dark:text-slate-400">{{ __('الدفع') }}</div><div class="font-semibold" @if ($paidLabel) data-paid @endif>{{ $payLine }}</div></div>
            @if ($table)<div><div class="text-xs text-slate-500 dark:text-slate-400">{{ __('الطاولة') }}</div><div class="font-semibold">{{ $table }}</div></div>@endif
            @if ($guests)<div><div class="text-xs text-slate-500 dark:text-slate-400">{{ __('عدد الأشخاص') }}</div><div class="font-semibold tabular-nums">{{ $guests }}</div></div>@endif
        </div>

        @if ($details)
            <dl class="space-y-1 border-b border-dashed border-slate-300 py-3 text-sm dark:border-slate-700">
                @foreach ($details as $label => $value)
                    <div class="flex gap-3"><dt class="w-28 shrink-0 text-slate-500 dark:text-slate-400">{{ $label }}</dt><dd class="min-w-0 break-words font-medium" @if ($label === __('الجوال')) dir="ltr" @endif>{{ $value }}</dd></div>
                @endforeach
            </dl>
        @endif
        {{-- موقع نقطة الاستلام (BUG-3559): العنوان والإرشادات وزر الاتجاهات --}}
        @if ($point)
            <section class="space-y-2 border-b border-dashed border-slate-300 py-3 text-sm dark:border-slate-700" data-point>
                <div class="flex items-start gap-2">
                    <svg class="mt-0.5 size-5 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>
                    <div class="min-w-0"><b class="block">{{ $point['name'] }}</b>
                        @if ($point['address'])<span class="block text-slate-600 dark:text-slate-300">{{ $point['address'] }}</span>@endif
                        @if ($point['note'])<span class="block text-xs text-slate-500 dark:text-slate-400">{{ $point['note'] }}</span>@endif
                    </div>
                </div>
                @if ($point['map'] && ! $closed)<a href="{{ $point['map'] }}" target="_blank" rel="noopener" class="btn btn-primary w-full justify-center print:hidden" data-point-map>{{ __('الاتجاهات في خرائط Google') }}</a>@endif
            </section>
        @endif

        <ul class="divide-y divide-slate-100 border-b border-dashed border-slate-300 py-1 text-sm dark:divide-slate-800 dark:border-slate-700">
            @foreach ($lines as $l)
                <li class="flex items-start gap-3 py-2">
                    <span class="shrink-0 rounded-md bg-slate-100 px-1.5 font-bold tabular-nums dark:bg-slate-800">{{ +$l['quantity'] }}×</span>
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold">{{ $l['name'] }}</div>
                        @if ($l['mods'])<div class="text-xs text-slate-500 dark:text-slate-400">{{ $l['mods'] }}</div>@endif
                        @if ($l['note'])<div class="text-xs text-slate-500 dark:text-slate-400">{{ __('ملاحظة') }}: {{ $l['note'] }}</div>@endif
                    </div>
                    <span class="shrink-0 font-semibold tabular-nums">{{ $f($l['total']) }} ⃁</span>
                </li>
            @endforeach
        </ul>

        <dl class="space-y-1 border-b border-dashed border-slate-300 py-3 text-sm dark:border-slate-700">
            <div class="flex justify-between"><dt>{{ __('مجموع الأصناف') }}</dt><dd class="tabular-nums">{{ $f($subtotal) }} ⃁</dd></div>
            @if ($fee > 0)<div class="flex justify-between"><dt>{{ __('رسوم التوصيل') }}</dt><dd class="tabular-nums">{{ $f($fee) }} ⃁</dd></div>@endif
            @if ($taxed && $vat > 0)<div class="flex justify-between text-slate-500 dark:text-slate-400"><dt>{{ __('ضريبة القيمة المضافة (مشمولة)') }}</dt><dd class="tabular-nums">{{ $f($vat) }} ⃁</dd></div>@endif
            <div class="flex justify-between pt-1 text-lg font-bold"><dt>{{ __('الإجمالي') }}</dt><dd class="tabular-nums">{{ $f($total) }} ⃁</dd></div>
            @if ($taxed && $pricesIncludeVat)<p class="text-xs text-slate-500 dark:text-slate-400">{{ __('الأسعار شاملة ضريبة القيمة المضافة.') }}</p>@endif
        </dl>

        @if ($gift || $notes)
            <div class="space-y-1 border-b border-dashed border-slate-300 py-3 text-sm dark:border-slate-700">
                @if ($gift)<p>🎁 {{ $gift }}</p>@endif
                @if ($notes)<p><span class="text-slate-500 dark:text-slate-400">{{ __('ملاحظة الطلب') }}:</span> {{ $notes }}</p>@endif
            </div>
        @endif

        <footer class="flex items-center gap-4 pt-3">
            @unless ($closed)<div class="shrink-0 rounded-lg bg-white p-1.5">{!! \App\Support\Barcode::qrSvg($selfUrl, 104) !!}</div>@endunless
            <div class="min-w-0 space-y-0.5 text-xs text-slate-500 dark:text-slate-400">
                <p class="font-semibold text-slate-700 dark:text-slate-200">{{ $brand }}</p>
                @if ($vatNumber)<p>{{ __('الرقم الضريبي') }}: <span dir="ltr">{{ $vatNumber }}</span></p>@endif
                @if ($address)<p>{{ $address }}</p>@endif
                @if ($phone)<p dir="ltr" class="text-start">{{ $phone }}</p>@endif
                @unless ($closed)<p>{{ __('امسح الرمز لمتابعة الطلب.') }}</p>@endunless
            </div>
        </footer>
        @unless ($closed)<p class="mt-3 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-500 dark:bg-slate-800 dark:text-slate-400">{{ \App\Support\MenuReceipt::invoiceNote($taxed, $paidLabel, (bool) $invoiceUrl) }}</p>@endunless
    </article>

    <nav class="mt-4 grid grid-cols-2 gap-2 print:hidden">
        @if ($invoiceUrl)<a href="{{ $invoiceUrl }}" class="btn btn-primary col-span-2 justify-center">{{ $taxed ? __('الفاتورة الضريبية') : __('الفاتورة') }}</a>@endif
        @unless ($closed)
            <button type="button" onclick="print()" class="btn btn-ghost justify-center bg-white dark:bg-slate-900">{{ __('طباعة') }}</button>
            <a href="{{ $pdfUrl }}?dl=1" download class="btn btn-ghost justify-center bg-white dark:bg-slate-900">{{ __('تحميل PDF') }}</a>
            <button type="button" id="rcShare" class="btn btn-ghost justify-center bg-white dark:bg-slate-900 {{ ($embed ?? false) ? 'col-span-2' : '' }}">{{ __('مشاركة الرابط') }}</button>
        @endunless
        @unless ($embed ?? false)<a href="{{ $menuUrl }}" class="btn btn-ghost justify-center bg-white dark:bg-slate-900 {{ $closed ? 'col-span-2' : '' }}">{{ __('العودة إلى القائمة') }}</a>@endunless
    </nav>
    @unless ($closed)<p class="mt-3 text-center text-xs text-slate-500 dark:text-slate-400 print:hidden">{{ __('احفظ هذا الرابط لتعود إلى الطلب في أي وقت.') }}</p>@endunless
</main>
<script>
    (() => {
        const url = @js($selfUrl), copied = @js(__('نُسخ الرابط.'));
        document.getElementById('rcShare')?.addEventListener('click', async (e) => {
            if (navigator.share) { try { await navigator.share({title: document.title, url}); } catch {} return; }
            try { await navigator.clipboard.writeText(url); e.target.textContent = copied; } catch { prompt('', url); }
        });
        @if ($live)
        // تحديث الحالة كل 15 ثانية حتى يصبح الطلب جاهزًا أو يُعتذر عنه
        const id = @js($request->id), was = @js([$request->status, $number, $state === 'ready', \App\Support\MenuReceipt::changeLabel($request)]);
        setInterval(async () => {
            if (document.hidden) return;
            try {
                const r = await fetch(@js($statusUrl) + '?ids=' + id, {headers: {Accept: 'application/json'}, cache: 'no-store'});
                const x = (await r.json()).requests?.[0];
                if (x && (x.status !== was[0] || x.number !== was[1] || x.ready !== was[2] || (x.change ?? null) !== was[3])) location.reload();
            } catch {}
        }, 15000);
        @endif
    })();
</script>
@unless ($embed ?? false)<x-made-with-lfeen :est="$est" menu type="restaurant" class="text-slate-500" />@endunless
</body>
</html>
