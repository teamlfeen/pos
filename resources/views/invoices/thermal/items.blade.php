@php use App\Support\InvoiceView as V; @endphp
    @php $wo = $invoice->workOrder(); @endphp
    <table>
        @if ($wo)
            {{-- أمر الشغل سطر رئيسي بقيمته، وتحته بنوده بإزاحة --}}
            <tr><td colspan="2" class="b" style="border-bottom:1px dashed #000">أمر شغل <bdi dir="ltr">{{ $wo['number'] }}</bdi> — {{ $wo['item'] }}@if ($wo['identifier'])<div style="font-weight:normal;font-size:11px">{{ $wo['identifier_label'] }}: <bdi dir="ltr">{{ $wo['identifier'] }}</bdi></div>@endif
                @if ($on('item_notes'))@foreach ($wo['tasks'] as $t)<div style="font-weight:normal;font-size:11px">• {{ $t['type'] }}: {{ \Illuminate\Support\Str::limit($t['text'], 80) }}</div>@endforeach
                    @if (! empty($wo['report']))<div style="font-weight:normal;font-size:11px">الفحص: {{ \Illuminate\Support\Str::limit($wo['report'], 160) }}</div>@endif
                    @if (! empty($wo['notes']))<div style="font-weight:normal;font-size:11px">ملاحظات: {{ \Illuminate\Support\Str::limit($wo['notes'], 160) }}</div>@endif @endif</td></tr>
            <tr><td>1 × <bdi dir="ltr">{{ V::money($invoice->items->sum('line_total')) }}</bdi></td><td class="n b">{!! $amt($invoice->items->sum('line_total')) !!}</td></tr>
        @endif
        @foreach ($invoice->items as $item)
            <tr><td colspan="2" @class(['b' => ! $wo]) @if ($wo) style="padding-right:3mm" @endif>@if ($wo)↲ @endif{{ $item->name }}@if ($item->modifiers)<div style="font-size:11px">+ {{ $item->modifiersText() }}</div>@endif @if ($item->description && $on('item_notes'))<div style="font-weight:normal;font-size:11px">{{ \Illuminate\Support\Str::limit($item->description, 120) }}</div>@endif @if ($item->promotion_name && $on('item_notes'))<div style="font-weight:normal;font-size:11px">عرض: {{ $item->promotion_name }}</div>@endif @if ($item->fulfilment)<div style="font-size:11px">[{{ $item->fulfilmentLabel() }}]</div>@endif @if ($item->serials)<div dir="ltr" style="font-weight:normal;font-size:11px;word-break:break-all">SN/IMEI: {{ implode(' · ', $item->serials) }}</div>@endif</td></tr>
            <tr>
                <td @if ($wo) style="padding-right:3mm" @endif>{{ V::qty($item->quantity) }}{{ $item->unitSuffix() }} × <bdi dir="ltr">{{ V::money(((float) $item->line_total + (float) $item->discount) / max((float) $item->quantity, 0.001)) }}</bdi>@if ((float) $item->discount > 0) <span>(خصم <bdi dir="ltr">{{ V::money($item->discount) }}</bdi>)</span>@endif</td>
                <td @class(['n', 'b' => ! $wo])>{!! $amt($item->line_total) !!}</td>
            </tr>
            @if ($invoice->kind === 'sale' && $item->hasWarranty())
                <tr><td colspan="2" style="font-size:90%">{{-- الإيصال الحراري عربي كله، فسطر الضمان بالعربية مهما كانت لغة الواجهة (TAS-3072) --}}{{ (new class { use \Illuminate\Support\Traits\Localizable; })->withLocale('ar', fn () => $item->warrantyText()) }}@if ($item->serial_number && ! $item->serials) · <span dir="ltr">S/N {{ $item->serial_number }}</span>@endif
                    @if ($item->warranty_by === 'agent' && $item->warrantyAgent)<br>{{ $item->warrantyAgent->name }}@if ($item->warrantyAgent->phone) <span dir="ltr">{{ $item->warrantyAgent->phone }}</span>@endif @endif</td></tr>
            @endif
        @endforeach
    </table>
