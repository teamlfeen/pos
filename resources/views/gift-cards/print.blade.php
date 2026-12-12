@php
    use App\Models\GiftCard;
    $thermal = in_array($format, ['80', '58'], true);
    $w = $thermal ? (int) $format : null;
    $money = fn ($v) => number_format((float) $v, 2);
    // اسم البراند إن وُجد وإلا اسم المنشأة، والاسم النظامي سطر صغير إن اختلف
    $brand = $est->brand_name ?: $est->name;
    $legal = $est->brand_name && $est->brand_name !== $est->name ? $est->name : null;
    $logo = $terms['logo'];
    // على الوجه الأسود: الشعار أحادي اللون يُعكس أبيض بلا خلفية (مثل الظهر بالأسود)، والملوّن يبقى على شريحة بيضاء
    $logoBytes = $logo ? base64_decode(substr($logo, strpos($logo, ',') + 1)) : null;
    $logoWhite = $logoBytes && \App\Support\LogoBackground::isMonochrome($logoBytes) && ($inv = \App\Support\LogoBackground::invert($logoBytes))
        ? 'data:image/png;base64,'.base64_encode($inv) : null;
    // رمز الريال بخطه الرسمي في المتصفح، وSAR في ملف PDF (خط mPDF لا يحويه)
    // جهة رسم التصميم: عكس جهة المبلغ (TAS-3283)
    $artEnd = \App\Support\Locales::dir() === 'rtl' ? 'left' : 'right';
    $sar = $forPdf ? '<span class="cur">SAR</span>' : '<span class="cur sar" aria-label="'.e(__('ريال سعودي')).'">&#x20C1;</span>';
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locales::dir() }}">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
<style>
    @unless ($forPdf)
    @page { size: {{ $thermal ? $w.'mm auto' : 'A4' }}; margin: {{ $thermal ? '0' : '10mm' }}; }
    @font-face { font-family: 'SaudiRiyal'; src: url('/fonts/sar/bold.woff2') format('woff2'); font-weight: 400 900; unicode-range: U+20C1; }
    @endunless
    * { box-sizing: border-box; }
    body { margin: 0; background: {{ $forPdf ? '#fff' : '#e4e4e7' }}; font-family: {!! $forPdf ? 'cairo, dejavusans' : "'SaudiRiyal', 'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif" !!}; color: #000; }
    .toolbar { text-align: center; padding: 10px; }
    .toolbar button, .toolbar a { display: inline-block; padding: 8px 14px; border-radius: 10px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; cursor: pointer; margin: 0 3px; }
    .toolbar a.on { background: #000; color: #fff; border-color: #000; }
    .sar { font-family: 'SaudiRiyal', sans-serif; }
    .num { direction: ltr; unicode-bidi: isolate; white-space: nowrap; }
    .code { font-family: 'Courier New', monospace; font-weight: bold; direction: ltr; unicode-bidi: isolate; white-space: nowrap; }
    .row { width: 100%; border-collapse: collapse; }
    .row td { padding: 0; vertical-align: middle; }
    .end { text-align: left; }
    [dir=ltr] .end { text-align: right; }

    /* بطاقة بمقاس البطاقة البنكية (ISO ID-1)، الوجه أسود والظهر أبيض */
    .sheet { width: 190mm; margin: 0 auto; background: #fff; padding: 6mm; }
    .pair { width: 100%; border-collapse: separate; border-spacing: 4mm 0; margin-bottom: 6mm; page-break-inside: avoid; }
    .face { width: 85.6mm; height: 54mm; border: 1px dashed #a1a1aa; border-radius: 3.5mm; padding: 4.5mm 5mm; vertical-align: top; overflow: hidden; }
    .front { background: #000; color: #fff; border: 1px solid #000; position: relative; }
    .front .art { position: absolute; inset: 0; width: 100%; height: 100%; }
    .front .fc { position: relative; }
    .r .hero { margin: 4px 0 2px; }
    .r .hero svg, .r .hero img { height: {{ $w == 58 ? 14 : 17 }}mm; width: auto; }
    .chip { display: inline-block; background: #fff; border-radius: 1.6mm; padding: .8mm 1.2mm; vertical-align: middle; }
    .chip img { display: block; max-height: 6.5mm; max-width: 20mm; }
    .flogo { max-height: 7.5mm; max-width: 22mm; vertical-align: middle; }
    .brand { font-size: 10.5pt; font-weight: bold; vertical-align: middle; }
    .pill { display: inline-block; border: 1px solid currentColor; border-radius: 10mm; padding: .4mm 2.4mm; font-size: 7pt; font-weight: bold; white-space: nowrap; }
    .front .lbl { font-size: 6pt; opacity: .6; letter-spacing: .3px; }
    .front .amount { font-size: 25pt; font-weight: bold; line-height: 1.05; }
    .front .amount .cur { font-size: 13pt; font-weight: normal; opacity: .85; }
    .front .to { font-size: 7.5pt; opacity: .8; margin-top: .6mm; }
    .front .code { font-size: 10.5pt; letter-spacing: 1.2px; }
    .front .exp { font-size: 9pt; font-weight: bold; }
    .back .brand { font-size: 8.5pt; }
    .back .logo { max-height: 6mm; max-width: 18mm; vertical-align: middle; }
    .back h4 { margin: 0 0 .8mm; font-size: 8pt; }
    .terms { font-size: 6.6pt; line-height: 1.5; color: #3f3f46; }
    .back .meta { font-size: 6.8pt; margin-top: 1mm; }
    .back .bc { text-align: center; margin-top: 2mm; }
    .back .bc img { display: block; margin: 0 auto; width: 66mm; height: 9mm; }
    .back .bc .code { font-size: 8pt; letter-spacing: 2px; margin-top: .6mm; }
    .rule { border: 0; border-top: .3mm solid #e4e4e7; margin: 1.8mm 0; }

    /* الإيصال الحراري */
    .r { width: {{ $w ?? 80 }}mm; margin: 0 auto 4mm; background: #fff; padding: 4mm {{ $w == 58 ? 2 : 4 }}mm; font-size: {{ $w == 58 ? 10 : 11.5 }}px; }
    .r .logo { max-width: 100%; max-height: {{ $terms['logo_size'][(string) $w] ?? 18 }}mm; }
    .c { text-align: center; }
    .b { font-weight: bold; }
    .r .rbrand { font-size: 1.45em; font-weight: bold; }
    .r .legal { font-size: .85em; color: #3f3f46; }
    .r .kindbar { display: inline-block; background: #000; color: #fff; border-radius: 4px; padding: 2px 10px; font-weight: bold; font-size: 1.05em; }
    .r .ramount { font-size: 2.3em; font-weight: bold; margin: 3px 0 1px; }
    .r .ramount .cur { font-size: .55em; font-weight: normal; }
    .r .code { font-size: {{ $w == 58 ? '1.05em' : '1.2em' }}; letter-spacing: 1.5px; }
    hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
    table.kv { width: 100%; border-collapse: collapse; } table.kv td { padding: 1.5px 0; } table.kv td.n { text-align: left; direction: ltr; white-space: nowrap; }
    @if ($forPdf)
    /* mPDF يتجاهل max-height للصور فيُكبّر الشعار ويدفع الوجه خارج البطاقة: ارتفاع ثابت والعرض بالنسبة */
    .front td, .front div, .front span { color: #fff; }
    .r .logo { height: {{ $terms['logo_size'][(string) $w] ?? 18 }}mm; width: auto; }
    @endif
    @media screen and (max-width: 760px) { .sheet { width: auto; padding: 3mm; } .pair, .pair > tbody, .pair > tbody > tr { display: block; } .pair { border-spacing: 0; } .pair > tbody > tr > td.face { display: block; margin: 0 auto 3mm; } }
    @media print { body { background: #fff; } .toolbar { display: none; } .sheet { padding: 0; width: auto; } .cut { page-break-after: always; } }
</style>
</head>
<body>
@unless ($forPdf)
    <div class="toolbar">
        <button type="button" onclick="window.print()">{{ __('طباعة') }}</button>
        @foreach (['card' => 'بطاقة (وجهين)', '80' => 'حراري 80', '58' => 'حراري 58'] as $k => $l)<a href="?format={{ $k }}" data-pd-format @if ($format === (string) $k) data-pd-active @endif @class(['on' => $format === (string) $k])>{{ __($l) }}</a>@endforeach
        <a href="?format={{ $format }}&pdf=1">PDF</a>
    </div>
@endunless

@if ($thermal)
    @foreach ($cards as $row)
        @php $c = $row['card']; @endphp
        <div class="r">
            @if ($logo)<div class="c" style="margin-bottom:4px"><img class="logo" src="{{ $logo }}" alt="{{ $brand }}"></div>@endif
            <div class="c rbrand">{{ $brand }}</div>
            @if ($legal)<div class="c legal">{{ $legal }}</div>@endif
            <hr>
            <div class="c" style="margin-top:2px"><span class="kindbar">{{ __(GiftCard::TYPES[$c->type]) }}</span></div>
            <div class="c hero">@if ($forPdf)<img src="{{ \App\Support\GiftCardArt::pngDataUri($row['design'], 'hero') }}" alt="">@else{{ \App\Support\GiftCardArt::heroSvg($row['design']) }}@endif</div>
            <div class="c ramount"><span class="num">{{ $money($c->balance) }}</span> {!! $sar !!}</div>
            @if ($c->recipient_name)<div class="c">{{ __('إلى:') }} <b>{{ $c->recipient_name }}</b></div>@endif
            @if ($c->message)<div class="c" style="font-style:italic;margin-top:2px">«{{ $c->message }}»</div>@endif
            <hr>
            <div class="c"><img src="{{ $row['barcode'] }}" style="width:92%;height:13mm" alt=""></div>
            <div class="c code" style="margin-top:2px">{{ $c->displayCode() }}</div>
            @if ($c->pin)<div class="c" style="margin-top:2px">{{ __('الرمز السري:') }} <b class="num">{{ $c->pin }}</b></div>@endif
            <table class="kv" style="margin-top:5px">
                <tr><td>{{ __('قيمة البطاقة') }}</td><td class="n">{{ $money($c->initial_amount) }}</td></tr>
                <tr><td>{{ __('صالحة حتى') }}</td><td class="n">{{ $c->expires_on?->format('Y-m-d') ?? __('بدون انتهاء') }}</td></tr>
                <tr><td>{{ __('تاريخ الإصدار') }}</td><td class="n">{{ $c->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td></tr>
            </table>
            <hr>
            <div class="c"><img src="{{ $row['qr'] }}" style="width:24mm;height:24mm" alt=""></div>
            <div class="c b" style="font-size:.9em">{{ __('امسح الرمز لمعرفة الرصيد') }}</div>
            <div class="c" style="font-size:.85em;margin-top:3px;color:#3f3f46">{{ __('تُستخدم في جميع فروعنا كطريقة دفع، ولا تُستبدل نقدًا. احتفظ بها — حاملها يستخدمها.') }}</div>
        </div>
        @if (! $loop->last)<div class="cut"></div>@endif
    @endforeach
@else
    <div class="sheet">
        @foreach ($cards as $row)
            @php $c = $row['card']; @endphp
            <table class="pair"><tr>
                <td class="face front" @if ($forPdf) style="height:54mm;background:#000 url({{ \App\Support\GiftCardArt::pngDataUri($row['design'], 'face-'.$artEnd) }}) no-repeat center;background-image-resize:6" @endif>
                    @unless ($forPdf){{ \App\Support\GiftCardArt::face($row['design'], $artEnd, 'art') }}@endunless
                    <div class="fc">
                    {{-- الرأس: الشعار والبراند، ونوع البطاقة في الطرف المقابل --}}
                    <table class="row"><tr>
                        <td>@if ($logoWhite)<img class="flogo" src="{{ $logoWhite }}" alt="" @if ($forPdf) style="height:7mm;width:auto" @endif>&nbsp;@elseif ($logo)<span class="chip"><img src="{{ $logo }}" alt="" @if ($forPdf) style="height:6mm;width:auto" @endif></span>&nbsp;@endif<span class="brand">{{ $brand }}</span></td>
                        <td class="end"><span class="pill">{{ __(GiftCard::TYPES[$c->type]) }}</span></td>
                    </tr></table>
                    <div style="margin-top:5mm;height:17mm">
                        <div class="lbl">{{ __('القيمة') }}</div>
                        <div class="amount" @if ($forPdf) style="font-size:22pt;font-weight:bold" @endif><span class="num">{{ $money($c->initial_amount) }}</span> {!! $sar !!}</div>
                        @if ($c->recipient_name)<div class="to">{{ __('إلى :name', ['name' => $c->recipient_name]) }}</div>@endif
                    </div>
                    {{-- الرقم والصلاحية في سطر واحد لا يلتف --}}
                    <table class="row" style="margin-top:2.5mm"><tr>
                        <td><div class="lbl">{{ __('رقم البطاقة') }}</div><div class="code">@if ($forPdf)<bdo dir="ltr">{{ $c->displayCode() }}</bdo>@else{{ $c->displayCode() }}@endif</div></td>
                        <td class="end" style="width:20mm"><div class="lbl">{{ __('صالحة حتى') }}</div><div class="exp num">{{ $c->expires_on?->format('m/y') ?? '—' }}</div></td>
                    </tr></table>
                    </div>
                </td>
                <td class="face back" @if ($forPdf) style="height:54mm" @endif>
                    <table class="row"><tr>
                        <td>@if ($logo)<img class="logo" src="{{ $logo }}" alt="" @if ($forPdf) style="height:5.5mm;width:auto" @endif>&nbsp;@endif<span class="brand">{{ $brand }}</span></td>
                        <td class="end" style="font-size:6.5pt;color:#71717a">{{ __(GiftCard::TYPES[$c->type]) }}</td>
                    </tr></table>
                    <hr class="rule">
                    <table class="row"><tr>
                        <td style="vertical-align:top">
                            <h4>{{ __('طريقة الاستخدام') }}</h4>
                            <div class="terms">{{ __('قدّم البطاقة عند الدفع في أي فرع، ويُخصم المبلغ من رصيدها والباقي يبقى للمرة القادمة. لا تُستبدل نقدًا، وحاملها يستخدمها — احفظها مثل النقود.') }}</div>
                            <div class="meta">
                                @if ($c->expires_on){{ __('صالحة حتى') }} <b class="num">{{ $c->expires_on->format('Y-m-d') }}</b>@endif
                                @if ($c->pin)&nbsp;·&nbsp;{{ __('الرمز السري:') }} <b class="num">{{ $c->pin }}</b>@endif
                            </div>
                        </td>
                        <td style="width:21mm;text-align:center;vertical-align:top"><img src="{{ $row['qr'] }}" style="width:18mm;height:18mm" alt=""><div style="font-size:5.8pt;color:#52525b">{{ __('امسح لمعرفة الرصيد') }}</div></td>
                    </tr></table>
                    <div class="bc"><img src="{{ $row['barcode'] }}" alt=""><div class="code">{{ $c->code }}</div></div>
                </td>
            </tr></table>
        @endforeach
    </div>
@endif
@if ($autoprint && ! $forPdf)<script>addEventListener('load', () => (document.fonts?.ready ?? Promise.resolve()).then(() => print()))</script>@endif
</body>
</html>
