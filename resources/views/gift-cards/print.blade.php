@php
    use App\Models\GiftCard;
    $thermal = in_array($format, ['80', '58'], true);
    $w = $thermal ? (int) $format : null;
    $money = fn ($v) => number_format((float) $v, 2);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
<style>
    @unless ($forPdf) @page { size: {{ $thermal ? $w.'mm auto' : 'A4' }}; margin: {{ $thermal ? '0' : '10mm' }}; } @endunless
    * { box-sizing: border-box; }
    body { margin: 0; background: {{ $forPdf ? '#fff' : '#e4e4e7' }}; font-family: {!! $forPdf ? 'xbriyaz, dejavusans' : "'IBM Plex Sans Arabic', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif" !!}; color: #000; }
    .toolbar { text-align: center; padding: 10px; }
    .toolbar button, .toolbar a { padding: 8px 14px; border-radius: 10px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; cursor: pointer; margin: 0 3px; }
    .toolbar a.on { background: #000; color: #fff; border-color: #000; }
    .sheet { width: 190mm; margin: 0 auto; background: #fff; padding: 6mm; }
    .pair { width: 100%; border-collapse: separate; border-spacing: 4mm 0; margin-bottom: 6mm; page-break-inside: avoid; }
    .face { width: 85.6mm; height: 54mm; border: 1px dashed #a1a1aa; border-radius: 3.5mm; padding: 4mm 4.5mm; vertical-align: top; position: relative; overflow: hidden; }
    .front { background: #000; color: #fff; border-color: #000; }
    .muted { opacity: .65; font-size: 8pt; }
    .est { font-size: 9pt; font-weight: bold; }
    .kind { font-size: 15pt; font-weight: bold; margin-top: 1mm; }
    .amount { font-size: 22pt; font-weight: bold; direction: ltr; text-align: right; margin-top: 7mm; }
    .code { font-family: 'Courier New', monospace; letter-spacing: 1.5px; font-size: 11pt; direction: ltr; }
    .msg { font-size: 9pt; font-style: italic; margin-top: 1.5mm; }
    .back td { vertical-align: top; }
    .terms { font-size: 6.8pt; line-height: 1.45; color: #3f3f46; }
    .r { width: {{ $w ?? 80 }}mm; margin: 0 auto 4mm; background: #fff; padding: 3mm {{ $w == 58 ? 2 : 4 }}mm; font-size: {{ $w == 58 ? 10 : 11.5 }}px; }
    .c { text-align: center; }
    .b { font-weight: bold; }
    hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
    table.kv { width: 100%; border-collapse: collapse; } table.kv td { padding: 1px 0; } table.kv td.n { text-align: left; direction: ltr; }
    @media screen and (max-width: 760px) { .sheet { width: auto; padding: 3mm; } .pair, .pair > tbody, .pair > tbody > tr { display: block; } .pair { border-spacing: 0; } .pair > tbody > tr > td.face { display: block; margin: 0 auto 3mm; max-width: 100%; } }
    @media print { body { background: #fff; } .toolbar { display: none; } .sheet { padding: 0; width: auto; } .cut { page-break-after: always; } }
</style>
</head>
<body>
@unless ($forPdf)
    <div class="toolbar">
        <button type="button" onclick="window.print()">{{ __('طباعة') }}</button>
        @foreach (['card' => 'بطاقة (وجهين)', '80' => 'حراري 80', '58' => 'حراري 58'] as $k => $l)<a href="?format={{ $k }}" @class(['on' => $format === $k])>{{ __($l) }}</a>@endforeach
        <a href="?format={{ $format }}&pdf=1">PDF</a>
    </div>
@endunless

@if ($thermal)
    @foreach ($cards as $row)
        @php $c = $row['card']; @endphp
        <div class="r">
            <div class="c b" style="font-size:1.3em">{{ $est->name }}</div>
            <hr>
            <div class="c b" style="font-size:1.2em">{{ __(GiftCard::TYPES[$c->type]) }}</div>
            <div class="c b" style="font-size:2.1em;margin:4px 0" dir="ltr">{{ $money($c->balance) }} SAR</div>
            @if ($c->recipient_name)<div class="c">{{ __('إلى:') }} <b>{{ $c->recipient_name }}</b></div>@endif
            @if ($c->message)<div class="c" style="font-style:italic">«{{ $c->message }}»</div>@endif
            <hr>
            <div class="c"><img src="{{ $row['barcode'] }}" style="width:92%;height:13mm" alt=""></div>
            <div class="c code b" style="font-size:1.15em">{{ $c->displayCode() }}</div>
            @if ($c->pin)<div class="c">{{ __('الرمز السري:') }} <b dir="ltr">{{ $c->pin }}</b></div>@endif
            <table class="kv" style="margin-top:4px">
                <tr><td>{{ __('القيمة') }}</td><td class="n">{{ $money($c->initial_amount) }}</td></tr>
                <tr><td>{{ __('الصلاحية') }}</td><td class="n">{{ $c->expires_on?->format('Y-m-d') ?? __('بدون انتهاء') }}</td></tr>
                <tr><td>{{ __('تاريخ الإصدار') }}</td><td class="n">{{ $c->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td></tr>
            </table>
            <hr>
            <div class="c"><img src="{{ $row['qr'] }}" style="width:24mm;height:24mm" alt=""></div>
            <div class="c" style="font-size:.9em">{{ __('امسح الرمز لمعرفة الرصيد') }}</div>
            <div class="c" style="font-size:.85em;margin-top:3px">{{ __('تُستخدم في جميع فروعنا كطريقة دفع، ولا تُستبدل نقدًا. احتفظ بها — حاملها يستخدمها.') }}</div>
        </div>
        @if (! $loop->last)<div class="cut"></div>@endif
    @endforeach
@else
    <div class="sheet">
        @foreach ($cards as $row)
            @php $c = $row['card']; @endphp
            <table class="pair"><tr>
                <td class="face front">
                    <div class="est">{{ $est->name }}</div>
                    <div class="kind">{{ __(GiftCard::TYPES[$c->type]) }}</div>
                    @if ($c->recipient_name)<div class="msg">{{ __('إلى :name', ['name' => $c->recipient_name]) }}@if ($c->message) — {{ $c->message }}@endif</div>@endif
                    <div class="amount">{{ $money($c->initial_amount) }} <span style="font-size:9pt;font-weight:normal">SAR</span></div>
                    <table style="width:100%;margin-top:2mm;color:#fff"><tr>
                        <td class="code" style="color:#fff">{{ $c->displayCode() }}</td>
                        <td style="text-align:left" class="muted">@if ($c->expires_on){{ __('حتى') }} <bdi dir="ltr">{{ $c->expires_on->format('Y-m') }}</bdi>@endif</td>
                    </tr></table>
                </td>
                <td class="face back">
                    <table style="width:100%"><tr>
                        <td>
                            <div class="est">{{ __('طريقة الاستخدام') }}</div>
                            <div class="terms">{{ __('قدّم البطاقة عند الدفع في أي فرع، ويُخصم المبلغ من رصيدها والباقي يبقى للمرة القادمة. لا تُستبدل نقدًا، وحاملها يستخدمها — احفظها مثل النقود.') }}@if ($c->expires_on) {{ __('صالحة حتى') }} <bdi dir="ltr">{{ $c->expires_on->format('Y-m-d') }}</bdi>.@endif</div>
                            @if ($c->pin)<div style="margin-top:1.5mm;font-size:8pt">{{ __('الرمز السري:') }} <b dir="ltr">{{ $c->pin }}</b></div>@endif
                        </td>
                        <td style="width:22mm;text-align:center"><img src="{{ $row['qr'] }}" style="width:20mm;height:20mm" alt=""><div style="font-size:6pt">{{ __('الرصيد') }}</div></td>
                    </tr></table>
                    <div style="text-align:center;margin-top:2mm"><img src="{{ $row['barcode'] }}" style="width:70mm;height:11mm" alt=""><div class="code" style="font-size:8pt">{{ $c->code }}</div></div>
                </td>
            </tr></table>
        @endforeach
    </div>
@endif
@if ($autoprint && ! $forPdf)<script>addEventListener('load', () => setTimeout(() => window.print(), 300))</script>@endif
</body>
</html>
