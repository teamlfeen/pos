@php
    // طباعة A4: قائمة وثائق المنشأة والفروع، أو وثيقة واحدة ببياناتها وسجلها وصور مرفقاتها
    $tz = config('app.display_timezone');
    $terms = \App\Support\InvoiceTerms::for($est);
    $brand = $est->brand_name ?: $est->name;
    $d0 = $single ? $docs->first() : null;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    @include('partials.print-fonts')
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
<style>
    @page { size: A4; margin: 12mm; }
    * { box-sizing: border-box; }
    body { font-family: 'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; color: #18181b; font-size: 12px; margin: 0; background: #f4f4f5; }
    .page { background: #fff; max-width: 210mm; margin: 0 auto; padding: 14mm; }
    table { width: 100%; border-collapse: collapse; }
    .head td { vertical-align: middle; }
    .logo { max-height: 16mm; max-width: 40mm; }
    .brand { font-size: 17px; font-weight: bold; }
    .muted { color: #71717a; }
    .title { font-size: 19px; font-weight: bold; border: 2px solid #09090b; display: inline-block; padding: 4px 18px; border-radius: 6px; }
    .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin: 14px 0; }
    .box { border: 1px solid #e4e4e7; border-radius: 6px; padding: 8px 10px; }
    .box b { display: block; margin-top: 2px; font-size: 13px; }
    .items { margin-top: 14px; }
    .items th { background: #f4f4f5; color: #52525b; padding: 7px 6px; border-bottom: 1px solid #d4d4d8; text-align: start; font-weight: 600; }
    .items td { padding: 7px 6px; border-bottom: 1px solid #f0f0f1; vertical-align: top; }
    .num { direction: ltr; unicode-bidi: isolate; white-space: nowrap; }
    .st { display: inline-block; border-radius: 99px; padding: 1px 8px; font-size: 11px; white-space: nowrap; border: 1px solid #d4d4d8; }
    .st.bad { border-color: #09090b; background: #09090b; color: #fff; }
    .st.warn { border-color: #09090b; font-weight: bold; }
    .att { margin-top: 14px; page-break-inside: avoid; }
    .att img { display: block; max-width: 100%; max-height: 230mm; margin: 6px auto 0; border: 1px solid #e4e4e7; border-radius: 6px; }
    .foot { margin-top: 18px; display: flex; justify-content: space-between; color: #71717a; font-size: 11px; }
    @media print { body { background: #fff; } .page { padding: 0; max-width: none; } }
</style>
</head>
<body>
<div class="page">
    <table class="head"><tr>
        <td>@if ($terms['logo'])<img class="logo" src="{{ $terms['logo'] }}" alt="">@endif<div class="brand">{{ $brand }}</div>@if ($est->cr_number)<div class="muted">{{ __('السجل التجاري') }} <span class="num">{{ $est->cr_number }}</span></div>@endif</td>
        <td style="text-align:end"><span class="title">{{ $single ? $d0->label() : __('وثائق المنشأة والفروع') }}</span>
            <div class="muted" style="margin-top:6px">{{ __('طُبعت في') }} <span class="num">{{ now($tz)->format('Y-m-d H:i') }}</span></div></td>
    </tr></table>

    @if ($single)
        @php [$k, $tone, $text] = $d0->state(); @endphp
        <div class="grid">
            <div class="box">{{ __('تخص') }}<b>{{ $d0->owner() }}</b></div>
            <div class="box">{{ __('الحالة') }}<b><span @class(['st', $tone => $tone])>{{ $text }}</span></b></div>
            <div class="box">{{ __('رقم الوثيقة') }}<b class="num">{{ $d0->number ?: '—' }}</b></div>
            <div class="box">{{ __('جهة الإصدار') }}<b>{{ $d0->issuer ?: '—' }}</b></div>
            <div class="box">{{ __('تاريخ الإصدار') }}<b class="num">{{ $d0->issued_on?->format('Y-m-d') ?? '—' }}</b></div>
            <div class="box">{{ __('تاريخ الانتهاء') }}<b class="num">{{ $d0->expires_on?->format('Y-m-d') ?? '—' }}</b></div>
        </div>
        @if ($d0->notes)<div class="box">{{ __('ملاحظات') }}<b style="font-weight:normal">{{ $d0->notes }}</b></div>@endif
        @if ($history = $d0->history())
            <table class="items"><thead><tr><th>{{ __('النسخ السابقة') }}</th><th>{{ __('الرقم') }}</th><th>{{ __('تاريخ الإصدار') }}</th><th>{{ __('تاريخ الانتهاء') }}</th></tr></thead><tbody>
                @foreach ($history as $i => $old)<tr><td>{{ $i + 1 }}</td><td class="num">{{ $old->number ?: '—' }}</td><td class="num">{{ $old->issued_on?->format('Y-m-d') ?? '—' }}</td><td class="num">{{ $old->expires_on?->format('Y-m-d') ?? '—' }}</td></tr>@endforeach
            </tbody></table>
        @endif
        @foreach ($d0->files as $f)
            <div class="att">
                <div class="muted">{{ __('مرفق :n: :name', ['n' => $loop->iteration, 'name' => $f->name]) }}</div>
                @if ($f->isImage())<img src="{{ route('org-documents.file', [$d0, $f->id]) }}" alt="{{ $f->name }}">@else<div class="box">{{ __('ملف PDF — يُطبع من رابطه في صفحة الوثائق.') }}</div>@endif
            </div>
        @endforeach
    @else
        <table class="items"><thead><tr>
            <th>#</th><th>{{ __('الوثيقة') }}</th><th>{{ __('تخص') }}</th><th>{{ __('الرقم') }}</th><th>{{ __('جهة الإصدار') }}</th><th>{{ __('تاريخ الإصدار') }}</th><th>{{ __('تاريخ الانتهاء') }}</th><th>{{ __('الحالة') }}</th>
        </tr></thead><tbody>
            @forelse ($docs as $d)
                @php [$k, $tone, $text] = $d->state(); @endphp
                <tr><td>{{ $loop->iteration }}</td><td><b>{{ $d->label() }}</b></td><td>{{ $d->owner() }}</td><td class="num">{{ $d->number ?: '—' }}</td><td>{{ $d->issuer ?: '—' }}</td>
                    <td class="num">{{ $d->issued_on?->format('Y-m-d') ?? '—' }}</td><td class="num">{{ $d->expires_on?->format('Y-m-d') ?? '—' }}</td><td><span @class(['st', $tone => $tone])>{{ $text }}</span></td></tr>
            @empty
                <tr><td colspan="8" class="muted" style="text-align:center;padding:20px">{{ __('لا توجد وثائق.') }}</td></tr>
            @endforelse
        </tbody></table>
    @endif

    <div class="foot"><span>{{ $est->name }}</span><span>{{ __('عدد الوثائق: :n', ['n' => $docs->count()]) }}</span></div>
</div>
</body>
</html>
