@php
    $tz = config('app.display_timezone');
    $brand = $est->brand_name ?: $est->name;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
@include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('قسيمة رقمية') }} {{ $invoice->number }}</title>
<style>
    @page { size: 72mm 297mm; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #e4e4e7; font-family: 'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; color: #000; }
    .toolbar { text-align: center; padding: 10px; }
    .toolbar button, .toolbar a { display: inline-block; padding: 8px 14px; border-radius: 10px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; cursor: pointer; margin: 0 3px; }
    .paper { width: 72mm; margin: 0 auto 16px; background: #fff; padding: 4mm 3mm 6mm; }
    .c { text-align: center; }
    h1 { font-size: 13pt; margin: 0; }
    .muted { font-size: 8.5pt; color: #333; }
    .item { border-top: 1px dashed #000; margin-top: 3mm; padding-top: 3mm; page-break-inside: avoid; }
    .name { font-weight: bold; font-size: 10.5pt; }
    .code { font-family: 'Courier New', monospace; font-weight: bold; font-size: 13pt; letter-spacing: 1px; direction: ltr; unicode-bidi: isolate; word-break: break-all; border: 1.5px solid #000; border-radius: 2mm; padding: 2mm; margin: 2mm 0; text-align: center; }
    .qr { display: block; margin: 1mm auto 0; width: 30mm; height: 30mm; }
    .num { direction: ltr; unicode-bidi: isolate; }
    @media print { body { background: #fff; } .toolbar { display: none; } .paper { margin: 0; } }
</style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="print()">{{ __('طباعة') }}</button>
        @if ($wa)<a href="{{ $wa }}" target="_blank" rel="noopener">{{ __('إرسال واتساب') }}</a>@endif
        <a href="{{ route('invoices.show', $invoice) }}">{{ __('الفاتورة') }}</a>
    </div>
    <div class="paper">
        <div class="c">
            <h1>{{ $brand }}</h1>
            <div class="muted">{{ __('قسيمة المنتجات الرقمية') }}</div>
            <div class="muted">{{ __('فاتورة') }} <span class="num">{{ $invoice->number }}</span> · <span class="num">{{ $invoice->issued_at?->timezone($tz)->format('Y-m-d H:i') }}</span></div>
            @if ($invoice->party)<div class="muted">{{ $invoice->party->name }}</div>@endif
        </div>
        @foreach ($rows as $r)
            @php $d = $r['d']; @endphp
            <div class="item">
                <div class="name">{{ $d->product->label() }}</div>
                @if ($d->isRevoked())
                    <div class="muted">{{ __('ملغى') }}</div>
                @elseif ($secret = $d->secret())
                    <div class="code">{{ $secret }}</div>
                @else
                    <div class="muted">{{ __('امسح الرمز للتحميل') }}@if ($d->max_downloads) — {{ __(':n تحميلات', ['n' => $d->max_downloads]) }}@endif @if ($d->expires_at) · {{ __('حتى :date', ['date' => $d->expires_at->timezone($tz)->format('Y-m-d')]) }}@endif</div>
                @endif
                @if ($d->product->digital['instructions'] ?? null)<div class="muted" style="white-space:pre-line">{{ $d->product->digital['instructions'] }}</div>@endif
                <img class="qr" src="{{ $r['qr'] }}" alt="QR">
            </div>
        @endforeach
        <div class="item c muted">{{ __('لا تشارك الرمز مع أحد. المنتج الرقمي لا يُسترد بعد استعماله.') }}</div>
    </div>
    @include('partials.thermal-page', ['mm' => 72])
    @if ($autoprint)<script>addEventListener('load', () => (document.fonts?.ready ?? Promise.resolve()).then(() => print()));</script>@endif
</body>
</html>
