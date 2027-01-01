{{-- ملصقات العينات (50×25 مم، TAS-2982): ملصق لكل أنبوب بباركوده واسم المريض وجنسه وعمره ونوع العينة والفحوص. مسح الباركود في «طلبات الفحص» ينقل العينة خطوة --}}
@php
    $tz = config('app.display_timezone');
    $age = $order->ageYears();
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    @include('partials.print-fonts')
    <title>{{ $order->number }}</title>
    <style>
        @page { size: 50mm 25mm; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #fff; color: #000; font-family: "Cairo", system-ui, sans-serif; }
        .l { width: 50mm; height: 25mm; padding: 1.2mm 2mm; overflow: hidden; page-break-after: always; display: flex; flex-direction: column; justify-content: space-between; }
        .row { font-size: 7pt; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: flex; justify-content: space-between; gap: 1.5mm; }
        .b { font-weight: 700; }
        .bc svg { width: 100%; height: 9mm; display: block; }
        .code { direction: ltr; font-size: 7.5pt; font-weight: 800; text-align: center; letter-spacing: .3px; }
        @media screen { body { background: #e2e8f0; padding: 12px; } .l { background: #fff; margin: 0 auto 8px; box-shadow: 0 1px 4px rgba(0,0,0,.2); } }
    </style>
</head>
<body onload="window.print()">
    @foreach ($tubes as $barcode => $lines)
        @php $first = $lines->first(); @endphp
        <div class="l">
            <div class="row"><span class="b">{{ $order->patient_name }}</span><span>{{ $order->patient_sex ? __(\App\Models\Party::GENDERS[$order->patient_sex]) : '' }}@if ($age !== null) · {{ $age }}@endif</span></div>
            <div class="bc">{!! \App\Http\Controllers\LabController::barcode($barcode) !!}</div>
            <div class="code">{{ $barcode }}</div>
            <div class="row"><span class="b">{{ $first->kind === 'lab' ? __(\App\Models\LabTest::SAMPLES[$first->sample] ?? 'أخرى') : __(\App\Models\LabTest::MODALITIES[$first->modality] ?? 'أشعة') }}</span><span dir="ltr">{{ $lines->pluck('code')->implode(' ') }}</span></div>
        </div>
    @endforeach
</body>
</html>
