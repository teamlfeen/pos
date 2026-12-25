@php $w = $width; $q = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.'); $tz = config('app.display_timezone'); @endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    @include('partials.pd-frame')
<meta charset="utf-8">
    @include('partials.print-fonts')
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('طلب رقم :n', ['n' => $order->number]) }}</title>
<style>
    @page { size: {{ $w == 58 ? 48 : 72 }}mm 297mm; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #e4e4e7; font-family: 'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; color: #000; }
    .r { width: {{ $w == 58 ? 48 : 72 }}mm; margin: 0 auto; background: #fff; padding: 3mm {{ $w == 58 ? 2 : 3 }}mm; font-size: {{ $w == 58 ? 12 : 14 }}px; }
    .c { text-align: center; }
    .no { font-size: 2.6em; font-weight: 800; line-height: 1.1; }
    .place { font-size: 1.5em; font-weight: 700; }
    hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 3px 0; vertical-align: top; font-size: 1.15em; }
    td.q { width: 3.2em; font-weight: 800; direction: ltr; text-align: right; white-space: nowrap; }
    .note { font-size: .85em; font-weight: 400; }
    tr.sec td { padding: 6px 0 2px; }
    tr.sec span { display: block; background: #000; color: #fff; font-weight: 800; padding: 1px 6px; border-radius: 3px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .void td { text-decoration: line-through; }
    .tag { display: inline-block; border: 1.5px solid #000; padding: 0 6px; border-radius: 4px; font-weight: 700; font-size: .8em; text-decoration: none; }
    .meta { display: flex; justify-content: space-between; gap: 6px; font-size: .9em; }
    .dl { font-size: 1.05em; line-height: 1.45; }
    .dl .ph { font-weight: 800; font-size: 1.2em; text-align: right; }
    .dl .qr { display: flex; align-items: center; gap: 6px; margin-top: 4px; font-size: .85em; }
    .dl .qr img { width: 22mm; height: 22mm; }
    .toolbar { text-align: center; padding: 10px; }
    .toolbar button, .toolbar a { display: inline-block; padding: 8px 14px; border-radius: 10px; border: 1px solid #a1a1aa; background: #fff; color: #000; text-decoration: none; font: inherit; cursor: pointer; margin: 0 3px; }
    @media print { body { background: #fff; } .toolbar { display: none; } }
</style>
</head>
<body>
<div class="toolbar" dir="{{ \App\Support\Locales::dir() }}">
    <button type="button" onclick="window.print()">{{ __('طباعة') }}</button>
    <a href="?width=58">{{ __('58 ملم') }}</a><a href="?width=80">{{ __('80 ملم') }}</a>
</div>
<div class="r">
    @if ($ticket->station)<div class="c place">{{ $ticket->station->name }}</div>@endif
    <div class="c">{{ __('تذكرة المطبخ') }}@if ($ticket->seq > 1) · {{ __('إضافة :n', ['n' => $ticket->seq - 1]) }}@endif</div>
    <div class="c no">#{{ $order->number }}</div>
    <div class="c place">{{ $order->place() }}@if ($order->service === 'dine_in' && $order->guests) · {{ __(':n أشخاص', ['n' => $order->guests]) }}@endif</div>
    @if ($order->service !== 'dine_in' && $order->place() !== $order->serviceLabel())<div class="c"><span class="tag">{{ $order->serviceLabel() }}</span></div>@endif
    @if ($order->status === 'cancelled')<div class="c" style="margin-top:4px"><span class="tag">{{ __('الطلب ملغى') }}</span></div>@endif
    <hr>
    <div class="meta"><span>{{ $ticket->created_at->timezone($tz)->format('H:i') }}</span><span>{{ $ticket->user?->name }}</span></div>
    {{-- رقم الفاتورة أو طلب القناة، وتاريخ الطلب وآخر تحديث (TAS-3931) --}}
    @foreach ($order->refs() as [$l, $v])<div class="meta"><span>{{ $l }}</span><b dir="ltr">{{ $v }}</b></div>@endforeach
    <div class="meta"><span>{{ __('تاريخ الطلب') }}</span><span dir="ltr">{{ $order->created_at->timezone($tz)->format('d/m/Y H:i:s') }}</span></div>
    <div class="meta"><span>{{ __('آخر تحديث') }}</span><span dir="ltr">{{ $order->lastUpdate($ticket)->timezone($tz)->format('d/m/Y H:i:s') }}</span></div>
    @if ($order->party && empty($order->delivery['name']))<div class="meta"><span>{{ __('العميل') }}</span><span>{{ $order->party->name }}</span></div>@endif
    @if ($order->contact())
        <hr>
        <div class="dl">
            @if (! empty($order->delivery['name']))<div><b>{{ $order->delivery['name'] }}</b></div>@endif
            @if (! empty($order->delivery['phone']))<div class="ph" dir="ltr">{{ $order->delivery['phone'] }}</div>@endif
            {{-- هدية (TAS-3122): التوصيل إلى المستلم، وبطاقته، وتنبيه بإخفاء السعر --}}
            @if ($g = $order->delivery['gift'] ?? null)
                <div class="c" style="margin:3px 0"><span class="tag">{{ __('هدية') }}</span></div>
                <div>{{ __('مستلم الهدية') }}: <b>{{ $g['name'] }}</b>@if (! empty($g['phone'])) <span class="ph" dir="ltr">{{ $g['phone'] }}</span>@endif</div>
                @if (! empty($g['card']))<div>{{ __('البطاقة: :c', ['c' => $g['card']]) }}</div>@endif
                @if (! empty($g['hide_price']))<div><b>{{ __('لا تُرفق الفاتورة ولا السعر مع الطلب') }}</b></div>@endif
            @endif
            @if (! empty($order->delivery['address']))<div><x-na-pin :print="true" /> {{ $order->delivery['address'] }}</div>@endif
            @if (! empty($order->delivery['landmark']))<div>{{ __('علامة مميزة: :m', ['m' => $order->delivery['landmark']]) }}</div>@endif
            @if (! empty($order->delivery['zone']))<div><b>{{ __('منطقة :z', ['z' => $order->delivery['zone']]) }}</b></div>@endif
            {{-- موقع العميل من الخريطة (TAS-2997): رمز يفتحه المندوب في الخرائط --}}
            @if (! empty($order->delivery['map']) && $order->service === 'delivery')<div class="qr"><img src="{{ \App\Support\Barcode::qrDataUri($order->delivery['map'], 160) }}" alt=""><span>{{ __('امسح الرمز لفتح موقع العميل في الخرائط') }}</span></div>@endif
            @if (! empty($order->delivery['time']))<div><b>{{ __('الاستلام :time', ['time' => $order->delivery['time']]) }}</b></div>@endif
        </div>
    @endif
    <hr>
    <table>
        @php $sec = null; @endphp
        @foreach ($ticket->items as $i)
            {{-- التذكرة المجمّعة (TAS-3704): عنوان القسم فوق أصنافه --}}
            @if (array_key_exists('station', $i) && $i['station'] !== $sec)
                @php $sec = $i['station']; @endphp
                <tr class="sec"><td colspan="2"><span>{{ $sec !== '' ? $sec : __('المطبخ العام') }}</span></td></tr>
            @endif
            <tr @class(['void' => ! empty($i['void'])])>
                <td class="q">{{ $q($i['qty']) }} ×</td>
                <td><b>{{ $i['name'] }}</b>@if (! empty($i['unit']) && ! in_array($i['unit'], ['حبة', 'pcs'], true)) <span class="note">({{ $i['unit'] }})</span>@endif
                    @if (! empty($i['void'])) <span class="tag">{{ __('ملغى') }}</span>@endif
                    @if (! empty($i['mods']))<div>+ {{ $i['mods'] }}</div>@endif
                    @if (! empty($i['note']))<div class="note">← {{ $i['note'] }}</div>@endif</td>
            </tr>
        @endforeach
    </table>
    @if ($order->notes)<hr><div><b>{{ __('ملاحظة:') }}</b> {{ $order->notes }}</div>@endif
    <hr>
    <div class="c note">{{ $order->branch->name }}</div>
</div>
@include('partials.thermal-page', ['mm' => $w == 58 ? 48 : 72])
@if (request()->boolean('autoprint'))<script>addEventListener('load', () => (document.fonts?.ready ?? Promise.resolve()).then(() => print()))</script>@endif
</body>
</html>
