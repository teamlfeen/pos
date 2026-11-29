@php
    use App\Support\InvoiceView as V;
    $tz = config('app.display_timezone');
    $issued = $invoice->issued_at->timezone($tz);
    $simplified = $invoice->type !== 'standard';
    $cur = $est->currency;
    // عنوان الفرع المُصدِر (وإلا عنوان المنشأة)، ووصفه الاختياري تحته
    $sellerAddr = $invoice->branch ? $invoice->branch->sellerAddress() : (array) ($est->address ?? []);
    $estAddress = \App\Models\Branch::addressLine($sellerAddr);
    $buyerAddress = $invoice->party?->addresses?->firstWhere('is_default', true) ?? $invoice->party?->addresses?->first();
    $buyerAddressText = $buyerAddress ? collect($buyerAddress->only(['building', 'street', 'district', 'city', 'postal_code']))->filter()->implode('، ') : collect($invoice->party?->address ?? [])->filter()->implode('، ');
    $status = ['paid' => ['مدفوعة', 'Paid', 'ok'], 'partial' => ['مدفوعة جزئيًا', 'Partially paid', 'warn'], 'unpaid' => ['غير مدفوعة', 'Unpaid', 'warn']][$invoice->payment_status] ?? [$invoice->payment_status, '', ''];
    $due = round((float) $invoice->total - $prepaidTotal, 2);
    $taxFree ??= false;
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} {{ $invoice->number }}</title>
{{-- فاتورة A4 ثنائية اللغة. التخطيط بالجداول حتى يطابق PDF (mPDF) العرض في المتصفح --}}
<style>
    @unless ($forPdf) @page { size: A4; margin: 10mm; } @endunless
    * { box-sizing: border-box; }
    body { font-family: {!! $forPdf ? 'xbriyaz, dejavusans' : "'IBM Plex Sans Arabic', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif" !!}; color: #18181b; font-size: 11.5px; line-height: 1.45; margin: 0; background: {{ $forPdf ? '#fff' : '#f4f4f5' }}; }
    .page { background: #fff; max-width: 210mm; margin: 0 auto; padding: {{ $forPdf ? '0' : '12mm 13mm' }}; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; }
    .en { color: #a1a1aa; font-size: 9px; direction: ltr; }
    .muted { color: #71717a; }
    .num { text-align: left; direction: ltr; white-space: nowrap; }
    .mono { direction: ltr; unicode-bidi: embed; }

    /* الرأس */
    .logo { max-height: {{ $terms['logo_size']['a4'] }}mm; max-width: 100%; }
    .brand { font-size: 17px; font-weight: bold; color: #09090b; }
    .doc-title { font-size: 21px; font-weight: bold; color: #09090b; line-height: 1.2; }
    .doc-en { font-size: 11px; color: #71717a; letter-spacing: .3px; direction: ltr; }
    .pill { display: inline-block; padding: 2px 9px; border-radius: 10px; font-size: 10px; font-weight: bold; border: 1px solid #d4d4d8; color: #3f3f46; }
    .pill.ok { background: #ecfdf5; border-color: #a7f3d0; color: #047857; }
    .pill.warn { background: #fffbeb; border-color: #fde68a; color: #b45309; }
    .rule { border-top: 2px solid #18181b; margin: 10px 0 12px; }

    /* شريط البيانات */
    .meta td { border: 1px solid #e4e4e7; padding: 6px 9px; background: #fafafa; }
    .meta .k { font-size: 9.5px; color: #71717a; }
    .meta .v { font-size: 12px; font-weight: bold; color: #09090b; margin-top: 1px; }

    /* البطاقات */
    .cardt { border: 1px solid #e4e4e7; border-radius: 10px; border-collapse: separate; }
    .cardt > tbody > tr > td, .cardt > tr > td { padding: 9px 11px; }
    .card-h { font-size: 11px; font-weight: bold; color: #09090b; padding-bottom: 5px; margin-bottom: 4px; border-bottom: 1px solid #f4f4f5; }
    .kv td { padding: 2.5px 0; }
    .kv .k { color: #71717a; width: 38%; font-size: 10.5px; }
    .kv .v { font-weight: bold; color: #18181b; }

    /* الأصناف */
    .sec { font-size: 12px; font-weight: bold; color: #09090b; margin: 13px 0 5px; }
    .items th { background: #f4f4f5; color: #18181b; font-weight: bold; padding: 6px 6px; text-align: right; font-size: 10.5px; border-top: 1px solid #d4d4d8; border-bottom: 2px solid #18181b; }
    .items th .en { color: #71717a; font-weight: normal; }
    .items th.num { text-align: left; }
    .items td { padding: 6px 6px; border-bottom: 1px solid #e4e4e7; }
    .items tr.alt td { background: #fafafa; }
    .items .sub { color: #71717a; font-size: 9.5px; }

    /* الإجماليات */
    .tot td { padding: 4px 10px; }
    .tot .k { color: #52525b; }
    
    .grand td { background: #f4f4f5; color: #09090b; font-size: 15px; font-weight: bold; padding: 9px 10px; border-top: 2px solid #18181b; border-bottom: 1px solid #e4e4e7; }
    .grand .en { color: #71717a; font-size: 9px; font-weight: normal; }
    .words { font-size: 10.5px; color: #3f3f46; padding: 6px 10px 0; }

    .note { border: 1px dashed #d4d4d8; border-radius: 10px; padding: 7px 11px; margin-top: 9px; }
    .foot { border-top: 1px solid #e4e4e7; margin-top: 14px; padding-top: 9px; font-size: 9.5px; color: #71717a; }
    .thanks { font-size: 13px; font-weight: bold; color: #09090b; text-align: center; padding: 10px 0 2px; }
    .terms { margin-top: 8px; border: 1px solid #e4e4e7; border-radius: 10px; }
    .terms td { padding: 4px 11px; font-size: 10.5px; vertical-align: top; }
    .terms .n { width: 18px; color: #71717a; font-weight: bold; }
    .terms-h { font-size: 11px; font-weight: bold; color: #09090b; padding-top: 8px !important; border-bottom: 1px solid #f4f4f5; }
    .back { margin-top: {{ $forPdf ? '0' : '14px' }}; page-break-before: always; }

    .toolbar { max-width: 210mm; margin: 12px auto; text-align: left; }
    .toolbar a, .toolbar button { display: inline-block; margin-inline-start: 6px; padding: 8px 16px; border-radius: 999px; border: 1px solid #d4d4d8; background: #fff; color: #18181b; text-decoration: none; font: inherit; cursor: pointer; }
    .toolbar .primary { background: #09090b; color: #fff; border-color: #09090b; }
    .toolbar a.on { border-color: #09090b; font-weight: bold; }
    @media print { body { background: #fff; } .toolbar { display: none; } .page { padding: 0; } }
    @unless ($forPdf)
    /* الرابط العام يفتحه العميل من جواله: الأقسام فوق بعض، وجدول الأصناف يمرر أفقيًا */
    @media screen and (max-width: 640px) {
        .page { padding: 16px; }
        .toolbar { padding: 0 12px; }
        .stack > tbody > tr > td { display: block; width: 100% !important; padding: 0 !important; margin-bottom: 10px; text-align: right !important; }
        .meta td { display: inline-block; width: 49.5% !important; }
        .items { display: block; overflow-x: auto; }
        .doc-title { font-size: 18px; }
    }
    @endunless
</style>
</head>
<body>
@unless ($forPdf)
    {{-- نافذة المعاينة (printDialog) تنقل المقاسات وتحميل PDF إلى رأسها وتخفي هذا الشريط --}}
    <div class="toolbar" data-pd-toolbar>
        <button type="button" class="primary" onclick="window.print()">{{ __('طباعة') }}</button>
        @foreach ($formats ?? [] as $f)<a href="{{ $f['url'] }}" data-pd-format @class(['on' => $f['active']]) @if ($f['active']) data-pd-active @endif>{{ $f['label'] }}</a>@endforeach
        <a href="{{ $pdfUrl ?? '#' }}" data-pd-pdf download>{{ __('تحميل PDF') }}</a>
    </div>
@endunless
<div class="page">
    {{-- الرأس: عنوان الفاتورة يمينًا (حالة الدفع في بطاقة الدفع تحت)، والشعار في وسط الصفحة تمامًا أو فوق العنوان (logo_place) (عمودا الجانبين متساويان)، ورمز الهيئة يسارًا (للفاتورة الضريبية). بيانات البائع في بطاقته تحت --}}
    <table class="stack">
        <tr>
            <td style="width:37%;vertical-align:middle">
                @if ($terms['logo'] && $terms['logo_place']['a4'] === 'start')<div style="margin-bottom:6px"><img class="logo" src="{{ $terms['logo'] }}" alt="{{ $est->name }}"></div>@endif
                <div class="doc-title">{{ $title }}</div>
                <div class="doc-en" style="text-align:right">{{ $titleEn }}</div>
                @isset($copyLabel)<div style="margin-top:5px"><span class="pill" style="border:1.5px solid #000;color:#000;background:#fff;font-weight:bold">{{ $copyLabel }}</span></div>@endisset
            </td>
            <td style="width:26%;text-align:center;vertical-align:middle">
                @if ($terms['logo'] && $terms['logo_place']['a4'] === 'center')<img class="logo" src="{{ $terms['logo'] }}" alt="{{ $est->name }}">@endif
            </td>
            <td style="width:37%;text-align:left;vertical-align:middle">
                @unless ($taxFree)<img src="{{ $zatcaQr }}" style="width:96px;height:96px" alt="ZATCA QR">@endunless
            </td>
        </tr>
    </table>
    <div class="rule"></div>
    @if ($terms['footer'] && $terms['footer_place']['a4'] === 'top')<div style="text-align:center;white-space:pre-line;color:#3f3f46;margin:-4px 0 10px">{{ $terms['footer'] }}</div>@endif

    {{-- شريط البيانات --}}
    <table class="meta">
        <tr>
            <td style="width:26%"><div class="k">رقم الفاتورة <span class="en">Invoice No.</span></div><div class="v mono" style="text-align:right">{{ $invoice->number }}</div></td>
            <td style="width:21%"><div class="k">تاريخ الإصدار <span class="en">Issue date</span></div><div class="v mono" style="text-align:right">{{ $issued->format('Y-m-d H:i') }}</div></td>
            <td style="width:17%"><div class="k">تاريخ التوريد <span class="en">Supply date</span></div><div class="v mono" style="text-align:right">{{ $issued->format('Y-m-d') }}</div></td>
            @if ($invoice->due_date && $due > 0.004)
                <td style="width:17%"><div class="k">الاستحقاق <span class="en">Due date</span></div><div class="v mono" style="text-align:right">{{ $invoice->due_date->format('Y-m-d') }}</div></td>
            @else
                <td style="width:17%"><div class="k">الكاشير <span class="en">Cashier</span></div><div class="v">{{ $invoice->user->name }}</div></td>
            @endif
            <td style="width:19%"><div class="k">العملة <span class="en">Currency</span></div><div class="v">@if ($cur === 'SAR')ريال سعودي {!! V::sar(12, true) !!}@else{{ $cur }}@endif</div></td>
        </tr>
    </table>

    {{-- البائع والمشتري --}}
    <table class="stack" style="margin-top:10px">
        <tr>
            <td style="width:50%;padding-left:5px">
                <table class="cardt"><tr><td>
                    <div class="card-h">البائع <span class="en">Seller</span></div>
                    <table class="kv">
                        <tr><td class="k">الاسم <span class="en">Name</span></td><td class="v">{{ $est->name }}</td></tr>
                        @if ($est->name_en)<tr><td class="k"></td><td class="v en" style="text-align:right;font-size:10px">{{ $est->name_en }}</td></tr>@endif
                        @unless ($taxFree)<tr><td class="k">الرقم الضريبي <span class="en">VAT No.</span></td><td class="v mono" style="text-align:right">{{ $est->vat_number ?: '—' }}</td></tr>@endunless
                        @if ($est->cr_number)<tr><td class="k">السجل التجاري <span class="en">CR No.</span></td><td class="v mono" style="text-align:right">{{ $est->cr_number }}</td></tr>@endif
                        @if ($estAddress)<tr><td class="k">العنوان <span class="en">Address</span></td><td class="v" style="font-weight:normal">{{ $estAddress }}@if (! empty($sellerAddr['note']))<div class="muted">{{ $sellerAddr['note'] }}</div>@endif</td></tr>@endif
                        <tr><td class="k">الفرع <span class="en">Branch</span></td><td class="v" style="font-weight:normal">{{ $invoice->branch->name }}@if ($invoice->cashRegister) · {{ $invoice->cashRegister->name }}@endif @if ($invoice->branch->phone) · <span class="mono">{{ $invoice->branch->phone }}</span>@endif</td></tr>
                    </table>
                </td></tr></table>
            </td>
            <td style="width:50%;padding-right:5px">
                <table class="cardt"><tr><td>
                    <div class="card-h">المشتري <span class="en">Buyer</span></div>
                    <table class="kv">
                        <tr><td class="k">الاسم <span class="en">Name</span></td><td class="v">{{ $invoice->buyer_name ?? 'عميل نقدي' }}</td></tr>
                        @if ($invoice->buyer_vat_number)<tr><td class="k">الرقم الضريبي <span class="en">VAT No.</span></td><td class="v mono" style="text-align:right">{{ $invoice->buyer_vat_number }}</td></tr>@endif
                        @if ($invoice->party?->cr_number)<tr><td class="k">السجل التجاري <span class="en">CR No.</span></td><td class="v mono" style="text-align:right">{{ $invoice->party->cr_number }}</td></tr>@endif
                        @if ($invoice->party?->phone)<tr><td class="k">الجوال <span class="en">Mobile</span></td><td class="v mono" style="text-align:right">{{ $invoice->party->phone }}</td></tr>@endif
                        @if ($buyerAddressText)<tr><td class="k">العنوان <span class="en">Address</span></td><td class="v" style="font-weight:normal">{{ $buyerAddressText }}</td></tr>@endif
                        @if ($dl = $invoice->meta['restaurant']['delivery'] ?? null)
                            @if (! empty($dl['phone']) && $dl['phone'] !== $invoice->party?->phone)<tr><td class="k">{{ empty($dl['address']) ? 'جوال الزبون' : 'جوال التوصيل' }} <span class="en">{{ empty($dl['address']) ? 'Customer mobile' : 'Delivery mobile' }}</span></td><td class="v mono" style="text-align:right">{{ $dl['phone'] }}</td></tr>@endif
                            @if (! empty($dl['address']))<tr><td class="k">التوصيل إلى <span class="en">Deliver to</span></td><td class="v" style="font-weight:normal">{{ $dl['address'] }}</td></tr>@endif
                            @if (! empty($dl['time']))<tr><td class="k">وقت الاستلام <span class="en">Pickup time</span></td><td class="v mono" style="text-align:right">{{ $dl['time'] }}</td></tr>@endif
                        @endif
                        @if ($invoice->quotation?->order_number)<tr><td class="k">أمر البيع <span class="en">Sales order</span></td><td class="v mono" style="text-align:right">{{ $invoice->quotation->order_number }}</td></tr>@endif
                        @if ($invoice->originalInvoice)<tr><td class="k">{{ $originalLabel }} <span class="en">Original invoice</span></td><td class="v mono" style="text-align:right">{{ $invoice->originalInvoice->number }}</td></tr>@endif
                    </table>
                </td></tr></table>
            </td>
        </tr>
    </table>

    {{-- الأصناف --}}
    <div class="sec">تفاصيل الأصناف <span class="en">Items</span></div>
    <table class="items">
        <thead>
        <tr>
            <th style="width:4%">#</th>
            <th>الصنف<br><span class="en">Description</span></th>
            <th class="num">الكمية<br><span class="en">Qty</span></th>
            <th class="num">سعر الوحدة<br><span class="en">Unit price</span></th>
            <th class="num">الخصم<br><span class="en">Discount</span></th>
            @unless ($taxFree)
            <th class="num">الخاضع للضريبة<br><span class="en">Taxable</span></th>
            <th class="num">الضريبة<br><span class="en">VAT</span></th>
            @endunless
            <th class="num">الإجمالي<br><span class="en">Total</span></th>
        </tr>
        </thead>
        <tbody>
        @foreach ($invoice->items as $i => $item)
            <tr @class(['alt' => $i % 2])>
                <td class="muted">{{ $i + 1 }}</td>
                <td>
                    <b>{{ $item->name }}</b>
                    @if ($item->modifiers)<div class="sub" style="text-align:right">+ {{ $item->modifiersText() }}</div>@endif
                    @if ($item->description)<div class="sub" style="text-align:right">{!! nl2br(e($item->description)) !!}</div>@endif
                    @if ($item->product?->name_en)<div class="sub mono" style="text-align:right">{{ $item->product->name_en }}</div>@endif
                    @if ($item->product?->sku && ($tpl['show_sku'] ?? true))<div class="sub">رمز الصنف <span class="mono">{{ $item->product->sku }}</span></div>@endif
                    @if ($item->promotion_name)<div class="sub">عرض: {{ $item->promotion_name }} (−{{ V::money($item->promotion_discount) }})</div>@endif
                    @if ($item->serials)<div class="sub mono" style="word-break:break-all;text-align:right">SN/IMEI: {{ implode(' · ', $item->serials) }}</div>@endif
                </td>
                <td class="num">{{ V::qty($item->quantity) }}{{ $item->unitSuffix() }}</td>
                <td class="num">{{ V::money($item->unit_price) }}</td>
                <td class="num">{{ V::money($item->discount) }}</td>
                @unless ($taxFree)
                <td class="num">{{ V::money((float) $item->line_total - (float) $item->vat) }}</td>
                <td class="num">{{ V::money($item->vat) }}<div class="sub">{{ (float) $item->vat_rate }}%</div></td>
                @endunless
                <td class="num"><b>{{ V::money($item->line_total) }}</b></td>
            </tr>
        @endforeach
        </tbody>
    </table>

    {{-- أسباب الإعفاء/النسبة الصفرية لازم تظهر في الفاتورة --}}
    @php $exempt = $taxFree ? collect() : $invoice->items->filter(fn ($i) => $i->tax_category && $i->tax_category !== 'S')->groupBy(fn ($i) => \App\Models\TaxRate::CATEGORIES[$i->tax_category].' — '.($i->tax_exemption_reason ?? '')); @endphp
    @if ($exempt->isNotEmpty())
        <div class="note">
            @foreach ($exempt as $reason => $items)
                <div><b>{{ $reason }}:</b> <span class="muted">{{ $items->pluck('name')->implode('، ') }}</span></div>
            @endforeach
        </div>
    @endif

    {{-- الدفع يمينًا، والإجماليات يسارًا --}}
    <table class="stack" style="margin-top:12px">
        <tr>
            <td style="width:50%;padding-left:6px">
                <table class="cardt"><tr><td>
                    <div class="card-h">الدفع <span class="en">Payment</span> <span class="pill {{ $status[2] }}" style="margin-inline-start:6px">{{ $status[0] }}</span></div>
                    <table class="kv">
                        @forelse ($invoice->payments as $p)
                            <tr>
                                <td class="k" style="width:60%">{{ $methods[$p->method] ?? $p->method }}
                                    @if ($p->terminal)<div class="en" style="text-align:right">{{ $p->terminal->name }} · TID {{ $p->terminal->terminal_id }}</div>@endif
                                    @if ($p->financialAccount)<div class="en" style="text-align:right">{{ $p->financialAccount->name }}</div>@endif
                                    @if ($p->giftCard)<div class="en" style="text-align:right">{{ $p->giftLabel() }}</div>@endif
                                    @if ($p->reference)<div class="en" style="text-align:right">مرجع {{ $p->reference }}</div>@endif
                                </td>
                                <td class="v num">{{ V::money($p->amount) }}</td>
                            </tr>
                        @empty
                            <tr><td class="k" colspan="2">لا توجد دفعات</td></tr>
                        @endforelse
                        @if ((float) $invoice->change_due > 0)<tr><td class="k">الباقي للعميل <span class="en">Change</span></td><td class="v num">{{ V::money($invoice->change_due) }}</td></tr>@endif
                    </table>
                    @if ($loyalty)
                        <div style="margin-top:6px;padding-top:6px;border-top:1px solid #f4f4f5">
                            <b>نقاط الولاء</b> <span class="en">Loyalty</span><br>
                            @if ($loyalty['used']){{ $loyalty['used'] < 0 ? 'مستخدمة' : 'مُرجعة' }} <b class="mono">{{ number_format(abs($loyalty['used'])) }}</b> · @endif
                            @if ($loyalty['earned']){{ $loyalty['earned'] > 0 ? 'مكتسبة' : 'ملغاة' }} <b class="mono">{{ number_format(abs($loyalty['earned'])) }}</b> · @endif
                            الرصيد <b class="mono">{{ number_format($loyalty['balance']) }}</b>
                        </div>
                    @endif
                </td></tr></table>
            </td>
            <td style="width:50%;padding-right:6px">
                <table class="cardt"><tr><td style="padding:0">
                    <table class="tot">
                        @unless ($taxFree)
                        <tr><td class="k" style="padding-top:9px">الإجمالي قبل الضريبة <span class="en">Total excl. VAT</span></td><td class="num" style="padding-top:9px">{!! V::sar(10) !!} {{ V::money($invoice->subtotal) }}</td></tr>
                        <tr><td class="k" style="padding-bottom:9px">ضريبة القيمة المضافة <span class="en">VAT</span></td><td class="num" style="padding-bottom:9px">{!! V::sar(10) !!} {{ V::money($invoice->vat) }}</td></tr>
                        @endunless
                        <tr class="grand"><td>@if ($taxFree)الإجمالي<br><span class="en">Total</span>@else الإجمالي شامل الضريبة<br><span class="en">Total incl. VAT</span>@endif</td><td class="num">{!! $cur === 'SAR' ? V::sar(15, true) : e($cur) !!} {{ V::money($invoice->total) }}</td></tr>
                        @foreach ($prepaid as $pp)
                            <tr><td class="k" style="padding-top:7px">يُخصم: دفعة مقدمة <span class="mono">{{ $pp['number'] }}</span>@unless ($taxFree)<span class="en">خاضع {{ V::money($pp['net']) }} · ضريبة {{ V::money($pp['vat']) }}</span>@endunless</td><td class="num" style="padding-top:7px">({{ V::money($pp['amount']) }})</td></tr>
                        @endforeach
                        @if ($prepaidTotal > 0)<tr class="grand"><td>المستحق بعد الدفعات المقدمة<br><span class="en">Amount due</span></td><td class="num">{!! $cur === 'SAR' ? V::sar(15, true) : e($cur) !!} {{ V::money($due) }}</td></tr>@endif
                    </table>
                    @if ((float) $invoice->discount > 0)<div class="words">وفّرت في هذه الفاتورة خصومات بقيمة <b class="mono">{{ V::money($invoice->discount) }}</b> <span class="en">You saved</span></div>@endif
                    <div class="words" style="padding-bottom:8px">{{ \App\Support\Tafqeet::sar((float) ($prepaidTotal > 0 ? $due : $invoice->total)) }}</div>
                </td></tr></table>
            </td>
        </tr>
    </table>

    @php $warranties = $invoice->kind === 'sale' ? $invoice->items->filter->hasWarranty() : collect(); @endphp
    @if ($warranties->isNotEmpty())
        <div class="note">
            <b>الضمان</b> <span class="en">Warranty</span>
            @foreach ($warranties as $item)
                <div style="margin-top:4px">
                    <b>{{ $item->name }}</b>@if ($item->serials) <span class="muted mono">SN {{ implode(' · ', $item->serials) }}</span>@elseif ($item->serial_number) <span class="muted mono">S/N {{ $item->serial_number }}</span>@endif — {{ $item->warrantyText() }}
                    @if ($item->warranty_by === 'agent' && $item->warrantyAgent)
                        <div class="muted">الوكيل: {{ $item->warrantyAgent->name }}@if ($item->warrantyAgent->phone) · <span class="mono">{{ $item->warrantyAgent->phone }}</span>@endif @if ($item->warrantyAgent->service_center ?: $item->warrantyAgent->address) · {{ $item->warrantyAgent->service_center ?: trim($item->warrantyAgent->city.' '.$item->warrantyAgent->address) }}@endif</div>
                    @endif
                    @if ($item->product?->warranty_terms)<div class="muted">الشروط: {{ $item->product->warranty_terms }}</div>@endif
                </div>
            @endforeach
        </div>
    @endif

    @if ($invoice->notes)<div class="note"><b>ملاحظات</b> <span class="en">Notes</span><div style="margin-top:2px">{{ $invoice->notes }}</div></div>@endif

    {{-- القسائم الصادرة مع الفاتورة (مكافأة هدف الشراء، أو رصيد الاسترجاع) --}}
    @foreach ($coupons ?? [] as $cp)
        <table class="cardt" style="margin-top:10px;border:1.5px dashed #18181b"><tr>
            <td style="width:62%">
                <div class="card-h">{{ $cp['title'] }} <span class="en">{{ $cp['type'] === 'credit' ? 'Store credit' : 'Reward voucher' }}</span></div>
                <div style="font-size:20px;font-weight:bold" class="num">{!! $cur === 'SAR' ? V::sar(15, true) : e($cur) !!} {{ V::money($cp['amount']) }}</div>
                <div class="mono" style="font-size:13px;font-weight:bold;letter-spacing:1px;text-align:right">{{ $cp['code'] }}@if ($cp['pin']) <span class="muted" style="font-weight:normal">· PIN {{ $cp['pin'] }}</span>@endif</div>
                <div class="muted" style="margin-top:3px">الصلاحية: <span class="mono">{{ $cp['expires'] ?? 'بدون انتهاء' }}</span> · تُستخدم كطريقة دفع في فروعنا، ولا تُستبدل نقدًا.</div>
                <div style="margin-top:5px"><img src="{{ $cp['barcode'] }}" style="height:28px;width:180px" alt=""></div>
            </td>
            <td style="width:38%;text-align:left;vertical-align:middle"><img src="{{ $cp['qr'] }}" style="width:80px;height:80px" alt=""><div class="en" style="text-align:left">Scan to check balance</div></td>
        </tr></table>
    @endforeach

    {{-- الرسالة الختامية، وتحتها الشروط إن كانت في وجه الفاتورة --}}
    <div class="thanks">{{ $terms['closing'] }}@if ($terms['closing'] === \App\Support\InvoiceTerms::DEFAULT_CLOSING) <span class="en" style="font-size:10px">Thank you for your business</span>@endif</div>
    @if ($terms['footer'] && $terms['footer_place']['a4'] === 'bottom')<div style="text-align:center;white-space:pre-line;color:#3f3f46;margin-top:2px">{{ $terms['footer'] }}</div>@endif
    @if ($terms['terms'] && $terms['position'] === 'front')
        @include('invoices.partials.terms-a4')
    @elseif ($terms['terms'])
        <div class="en" style="text-align:center;font-size:9.5px;color:#71717a">الشروط والأحكام في ظهر الفاتورة · Terms &amp; conditions overleaf</div>
    @endif

    {{-- التذييل: رابط الفاتورة الإلكترونية والباركود، والنص النظامي --}}
    <table class="foot stack">
        <tr>
            <td style="width:62%">
                @unless ($taxFree)
                <div>{{ $simplified ? 'صدرت هذه الفاتورة الضريبية المبسطة وفقًا للمادة 53 من اللائحة التنفيذية لنظام ضريبة القيمة المضافة في المملكة العربية السعودية.' : 'صدرت هذه الفاتورة الضريبية وفقًا للمادة 53 من اللائحة التنفيذية لنظام ضريبة القيمة المضافة في المملكة العربية السعودية.' }}</div>
                <div class="en" style="text-align:right">{{ $simplified ? 'This simplified tax invoice' : 'This tax invoice' }} is issued in accordance with Article 53 of the KSA VAT Implementing Regulations. The QR code follows ZATCA e-invoicing requirements.</div>
                @endunless
                @if ($tpl['show_barcode'] ?? true)<div style="margin-top:6px"><img src="{{ $barcode }}" style="height:30px;width:190px" alt="{{ $invoice->number }}"></div>@endif
            </td>
            <td style="width:38%;text-align:left">
                <table><tr>
                    <td style="text-align:left;padding-left:8px">
                        <div style="font-weight:bold;color:#09090b">النسخة الإلكترونية</div>
                        <div class="en">Scan to view this invoice online</div>
                        <div class="mono" style="font-size:8px;word-break:break-all;margin-top:3px">{{ $publicUrl }}</div>
                    </td>
                    <td style="width:72px"><img src="{{ $linkQr }}" style="width:70px;height:70px" alt="link"></td>
                </tr></table>
            </td>
        </tr>
    </table>
    @isset($releaseGroups)@include('invoices.partials.accounting-release', ['thermal' => false])@endisset
</div>
@if ($terms['terms'] && $terms['position'] === 'back')
    <div class="page back">
        <table><tr>
            <td><div class="brand">{{ $est->name }}</div><div class="muted">{{ $title }} · <span class="mono">{{ $invoice->number }}</span></div></td>
            <td style="text-align:left"><div class="doc-title" style="font-size:17px">الشروط والأحكام</div><div class="doc-en">Terms &amp; Conditions</div></td>
        </tr></table>
        <div class="rule"></div>
        @include('invoices.partials.terms-a4', ['noHead' => true])
    </div>
@endif
</body>
</html>
