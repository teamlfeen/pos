{{-- ورقة تجهيز طلب المتجر (TAS-3779)، مستند داخلي للمستودع بلا شعار: رقم الطلب وباركوده، والأصناف بكمياتها وأكوادها وخياراتها وملاحظاتها، بلا أسعار.
     حراري 80/58 (.r بعرض المنطقة القابلة للطباعة) أو A4، ونافذة المعاينة تنقل المقاسات من الشريط إلى رأسها --}}
@php
    $mm = $width == 58 ? 48 : 72;
    $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 3), '0'), '.');
    $tz = config('app.display_timezone');
    $code = function ($i) {
        $p = $i->product;
        $unit = $p?->units->first(fn ($u) => $u->name === $i->unit_name && $u->barcode);
        return array_values(array_filter([$p?->sku, $unit?->barcode ?? $p?->barcodes->first()?->barcode]));
    };
    $total = $order->items->sum(fn ($i) => (float) $i->quantity);
    // طلب شركة الشحن (BUG-4955): الورقة «بيان الشحنة» ترافق الشحنة بدل الفاتورة، والفاتورة الضريبية تصدر بعد التسليم
    $slip = (bool) $order->shipping_carrier_id;
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
@include('partials.print-fonts')
<title>{{ $slip ? __('بيان الشحنة') : __('قائمة التجهيز') }} {{ $order->number }}</title>
<style>
    * { box-sizing: border-box; }
    body { margin: 0; background: #e4e4e7; color: #000; font-family: "Cairo", system-ui, -apple-system, "Segoe UI", Tahoma, sans-serif; }
    @if ($a4)
        @page { size: A4; margin: 12mm; }
        .r { width: 186mm; margin: 12px auto; background: #fff; padding: 10mm; font-size: 11pt; }
        .bc svg { height: 14mm; width: 70mm; }
    @else
        @page { size: {{ $mm }}mm 297mm; margin: 0; }
        .r { width: {{ $mm }}mm; margin: 0 auto; background: #fff; padding: 3mm 3mm 4mm; font-size: {{ $width == 58 ? 10.5 : 12 }}px; }
        .bc svg { height: 12mm; width: 100%; }
    @endif
    .c { text-align: center; }
    .h1 { font-size: 1.35em; font-weight: 800; }
    .mono { font-family: "Courier New", ui-monospace, monospace; direction: ltr; unicode-bidi: isolate; letter-spacing: .5px; }
    .muted { color: #333; font-size: .9em; }
    .bc { text-align: center; margin: 2mm 0 1mm; }
    .bc svg { display: inline-block; }
    .meta { display: grid; grid-template-columns: auto 1fr; gap: .5mm 3mm; margin: 2mm 0; align-items: baseline; }
    .meta b { font-weight: 700; }
    .meta .mono { white-space: nowrap; font-size: .9em; }
    hr { border: 0; border-top: 1px dashed #000; margin: 2mm 0; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: start; font-size: .85em; border-bottom: 1px solid #000; padding: 1mm .5mm; }
    td { vertical-align: top; padding: 1.5mm .5mm; border-bottom: 1px dotted #777; }
    td.q { text-align: center; font-weight: 800; font-size: 1.2em; white-space: nowrap; }
    td.k { width: 6mm; text-align: center; font-size: 1.3em; }
    .note { margin-top: 1mm; border: 1px solid #000; border-radius: 1mm; padding: .5mm 1.5mm; font-size: .9em; }
    .sum { display: flex; justify-content: space-between; font-weight: 800; margin-top: 2mm; }
    .sign { margin-top: 4mm; display: grid; grid-template-columns: 1fr 1fr; gap: 3mm; font-size: .85em; }
    .sign div { border-top: 1px solid #000; padding-top: 1mm; }
    .toolbar { text-align: center; padding: 10px; }
    .toolbar button, .toolbar a { display: inline-block; padding: 8px 14px; border-radius: 10px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; cursor: pointer; margin: 0 3px; }
    .toolbar a.on { border-color: #000; font-weight: bold; }
    @media print { body { background: #fff; } .toolbar { display: none; } .r { margin: 0 auto; } }
</style>
</head>
<body>
<div class="toolbar" data-pd-toolbar dir="{{ \App\Support\Locales::dir() }}">
    <button type="button" onclick="window.print()">{{ __('طباعة') }}</button>
    @foreach ($formats as $f)<a href="{{ $f['url'] }}" data-pd-format @class(['on' => $f['active']]) @if ($f['active']) data-pd-active @endif>{{ $f['label'] }}</a>@endforeach
</div>
{{-- الورقة عربية كبقية المستندات المطبوعة مهما كانت لغة الواجهة، والشريط أعلاه بلغتها --}}
@php $uiLocale = app()->getLocale(); app()->setLocale('ar'); @endphp
<div class="r" data-pick-list @if ($slip) data-shipment-slip @endif>
    <div class="c h1">{{ $slip ? 'بيان الشحنة' : 'قائمة التجهيز' }}</div>
    @php $shop = $order->store?->name ?: $est->displayName(); $br = $order->branch?->name; @endphp
    <div class="c muted">{{ $shop }}@if ($br && ! str_contains($shop, $br)) — {{ $br }}@endif</div>
    <div class="bc">{!! \App\Support\Barcode::code128Svg($order->number, 50, $width == 58 && ! $a4 ? 1.2 : 1.6) !!}<div class="mono" style="font-weight:800">{{ $order->number }}</div></div>
    <div class="meta">
        <span>التاريخ</span><b class="mono" style="text-align:right">{{ $order->created_at?->timezone($tz)->format('Y-m-d H:i') }}</b>
        <span>العميل</span><b>{{ $order->customer_name }}</b>
        <span>الاستلام</span><b>{{ \App\Models\OnlineOrder::FULFILMENTS[$order->fulfilment] ?? $order->fulfilment }}@if ($order->carrier_name) — {{ $order->carrier_name }}@endif</b>
        @if ($order->location)<span>موقع التجهيز</span><b>{{ $order->location->name }}</b>@endif
        @if ($slip)
            @if ($order->customer_phone)<span>الجوال</span><b class="mono" style="text-align:right">{{ $order->customer_phone }}</b>@endif
            @if ($order->city || $order->address)<span>العنوان</span><b>{{ trim(($order->city ? $order->city.' — ' : '').$order->address, ' —') }}</b>@endif
            @if ($order->awb)<span>البوليصة</span><b class="mono" style="text-align:right">{{ $order->awb }}</b>@endif
        @endif
    </div>
    @if ($order->notes)<div class="note">ملاحظة العميل: {{ $order->notes }}</div>@endif
    <hr>
    <table data-pick-items>
        <thead><tr><th class="k">✓</th><th>الصنف</th><th style="text-align:center">الكمية</th></tr></thead>
        <tbody>
        @foreach ($order->items as $i)
            <tr>
                <td class="k">☐</td>
                <td>
                    <b>{{ $i->name }}</b>
                    @if ($codes = $code($i))<div class="mono muted" style="text-align:right">{!! implode($width == 58 && ! $a4 ? '<br>' : ' · ', array_map('e', $codes)) !!}</div>@endif
                    @if ($st = $i->product?->storageLabel())<div class="muted">{{ $st }}</div>@endif
                    @if ($i->modifiers)<div class="muted">+ {{ $i->modifiersText() }}</div>@endif
                    @if ($i->note)<div class="note">✎ {{ $i->note }}</div>@endif
                </td>
                <td class="q">{{ $qty($i->quantity) }}@if ($i->unit_name)<div class="muted" style="font-weight:400;font-size:.7em">{{ $i->unit_name }}</div>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <div class="sum"><span>عدد الأصناف: {{ $order->items->count() }}</span><span>إجمالي القطع: {{ $qty($total) }}</span></div>
    <div class="sign"><div>جهّزه</div><div>راجعه</div></div>
    @if ($slip)<div class="c muted" style="margin-top:3mm">هذا البيان ليس فاتورة ضريبية، وتصدر الفاتورة بعد تسليم الشحنة.</div>@endif
</div>
@php app()->setLocale($uiLocale); @endphp
@unless ($a4)@include('partials.thermal-page', ['mm' => $mm])@endunless
@if (request()->boolean('autoprint'))
    <script>addEventListener('load', () => (document.fonts?.ready ?? Promise.resolve()).then(() => print()));</script>
@endif
</body>
</html>
