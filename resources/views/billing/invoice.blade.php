{{-- فاتورة المنصة لدفعة إلكترونية مدفوعة (اشتراك أو إضافة، TAS-2882): للمالك من «الاشتراك» و«الإضافات»، وللمشرف من لوحة المنصة. $p و$back --}}
@php
    $tz = config('app.display_timezone');
    $f = fn ($v) => number_format((float) $v, 2);
    $co = config('platform.company');
    $vatRate = filled($co['vat'] ?? null) ? 15 : 0; // الأسعار شاملة الضريبة، وتُفصَّل حين يُضبط رقم المنصة الضريبي
    $vat = $vatRate ? round($p->amount * $vatRate / (100 + $vatRate), 2) : 0;
    $est = $p->establishment;
    // المسترد (TAS-3147): الفاتورة «مستردة» أو «مستردة جزئيًا»، ومعها إشعار دائن يشير إليها
    $refunded = min((float) $p->refunded_amount, (float) $p->amount);
    $refundVat = $vatRate ? round($refunded * $vatRate / (100 + $vatRate), 2) : 0;
    $period = match (true) {
        $p->purpose === 'service' && $p->serviceOrder => $p->serviceOrder->service->quantityLabel($p->serviceOrder->quantity),
        $p->cycle === 'once' => __('دائمة — لا تتجدد'),
        $p->subscription_payment_id && ($sp = \App\Models\SubscriptionPayment::find($p->subscription_payment_id)) => $sp->period_from->timezone($tz)->format('Y-m-d').' → '.$sp->period_to->timezone($tz)->format('Y-m-d'),
        default => __(\App\Models\AddonSubscription::CYCLES[$p->cycle] ?? $p->cycle),
    };
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('فاتورة') }} {{ $p->merchant_reference }}</title>
<style>
    @page { size: A4; margin: 12mm; }
    * { box-sizing: border-box; }
    body { font-family: 'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; color: #18181b; font-size: 12px; margin: 0; background: #f4f4f5; }
    .page { background: #fff; max-width: 210mm; margin: 0 auto; padding: 14mm; }
    table { width: 100%; border-collapse: collapse; }
    .head td { vertical-align: top; }
    .brand { font-size: 18px; font-weight: bold; }
    .muted { color: #71717a; }
    .title { font-size: 20px; font-weight: bold; border: 2px solid #09090b; display: inline-block; padding: 4px 18px; border-radius: 6px; white-space: nowrap; }
    .refunded { color: #3f3f46 !important; border-color: #3f3f46 !important; }
    .credit { margin-top: 18px; border: 2px dashed #3f3f46; border-radius: 8px; padding: 10px 12px; }
    .paid { color: #15803d; border: 2px solid #15803d; border-radius: 6px; padding: 2px 10px; font-weight: bold; display: inline-block; margin-top: 6px; }
    .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin: 14px 0; }
    .box { border: 1px solid #e4e4e7; border-radius: 6px; padding: 8px 10px; }
    .box b { display: block; margin-top: 2px; font-size: 13px; }
    .items th { background: #f4f4f5; color: #52525b; padding: 7px 6px; border-bottom: 1px solid #d4d4d8; text-align: start; }
    .items td { padding: 8px 6px; border-bottom: 1px solid #e4e4e7; }
    .num { text-align: end; white-space: nowrap; }
    .totals { width: 280px; margin-inline-start: auto; margin-top: 10px; }
    .totals td { padding: 5px 6px; }
    .totals tr:last-child td { font-weight: bold; font-size: 14px; border-top: 2px solid #09090b; }
    .foot { margin-top: 24px; font-size: 10px; color: #a1a1aa; text-align: center; }
    .toolbar { max-width: 210mm; margin: 12px auto; text-align: end; }
    .toolbar a, .toolbar button { display: inline-block; margin-inline-start: 6px; padding: 8px 14px; border-radius: 10px; border: 1px solid #d4d4d8; background: #fff; color: #18181b; text-decoration: none; font: inherit; cursor: pointer; }
    .toolbar .primary { background: #09090b; color: #fff; border-color: #09090b; }
    @media print { body { background: #fff; } .toolbar { display: none; } .page { padding: 0; } }
    @media screen and (max-width: 640px) {
        .page { padding: 16px; }
        .toolbar { padding: 0 12px; }
        .head td { display: block; width: 100% !important; text-align: start !important; margin-bottom: 10px; }
        .grid { grid-template-columns: 1fr; }
        .items { display: block; overflow-x: auto; }
        .totals { width: 100%; }
    }
</style>
</head>
<body>
<div class="toolbar">
    <button class="primary" onclick="print()">{{ __('طباعة') }}</button>
    <a href="{{ $back }}">{{ __('رجوع') }}</a>
</div>
<div class="page" data-platform-invoice>
    <table class="head"><tr>
        <td style="width:55%">
            <div class="brand">{{ $co['name'] ?? \App\Support\Brand::name() }}</div>
            @if (! empty($co['cr']))<div class="muted">{{ __('السجل التجاري') }}: <bdi>{{ $co['cr'] }}</bdi></div>@endif
            @if (! empty($co['vat']))<div class="muted">{{ __('الرقم الضريبي') }}: <bdi>{{ $co['vat'] }}</bdi></div>@endif
            @if (! empty($co['address']))<div class="muted">{{ $co['address'] }}</div>@endif
        </td>
        <td style="text-align:end">
            <div class="title">{{ $vatRate ? __('فاتورة ضريبية مبسطة') : __('فاتورة') }}</div><br>
            @if ($refunded > 0.004)
                <span class="paid refunded" data-refunded>{{ $refunded >= (float) $p->amount - 0.004 ? __('مستردة') : __('مستردة جزئيًا') }}</span>
            @else
                <span class="paid">{{ __('مدفوعة') }}</span>
            @endif
        </td>
    </tr></table>

    <div class="grid">
        <div class="box">{{ __('رقم الفاتورة') }}<b><bdi dir="ltr">{{ $p->merchant_reference }}</bdi></b></div>
        <div class="box">{{ __('تاريخ الدفع') }}<b><bdi>{{ ($p->paid_at ?? $p->created_at)->timezone($tz)->format('Y-m-d H:i') }}</bdi></b></div>
        <div class="box">{{ __('العميل') }}<b>{{ $est?->displayName() }}</b>@if ($est?->vat_number)<span class="muted">{{ __('الرقم الضريبي') }}: <bdi>{{ $est->vat_number }}</bdi></span>@endif</div>
        <div class="box">{{ __('وسيلة الدفع') }}<b>{{ $p->methodLabel() }}@if ($p->last4) <bdi dir="ltr">•••• {{ $p->last4 }}</bdi>@endif @if ($p->recurring) · {{ __('تجديد تلقائي') }}@endif</b></div>
    </div>

    <table class="items">
        <thead><tr><th>{{ __('البند') }}</th><th>{{ __('النوع') }}</th><th>{{ __('الفترة') }}</th><th class="num">{{ __('المبلغ') }}</th></tr></thead>
        @php $sv = $p->purpose === 'subscription' && ($p->breakdown['pricing'] ?? null) === 'services' ? $p->breakdown : null; @endphp
        @if ($sv)
        {{-- التسعير حسب الخدمة (TAS-3498): بند لكل خدمة، وخصم الجمع، والزيادة على المشمول، وإضافات الفترة السابقة بنسبة المدة --}}
        <tbody data-service-lines>
            @php $cyc = __(\App\Models\Subscription::CYCLES[$p->cycle] ?? $p->cycle); @endphp
            @foreach ($sv['lines'] as $line)
                {{-- السعر بالقناة (TAS-3926): الأساسي باسم القناة الأولى، وكل قناة إضافية سطر --}}
                <tr><td>{{ $line['key'] === 'channel' ? __(':name (قناة إضافية)', ['name' => \App\Models\CoreService::query()->where('key', $line['service'] ?? '')->first()?->label() ?? '']) : ($line['key'] === 'base' ? __('الاشتراك الأساسي').' ('.\App\Models\CoreService::query()->whereIn('key', array_diff($sv['services'] ?? [], array_column($sv['channel_discounts'] ?? [], 'service')))->orderBy('sort')->get()->map(fn ($c) => $c->label())->implode(app()->isLocale('ar') ? '، ' : ', ').')' : (\App\Models\CoreService::query()->where('key', $line['key'])->first()?->label() ?? $line['name'])) }}@if ($line['extra_branches'] > 0) ({{ trans_choice(\App\Models\SubscriptionCharge::CHOICES['branches'], $line['extra_branches'], ['count' => $line['extra_branches']]) }})@endif</td><td>{{ $cyc }}</td><td><bdi>{{ $period }}</bdi></td><td class="num"><bdi>{{ $f($line['amount']) }}</bdi></td></tr>
            @endforeach
            @foreach ($sv['channel_discounts'] ?? [] as $d)<tr><td>{{ __('خصم القناة الإضافية :pct%', ['pct' => \App\Platform\ServicePricing::pctLabel((float) ($sv['channel_pct'] ?? 50))]) }}</td><td>{{ $cyc }}</td><td><bdi>{{ $period }}</bdi></td><td class="num"><bdi>−{{ $f($d['amount']) }}</bdi></td></tr>@endforeach
            @if ($sv['bundle'] > 0)<tr><td>{{ __('خصم الجمع :pct%', ['pct' => rtrim(rtrim(number_format($sv['bundle_pct'], 1), '0'), '.')]) }}</td><td>{{ $cyc }}</td><td><bdi>{{ $period }}</bdi></td><td class="num"><bdi>−{{ $f($sv['bundle']) }}</bdi></td></tr>@endif
            @if ($sv['registers_amount'] > 0)<tr><td>{{ trans_choice(\App\Models\SubscriptionCharge::CHOICES['registers'], $sv['extra_registers'], ['count' => $sv['extra_registers']]) }}</td><td>{{ $cyc }}</td><td><bdi>{{ $period }}</bdi></td><td class="num"><bdi>{{ $f($sv['registers_amount']) }}</bdi></td></tr>@endif
            @if ($sv['users_amount'] > 0)<tr><td>{{ trans_choice(\App\Models\SubscriptionCharge::CHOICES['users'], $sv['extra_users'], ['count' => $sv['extra_users']]) }}</td><td>{{ $cyc }}</td><td><bdi>{{ $period }}</bdi></td><td class="num"><bdi>{{ $f($sv['users_amount']) }}</bdi></td></tr>@endif
            @if (($sv['charges_total'] ?? 0) > 0)<tr><td>{{ __('إضافات أثناء الفترة السابقة (بنسبة المدة)') }}</td><td>{{ __('مرة واحدة') }}</td><td>—</td><td class="num"><bdi>{{ $f($sv['charges_total']) }}</bdi></td></tr>@endif
        </tbody>
        @else
        <tbody><tr>
            <td>{{ match ($p->purpose) { 'addon' => __('إضافة: :name', ['name' => __(\App\Support\Addons::name((string) $p->addon_key))]), 'credits' => __('شحن رصيد الرسائل (:amount ريال رصيدًا)', ['amount' => number_format((float) $p->credits, 2)]), 'wallet' => __('شحن رصيد الخدمات'), 'service' => __('خدمة المنصة: :name', ['name' => $p->serviceOrder?->title()]), default => __('اشتراك المنصة — :plan', ['plan' => $p->plan?->name]) } }}</td>
            <td>{{ in_array($p->purpose, ['credits', 'service', 'wallet'], true) ? __('مرة واحدة') : __(($p->purpose === 'addon' ? \App\Models\AddonSubscription::CYCLES : \App\Models\Subscription::CYCLES)[$p->cycle] ?? $p->cycle) }}</td>
            <td><bdi>{{ $period }}</bdi></td>
            @php $b = $p->purpose === 'subscription' && is_array($p->breakdown) && ($p->breakdown['extra_count'] ?? 0) > 0 ? $p->breakdown : null; @endphp
            <td class="num"><bdi>{{ $f($b ? $b['base'] : ($p->list_amount ?? $p->amount)) }}</bdi></td>
        </tr>
        @if ($b)
            {{-- الأنشطة الإضافية بعد النشاط الأول المشمول (TAS-3164) --}}
            <tr data-extra-activities>
                <td>{{ __('أنشطة إضافية: :count × :unit ريال', ['count' => $b['extra_count'], 'unit' => $f($b['extra_unit'])]) }}</td>
                <td>{{ __(\App\Models\Subscription::CYCLES[$p->cycle] ?? $p->cycle) }}</td>
                <td><bdi>{{ $period }}</bdi></td>
                <td class="num"><bdi>{{ $f($b['extra']) }}</bdi></td>
            </tr>
        @endif
        </tbody>
        @endif
    </table>

    <table class="totals">
        @if ((float) $p->discount > 0)<tr><td>{{ __('الخصم') }}</td><td class="num"><bdi>−{{ $f($p->discount) }}</bdi></td></tr>@endif
        @if ($vatRate)
            <tr><td>{{ __('الإجمالي قبل الضريبة') }}</td><td class="num"><bdi>{{ $f($p->amount - $vat) }}</bdi></td></tr>
            <tr><td>{{ __('ضريبة القيمة المضافة :rate%', ['rate' => $vatRate]) }}</td><td class="num"><bdi>{{ $f($vat) }}</bdi></td></tr>
        @endif
        <tr><td>{{ __('الإجمالي') }} ({{ $p->currency }})</td><td class="num"><bdi>{{ $f($p->amount) }}</bdi></td></tr>
    </table>

    @if ($refunded > 0.004)
    <div class="credit" data-credit-note>
        <div style="font-weight:bold;font-size:14px">{{ __('إشعار دائن') }} <bdi dir="ltr">CN-{{ $p->merchant_reference }}</bdi></div>
        <div class="muted">{{ __('مقابل الفاتورة :number', ['number' => $p->merchant_reference]) }}@if ($p->refunded_at) · {{ __('تاريخ الاسترداد') }}: <bdi>{{ $p->refunded_at->timezone($tz)->format('Y-m-d H:i') }}</bdi>@endif</div>
        <table class="totals" style="margin-top:6px">
            @if ($vatRate)
                <tr><td>{{ __('المسترد قبل الضريبة') }}</td><td class="num"><bdi>−{{ $f($refunded - $refundVat) }}</bdi></td></tr>
                <tr><td>{{ __('ضريبة القيمة المضافة :rate%', ['rate' => $vatRate]) }}</td><td class="num"><bdi>−{{ $f($refundVat) }}</bdi></td></tr>
            @endif
            <tr><td>{{ __('المبلغ المسترد') }} ({{ $p->currency }})</td><td class="num"><bdi>−{{ $f($refunded) }}</bdi></td></tr>
            <tr><td>{{ __('الصافي بعد الاسترداد') }}</td><td class="num"><bdi>{{ $f((float) $p->amount - $refunded) }}</bdi></td></tr>
        </table>
    </div>
    @endif

    <div class="foot">{{ __('مرجع العملية') }}: <bdi dir="ltr">{{ $p->gateway_id ?: '—' }}</bdi> · {{ __('صدرت إلكترونيًا ولا تحتاج توقيعًا.') }}</div>
</div>
</body>
</html>
