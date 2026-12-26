@php use App\Support\InvoiceView as V; @endphp
    <table class="tot">
        @php $split = V::discountSplit($invoice); @endphp
        @if ($split)
            <tr><td>الإجمالي قبل الخصم</td><td class="n">{!! $amt($split['before']) !!}</td></tr>
            <tr><td>الخصم</td><td class="n">({!! $amt($split['discount']) !!})</td></tr>
            @if ($pc = V::promoCodeLine($invoice, $split))<tr><td>منه كود الخصم {{ $pc['code'] }}</td><td class="n">({!! $amt($pc['discount']) !!})</td></tr>@endif
        @endif
        @unless ($taxFree)
            <tr><td>{{ $split ? 'الإجمالي بعد الخصم (قبل الضريبة)' : 'قبل الضريبة' }}</td><td class="n">{!! $amt($invoice->subtotal) !!}</td></tr>
            <tr><td>ضريبة القيمة المضافة</td><td class="n">{!! $amt($invoice->vat) !!}</td></tr>
        @endunless
        <tr @class(['grand', 'first' => $taxFree])><td>الإجمالي</td><td class="n">{!! $amt($invoice->total, 15, true) !!}@unless ($sar) {{ $est->currency }}@endunless</td></tr>
        @foreach ($prepaid as $pp)
            <tr><td>يُخصم دفعة مقدمة {{ $pp['number'] }}@unless ($taxFree) (ضريبة {{ V::money($pp['vat']) }})@endunless</td><td class="n">({!! $amt($pp['amount']) !!})</td></tr>
        @endforeach
        @if ($prepaidTotal > 0)<tr class="b"><td>المستحق</td><td class="n">{!! $amt((float) $invoice->total - $prepaidTotal, 12, true) !!}</td></tr>@endif
    </table>
    @if (! empty($free))<div style="margin-top:4px;font-size:11px">مجانًا: @foreach ($free as $f)<div>@if ($f['for']){{ $f['for'] }}: @endif{{ implode('، ', $f['items']) }}</div>@endforeach</div>@endif
    @if ($invoice->notes)<div style="margin-top:4px;font-size:11px;white-space:pre-line">ملاحظة: {{ $invoice->notes }}</div>@endif
    @foreach ($taxFree ? [] : $invoice->items->filter(fn ($i) => $i->tax_category && $i->tax_category !== 'S')->groupBy('tax_exemption_reason') as $reason => $items)
        <div style="font-size:10px">* {{ $items->pluck('name')->implode('، ') }}: {{ $reason ?: 'بدون ضريبة' }}</div>
    @endforeach
