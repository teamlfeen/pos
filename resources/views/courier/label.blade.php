{{-- بوليصة الشحنة (TAS-3370): ملصق 100×150 مم لكل قطعة بباركودها (رقم البوليصة-رقم القطعة)، ورمز QR للتتبع، والمستلم
     والمرسل، وطريقة التسليم ونقطتها، والتحصيل، وتنبيهات النوع (مبرد، وقابل للكسر، وحيوان حي) --}}
@php
    $kg = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $company = $s->establishment->displayName();
    $flag = match ($s->type?->category) {
        'cold' => __('مبرد :min إلى :max °م', ['min' => $s->extra['temp_min'] ?? 2, 'max' => $s->extra['temp_max'] ?? 8]),
        'frozen' => __('مجمد :max °م', ['max' => $s->extra['temp_max'] ?? -18]),
        'fragile' => __('قابل للكسر'),
        'animal' => __('حيوان حي — هذا الاتجاه للأعلى'),
        'valuable' => __('شحنة ثمينة — بالتوقيع'),
        default => null,
    };
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    @include('partials.print-fonts')
    <title>{{ $s->number }}</title>
    <style>
        @page { size: 100mm 150mm; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #fff; color: #000; font-family: "Cairo", system-ui, -apple-system, "Segoe UI", Tahoma, sans-serif; font-size: 9pt; }
        .l { width: 100mm; height: 150mm; padding: 4mm; display: flex; flex-direction: column; gap: 2mm; overflow: hidden; page-break-after: always; }
        .l:last-child { page-break-after: auto; }
        .box { border: .4mm solid #000; border-radius: 1.5mm; padding: 2mm 3mm; flex-shrink: 0; }
        .h { display: flex; justify-content: space-between; align-items: center; gap: 3mm; }
        .carrier { font-size: 13pt; font-weight: 800; }
        .k { font-size: 7.5pt; color: #333; }
        .v { font-size: 10pt; font-weight: 700; }
        .big { font-size: 12pt; font-weight: 800; }
        .bc { text-align: center; }
        .bc svg { width: 100%; height: 15mm; display: block; }
        .awb { font-size: 12pt; font-weight: 800; letter-spacing: .4mm; direction: ltr; }
        .piece { font-size: 15pt; font-weight: 800; direction: ltr; white-space: nowrap; }
        .flag { background: #000; color: #fff; text-align: center; font-weight: 800; font-size: 11pt; padding: 1.5mm; border-radius: 1.5mm; flex-shrink: 0; }
        .qr svg { width: 22mm; height: 22mm; display: block; }
        @media screen { body { background: #e2e8f0; padding: 12px; } .l { background: #fff; margin: 0 auto 12px; box-shadow: 0 1px 4px rgba(0,0,0,.2); } }
    </style>
</head>
<body @unless ($preview) onload="window.print()" @endunless>
    @foreach ($pieces as $p)
        <div class="l">
            <div class="h"><span class="carrier">{{ $company }}</span><span class="piece">{{ $p->seq }} / {{ $s->pieces_count }}</span></div>
            <div class="box bc">
                {!! \App\Support\Barcode::code128Svg($p->barcode, 60, 1.5) !!}
                <div class="awb">{{ $p->barcode }}</div>
            </div>
            @if ($flag)<div class="flag">{{ $flag }}</div>@endif
            <div class="box">
                <div class="k">{{ __('المستلِم') }}</div>
                <div class="big">{{ $s->receiver_name }}</div>
                <div class="v"><bdi dir="ltr">{{ $s->receiver_phone }}</bdi></div>
                <div class="v">{{ $s->receiver_city }}{{ $s->receiver_district ? '، '.$s->receiver_district : '' }}@if ($s->receiver_national_address) · <span dir="ltr">{{ $s->receiver_national_address }}</span>@endif</div>
                @if ($s->destination)
                    <div class="v">{{ $s->methodLabel() }}: {{ $s->destination->displayName() }} ({{ $s->destination->code }})</div>
                @elseif ($s->receiver_address)
                    <div>{{ $s->receiver_address }}</div>
                @endif
            </div>
            <div class="box">
                <div class="k">{{ __('المرسِل') }}</div>
                <div class="v">{{ $s->sender_name }} · <span dir="ltr">{{ $s->sender_phone }}</span></div>
                <div>{{ $s->sender_city }}@if ($s->reference) · {{ __('المرجع') }} <bdi>{{ $s->reference }}</bdi>@endif</div>
            </div>
            <div class="box h" style="align-items:flex-start">
                <div>
                    <div class="k">{{ __('النوع والوزن') }}</div>
                    <div class="v">{{ $s->type?->displayName() }} · {{ $kg($p->weight) }} {{ __('كجم') }}</div>
                    <div class="k" style="margin-top:1.5mm">{{ $s->cod_amount > 0 ? __('التحصيل عند الاستلام') : __('مدفوع') }}</div>
                    <div class="big">{{ $s->cod_amount > 0 ? number_format($s->cod_amount, 2).' '.__('ر.س') : '—' }}</div>
                    <div class="k" style="margin-top:1.5mm"><bdi dir="ltr">{{ $s->created_at->timezone(config('app.display_timezone'))->format('Y-m-d') }}</bdi></div>
                </div>
                <div class="qr">{!! \App\Support\Barcode::qrSvg($s->trackUrl(), 180) !!}</div>
            </div>
        </div>
    @endforeach
</body>
</html>
