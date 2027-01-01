@php
    use App\Support\InvoiceView as V;
    $tz = config('app.display_timezone');
    $a4 = $format === 'a4';
    $w = $width;
    $phone = $invoice->party?->phone;
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ورقة فسح {{ $invoice->number }}</title>
{{-- ورقة فسح لكل مكان صرف: يستلم بها العميل الأصناف من المستودع أو الفرع الآخر --}}
<style>
    * { box-sizing: border-box; }
    body { margin: 0; font-family: 'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; color: #000; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; }
    .n { text-align: left; direction: ltr; white-space: nowrap; }
    .mono { direction: ltr; unicode-bidi: embed; }
    .b { font-weight: bold; }
    .c { text-align: center; }
    .toolbar { text-align: center; padding: 10px; }
    .toolbar button, .toolbar a { display: inline-block; padding: 8px 14px; border-radius: 999px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; font-size: 13px; cursor: pointer; margin: 0 3px; }
    .toolbar .primary { background: #09090b; color: #fff; border-color: #09090b; }
    .copy { display: inline-block; border: 1.5px solid #000; border-radius: 6px; padding: 1px 8px; font-weight: bold; }
@if ($a4)
    @page { size: A4; margin: 10mm; }
    body { background: #f4f4f5; font-size: 12px; line-height: 1.45; color: #18181b; }
    .page { background: #fff; max-width: 210mm; margin: 0 auto 14px; padding: 12mm 13mm; }
    .page + .page { page-break-before: always; }
    .muted { color: #71717a; }
    .en { color: #a1a1aa; font-size: 9px; direction: ltr; }
    .brand { font-size: 17px; font-weight: bold; }
    .title { font-size: 22px; font-weight: bold; line-height: 1.2; }
    .rule { border-top: 2px solid #18181b; margin: 10px 0 12px; }
    .meta td { border: 1px solid #e4e4e7; padding: 6px 9px; background: #fafafa; }
    .meta .k { font-size: 9.5px; color: #71717a; }
    .meta .v { font-size: 12.5px; font-weight: bold; margin-top: 1px; }
    .from { border: 2px solid #18181b; border-radius: 10px; padding: 10px 14px; margin-top: 10px; }
    .from .k { font-size: 10.5px; color: #52525b; }
    .from .v { font-size: 18px; font-weight: bold; }
    .items { margin-top: 12px; }
    .items th { background: #f4f4f5; font-size: 10.5px; padding: 6px; text-align: right; border-top: 1px solid #d4d4d8; border-bottom: 2px solid #18181b; }
    .items th.n { text-align: left; }
    .items td { padding: 7px 6px; border-bottom: 1px solid #e4e4e7; }
    .items .sub { color: #71717a; font-size: 9.5px; }
    .items .qty { font-size: 15px; font-weight: bold; }
    .box { display: inline-block; width: 16px; height: 16px; border: 1.5px solid #52525b; border-radius: 3px; }
    .sig { margin-top: 22px; }
    .sig td { border: 1px solid #d4d4d8; padding: 8px 11px; height: 86px; width: 33.33%; }
    .sig .h { font-weight: bold; font-size: 11px; }
    .sig .line { color: #71717a; font-size: 10.5px; margin-top: 10px; }
    .foot { border-top: 1px solid #e4e4e7; margin-top: 14px; padding-top: 8px; font-size: 10px; color: #71717a; }
    @media print { body { background: #fff; } .toolbar { display: none; } .page { padding: 0; margin: 0; } }
@else
    @page { size: {{ $w == 58 ? 48 : 72 }}mm 297mm; margin: 0; }
    body { background: #e4e4e7; }
    .r { width: {{ $w == 58 ? 48 : 72 }}mm; margin: 0 auto 8px; background: #fff; padding: 3mm {{ $w == 58 ? 2 : 3 }}mm; font-size: {{ $w == 58 ? 10 : 11.5 }}px; }
    .r + .r { page-break-before: always; }
    .lg { font-size: 1.35em; }
    hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
    td { padding: 1px 0; }
    .from { border: 1.5px solid #000; border-radius: 6px; padding: 4px 6px; margin: 4px 0; text-align: center; }
    .from .v { font-size: 1.3em; font-weight: bold; }
    .it td { padding: 3px 0; border-bottom: 1px dotted #a1a1aa; }
    .sig { margin-top: 10px; }
    .sig div { margin-top: 14px; border-top: 1px solid #000; padding-top: 2px; font-size: .9em; }
    @media print { body { background: #fff; } .toolbar { display: none; } .r { margin: 0; } }
@endif
</style>
</head>
<body>
<div class="toolbar" dir="{{ \App\Support\Locales::dir() }}">
    <button type="button" class="primary" onclick="window.print()">{{ __('طباعة') }}</button>
    @if ($a4)
        <a href="?{{ http_build_query(array_merge(request()->only('location'), ['format' => 'thermal'])) }}">{{ __('طباعة حرارية') }}</a>
    @else
        <a href="?{{ http_build_query(array_merge(request()->only('location'), ['format' => 'thermal', 'width' => 58])) }}">{{ __('58 ملم') }}</a>
        <a href="?{{ http_build_query(array_merge(request()->only('location'), ['format' => 'thermal', 'width' => 80])) }}">{{ __('80 ملم') }}</a>
        <a href="?{{ http_build_query(array_merge(request()->only('location'), ['format' => 'a4'])) }}">A4</a>
    @endif
    <a href="{{ $backUrl }}">{{ __('رجوع') }}</a>
</div>

@foreach ($slips as $s)
    @php
        $slip = $s['slip'];
        $loc = $s['location'];
        $units = $s['items']->sum('quantity');
        // التوصيل (TAS-2903): عنوان العميل المحفوظ مع الفاتورة
        $ship = $s['items']->contains(fn ($r) => $r['item']->fulfilment === 'delivery') ? ($invoice->meta['delivery'] ?? []) : null;
    @endphp
    @if ($a4)
        <div class="page">
            @include('partials.print-brand', ['doc' => 'release_slip', 'part' => 'top', 'fmt' => 'a4'])
            <table>
                <tr>
                    <td style="width:50%">
                        <div class="brand">{{ $est->name }}</div>
                        <div class="muted">{{ $invoice->branch->name }}@if ($invoice->branch->phone) · <span class="mono">{{ $invoice->branch->phone }}</span>@endif</div>
                    </td>
                    <td style="width:30%">
                        <div class="title">ورقة فسح بضاعة</div>
                        <div class="en" style="font-size:11px">Goods Release Note</div>
                        @if ($slip->prints > 1)<div style="margin-top:4px"><span class="copy">نسخة مكررة ({{ $slip->prints }})</span></div>@endif
                    </td>
                    <td style="width:20%;text-align:left"><img src="{{ $barcode }}" style="width:150px;height:38px" alt="{{ $invoice->number }}"><div class="mono" style="font-size:10px;text-align:left">{{ $invoice->number }}</div></td>
                </tr>
            </table>
            <div class="rule"></div>
            <table class="meta">
                <tr>
                    <td style="width:22%"><div class="k">رقم الورقة <span class="en">Release No.</span></div><div class="v mono" style="text-align:right">{{ $slip->number }}</div></td>
                    <td style="width:22%"><div class="k">رقم الفاتورة <span class="en">Invoice No.</span></div><div class="v mono" style="text-align:right">{{ $invoice->number }}</div></td>
                    <td style="width:20%"><div class="k">تاريخ الفاتورة <span class="en">Date</span></div><div class="v mono" style="text-align:right">{{ $invoice->issued_at->timezone($tz)->format('Y-m-d H:i') }}</div></td>
                    <td style="width:36%"><div class="k">العميل <span class="en">Customer</span></div><div class="v">{{ $invoice->buyer_name ?: 'عميل نقدي' }}@if ($phone) · <span class="mono">{{ $phone }}</span>@endif</div></td>
                </tr>
            </table>
            <div class="from">
                <table><tr>
                    <td><div class="k">تُستلم البضاعة من <span class="en">Release from</span></div><div class="v">{{ $loc->name }}</div></td>
                    <td style="text-align:left;vertical-align:middle"><div class="b">{{ $loc->branch?->name }}</div><div class="muted">{{ App\Models\Location::TYPES[$loc->type] ?? '' }}</div></td>
                </tr></table>
            </div>
            @if ($ship !== null)
                <div class="from"><div class="k">توصيل إلى <span class="en">Deliver to</span></div><div class="v" style="font-size:14px">@if ($ship['label'] ?? null)<b>{{ $ship['label'] }}</b> — @endif{{ $ship['address'] ?? '—' }}</div>@if (($ship['contact'] ?? null) || ($ship['phone'] ?? null))<div>{{ $ship['contact'] ?? '' }}@if ($ship['phone'] ?? null) <span class="mono">{{ $ship['phone'] }}</span>@endif</div>@endif
                    @if ($via = \App\Services\PosDelivery::channelLine($ship, true))<div style="margin-top:4px"><span class="k">منفذ التوصيل <span class="en">Delivery by</span></span> <b>{{ $via }}</b></div>@endif
                    @if ($ship['notes'] ?? null)<div class="muted">{{ $ship['notes'] }}</div>@endif</div>
            @endif
            <table class="items">
                <thead><tr>
                    <th style="width:28px">#</th>
                    <th>الصنف <span class="en">Item</span></th>
                    <th style="width:110px">الرمز <span class="en">SKU</span></th>
                    <th style="width:80px">الوحدة <span class="en">Unit</span></th>
                    <th class="n" style="width:80px">الكمية <span class="en">Qty</span></th>
                    <th style="width:60px;text-align:center">سُلِّم <span class="en">Done</span></th>
                </tr></thead>
                <tbody>
                @foreach ($s['items'] as $i => $r)
                    <tr>
                        <td class="muted">{{ $i + 1 }}</td>
                        <td><div class="b">{{ $r['item']->name }}</div>@if ($r['item']->fulfilment)<div class="sub"><b>{{ $r['item']->fulfilmentLabel() }}</b></div>@endif @if ($r['item']->serials)<div class="sub mono">SN: {{ implode(' · ', $r['item']->serials) }}</div>@endif @if ((float) $r['quantity'] < (float) $r['item']->quantity)<div class="sub">بعد مرتجع {{ V::qty((float) $r['item']->quantity - $r['quantity']) }}</div>@endif</td>
                        <td class="mono" style="text-align:right">{{ $r['item']->product?->sku }}</td>
                        <td>{{ $r['item']->unit_name }}</td>
                        <td class="n qty">{{ V::qty($r['quantity']) }}</td>
                        <td class="c"><span class="box"></span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div style="margin-top:6px" class="muted">عدد الأصناف {{ $s['items']->count() }} · مجموع الكميات {{ V::qty($units) }}</div>
            <table class="sig">
                <tr>
                    <td><div class="h">المستلم <span class="en">Received by</span></div><div class="line">الاسم: ......................................</div><div class="line">التوقيع: ....................................</div></td>
                    <td><div class="h">أمين المستودع <span class="en">Storekeeper</span></div><div class="line">الاسم: ......................................</div><div class="line">التوقيع: ....................................</div></td>
                    <td><div class="h">تاريخ التسليم <span class="en">Released on</span></div><div class="line">التاريخ: ....../....../..........</div><div class="line">الوقت: ...........:...........</div></td>
                </tr>
            </table>
            <div class="foot">تُسلَّم البضاعة مرة واحدة بهذه الورقة، وتُحفظ لدى المستودع بعد التوقيع. أصدرها {{ $invoice->user->name }} · {{ $invoice->branch->name }} · طُبعت {{ $slip->last_printed_at->timezone($tz)->format('Y-m-d H:i') }}</div>
            @include('partials.print-brand', ['doc' => 'release_slip', 'part' => 'bottom', 'fmt' => 'a4'])
        </div>
    @else
        <div class="r">
            @include('partials.print-brand', ['doc' => 'release_slip', 'part' => 'top', 'fmt' => $w])
            <div class="c b lg">{{ $est->name }}</div>
            <div class="c">{{ $invoice->branch->name }}</div>
            <hr>
            <div class="c b lg">ورقة فسح بضاعة</div>
            @if ($slip->prints > 1)<div class="c" style="margin-top:2px"><span class="copy">نسخة مكررة ({{ $slip->prints }})</span></div>@endif
            <table style="margin-top:3px">
                <tr><td>رقم الورقة</td><td class="n">{{ $slip->number }}</td></tr>
                <tr><td>الفاتورة</td><td class="n b">{{ $invoice->number }}</td></tr>
                <tr><td>التاريخ</td><td class="n">{{ $invoice->issued_at->timezone($tz)->format('Y-m-d H:i') }}</td></tr>
                <tr><td>العميل</td><td style="text-align:left">{{ $invoice->buyer_name ?: 'عميل نقدي' }}</td></tr>
                @if ($phone)<tr><td>الجوال</td><td class="n">{{ $phone }}</td></tr>@endif
                <tr><td>الكاشير</td><td style="text-align:left">{{ $invoice->user->name }}</td></tr>
            </table>
            <div class="from"><div>تُستلم من</div><div class="v">{{ $loc->name }}</div>@if ($loc->branch)<div>{{ $loc->branch->name }}</div>@endif</div>
            @if ($ship !== null)<div class="from"><div>توصيل إلى</div><div class="b">@if ($ship['label'] ?? null){{ $ship['label'] }} — @endif{{ $ship['address'] ?? '—' }}</div>@if ($ship['contact'] ?? null)<div>{{ $ship['contact'] }}</div>@endif @if ($ship['phone'] ?? null)<div dir="ltr">{{ $ship['phone'] }}</div>@endif @if ($via = \App\Services\PosDelivery::channelLine($ship, true))<div>المنفذ: <b>{{ $via }}</b></div>@endif @if ($ship['notes'] ?? null)<div>{{ $ship['notes'] }}</div>@endif</div>@endif
            <table class="it">
                @foreach ($s['items'] as $r)
                    <tr>
                        <td><span class="b">{{ $r['item']->name }}</span>@if ($r['item']->fulfilment)<div style="font-size:.85em">[{{ $r['item']->fulfilmentLabel() }}]</div>@endif @if ($r['item']->product?->sku)<div class="mono" style="font-size:.85em;text-align:right">{{ $r['item']->product->sku }}</div>@endif @if ($r['item']->serials)<div class="mono" style="font-size:.85em;word-break:break-all;text-align:right">SN: {{ implode(' · ', $r['item']->serials) }}</div>@endif</td>
                        <td class="b" style="text-align:left;white-space:nowrap;font-size:1.2em;padding-inline-start:6px"><span class="mono">{{ V::qty($r['quantity']) }}</span> <span style="font-weight:normal;font-size:.8em">{{ $r['item']->unit_name }}</span></td>
                    </tr>
                @endforeach
            </table>
            <div style="margin-top:3px">عدد الأصناف {{ $s['items']->count() }} · مجموع الكميات {{ V::qty($units) }}</div>
            <div class="sig">
                <div>المستلم: الاسم والتوقيع</div>
                <div>أمين المستودع: الاسم والتوقيع</div>
            </div>
            <hr>
            <div class="c"><img src="{{ $barcode }}" style="width:{{ $w - 14 }}mm;height:10mm" alt="{{ $invoice->number }}"></div>
            <div class="c" style="font-size:.9em;margin-top:2px">تُسلَّم البضاعة مرة واحدة بهذه الورقة.</div>
            @include('partials.print-brand', ['doc' => 'release_slip', 'part' => 'bottom', 'fmt' => $w])
        </div>
    @endif
@endforeach
@unless ($a4)@include('partials.thermal-page', ['mm' => $w == 58 ? 48 : 72])@endunless
@if (request()->boolean('autoprint'))
    <script>addEventListener('load', () => (document.fonts?.ready ?? Promise.resolve()).then(() => print()));</script>
@endif
</body>
</html>
