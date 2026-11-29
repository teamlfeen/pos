@php use App\Support\InvoiceView as V; @endphp
    <table>
        @foreach ($invoice->items as $item)
            <tr><td colspan="2" class="b">{{ $item->name }}@if ($item->modifiers)<div style="font-size:11px">+ {{ $item->modifiersText() }}</div>@endif @if ($item->description && $on('item_notes'))<div style="font-weight:normal;font-size:11px">{{ \Illuminate\Support\Str::limit($item->description, 120) }}</div>@endif @if ($item->promotion_name && $on('item_notes'))<div style="font-weight:normal;font-size:11px">عرض: {{ $item->promotion_name }}</div>@endif @if ($item->serials)<div dir="ltr" style="font-weight:normal;font-size:11px;word-break:break-all">SN/IMEI: {{ implode(' · ', $item->serials) }}</div>@endif</td></tr>
            <tr>
                <td>{{ V::qty($item->quantity) }}{{ $item->unitSuffix() }} × <bdi dir="ltr">{{ V::money(((float) $item->line_total + (float) $item->discount) / max((float) $item->quantity, 0.001)) }}</bdi>@if ((float) $item->discount > 0) <span>(خصم <bdi dir="ltr">{{ V::money($item->discount) }}</bdi>)</span>@endif</td>
                <td class="n b">{!! $amt($item->line_total) !!}</td>
            </tr>
            @if ($invoice->kind === 'sale' && $item->hasWarranty())
                <tr><td colspan="2" style="font-size:90%">{{ $item->warrantyText() }}@if ($item->serial_number && ! $item->serials) · <span dir="ltr">S/N {{ $item->serial_number }}</span>@endif
                    @if ($item->warranty_by === 'agent' && $item->warrantyAgent)<br>{{ $item->warrantyAgent->name }}@if ($item->warrantyAgent->phone) <span dir="ltr">{{ $item->warrantyAgent->phone }}</span>@endif @endif</td></tr>
            @endif
        @endforeach
    </table>
