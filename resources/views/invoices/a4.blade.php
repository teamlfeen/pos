@php use App\Support\InvoiceView as V; @endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} {{ $invoice->number }}</title>
<style>
    @unless ($forPdf) @page { size: A4; margin: 12mm; } @endunless
    * { box-sizing: border-box; }
    body { font-family: {!! $forPdf ? 'xbriyaz, dejavusans' : "'IBM Plex Sans Arabic', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif" !!}; color: #18181b; font-size: 12px; margin: 0; background: {{ $forPdf ? '#fff' : '#f4f4f5' }}; }
    .page { background: #fff; max-width: 210mm; margin: 0 auto; padding: {{ $forPdf ? '0' : '14mm' }}; }
    table { width: 100%; border-collapse: collapse; }
    .head td { vertical-align: top; }
    .brand { font-size: 20px; font-weight: bold; }
    .muted { color: #71717a; }
    .title { font-size: 18px; font-weight: bold; color: #09090b; }
    .box { border: 1px solid #e4e4e7; border-radius: 6px; padding: 8px 10px; }
    .items th { background: #f4f4f5; color: #52525b; font-weight: bold; padding: 7px 6px; border-bottom: 1px solid #d4d4d8; text-align: right; }
    .items td { padding: 7px 6px; border-bottom: 1px solid #e4e4e7; }
    .num { text-align: left; direction: ltr; white-space: nowrap; }
    .items th.num { text-align: left; }
    .totals td { padding: 5px 8px; }
    .grand td { font-size: 15px; font-weight: bold; border-top: 2px solid #09090b; }
    .badge { display: inline-block; padding: 2px 8px; border-radius: 10px; background: #ecfdf5; color: #047857; font-size: 11px; }
    .toolbar { max-width: 210mm; margin: 12px auto; text-align: left; }
    .toolbar a, .toolbar button { display: inline-block; margin-inline-start: 6px; padding: 8px 14px; border-radius: 10px; border: 1px solid #d4d4d8; background: #fff; color: #18181b; text-decoration: none; font: inherit; cursor: pointer; }
    .toolbar .primary { background: #09090b; color: #fff; border-color: #09090b; }
    @media print { body { background: #fff; } .toolbar { display: none; } .page { padding: 0; } }
    .url { word-break: break-all; }
    @unless ($forPdf)
    /* الرابط العام يفتحه العميل من جواله: الأقسام فوق بعض، وجدول الأصناف يمرر أفقيًا */
    @media screen and (max-width: 640px) {
        .page { padding: 16px; }
        .toolbar { padding: 0 12px; }
        .page > table:not(.items) > tbody > tr > td { display: block; width: 100% !important; padding: 0 !important; text-align: right !important; margin-bottom: 10px; }
        .items { display: block; overflow-x: auto; }
        .brand { font-size: 17px; }
    }
    @endunless
</style>
</head>
<body>
@unless ($forPdf)
    <div class="toolbar">
        <button type="button" class="primary" onclick="window.print()">{{ __('طباعة') }}</button>
        <a href="{{ $pdfUrl ?? '#' }}">{{ __('تحميل PDF') }}</a>
        @isset($thermalUrl)<a href="{{ $thermalUrl }}">{{ __('طباعة حرارية') }}</a>@endisset
    </div>
@endunless
<div class="page">
    <table class="head">
        <tr>
            <td style="width:60%">
                <div class="brand">{{ $est->name }}</div>
                @if ($est->name_en)<div class="muted">{{ $est->name_en }}</div>@endif
                <div class="muted" style="margin-top:4px">{{ $invoice->branch->name }}@if ($invoice->branch->phone) · {{ $invoice->branch->phone }}@endif</div>
                <div class="muted">{{ collect($est->address ?? [])->filter()->implode('، ') }}</div>
                <div style="margin-top:4px">الرقم الضريبي: <b>{{ $est->vat_number }}</b> · السجل التجاري: {{ $est->cr_number }}</div>
            </td>
            <td style="text-align:left">
                <img src="{{ $zatcaQr }}" style="width:110px;height:110px" alt="QR">
            </td>
        </tr>
    </table>

    <table style="margin-top:12px">
        <tr>
            <td><span class="title">{{ $title }}</span> <span class="muted">{{ $titleEn }}</span></td>
            <td style="text-align:left"><img src="{{ $barcode }}" style="height:34px;width:200px" alt="{{ $invoice->number }}"></td>
        </tr>
    </table>

    <table style="margin-top:8px">
        <tr>
            <td style="width:50%;padding-left:6px">
                <div class="box">
                    <div>رقم الفاتورة: <b dir="ltr">{{ $invoice->number }}</b></div>
                    <div>التاريخ: <span dir="ltr">{{ $invoice->issued_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</span></div>
                    @if ($invoice->due_date && (float) $invoice->total - (float) $invoice->paid > 0.004)<div>تاريخ الاستحقاق: <b dir="ltr">{{ $invoice->due_date->format('Y-m-d') }}</b></div>@endif
                    <div>الصندوق: {{ $invoice->cashRegister?->name }} · الكاشير: {{ $invoice->user->name }}</div>
                    @if ($invoice->originalInvoice)<div>{{ $originalLabel }}: <b dir="ltr">{{ $invoice->originalInvoice->number }}</b></div>@endif
                </div>
            </td>
            <td style="width:50%;padding-right:6px">
                <div class="box">
                    <div>العميل: <b>{{ $invoice->buyer_name ?? 'عميل نقدي' }}</b></div>
                    @if ($invoice->buyer_vat_number)<div>الرقم الضريبي للعميل: {{ $invoice->buyer_vat_number }}</div>@endif
                    @if ($invoice->party?->cr_number)<div>السجل التجاري: {{ $invoice->party->cr_number }}</div>@endif
                    @if ($invoice->party?->phone)<div>الجوال: <span dir="ltr">{{ $invoice->party->phone }}</span></div>@endif
                </div>
            </td>
        </tr>
    </table>

    <table class="items" style="margin-top:12px">
        <thead>
        <tr><th>#</th><th>الصنف</th><th class="num">الكمية</th><th class="num">السعر</th><th class="num">الخصم</th><th class="num">الضريبة</th><th class="num">الإجمالي</th></tr>
        </thead>
        <tbody>
        @foreach ($invoice->items as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $item->name }}@if ($item->promotion_name)<div class="muted" style="font-size:10px">عرض: {{ $item->promotion_name }} (−{{ V::money($item->promotion_discount) }})</div>@endif @if ($item->serials)<div class="muted" dir="ltr" style="font-size:10px;word-break:break-all">SN/IMEI: {{ implode(' · ', $item->serials) }}</div>@endif</td>
                <td class="num">{{ V::qty($item->quantity) }}{{ $item->unitSuffix() }}</td>
                <td class="num">{{ V::money($item->unit_price) }}</td>
                <td class="num">{{ V::money($item->discount) }}</td>
                <td class="num">{{ V::money($item->vat) }} <span class="muted">({{ (float) $item->vat_rate }}%)</span></td>
                <td class="num"><b>{{ V::money($item->line_total) }}</b></td>
            </tr>
        @endforeach
        </tbody>
    </table>

    {{-- أسباب الإعفاء/النسبة الصفرية لازم تظهر في الفاتورة --}}
    @php $exempt = $invoice->items->filter(fn ($i) => $i->tax_category && $i->tax_category !== 'S')->groupBy(fn ($i) => \App\Models\TaxRate::CATEGORIES[$i->tax_category].' — '.($i->tax_exemption_reason ?? '')); @endphp
    @if ($exempt->isNotEmpty())
        <div class="box" style="margin-top:10px">
            @foreach ($exempt as $reason => $items)
                <div><b>{{ $reason }}:</b> <span class="muted">{{ $items->pluck('name')->implode('، ') }}</span></div>
            @endforeach
        </div>
    @endif

    @php $warranties = $invoice->kind === 'sale' ? $invoice->items->filter->hasWarranty() : collect(); @endphp
    @if ($warranties->isNotEmpty())
        <div class="box" style="margin-top:10px">
            <b>الضمان</b>
            @foreach ($warranties as $item)
                <div style="margin-top:4px">
                    <b>{{ $item->name }}</b>@if ($item->serials) <span class="muted" dir="ltr">SN {{ implode(' · ', $item->serials) }}</span>@elseif ($item->serial_number) <span class="muted" dir="ltr">S/N {{ $item->serial_number }}</span>@endif — {{ $item->warrantyText() }}
                    @if ($item->warranty_by === 'agent' && $item->warrantyAgent)
                        <div class="muted">الوكيل: {{ $item->warrantyAgent->name }}@if ($item->warrantyAgent->phone) · <span dir="ltr">{{ $item->warrantyAgent->phone }}</span>@endif @if ($item->warrantyAgent->service_center ?: $item->warrantyAgent->address) · {{ $item->warrantyAgent->service_center ?: trim($item->warrantyAgent->city.' '.$item->warrantyAgent->address) }}@endif</div>
                    @endif
                    @if ($item->product?->warranty_terms)<div class="muted">الشروط: {{ $item->product->warranty_terms }}</div>@endif
                </div>
            @endforeach
        </div>
    @endif

    <table style="margin-top:12px">
        <tr>
            <td style="width:55%;vertical-align:top">
                <div class="box">
                    <b>الدفع</b> <span class="badge">{{ ['paid' => 'مدفوعة', 'partial' => 'مدفوعة جزئيًا', 'unpaid' => 'غير مدفوعة'][$invoice->payment_status] ?? $invoice->payment_status }}</span>
                    @foreach ($invoice->payments as $p)
                        <div style="margin-top:3px">{{ $methods[$p->method] ?? $p->method }}
                            @if ($p->terminal) — {{ $p->terminal->name }} (TID {{ $p->terminal->terminal_id }})@endif
                            @if ($p->financialAccount) — {{ $p->financialAccount->name }}@endif
                            @if ($p->giftCard) — <span dir="ltr">{{ $p->giftLabel() }}</span>@endif
                            @if ($p->reference) · مرجع <span dir="ltr">{{ $p->reference }}</span>@endif
                            : <b>{{ V::money($p->amount) }}</b></div>
                    @endforeach
                    @if ((float) $invoice->change_due > 0)<div>الباقي للعميل: <b>{{ V::money($invoice->change_due) }}</b></div>@endif
                    @if ($loyalty)<div style="margin-top:3px">نقاط الولاء: @if ($loyalty['used']){{ $loyalty['used'] < 0 ? 'مستخدمة' : 'مُرجعة' }} {{ number_format(abs($loyalty['used'])) }} · @endif @if ($loyalty['earned']){{ $loyalty['earned'] > 0 ? 'مكتسبة' : 'ملغاة' }} <bdi dir="ltr">{{ number_format(abs($loyalty['earned'])) }}</bdi> · @endif الرصيد <b dir="ltr">{{ number_format($loyalty['balance']) }}</b></div>@endif
                </div>
                @if ($invoice->notes)<div class="muted" style="margin-top:6px">ملاحظات: {{ $invoice->notes }}</div>@endif
            </td>
            <td style="vertical-align:top;padding-right:10px">
                <table class="totals">
                    <tr><td>الإجمالي قبل الضريبة</td><td class="num">{{ V::money($invoice->subtotal) }}</td></tr>
                    @if ((float) $invoice->discount > 0)<tr><td>الخصم</td><td class="num">{{ V::money($invoice->discount) }}</td></tr>@endif
                    <tr><td>ضريبة القيمة المضافة</td><td class="num">{{ V::money($invoice->vat) }}</td></tr>
                    <tr class="grand"><td>الإجمالي شامل الضريبة</td><td class="num">{{ V::money($invoice->total) }} {{ $est->currency }}</td></tr>
                    @foreach ($prepaid as $pp)
                        <tr><td>يُخصم: دفعة مقدمة <span dir="ltr">{{ $pp['number'] }}</span><div class="muted">خاضع {{ V::money($pp['net']) }} · ضريبة {{ V::money($pp['vat']) }}</div></td><td class="num">({{ V::money($pp['amount']) }})</td></tr>
                    @endforeach
                    @if ($prepaidTotal > 0)<tr class="grand"><td>المستحق بعد الدفعات المقدمة</td><td class="num">{{ V::money((float) $invoice->total - $prepaidTotal) }} {{ $est->currency }}</td></tr>@endif
                </table>
            </td>
        </tr>
    </table>

    <table style="margin-top:18px">
        <tr>
            <td class="muted">رابط الفاتورة الإلكترونية:<br><span dir="ltr" class="url" style="font-size:10px">{{ $publicUrl }}</span></td>
            <td style="text-align:left"><img src="{{ $linkQr }}" style="width:70px;height:70px" alt="link"></td>
        </tr>
    </table>
</div>
</body>
</html>
