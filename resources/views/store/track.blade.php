@php
    use App\Models\OnlineOrder;
    $pickBranch = $order->branch ?? $store->branch; // فرع الاستلام الذي اختاره العميل
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone');
    $steps = $order->timeline();
    $reached = array_search($order->status, array_column($steps, 0), true);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('طلب :number', ['number' => $order->number]) }} — {{ $store->title() }}</title>
    <script>window.I18N = {{ Js::from(\App\Support\JsLang::current()) }}; window.__ ??= (s) => (window.I18N && window.I18N[s]) || s; window.LANG = @json(app()->getLocale()); window.CUR = @json($cur);</script>
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    @include('partials.surface-theme', ['surface' => 'store'])
</head>
<body class="min-h-screen bg-slate-100 p-4 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    <div class="mx-auto max-w-md space-y-4 py-4">
        <div class="text-center"><a href="{{ $store->url() }}" class="text-sm font-semibold hover:underline">{{ $store->title() }}</a></div>
        <div class="flex justify-center gap-4 text-xs font-medium" data-track-links><a href="{{ $store->url() }}" class="underline">{{ __('متابعة التسوق') }}</a>@if ($customer && $customer->id === $order->party_id)<a href="{{ \App\Support\StoreDomain::route('store.orders', $store->slug) }}" class="underline">{{ __('طلباتي') }}</a>@endif<a href="?lang={{ app()->getLocale() === 'ar' ? 'en' : 'ar' }}" data-lang-switch class="underline">{{ app()->getLocale() === 'ar' ? 'English' : 'العربية' }}</a></div>

        @if (session('status'))<div class="rounded-xl bg-emerald-50 p-3 text-center text-sm text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">{{ session('status') }}</div>@endif
        @if (session('error'))<div class="rounded-xl bg-rose-50 p-3 text-center text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ session('error') }}</div>@endif

        <div class="card text-center">
            <div class="text-xs text-slate-500">{{ __('رقم الطلب') }}</div>
            <div class="text-2xl font-bold tabular-nums" dir="ltr">{{ $order->number }}</div>
            <div class="mt-2"><span class="{{ OnlineOrder::TONES[$order->status] }} !text-sm">{{ $order->statusLabel() }}</span></div>
            @if ($order->status === 'new')<p class="mt-3 text-sm text-slate-500">{{ __('استلمنا طلبك، وسنؤكده خلال دقائق.') }}</p>
            @elseif ($order->status === 'accepted')<p class="mt-3 text-sm text-slate-500">{{ __('نجهّز طلبك الآن — حوالي :n دقيقة.', ['n' => $store->prep_minutes]) }}</p>
            @elseif ($order->status === 'ready')<p class="mt-3 text-sm font-semibold">{{ $order->fulfilment === 'delivery' ? __('طلبك جاهز وسيخرج مع المندوب قريبًا.') : __('طلبك جاهز — تفضّل باستلامه من :branch.', ['branch' => $pickBranch->name]) }}</p>
            @elseif ($order->status === 'ready' && $order->shipping_carrier_id)<p class="mt-3 text-sm font-semibold">{{ __('طلبك جاهز وسيُسلَّم إلى :carrier قريبًا.', ['carrier' => $order->carrier_name]) }}</p>
            @elseif ($order->status === 'out_for_delivery' && $order->awb)<p class="mt-3 text-sm font-semibold">{{ __('طلبك مع :carrier: :status.', ['carrier' => $order->carrier_name, 'status' => __(\App\Shipping\Carrier::STATUSES[$order->shipment_status] ?? 'في الطريق')]) }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ __('رقم الشحنة') }} <bdi class="font-mono font-semibold" dir="ltr">{{ $order->awb }}</bdi>@if ($u = $order->trackingUrl()) · <a class="underline" href="{{ $u }}" target="_blank" rel="noopener">{{ __('تتبّعها لدى الشركة') }}</a>@endif</p>
            @elseif ($order->status === 'out_for_delivery' && $order->arrived_at)<p class="mt-3 text-sm font-semibold">🛵 {{ __('وصل المندوب إلى موقعك — جهّز المبلغ (نقد أو شبكة).') }}</p>
            @elseif ($order->status === 'out_for_delivery')<p class="mt-3 text-sm font-semibold">{{ __('طلبك مع المندوب في الطريق إليك.') }}@if ($order->eta_minutes && $order->out_at) {{ __('يصل تقريبًا :time', ['time' => $order->out_at->copy()->addMinutes($order->eta_minutes)->timezone('Asia/Riyadh')->format('g:i')]) }} {{ $order->out_at->copy()->addMinutes($order->eta_minutes)->timezone('Asia/Riyadh')->format('A') === 'AM' ? __('ص') : __('م') }}.@endif</p>
            @elseif ($order->status === 'pending_payment')<p class="mt-3 text-sm text-slate-500">{{ __('لم يكتمل الدفع بعد، ولا يصل طلبك إلى المتجر حتى تدفع.') }}</p>
                <a href="{{ \App\Support\StoreDomain::route('store.pay', $order->public_token) }}" class="btn btn-primary mt-3 w-full" data-pay-link>{{ __('أكمل الدفع') }}</a>
            @elseif ($order->status === 'unpaid')<p class="mt-3 text-sm text-slate-500">{{ __('انتهت مهلة الدفع فأُغلق الطلب. يمكنك الطلب من جديد.') }}</p>
            @elseif ($order->status === 'cancelled')<p class="mt-3 text-sm text-rose-600">{{ __('أُلغي الطلب') }} — {{ $order->cancel_reason }}</p>
            @else<p class="mt-3 text-sm text-slate-500">{{ __('شكرًا لك! تم التسليم.') }}</p>@endif
        </div>

        @if (! in_array($order->status, ['cancelled', ...OnlineOrder::UNPAID], true))
            <ol class="card space-y-0 !py-3">
                @foreach ($steps as $n => [$key, $label, $at])
                    @php $on = $reached !== false && $n <= $reached; @endphp
                    <li class="flex items-center gap-3 py-2">
                        <span @class(['flex h-7 w-7 shrink-0 items-center justify-center rounded-full border-2 text-xs font-bold', 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => $on, 'border-slate-300 text-slate-400 dark:border-slate-700' => ! $on])>{{ $on ? '✓' : $n + 1 }}</span>
                        <span @class(['flex-1 text-sm', 'font-semibold' => $on, 'text-slate-400' => ! $on])>{{ $label }}</span>
                        <span class="text-xs tabular-nums text-slate-500">{{ $at ? $at->timezone($tz)->format('H:i') : '' }}</span>
                    </li>
                @endforeach
            </ol>
        @endif

        @if ($order->awb && $order->shipment_events)
            <div class="card" data-shipment>
                <div class="mb-2 text-sm font-bold">{{ __('سجل الشحنة') }}</div>
                <ol class="space-y-1.5 text-sm">
                    @foreach (array_reverse($order->shipment_events) as $e)
                        <li class="flex gap-3"><span class="w-24 shrink-0 text-xs tabular-nums text-slate-500" dir="ltr">{{ filled($e['at'] ?? null) ? \Illuminate\Support\Carbon::parse($e['at'])->timezone($tz)->format('m-d H:i') : '' }}</span><span>{{ $e['text'] }}@if (! empty($e['city'])) <span class="text-slate-500">— {{ $e['city'] }}</span>@endif</span></li>
                    @endforeach
                </ol>
            </div>
        @endif

        @php $digital = \App\Models\DigitalDelivery::with('product', 'order:id,number', 'invoice:id,number')->where('online_order_id', $order->id)->orderBy('id')->get(); @endphp
        @if ($digital->isNotEmpty())
            <div class="card" data-track-digital>
                <h2 class="mb-1 font-bold">{{ __('منتجاتك الرقمية') }}</h2>
                <p class="mb-3 text-sm text-slate-500">{{ __('سُلِّمت بعد تأكيد الدفع. احتفظ بها ولا تشاركها مع أحد.') }}</p>
                @include('digital._items', ['rows' => $digital, 'inline' => false])
            </div>
        @elseif ($order->fulfilment === 'digital' && in_array($order->status, OnlineOrder::UNPAID, true))
            <div class="card text-sm text-slate-500">{{ __('تصلك منتجاتك الرقمية هنا فور تأكيد الدفع.') }}</div>
        @endif
        <div class="card">
            <div class="mb-2 flex justify-between text-sm"><b>{{ __(OnlineOrder::FULFILMENTS[$order->fulfilment]) }}@if ($order->carrier_name) — {{ $order->carrier_name }}@endif</b><span class="text-slate-500" data-pay-method>{{ $order->paymentLabel() }}@if ($order->paid_online && $order->payment_method) · <span class="font-semibold text-emerald-700 dark:text-emerald-400">{{ __('مدفوع') }}</span>@endif</span></div>
            @if ($order->fulfilment === 'digital')<div class="mb-2 text-sm text-slate-500">{{ __('بلا شحن: تُسلَّم المنتجات الرقمية في هذه الصفحة وبالبريد.') }}</div>
            @elseif ($order->address)<div class="mb-2 text-sm text-slate-500">@if ($order->zone_name)<b>{{ $order->zone_name }}</b> — @endif @if ($order->city)<b>{{ $order->city }}</b> — @endif{{ $order->address }}@if ($order->hasPin()) · <a class="underline" target="_blank" rel="noopener" href="{{ $order->mapUrl() }}"><x-pin /> {{ __('موقعك المحدد') }}</a>@endif</div>@else<div class="mb-2 text-sm text-slate-500">{{ $pickBranch->name }}@if ($line = \App\Models\Branch::addressLine($pickBranch->sellerAddress())) — {{ $line }}@endif</div>
                @if ($order->pickup_split)<div class="mb-2 text-xs text-amber-700 dark:text-amber-400" data-pickup-split>{{ __('نجهّز طلبك من أكثر من فرع، ثم تستلمه من :branch — قد يتأخر التجهيز قليلًا.', ['branch' => $pickBranch->name]) }}</div>@endif
                <div class="mb-2 flex flex-wrap gap-2 text-sm">@include('partials.branch-location', ['url' => $pickBranch->directionsUrl(), 'title' => $store->title().' — '.$pickBranch->name, 'class' => 'btn btn-ghost !px-3 !py-1.5 text-sm'])</div>@endif
            @foreach ($order->items as $i)
                <div class="flex justify-between border-b border-slate-100 py-2 text-sm last:border-0 dark:border-slate-800">
                    <span>{{ rtrim(rtrim(number_format((float) $i->quantity, 3), '0'), '.') }} × {{ $i->name }}@if ($i->promotion_name)<span class="block text-xs text-emerald-700 dark:text-emerald-400">🏷 {{ $i->promotion_name }}</span>@endif</span>
                    <span class="tabular-nums">{{ $f($i->line_total) }}</span>
                </div>
            @endforeach
            @if ($order->fulfilment === 'delivery')<div class="flex justify-between py-2 text-sm"><span class="text-slate-500">{{ __('التوصيل') }}</span><span class="tabular-nums">{{ (float) $order->total - (float) $order->subtotal > 0 ? $f((float) $order->total - (float) $order->subtotal) : __('مجاني') }}</span></div>@endif
            <div class="flex justify-between border-t border-slate-200 pt-2 text-lg font-bold dark:border-slate-800"><span>{{ __('الإجمالي') }}</span><span class="tabular-nums">{{ $f($order->total) }} <span class="text-xs font-normal text-slate-500">{{ $cur }}</span></span></div>
        </div>

        @if ($order->invoice)
            <a href="{{ \App\Support\StoreDomain::route('invoices.public', $order->invoice->public_token) }}" class="btn btn-primary w-full">{{ __('عرض الفاتورة الضريبية') }}</a>
        @endif
        @if ($order->status === 'new' && $digital->whereNull('revoked_at')->isEmpty())
            <form method="POST" action="{{ route('store.cancel', $order->public_token) }}" onsubmit="return confirm(__('إلغاء الطلب؟'))">@csrf
                <button class="btn btn-ghost w-full">{{ __('إلغاء الطلب') }}</button></form>
        @endif

        <div class="flex items-center justify-center gap-3 text-xs text-slate-500">
            <img src="{{ $qr }}" alt="" class="h-16 w-16 rounded bg-white p-1">
            <div>{{ __('احفظ هذه الصفحة لمتابعة طلبك.') }}@if ($store->phone)<br>{{ __('للتواصل:') }} <a href="tel:{{ $store->phone }}" class="underline" dir="ltr">{{ $store->phone }}</a>@endif</div>
        </div>
    </div>
    @if ($order->isOpen())<script>setTimeout(() => location.reload(), 30000);</script>@endif
</body>
</html>
