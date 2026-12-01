@php
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $from = $req->fromLocation;
    $to = $req->toLocation;
    $pending = $req->status === 'pending';
    $received = $got->isNotEmpty();
    $dispatched = ! $pending && $req->items->contains(fn ($i) => $i->sent_quantity !== null);
    $title = $pending ? __('طلب تحويل مخزون — قائمة تجهيز') : ($received ? __('سند تحويل مخزون — تسليم واستلام') : __('سند طلب تحويل مخزون'));
    $titleEn = $pending ? 'Stock Transfer Request — Picking List' : ($received ? 'Stock Transfer — Delivery & Receipt' : 'Stock Transfer Request');
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} {{ $req->number }} — {{ $est->name }}</title>
<style>
    @unless ($forPdf) @page { size: A4; margin: 12mm; } @endunless
    * { box-sizing: border-box; }
    body { font-family: {!! $forPdf ? 'cairo, dejavusans' : "'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif" !!}; color: #18181b; font-size: 12px; margin: 0; background: {{ $forPdf ? '#fff' : '#f4f4f5' }}; }
    .page { background: #fff; max-width: 210mm; margin: 0 auto; padding: {{ $forPdf ? '0' : '14mm' }}; }
    table { width: 100%; border-collapse: collapse; }
    .head td, .parties td { vertical-align: top; }
    .brand { font-size: 20px; font-weight: bold; }
    .muted { color: #71717a; }
    .title { font-size: 17px; font-weight: bold; }
    .box { border: 1px solid #e4e4e7; border-radius: 6px; padding: 8px 10px; }
    .tag { display: inline-block; border: 1px solid #18181b; border-radius: 99px; padding: 1px 8px; font-size: 11px; font-weight: bold; }
    .items th { background: #f4f4f5; color: #52525b; font-weight: bold; padding: 7px 6px; border-bottom: 1px solid #d4d4d8; text-align: right; }
    .items td { padding: 7px 6px; border-bottom: 1px solid #e4e4e7; vertical-align: top; }
    .num { text-align: left; direction: ltr; white-space: nowrap; }
    .items th.num { text-align: left; }
    .less { font-weight: bold; text-decoration: underline; }
    .check { display: inline-block; width: 14px; height: 14px; border: 1.5px solid #18181b; border-radius: 3px; }
    .terms { white-space: pre-line; }
    .sign td { vertical-align: top; padding: 0 4px; }
    .sign .box { min-height: 74px; }
    .toolbar { max-width: 210mm; margin: 12px auto; text-align: left; }
    .toolbar a, .toolbar button { display: inline-block; margin-inline-start: 6px; padding: 8px 14px; border-radius: 10px; border: 1px solid #d4d4d8; background: #fff; color: #18181b; text-decoration: none; font: inherit; cursor: pointer; }
    .toolbar .primary { background: #09090b; color: #fff; border-color: #09090b; }
    @media print { body { background: #fff; } .toolbar { display: none; } .page { padding: 0; } }
    @unless ($forPdf)
    @media screen and (max-width: 640px) {
        .page { padding: 16px; }
        .toolbar { margin-left: 12px; margin-right: 12px; }
        .head > tbody > tr > td, .parties > tbody > tr > td, .sign > tbody > tr > td { display: block; width: 100% !important; padding: 0 !important; text-align: right !important; margin-bottom: 10px; }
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
        <a href="{{ $pdfUrl }}">{{ __('تحميل PDF') }}</a>
        @isset($backUrl)<a href="{{ $backUrl }}">{{ __('رجوع') }}</a>@endisset
    </div>
@endunless
<div class="page">
    @include('partials.print-brand', ['doc' => 'transfer_request', 'part' => 'top'])
    <table class="head">
        <tr>
            <td style="width:62%">
                <div class="brand">{{ $est->name }}</div>
                @if ($est->name_en)<div class="muted">{{ $est->name_en }}</div>@endif
                <div class="muted" style="margin-top:4px">{{ collect($est->address ?? [])->filter()->implode('، ') }}</div>
                @if ($est->cr_number)<div style="margin-top:4px">{{ __('السجل التجاري:') }} {{ $est->cr_number }}</div>@endif
            </td>
            <td style="text-align:left">
                <img src="{{ $code }}" style="height:40px;max-width:230px" alt="{{ $req->number }}">
                <div dir="ltr" style="font-size:11px;letter-spacing:1px">{{ $req->number }}</div>
            </td>
        </tr>
    </table>

    <table style="margin-top:12px">
        <tr>
            <td>
                <div class="title">{{ $title }}</div>
                @unless (app()->isLocale('en'))<div class="muted">{{ $titleEn }}</div>@endunless
            </td>
            <td style="text-align:left">
                <div style="font-size:15px;font-weight:bold" dir="ltr">{{ $req->number }}</div>
                <div class="muted">{{ __('بتاريخ') }} <span dir="ltr">{{ $req->created_at->format('Y-m-d H:i') }}</span></div>
                <div style="margin-top:3px"><span class="tag">{{ __(App\Models\TransferRequest::STATUSES[$req->status]) }}</span>@if ($req->priority === 'urgent') <span class="tag">{{ __('عاجل') }}</span>@endif</div>
            </td>
        </tr>
    </table>

    <table class="parties" style="margin-top:10px">
        <tr>
            <td style="width:50%;padding-left:6px">
                <div class="box">
                    <div class="muted">{{ __('من (المصدر — يصرف)') }}</div>
                    <div style="font-weight:bold;font-size:13px">{{ $from->name }}</div>
                    <div>{{ $from->branch->name }}@if ($from->branch->phone) · <span dir="ltr">{{ $from->branch->phone }}</span>@endif</div>
                    @if ($req->reviewer)<div>{{ $req->status === 'rejected' ? __('رفضه') : __('صرفه') }}: {{ $req->reviewer->name }} · <span dir="ltr">{{ $req->reviewed_at?->format('Y-m-d H:i') }}</span></div>@endif
                </div>
            </td>
            <td style="padding-right:6px">
                <div class="box">
                    <div class="muted">{{ __('إلى (الوجهة — تستلم)') }}</div>
                    <div style="font-weight:bold;font-size:13px">{{ $to->name }}</div>
                    <div>{{ $to->branch->name }}@if ($to->branch->phone) · <span dir="ltr">{{ $to->branch->phone }}</span>@endif</div>
                    <div>{{ __('الطالب:') }} {{ $req->requester?->name ?? '—' }}@if ($req->needed_by) · {{ __('مطلوب قبل') }} <span dir="ltr">{{ $req->needed_by->toDateString() }}</span>@endif</div>
                </div>
            </td>
        </tr>
    </table>

    @if ($transfer)
        <div class="box" style="margin-top:8px">
            {{ __('التحويل') }} <b dir="ltr">{{ $transfer->number }}</b> · {{ __(App\Models\StockTransfer::STATUSES[$transfer->status]) }}
            @if ($transfer->receipt_number) · {{ __('سند الاستلام') }} <b dir="ltr">{{ $transfer->receipt_number }}</b>@endif
            @if ($transfer->received_at) · {{ __('استلمه') }} {{ $receivedBy ?? '—' }} <span dir="ltr">{{ $transfer->received_at->format('Y-m-d H:i') }}</span>@endif
        </div>
    @endif

    <table class="items" style="margin-top:12px">
        <thead>
            <tr>
                <th style="width:4%">#</th>
                <th>{{ __('الصنف') }}</th>
                <th style="width:9%">{{ __('الوحدة') }}</th>
                <th class="num" style="width:9%">{{ __('المطلوب') }}</th>
                @if ($pending)
                    <th class="num" style="width:11%">{{ __('المتوفر بالمصدر') }}</th>
                    <th class="num" style="width:11%">{{ __('المصروف فعلًا') }}</th>
                    <th style="width:6%">✓</th>
                @else
                    <th class="num" style="width:9%">{{ __('المصروف') }}</th>
                    @if ($received)
                        <th class="num" style="width:9%">{{ __('المستلم') }}</th>
                        <th class="num" style="width:9%">{{ __('المرفوض') }}</th>
                        <th class="num" style="width:8%">{{ __('العجز') }}</th>
                    @else
                        <th class="num" style="width:12%">{{ __('المستلم فعلًا') }}</th>
                    @endif
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($req->items as $i)
                @php
                    $g = $got[$i->product_id] ?? null;
                    $sent = $i->sent_quantity;
                    $short = $g ? App\Models\StockTransfer::shortage($g) : 0;
                @endphp
                <tr>
                    <td class="muted">{{ $loop->iteration }}</td>
                    <td>
                        {{ $i->product->name }}@if ($i->product->sku) <span class="muted" dir="ltr">· {{ $i->product->sku }}</span>@endif
                        @if ($i->note)<div class="muted">{{ $i->note }}</div>@endif
                        @if ($g && ($g['rejected_quantity'] ?? 0) > 0)<div class="muted">{{ __('مرفوض:') }} {{ __($reasons[$g['reject_reason']] ?? $g['reject_reason']) }} — {{ ($g['reject_action'] ?? 'return') === 'waste' ? __('إتلاف') : __('أُعيد للمصدر') }}</div>@endif
                        @if ($g && ! empty($g['note']))<div class="muted">{{ $g['note'] }}</div>@endif
                    </td>
                    <td>{{ App\Models\Product::unitLabel($i->product->unit) }}</td>
                    <td class="num">{{ $q($i->quantity) }}</td>
                    @if ($pending)
                        <td class="num @if ((float) ($src[$i->product_id] ?? 0) < $i->quantity) less @endif">{{ $q($src[$i->product_id] ?? 0) }}</td>
                        <td class="num muted">..........</td>
                        <td><span class="check"></span></td>
                    @else
                        <td class="num @if ($sent !== null && $sent + 0.0005 < $i->quantity) less @endif">{{ $sent === null ? '—' : $q($sent) }}</td>
                        @if ($received)
                            <td class="num"><b>{{ $g ? $q($g['received_quantity']) : '—' }}</b></td>
                            <td class="num">{{ $g && ($g['rejected_quantity'] ?? 0) > 0 ? $q($g['rejected_quantity']) : '—' }}</td>
                            <td class="num @if ($short > 0) less @endif">{{ $short > 0 ? $q($short) : '—' }}</td>
                        @else
                            <td class="num muted">..........</td>
                        @endif
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>

    <table style="margin-top:10px">
        <tr>
            <td style="vertical-align:top">
                @if ($req->notes)<div class="box" style="margin-bottom:8px"><div class="muted">{{ __('ملاحظات الطالب') }}</div><div class="terms">{{ $req->notes }}</div></div>@endif
                @if ($req->review_note)<div class="box" style="margin-bottom:8px"><div class="muted">{{ $req->status === 'rejected' ? __('سبب الرفض') : __('ملاحظة الصرف') }}</div><div class="terms">{{ $req->review_note }}</div></div>@endif
                @if ($transfer?->receive_notes)<div class="box" style="margin-bottom:8px"><div class="muted">{{ __('ملاحظات الاستلام') }}</div><div class="terms">{{ $transfer->receive_notes }}</div></div>@endif
            </td>
            <td style="width:120px;text-align:left;vertical-align:top">
                <img src="{{ $qr }}" style="width:96px;height:96px" alt="QR">
                <div class="muted" style="font-size:10px">{{ __('امسح لفتح الطلب') }}</div>
            </td>
        </tr>
    </table>

    <table class="sign" style="margin-top:14px">
        <tr>
            <td style="width:33%"><div class="box"><div class="muted">{{ __('الطالب') }}</div><div>{{ $req->requester?->name }}&nbsp;</div><div class="muted" style="margin-top:18px">{{ __('التوقيع:') }} ..............</div></div></td>
            <td style="width:34%"><div class="box"><div class="muted">{{ __('أمين مخزون المصدر (صرف)') }}</div><div>{{ $req->status === 'rejected' ? '' : $req->reviewer?->name }}&nbsp;</div><div class="muted" style="margin-top:18px">{{ __('التوقيع:') }} ..............</div></div></td>
            <td><div class="box"><div class="muted">{{ __('المستلم (الوجهة)') }}</div><div>{{ $receivedBy }}&nbsp;</div><div class="muted" style="margin-top:18px">{{ __('التوقيع:') }} ..............</div></div></td>
        </tr>
    </table>
    <div class="muted" style="margin-top:12px">
        @if ($pending)
            {{ __('جهّز الكميات من :from واكتب المصروف فعلًا، ثم اعتمد الصرف من النظام أو من التطبيق حتى تخرج الكميات بتحويل.', ['from' => $from->name]) }}
        @else
            {{ __('الكميات تخرج من المصدر عند الصرف وتدخل الوجهة عند الاستلام، ويعود المرفوض إلى المصدر أو يُتلف حسب سببه.') }}
        @endif
    </div>
    @include('partials.print-brand', ['doc' => 'transfer_request', 'part' => 'bottom'])
</div>
</body>
</html>
