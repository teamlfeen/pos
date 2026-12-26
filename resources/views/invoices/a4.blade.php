@php
    use App\Support\InvoiceView as V;
    $tz = config('app.display_timezone');
    $issued = $invoice->issued_at->timezone($tz);
    $simplified = $invoice->type !== 'standard';
    $cur = $est->currency;
    // عنوان الفرع المُصدِر (وإلا عنوان المنشأة)، ووصفه الاختياري تحته
    $sellerAddr = $invoice->branch ? $invoice->branch->sellerAddress() : (array) ($est->address ?? []);
    $estAddress = \App\Models\Branch::addressLine($sellerAddr);
    $buyerAddress = $invoice->party?->addresses?->firstWhere('is_default', true) ?? $invoice->party?->addresses?->first();
    // الفاتورة الضريبية تعرض العنوان الوطني (الضريبي) للمشتري فقط، ولا تأخذ عنوان التوصيل مكانه (TAS-3405)؛ والمبسطة عنوان التوصيل الافتراضي
    $national = \App\Support\NationalAddress::line($invoice->party?->address);
    $buyerAddressText = ! $simplified ? $national : ($buyerAddress ? collect($buyerAddress->only(['building', 'street', 'district', 'city', 'postal_code']))->filter()->implode('، ') : $national);
    $status = ['paid' => ['مدفوعة', 'Paid', 'ok'], 'partial' => ['مدفوعة جزئيًا', 'Partially paid', 'warn'], 'unpaid' => ['غير مدفوعة', 'Unpaid', 'warn']][$invoice->payment_status] ?? [$invoice->payment_status, '', ''];
    $due = round((float) $invoice->total - $prepaidTotal, 2);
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
<title>{{ $title }} {{ $invoice->number }}</title>
{{-- فاتورة A4 ثنائية اللغة. التخطيط بالجداول حتى يطابق PDF (mPDF) العرض في المتصفح --}}
<style>
    @unless ($forPdf) @page { size: A4; margin: 10mm; } @endunless
    * { box-sizing: border-box; }
    body { font-family: {!! $forPdf ? 'cairo, dejavusans' : "'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif" !!}; color: #18181b; font-size: 11.5px; line-height: 1.45; margin: 0; background: {{ $forPdf ? '#fff' : '#f4f4f5' }}; }
    .page { background: #fff; max-width: 210mm; margin: 0 auto; padding: {{ $forPdf ? '0' : '12mm 13mm' }}; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; }
    .en { color: #a1a1aa; font-size: 9px; direction: ltr; }
    .muted { color: #71717a; }
    .num { text-align: left; direction: ltr; white-space: nowrap; }
    .mono { direction: ltr; unicode-bidi: embed; }

    /* الرأس */
    .logo { max-height: {{ $terms['logo_size']['a4'] }}mm; max-width: 100%; }
    .brand { font-size: 17px; font-weight: bold; color: #09090b; }
    .doc-title { font-size: 21px; font-weight: bold; color: #09090b; line-height: 1.2; }
    .doc-en { font-size: 11px; color: #71717a; letter-spacing: .3px; direction: ltr; }
    .pill { display: inline-block; padding: 2px 9px; border-radius: 10px; font-size: 10px; font-weight: bold; border: 1px solid #d4d4d8; color: #3f3f46; }
    .pill.ok { background: #ecfdf5; border-color: #a7f3d0; color: #047857; }
    .pill.warn { background: #fffbeb; border-color: #fde68a; color: #b45309; }
    .rule { border-top: 2px solid #18181b; margin: 10px 0 12px; }

    /* شريط البيانات */
    .meta td { border: 1px solid #e4e4e7; padding: 6px 9px; background: #fafafa; }
    .meta .k { font-size: 9.5px; color: #71717a; }
    .meta .v { font-size: 12px; font-weight: bold; color: #09090b; margin-top: 1px; }

    /* البطاقات */
    .cardt { border: 1px solid #e4e4e7; border-radius: 10px; border-collapse: separate; }
    .cardt > tbody > tr > td, .cardt > tr > td { padding: 9px 11px; }
    .card-h { font-size: 11px; font-weight: bold; color: #09090b; padding-bottom: 5px; margin-bottom: 4px; border-bottom: 1px solid #f4f4f5; }
    .kv td { padding: 2.5px 0; }
    .kv .k { color: #71717a; width: 38%; font-size: 10.5px; }
    .kv .v { font-weight: bold; color: #18181b; }

    /* الأصناف */
    .sec { font-size: 12px; font-weight: bold; color: #09090b; margin: 13px 0 5px; }
    .items th { background: #f4f4f5; color: #18181b; font-weight: bold; padding: 6px 6px; text-align: right; font-size: 10.5px; border-top: 1px solid #d4d4d8; border-bottom: 2px solid #18181b; }
    .items th .en { color: #71717a; font-weight: normal; }
    .items th.num { text-align: left; }
    .items td { padding: 6px 6px; border-bottom: 1px solid #e4e4e7; }
    .items tr.alt td { background: #fafafa; }
    .items .sub { color: #71717a; font-size: 9.5px; }
    .items tr.wo td { background: #f4f4f5; border-top: 1.5px solid #18181b; }
    .items tr.wo-sub td { font-size: 10px; }
    .items td.wo-name { padding-right: 18px; }
    .items .tag { border: 1px solid #a1a1aa; border-radius: 3px; padding: 0 3px; font-size: 8.5px; color: #52525b; }

    /* الإجماليات */
    .tot td { padding: 4px 10px; }
    .tot .k { color: #52525b; }
    
    .grand td { background: #f4f4f5; color: #09090b; font-size: 15px; font-weight: bold; padding: 9px 10px; border-top: 2px solid #18181b; border-bottom: 1px solid #e4e4e7; }
    .grand .en { color: #71717a; font-size: 9px; font-weight: normal; }
    .words { font-size: 10.5px; color: #3f3f46; padding: 6px 10px 0; }

    .note { border: 1px dashed #d4d4d8; border-radius: 10px; padding: 7px 11px; margin-top: 9px; }
    .foot { border-top: 1px solid #e4e4e7; margin-top: 14px; padding-top: 9px; font-size: 9.5px; color: #71717a; }
    .thanks { font-size: 13px; font-weight: bold; color: #09090b; text-align: center; padding: 10px 0 2px; }
    .terms { margin-top: 8px; border: 1px solid #e4e4e7; border-radius: 10px; }
    .terms td { padding: 4px 11px; font-size: 10.5px; vertical-align: top; }
    .terms .n { width: 18px; color: #71717a; font-weight: bold; }
    .terms-h { font-size: 11px; font-weight: bold; color: #09090b; padding-top: 8px !important; border-bottom: 1px solid #f4f4f5; }
    .back { margin-top: {{ $forPdf ? '0' : '14px' }}; page-break-before: always; }

    .toolbar { max-width: 210mm; margin: 12px auto; text-align: left; }
    .toolbar a, .toolbar button { display: inline-block; margin-inline-start: 6px; padding: 8px 16px; border-radius: 999px; border: 1px solid #d4d4d8; background: #fff; color: #18181b; text-decoration: none; font: inherit; cursor: pointer; }
    .toolbar .primary { background: #09090b; color: #fff; border-color: #09090b; }
    .toolbar a.on { border-color: #09090b; font-weight: bold; }
    @media print { body { background: #fff; } .toolbar { display: none; } .page { padding: 0; } }
    @unless ($forPdf)
    /* الرابط العام يفتحه العميل من جواله: الأقسام فوق بعض، وجدول الأصناف يمرر أفقيًا */
    @media screen and (max-width: 640px) {
        .page { padding: 16px; }
        .toolbar { padding: 0 12px; }
        .stack > tbody > tr > td { display: block; width: 100% !important; padding: 0 !important; margin-bottom: 10px; text-align: right !important; }
        .meta td { display: inline-block; width: 49.5% !important; }
        .items { display: block; overflow-x: auto; }
        .doc-title { font-size: 18px; }
    }
    @endunless
</style>
</head>
<body>
@unless ($forPdf)
    {{-- نافذة المعاينة (printDialog) تنقل المقاسات وتحميل PDF إلى رأسها وتخفي هذا الشريط --}}
    <div class="toolbar" data-pd-toolbar>
        <button type="button" class="primary" onclick="window.print()">{{ __('طباعة') }}</button>
        @foreach ($formats ?? [] as $f)<a href="{{ $f['url'] }}" data-pd-format @class(['on' => $f['active']]) @if ($f['active']) data-pd-active @endif>{{ $f['label'] }}</a>@endforeach
        <a href="{{ $pdfUrl ?? '#' }}" data-pd-pdf download>{{ __('تحميل PDF') }}</a>
    </div>
@endunless
<div class="page" style="position:relative">
    @include('invoices.partials.returned-mark', ['thermal' => false])
    {{-- الرأس بثلاثة أعمدة متساوية الجانبين، ترتيبها من القالب (header): العنوان، والشعار (وسط الرأس، أو فوق العنوان مع logo_place=start)، ورمز الهيئة للفاتورة الضريبية. بيانات البائع في بطاقته تحت --}}
    <table class="stack">
        <tr>
            @foreach (explode(',', $tpl['header'] ?? 'title,logo,qr') as $i => $slot)
                <td style="width:{{ $i === 1 ? 26 : 37 }}%;text-align:{{ ['right', 'center', 'left'][$i] }};vertical-align:middle">
                    @if ($slot === 'title')
                        @if ($terms['logo'] && $terms['logo_place']['a4'] === 'start')<div style="margin-bottom:6px"><img class="logo" src="{{ $terms['logo'] }}" alt="{{ $est->name }}"></div>@endif
                        <div class="doc-title">{{ $title }}</div>
                        <div class="doc-en" style="text-align:{{ ['right', 'center', 'left'][$i] }}">{{ $titleEn }}</div>
                        @isset($copyLabel)<div style="margin-top:5px"><span class="pill" style="border:1.5px solid #000;color:#000;background:#fff;font-weight:bold">{{ $copyLabel }}</span></div>@endisset
                    @elseif ($slot === 'logo')
                        @if ($terms['logo'] && $terms['logo_place']['a4'] === 'center')<img class="logo" src="{{ $terms['logo'] }}" alt="{{ $est->name }}">@endif
                        @if (! empty($branchBrand))<div style="margin-top:4px;font-weight:bold">{{ $branchBrand }}</div>@endif
                    @else
                        @if (! $taxFree && $zatcaQr)<img src="{{ $zatcaQr }}" style="width:96px;height:96px" alt="ZATCA QR">@endif
                    @endif
                </td>
            @endforeach
        </tr>
    </table>
    <div class="rule"></div>
    @if ($terms['footer'] && $terms['footer_place']['a4'] === 'top')<div style="text-align:center;white-space:pre-line;color:#3f3f46;margin:-4px 0 10px">{{ $terms['footer'] }}</div>@endif

    {{-- الأقسام بترتيب القالب (PrintTemplates::BLOCKS)، والمخفي منها يُتخطّى؛ القسائم تُطبع دائمًا لأن رموزها للعميل --}}
    @foreach ($tpl['order'] ?? \App\Support\PrintTemplates::order([], 'a4') as $block)
        @continue($block !== 'extras' && ! \App\Support\PrintTemplates::shows($tpl ?? [], $block, 'a4', $taxFree))
        @include('invoices.a4.'.$block)
    @endforeach
    @isset($releaseGroups)@include('invoices.partials.accounting-release', ['thermal' => false])@endisset
</div>
@if ($terms['terms'] && $terms['position'] === 'back')
    <div class="page back">
        <table><tr>
            <td><div class="brand">{{ $est->name }}</div><div class="muted">{{ $title }} · <span class="mono">{{ $invoice->number }}</span></div></td>
            <td style="text-align:left"><div class="doc-title" style="font-size:17px">الشروط والأحكام</div><div class="doc-en">Terms &amp; Conditions</div></td>
        </tr></table>
        <div class="rule"></div>
        @include('invoices.partials.terms-a4', ['noHead' => true])
    </div>
@endif
{{-- بطاقة العميل في المحفظة من الفاتورة العامة ورمز الإيصال (TAS-3364) --}}
@if (! empty($public) && empty($platformView) && ! $forPdf && ($walletUrl = \App\Models\WalletPass::offerUrl($invoice->party)))
    <style>@media print { [data-wallet-offer] { display: none } }</style>
    <p style="text-align:center;margin:16px 0 0" data-wallet-offer><a href="{{ $walletUrl }}" style="display:inline-block;border:1px solid currentColor;border-radius:10px;padding:8px 16px;color:inherit;text-decoration:none;font-weight:600">{{ __('أضف بطاقتك إلى المحفظة لتتابع طلباتك ورصيدك') }}</a></p>
@endif
@if (! empty($public) && empty($platformView) && ! $forPdf)<x-made-with-lfeen :est="$est" plain />@endif
{{-- اختيار «A4» في نافذة الدفع (BUG-3705) يطبعها من إطار مخفي كما الحرارية --}}
@if (! $forPdf && request()->boolean('autoprint'))
    <script>addEventListener('load', () => (document.fonts?.ready ?? Promise.resolve()).then(() => print()));</script>
@endif
</body>
</html>
