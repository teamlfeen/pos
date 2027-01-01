{{-- تقرير نتيجة الفحص A4 (TAS-2982): هوية المنشأة، وبيانات المريض والطلب، وجدول لكل تحليل بالقيمة والوحدة والمدى المرجعي وعلامة غير الطبيعي، وتقارير الأشعة، والمعتمِد.
     جداول بلا flex لأن mPDF يرسم PDF من القالب نفسه ($pdf). البنود غير المعتمدة تظهر للموظف فقط بعلامة «مسودة» --}}
@php
    $tz = config('app.display_timezone');
    $est = $order->establishment;
    $en = app()->getLocale() === 'en';
    $logo = \App\Support\InvoiceTerms::printLogoUri(\App\Support\BranchBrand::logoPath($order->branch, false, $est));
    $items = $order->items->where('status', '!=', 'cancelled');
    if ($pdf) { $items = $items->where('status', 'approved'); }
    $age = $order->ageYears();
    $approvedBy = $items->pluck('approver.name')->filter()->unique()->implode(app()->getLocale() === 'ar' ? '، ' : ', ');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $en ? 'ltr' : 'rtl' }}">
<head>
    <meta charset="utf-8">
    @unless ($pdf) @include('partials.print-fonts') @endunless
    <title>{{ $order->number }}</title>
    <style>
        @unless ($pdf) @page { size: A4; margin: 12mm; } @endunless
        body { font-family: cairo, "Cairo", system-ui, sans-serif; color: #000; font-size: 10pt; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .head td { vertical-align: middle; }
        .brand { font-size: 15pt; font-weight: bold; }
        .muted { color: #555; font-size: 8.5pt; }
        .title { font-size: 13pt; font-weight: bold; text-align: center; padding: 6px 0; border-top: 2px solid #000; border-bottom: 1px solid #000; margin: 8px 0; }
        .info td { padding: 3px 6px; font-size: 9.5pt; border: 1px solid #ccc; }
        .info .k { background: #f2f2f2; font-weight: bold; width: 17%; }
        .sec { font-size: 11pt; font-weight: bold; margin: 14px 0 4px; padding-bottom: 3px; border-bottom: 1px solid #000; }
        .res th { background: #000; color: #fff; font-size: 9pt; padding: 4px 6px; text-align: {{ $en ? 'left' : 'right' }}; }
        .res td { padding: 4px 6px; border-bottom: 1px solid #ddd; font-size: 9.5pt; }
        .val { font-weight: bold; direction: ltr; }
        .ab td { background: #eee; }
        .ab .val { text-decoration: underline; }
        .ltr { direction: ltr; unicode-bidi: embed; }
        .report { font-size: 10pt; line-height: 1.6; border: 1px solid #ccc; padding: 8px; }
        .draft { border: 1px dashed #000; font-size: 8.5pt; padding: 0 5px; }
        .foot td { font-size: 9pt; padding-top: 18px; }
        @media screen { body { background: #e2e8f0; } .page { background: #fff; max-width: 190mm; margin: 12px auto; padding: 12mm; box-shadow: 0 1px 4px rgba(0,0,0,.2); } }
        @media print { .noprint { display: none; } }
    </style>
</head>
<body @unless ($pdf) onload="window.print()" @endunless>
<div class="page">
    <table class="head"><tr>
        <td style="width:60%">
            <div class="brand">{{ $est->displayBrand() }}</div>
            <div class="muted">{{ $order->branch?->name }}@if ($est->vat_number) · {{ __('الرقم الضريبي') }} <span class="ltr">{{ $est->vat_number }}</span>@endif</div>
        </td>
        <td style="text-align:{{ $en ? 'right' : 'left' }}">@if ($logo)<img src="{{ $logo }}" alt="" style="max-height:20mm;max-width:50mm">@endif</td>
    </tr></table>

    <div class="title">{{ $items->every(fn ($i) => $i->kind === 'radiology') ? __('تقرير الأشعة') : __('تقرير نتائج الفحوص') }}</div>

    <table class="info">
        <tr><td class="k">{{ __('المريض') }}</td><td>{{ $order->patient_name }}</td><td class="k">{{ __('رقم الطلب') }}</td><td class="ltr">{{ $order->number }}</td></tr>
        <tr><td class="k">{{ __('الجنس') }}</td><td>{{ $order->patient_sex ? __(\App\Models\Party::GENDERS[$order->patient_sex]) : '—' }}</td><td class="k">{{ __('العمر') }}</td><td>{{ $age !== null ? \App\Services\Lab::ageLabel($age) : '—' }}</td></tr>
        <tr><td class="k">{{ __('الطبيب الطالب') }}</td><td>{{ $order->doctor_name ?: __(\App\Models\LabOrder::SOURCES[$order->source]) }}@if ($order->referrer) · {{ $order->referrer }}@endif</td><td class="k">{{ __('تاريخ الطلب') }}</td><td class="ltr">{{ $order->created_at->timezone($tz)->format('Y-m-d H:i') }}</td></tr>
        <tr><td class="k">{{ __('الجوال') }}</td><td class="ltr">{{ $order->patient_phone ?: '—' }}</td><td class="k">{{ __('تاريخ الاعتماد') }}</td><td class="ltr">{{ $order->approved_at?->timezone($tz)->format('Y-m-d H:i') ?? '—' }}</td></tr>
    </table>

    @foreach ($items->where('kind', 'lab') as $item)
        <div class="sec">{{ $item->displayName() }} <span class="muted ltr">{{ $item->code }}</span>@if ($item->status !== 'approved') <span class="draft">{{ __('مسودة — غير معتمدة') }}</span>@endif</div>
        <table class="res">
            <tr><th style="width:36%">{{ __('الفحص') }}</th><th style="width:18%">{{ __('النتيجة') }}</th><th style="width:14%">{{ __('الوحدة') }}</th><th style="width:22%">{{ __('المدى المرجعي') }}</th><th style="width:10%"></th></tr>
            @foreach ($item->results as $r)
                <tr @class(['ab' => $r->flag])>
                    <td>{{ $r->name }}</td>
                    <td class="val">{{ $r->value ?? '—' }}</td>
                    <td class="ltr">{{ $r->unit }}</td>
                    <td class="ltr">{{ $r->reference() }}</td>
                    <td @if ($r->flag) style="background:#000;color:#fff;font-weight:bold;text-align:center" @endif>{{ $r->flag }}</td>
                </tr>
            @endforeach
        </table>
        @if ($item->report)<div class="muted" style="margin-top:4px">{{ __('ملاحظة') }}: {{ $item->report }}</div>@endif
    @endforeach

    @foreach ($items->where('kind', 'radiology') as $item)
        <div class="sec">{{ $item->displayName() }} <span class="muted">{{ __(\App\Models\LabTest::MODALITIES[$item->modality] ?? '') }}</span>@if ($item->status !== 'approved') <span class="draft">{{ __('مسودة — غير معتمدة') }}</span>@endif</div>
        <div class="report">{!! $item->report ? nl2br(e($item->report)) : '—' !!}</div>
        @if ($item->pacs_url || $item->attachments)<div class="muted" style="margin-top:4px">{{ __('الصور متاحة في رابط النتيجة.') }}</div>@endif
    @endforeach

    @if ($items->where('kind', 'lab')->isNotEmpty())
        <p class="muted" style="margin-top:10px">{{ __('L منخفض · H مرتفع · A غير طبيعي. القيم المرجعية حسب جنس المريض وعمره، ويُفسَّر التقرير مع الطبيب المعالج.') }}</p>
    @endif

    <table class="foot"><tr>
        <td>{{ __('اعتمده') }}: <b>{{ $approvedBy ?: '—' }}</b></td>
        <td style="text-align:{{ $en ? 'right' : 'left' }}" class="muted">{{ __('طُبع') }} <span class="ltr">{{ now($tz)->format('Y-m-d H:i') }}</span></td>
    </tr></table>
</div>
</body>
</html>
