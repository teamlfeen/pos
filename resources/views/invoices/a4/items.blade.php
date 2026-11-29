@php use App\Support\InvoiceView as V; @endphp
    <div class="sec">تفاصيل الأصناف <span class="en">Items</span></div>
    <table class="items">
        <thead>
        <tr>
            @if ($on('row_number'))<th style="width:4%">#</th>@endif
            <th>الصنف<br><span class="en">Description</span></th>
            <th class="num">الكمية<br><span class="en">Qty</span></th>
            <th class="num">سعر الوحدة<br><span class="en">Unit price</span></th>
            @if ($on('col_discount'))<th class="num">الخصم<br><span class="en">Discount</span></th>@endif
            @unless ($taxFree)
            <th class="num">الخاضع للضريبة<br><span class="en">Taxable</span></th>
            <th class="num">الضريبة<br><span class="en">VAT</span></th>
            @endunless
            <th class="num">الإجمالي<br><span class="en">Total</span></th>
        </tr>
        </thead>
        <tbody>
        @foreach ($invoice->items as $i => $item)
            <tr @class(['alt' => $i % 2])>
                @if ($on('row_number'))<td class="muted">{{ $i + 1 }}</td>@endif
                <td>
                    <b>{{ $item->name }}</b>
                    @if ($item->modifiers)<div class="sub" style="text-align:right">+ {{ $item->modifiersText() }}</div>@endif
                    @if ($item->description)<div class="sub" style="text-align:right">{!! nl2br(e($item->description)) !!}</div>@endif
                    @if ($item->product?->name_en && $on('name_en'))<div class="sub mono" style="text-align:right">{{ $item->product->name_en }}</div>@endif
                    @if ($item->product?->sku && ($tpl['show_sku'] ?? true))<div class="sub">رمز الصنف <span class="mono">{{ $item->product->sku }}</span></div>@endif
                    @if ($item->promotion_name)<div class="sub">عرض: {{ $item->promotion_name }} (−{{ V::money($item->promotion_discount) }})</div>@endif
                    @if ($item->serials)<div class="sub mono" style="word-break:break-all;text-align:right">SN/IMEI: {{ implode(' · ', $item->serials) }}</div>@endif
                </td>
                <td class="num">{{ V::qty($item->quantity) }}{{ $item->unitSuffix() }}</td>
                <td class="num">{{ V::money($item->unit_price) }}</td>
                @if ($on('col_discount'))<td class="num">{{ V::money($item->discount) }}</td>@endif
                @unless ($taxFree)
                <td class="num">{{ V::money((float) $item->line_total - (float) $item->vat) }}</td>
                <td class="num">{{ V::money($item->vat) }}<div class="sub">{{ (float) $item->vat_rate }}%</div></td>
                @endunless
                <td class="num"><b>{{ V::money($item->line_total) }}</b></td>
            </tr>
        @endforeach
        </tbody>
    </table>

    {{-- أسباب الإعفاء/النسبة الصفرية لازم تظهر في الفاتورة --}}
    @php $exempt = $taxFree ? collect() : $invoice->items->filter(fn ($i) => $i->tax_category && $i->tax_category !== 'S')->groupBy(fn ($i) => \App\Models\TaxRate::CATEGORIES[$i->tax_category].' — '.($i->tax_exemption_reason ?? '')); @endphp
    @if ($exempt->isNotEmpty())
        <div class="note">
            @foreach ($exempt as $reason => $items)
                <div><b>{{ $reason }}:</b> <span class="muted">{{ $items->pluck('name')->implode('، ') }}</span></div>
            @endforeach
        </div>
    @endif
