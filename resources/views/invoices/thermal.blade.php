@php
    use App\Support\InvoiceView as V;
    $w = $width ?? 80;
    // الطابعات الحرارية تطبع 72 ملم من ورق 80 (و48 من 58)، فالصفحة نفسها بعرض المنطقة القابلة للطباعة: صفحة 80 ملم يبدأها تعريف ويندوز من أول المنطقة القابلة للطباعة فيُقص طرفها الأيمن (BUG-3685)
    $printable = $w == 58 ? 48 : 72;
    $sar = $est->currency === 'SAR';
    // المبلغ ورمز الريال يساره
    $amt = fn ($v, int $px = 11, bool $bold = false) => ($sar ? V::sar($px, $bold, '#000').' ' : '').V::money($v);
    $taxFree ??= false;
    // الظاهر في القالب: الأقسام والحقول غير المخفية (PrintTemplates::FIELDS)
    $on = fn (string $k) => ! in_array($k, $tpl['hide'] ?? [], true);
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
@isset($printLogUrl)<meta name="pd-print-log" content="{{ $printLogUrl }}"><meta name="csrf-token" content="{{ csrf_token() }}">@endisset
<title>{{ $invoice->number }}</title>
<style>
    @unless ($forPdf) @page { size: {{ $printable }}mm 297mm; margin: 0; } @endunless
    * { box-sizing: border-box; }
    body { margin: 0; background: {{ $forPdf ? '#fff' : '#e4e4e7' }}; font-family: {!! $forPdf ? 'cairo, dejavusans' : "'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif" !!}; color: #000; }
    .r { width: {{ $forPdf ? $w - 4 : $printable }}mm; margin: 0 auto; background: #fff; padding: 3mm {{ $forPdf ? '1mm 3mm 3mm' : '1.5mm 3mm 3.5mm' }}; font-size: {{ round(($w == 58 ? 10.5 : 12) * ($tpl['scale'] ?? 1), 1) }}px; }
    .c { text-align: center; }
    .b { font-weight: bold; }
    .lg { font-size: 1.35em; }
    @unless ($forPdf) @media print { .coupon { break-before: page; } .cutline { display: none; } } @endunless
    hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 1px 0; vertical-align: top; }
    .n { text-align: left; direction: ltr; white-space: nowrap; padding-right: 2mm; }
    .logo { max-width: 100%; max-height: {{ $terms['logo_size'][(string) $w] ?? 18 }}mm; }
    .tot td { padding: 2px 0; }
    .grand td { font-size: 1.3em; font-weight: bold; border-top: 1px solid #000; padding-top: 4px; }
    .grand.first td { border-top: 0; padding-top: 0; }
    .toolbar { text-align: center; padding: 10px; }
    .toolbar button, .toolbar a { display: inline-block; padding: 8px 14px; border-radius: 10px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; cursor: pointer; margin: 0 3px; }
    .toolbar a.on { border-color: #000; font-weight: bold; }
    @media print { body { background: #fff; } .toolbar { display: none; } }
    /* إيصال الشبكة (TAS-3113): الأرقام بخط ثابت العرض كإيصال الجهاز */
    .cslip .n, .cslip .mono { font-family: 'Courier New', ui-monospace, monospace; letter-spacing: .5px; }
</style>
</head>
<body>
@unless ($forPdf)
    {{-- نافذة المعاينة (printDialog) تنقل المقاسات وتحميل PDF إلى رأسها وتخفي هذا الشريط --}}
    <div class="toolbar" data-pd-toolbar dir="{{ \App\Support\Locales::dir() }}">
        <button type="button" onclick="window.print()">{{ __('طباعة') }}</button>
        @forelse ($formats ?? [] as $f)<a href="{{ $f['url'] }}" data-pd-format @class(['on' => $f['active']]) @if ($f['active']) data-pd-active @endif>{{ $f['label'] }}</a>@empty<a href="{{ request()->fullUrlWithQuery(['width' => 58]) }}">{{ __('58 ملم') }}</a><a href="{{ request()->fullUrlWithQuery(['width' => 80]) }}">{{ __('80 ملم') }}</a>@endforelse
        @isset($pdfUrl)<a href="{{ $pdfUrl }}" data-pd-pdf download>{{ __('تحميل PDF') }}</a>@endisset
        @isset($backUrl)<a href="{{ $backUrl }}">{{ __('رجوع') }}</a>@endisset
    </div>
@endunless
{{-- الإيصال عربي: أسماء طرق الدفع وغيرها بالعربية مهما كانت لغة واجهة الكاشير، والشريط أعلاه بلغته --}}
@php $uiLocale = app()->getLocale(); app()->setLocale('ar'); @endphp
<div class="r" style="position:relative">
@include('invoices.partials.returned-mark', ['thermal' => true])
    @php
        $place = ['logo' => $terms['logo_place'][(string) $w] ?? 'top', 'footer' => $terms['footer_place'][(string) $w] ?? 'bottom'];
        // لافتة القالب (TAS-3226) في مكانها، والشعار المجاور لها داخل إطارها تحتها
        $banner = isset($tpl) && \App\Support\PrintTemplates::hasBanner($tpl) ? $tpl['banner_place'] : null;
        $bannerLogo = $banner && $terms['logo'] && $place['logo'] === $banner;
    @endphp
    @if ($banner === 'top')@include('invoices.thermal.banner')
    @elseif ($terms['logo'] && $place['logo'] === 'top')<div class="c" style="margin-bottom:3px"><img class="logo" src="{{ $terms['logo'] }}" alt=""></div>@endif
    {{-- الأقسام بترتيب القالب (PrintTemplates::BLOCKS) بخط متقطع بينها، إلا العنوان مع البيانات والرمز مع الرسالة الختامية --}}
    @php $prevBlock = null; $glued = ['title|meta', 'meta|title', 'qr|closing', 'closing|qr']; $promoUrl = isset($tpl) ? \App\Support\PrintTemplates::promoUrl($tpl, $invoice ?? null) : null; @endphp
    @foreach ($tpl['order'] ?? \App\Support\PrintTemplates::order([], (string) $w) as $block)
        @continue(! \App\Support\PrintTemplates::shows($tpl ?? [], $block, (string) $w, $taxFree) || ($block === 'terms' && ! ($terms['thermal'] && $terms['terms'])) || ($block === 'promo' && ! $promoUrl))
        {{-- نهاية رأس الإيصال الثابت (الشعار واسم المتجر ورقمه الضريبي): تطبعه الطابعة الموصولة بالجهاز لحظة «إصدار» قبل رد الخادم (TAS-3643) --}}
        @if ($block !== 'shop' && ! isset($headEnd))<i data-print-head></i>@php $headEnd = true; @endphp@endif
        @if ($prevBlock && ! in_array($prevBlock.'|'.$block, $glued, true))<hr>@endif
        @include('invoices.thermal.'.$block)
        @php $prevBlock = $block; @endphp
    @endforeach
    @isset($headEnd)@else<i data-print-head></i>@endisset
    {{-- بطاقة الطلب بدل البيجر (TAS-3936): لطلب مطعم لم يُسلَّم بعد، يمسح الزبون الرمز ويضيف الطلب إلى محفظته فيصله إشعار حين يجهز --}}
    @if (isset($invoice) && ! $forPdf && request()->query('copy') !== 'accounting' && ($pager = \App\Wallet\OrderPass::receipt($invoice)))
        <hr>
        <div class="c" data-order-pager>
            <div class="b">طلبك رقم</div>
            <div class="b" style="font-size:2.4em;line-height:1.1" dir="ltr">#{{ $pager['number'] }}</div>
            <img src="{{ $pager['qr'] }}" style="width:{{ $w == 58 ? 26 : 30 }}mm;height:{{ $w == 58 ? 26 : 30 }}mm;margin-top:2px" alt="QR">
            <div style="font-size:.9em">امسح الرمز وأضف الطلب إلى محفظة جوالك، ليصلك تنبيه حين يجهز</div>
        </div>
    @endif
    @if ($banner === 'bottom')@include('invoices.thermal.banner')@endif
    @isset($releaseGroups)@include('invoices.partials.accounting-release', ['thermal' => true])@endisset
    {{-- القسائم الصادرة مع الفاتورة: كل قسيمة في صفحة مستقلة بعد الفاتورة، فتقصّها الطابعة الحرارية تلقائيًا (ضبط القص بعد كل صفحة)، وخط القص للطابعات التي لا تقص --}}
    @foreach ($coupons ?? [] as $cp)
        <div class="c cutline" style="margin:8px 0 4px;letter-spacing:2px;font-size:.85em">✂ - - - - - - - - - - - - - - - -</div>
        <div class="coupon" style="border:1.5px dashed #000;border-radius:3mm;padding:2.5mm">
            <div class="c b">{{ $est->name }}</div>
            <div class="c b" style="font-size:1.1em;margin-top:2px">{{ $cp['title'] }}</div>
            <div class="c b" style="font-size:1.9em;margin:3px 0" dir="ltr">{!! $amt($cp['amount'], 18, true) !!}</div>
            <div class="c"><img src="{{ $cp['barcode'] }}" style="width:{{ $w == 58 ? 40 : 54 }}mm;height:10mm" alt=""></div>
            <div class="c b" dir="ltr" style="font-family:'Courier New',monospace;letter-spacing:1px">{{ $cp['code'] }}</div>
            @if ($cp['pin'])<div class="c">الرمز السري: <b dir="ltr">{{ $cp['pin'] }}</b></div>@endif
            <div class="c" style="font-size:.9em">الصلاحية: <span dir="ltr">{{ $cp['expires'] ?? 'بدون انتهاء' }}</span></div>
            <div class="c" style="font-size:.85em">عن الفاتورة <span dir="ltr">{{ $invoice->number }}</span></div>
            <div class="c" style="margin-top:3px"><img src="{{ $cp['qr'] }}" style="width:22mm;height:22mm" alt=""></div>
            <div class="c" style="font-size:.85em">تُستخدم كطريقة دفع في فروعنا، ولا تُستبدل نقدًا. امسح الرمز لمعرفة الرصيد.</div>
        </div>
    @endforeach
    {{-- إيصال الشبكة من طابعة الفواتير (TAS-3113): لكل دفعة بطاقة جهازها مضبوط على «طابعة الفواتير»، نسخة العميل ثم نسخة التاجر، كل نسخة في صفحة تقصّها الطابعة --}}
    @unless (request()->query('slip') === '0' || request()->query('copy') === 'accounting')
        @foreach ($invoice->payments as $p)
            @php $slip = $p->cardSlip(); @endphp
            @continue(! $slip || $slip['receipt_print'] !== 'pos')
            @foreach (['نسخة العميل' => 'CUSTOMER COPY', 'نسخة التاجر' => 'MERCHANT COPY'] as $copyAr => $copyEn)
                @include('invoices.thermal.card-slip')
            @endforeach
        @endforeach
    @endunless
</div>
@include('partials.thermal-page', ['mm' => $printable])
@if (! $forPdf && request()->boolean('autoprint'))
    <script>addEventListener('load', () => (document.fonts?.ready ?? Promise.resolve()).then(() => print()));</script>
@endif
@php app()->setLocale($uiLocale); @endphp
</body>
</html>
