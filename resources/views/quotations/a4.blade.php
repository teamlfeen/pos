@php use App\Support\InvoiceView as V; $tz = config('app.display_timezone'); $respond ??= false; @endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} {{ $q->displayNumber() }} — {{ $est->name }}</title>
<style>
    @unless ($forPdf) @page { size: A4; margin: 12mm; } @endunless
    * { box-sizing: border-box; }
    body { font-family: {!! $forPdf ? 'cairo, dejavusans' : "'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif" !!}; color: #18181b; font-size: 12px; margin: 0; background: {{ $forPdf ? '#fff' : '#f4f4f5' }}; }
    .page { background: #fff; max-width: 210mm; margin: 0 auto; padding: {{ $forPdf ? '0' : '14mm' }}; }
    table { width: 100%; border-collapse: collapse; }
    .head td { vertical-align: top; }
    .brand { font-size: 20px; font-weight: bold; }
    .muted { color: #71717a; }
    .title { font-size: 18px; font-weight: bold; color: #09090b; }
    .box { border: 1px solid #e4e4e7; border-radius: 6px; padding: 8px 10px; }
    .items th { background: #f4f4f5; color: #52525b; font-weight: bold; padding: 7px 6px; border-bottom: 1px solid #d4d4d8; text-align: right; }
    .items td { padding: 7px 6px; border-bottom: 1px solid #e4e4e7; vertical-align: top; }
    .num { text-align: left; direction: ltr; white-space: nowrap; }
    .items th.num { text-align: left; }
    .totals td { padding: 5px 8px; }
    .grand td { font-size: 15px; font-weight: bold; border-top: 2px solid #09090b; }
    .stamp { display: inline-block; padding: 3px 10px; border-radius: 10px; font-size: 11px; background: #f4f4f5; color: #3f3f46; }
    .stamp.ok { background: #ecfdf5; color: #047857; }
    .stamp.bad { background: #fef2f2; color: #b91c1c; }
    .toolbar { max-width: 210mm; margin: 12px auto; text-align: left; }
    .toolbar a, .toolbar button { display: inline-block; margin-inline-start: 6px; padding: 8px 14px; border-radius: 10px; border: 1px solid #d4d4d8; background: #fff; color: #18181b; text-decoration: none; font: inherit; cursor: pointer; }
    .toolbar .primary { background: #09090b; color: #fff; border-color: #09090b; }
    .respond { max-width: 210mm; margin: 0 auto 12px; background: #fff; border: 1px solid #e4e4e7; border-radius: 12px; padding: 14px; }
    .respond button { padding: 10px 18px; border-radius: 10px; border: 1px solid #d4d4d8; background: #fff; font: inherit; cursor: pointer; }
    .respond .accept { background: #09090b; color: #fff; border-color: #09090b; }
    .respond input { width: 100%; padding: 9px 10px; border: 1px solid #d4d4d8; border-radius: 10px; font: inherit; margin: 8px 0; }
    .flash { max-width: 210mm; margin: 12px auto; padding: 12px 14px; border-radius: 12px; background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
    .flash.err { background: #fef2f2; color: #991b1b; border-color: #fecaca; }
    .terms { white-space: pre-line; }
    @media print { body { background: #fff; } .toolbar, .respond, .flash { display: none; } .page { padding: 0; } }
    .url { word-break: break-all; }
    @unless ($forPdf)
    @media screen and (max-width: 640px) {
        .page { padding: 16px; }
        .toolbar, .respond, .flash { margin-left: 12px; margin-right: 12px; }
        .page > table:not(.items) > tbody > tr > td { display: block; width: 100% !important; padding: 0 !important; text-align: right !important; margin-bottom: 10px; }
        .items { display: block; overflow-x: auto; }
        .brand { font-size: 17px; }
    }
    @endunless
</style>
</head>
<body>
@unless ($forPdf)
    @if (session('status'))<div class="flash">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="flash err">{{ $errors->first() }}</div>@endif
    <div class="toolbar">
        <button type="button" class="primary" onclick="window.print()">{{ __('طباعة') }}</button>
        <a href="{{ $pdfUrl }}">{{ __('تحميل PDF') }}</a>
        @isset($backUrl)<a href="{{ $backUrl }}">{{ __('رجوع') }}</a>@endisset
    </div>
    @if ($respond)
        <div class="respond">
            <b>{{ __('هل توافق على هذا العرض؟') }}</b>
            <div class="muted" style="margin-top:4px">{{ __('موافقتك تُبلغ فريق :name لتأكيد الطلب وحجز الكميات', ['name' => $est->name]) }}@if ($q->valid_until) — {{ __('العرض صالح حتى') }} <span dir="ltr">{{ $q->valid_until->format('Y-m-d') }}</span>@endif.</div>
            <form method="POST" action="{{ route('quotations.public.respond', $q->public_token) }}" style="margin-top:10px">
                @csrf
                <input name="reason" maxlength="255" placeholder="{{ __('ملاحظة أو سبب الرفض (اختياري)') }}">
                <button name="decision" value="accept" class="accept">{{ __('أوافق على العرض') }}</button>
                <button name="decision" value="reject">{{ __('رفض') }}</button>
            </form>
        </div>
    @endif
@endunless
<div class="page">
    @include('partials.print-brand', ['doc' => 'quotation', 'part' => 'top'])
    <table class="head">
        <tr>
            <td style="width:65%">
                <div class="brand">{{ $est->name }}</div>
                @if ($est->name_en)<div class="muted">{{ $est->name_en }}</div>@endif
                <div class="muted" style="margin-top:4px">{{ $q->branch->name }}@if ($q->branch->phone) · {{ $q->branch->phone }}@endif</div>
                <div class="muted">{{ collect($est->address ?? [])->filter()->implode('، ') }}</div>
                @if ($est->vat_number)<div style="margin-top:4px">الرقم الضريبي: <b>{{ $est->vat_number }}</b>@if ($est->cr_number) · السجل التجاري: {{ $est->cr_number }}@endif</div>@endif
            </td>
            <td style="text-align:left">
                <img src="{{ $linkQr }}" style="width:96px;height:96px" alt="QR">
            </td>
        </tr>
    </table>

    <table style="margin-top:12px">
        <tr>
            <td><span class="title">{{ $title }}</span> <span class="muted">{{ $titleEn }}</span>
                @php $st = $q->displayStatus(); @endphp
                @if (in_array($st, ['accepted', 'ordered', 'invoiced'], true))<span class="stamp ok">{{ \App\Models\Quotation::STATUSES[$st] }}</span>
                @elseif (in_array($st, ['rejected', 'cancelled', 'expired'], true))<span class="stamp bad">{{ \App\Models\Quotation::STATUSES[$st] }}</span>@endif
            </td>
            <td style="text-align:left"><img src="{{ $barcode }}" style="height:34px;width:200px" alt="{{ $q->displayNumber() }}"></td>
        </tr>
    </table>

    <table style="margin-top:8px">
        <tr>
            <td style="width:50%;padding-left:6px">
                <div class="box">
                    <div>{{ $q->order_number ? 'رقم الأمر' : 'رقم العرض' }}: <b dir="ltr">{{ $q->displayNumber() }}</b>@if ($q->order_number) <span class="muted">(عرض <span dir="ltr">{{ $q->number }}</span>)</span>@endif</div>
                    <div>التاريخ: <span dir="ltr">{{ $q->issued_on->format('Y-m-d') }}</span></div>
                    @if ($q->valid_until && ! $q->order_number)<div>صالح حتى: <b dir="ltr">{{ $q->valid_until->format('Y-m-d') }}</b></div>@endif
                    @if ($q->delivery_on)<div>التسليم المتوقع: <span dir="ltr">{{ $q->delivery_on->format('Y-m-d') }}</span></div>@endif
                    @if ($q->customer_ref)<div>مرجع العميل: <b dir="auto">{{ $q->customer_ref }}</b></div>@endif
                    @if ($q->delivery_address)<div>عنوان التسليم: {{ $q->delivery_address }}</div>@endif
                    @if ($q->paymentTermsText())<div>شروط الدفع: <b>{{ $q->paymentTermsText() }}</b></div>@endif
                    <div>المندوب: {{ ($q->salesperson ?? $q->user)?->name }}@if ($q->salesperson?->phone) · <span dir="ltr">{{ $q->salesperson->phone }}</span>@endif</div>
                </div>
            </td>
            <td style="width:50%;padding-right:6px">
                <div class="box">
                    <div>العميل: <b>{{ $q->customerName() }}</b></div>
                    @if ($q->party?->vat_number)<div>الرقم الضريبي: {{ $q->party->vat_number }}</div>@endif
                    @if ($q->party?->cr_number)<div>السجل التجاري: {{ $q->party->cr_number }}</div>@endif
                    @if ($q->customerPhone())<div>الجوال: <span dir="ltr">{{ $q->customerPhone() }}</span></div>@endif
                    @if ($q->party?->address)<div class="muted"><x-na-pin :print="true" /> {{ is_array($q->party->address) ? collect($q->party->address)->filter()->implode('، ') : $q->party->address }}</div>@endif
                </div>
            </td>
        </tr>
    </table>

    <table class="items" style="margin-top:12px">
        <thead>
        @php
            $codes = $q->items->contains(fn ($i) => $i->product?->sku);
            // أمر البيع بعد تسليم جزئي: المسلّم والمتبقي لكل بند
            $track = $q->order_number && $q->items->contains(fn ($i) => (float) $i->delivered_quantity > 0);
        @endphp
        <tr><th>#</th>@if ($codes)<th>الرمز</th>@endif<th>الصنف</th><th class="num">الكمية</th>@if ($track)<th class="num">المسلّم</th><th class="num">المتبقي</th>@endif<th class="num">السعر</th><th class="num">الخصم</th><th class="num">الضريبة</th><th class="num">الإجمالي</th></tr>
        </thead>
        <tbody>
        @foreach ($q->items as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                @if ($codes)<td dir="ltr" style="text-align:right;font-size:10px" class="muted">{{ $item->product?->sku }}</td>@endif
                <td>{{ $item->name }}
                    @if ($item->description)<div class="muted" style="font-size:10px">{{ $item->description }}</div>@endif
                    @if ($item->promotion_name)<div class="muted" style="font-size:10px">عرض: {{ $item->promotion_name }}</div>@endif</td>
                <td class="num">{{ V::qty($item->quantity) }}{{ $item->unitSuffix() }}</td>
                @if ($track)<td class="num">{{ V::qty($item->delivered_quantity) }}</td><td class="num"><b>{{ V::qty(max(0, $item->quantity - $item->delivered_quantity)) }}</b></td>@endif
                <td class="num">{{ V::money($item->unit_price) }}</td>
                <td class="num">{{ V::money($item->discount + $item->promotion_discount) }}</td>
                <td class="num">{{ V::money($item->vat) }} <span class="muted">({{ (float) $item->vat_rate }}%)</span></td>
                <td class="num"><b>{{ V::money($item->line_total) }}</b></td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table style="margin-top:12px">
        <tr>
            <td style="width:55%;vertical-align:top">
                <div class="box">
                    <div><b>المبلغ كتابةً:</b> {{ \App\Support\Tafqeet::sar((float) $q->total) }}</div>
                    @if ($deposit > 0)<div style="margin-top:4px">العربون المدفوع: <b>{{ V::money($deposit) }}</b> · المتبقي عند الاستلام: <b>{{ V::money(max(0, $q->total - $deposit)) }}</b></div>@endif
                </div>
                @if ($q->notes)<div style="margin-top:8px"><b>ملاحظات:</b> <span class="terms">{{ $q->notes }}</span></div>@endif
            </td>
            <td style="vertical-align:top;padding-right:10px">
                <table class="totals">
                    <tr><td>الإجمالي قبل الضريبة</td><td class="num">{{ V::money($q->subtotal) }}</td></tr>
                    @if ((float) $q->discount > 0)<tr><td>الخصم</td><td class="num">{{ V::money($q->discount) }}</td></tr>@endif
                    <tr><td>ضريبة القيمة المضافة</td><td class="num">{{ V::money($q->vat) }}</td></tr>
                    <tr class="grand"><td>الإجمالي شامل الضريبة</td><td class="num">{{ V::money($q->total) }} {{ $est->currency }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    @if ($q->terms)
        <div class="box" style="margin-top:12px"><b>الشروط والأحكام</b><div class="terms muted" style="margin-top:4px">{{ $q->terms }}</div></div>
    @endif

    <table style="margin-top:22px">
        <tr>
            <td style="width:{{ $q->order_number ? '33%' : '50%' }}" class="muted">توقيع وختم {{ $est->name }}<div style="margin-top:28px;border-top:1px dashed #a1a1aa;width:80%"></div></td>
            <td class="muted">موافقة العميل
                @if ($q->accepted_at)<div style="margin-top:6px;color:#047857">تمت الموافقة {{ $q->accepted_via === 'link' ? 'إلكترونيًا عبر الرابط' : '' }} بتاريخ <span dir="ltr">{{ $q->accepted_at->timezone($tz)->format('Y-m-d H:i') }}</span></div>
                @else<div style="margin-top:28px;border-top:1px dashed #a1a1aa;width:{{ $q->order_number ? '80%' : '70%' }}"></div>@endif
            </td>
            @if ($q->order_number)
                {{-- إقرار الاستلام: يوقّعه المستلم عند تسليم البضاعة --}}
                <td style="width:34%" class="muted">استلمت الأصناف أعلاه كاملة وبحالة سليمة
                    <div style="margin-top:8px">الاسم: ....................................</div>
                    <div style="margin-top:8px">التوقيع: .................. التاريخ: ..........</div>
                </td>
            @endif
        </tr>
    </table>

    <table style="margin-top:18px">
        <tr>
            <td class="muted">هذا {{ $title }} وليس فاتورة ضريبية. رابط المستند:<br><span dir="ltr" class="url" style="font-size:10px">{{ $publicUrl }}</span></td>
        </tr>
    </table>
    @include('partials.print-brand', ['doc' => 'quotation', 'part' => 'bottom'])
</div>
@if (! empty($public) && ! $forPdf)<x-made-with-lfeen :est="$est" plain />@endif
</body>
</html>
