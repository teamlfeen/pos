    <table>
        <tr><td>رقم</td><td class="n">{{ $invoice->number }}</td></tr>
        <tr><td>التاريخ</td><td class="n">{{ $invoice->issued_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td></tr>
        @if ($invoice->due_date && (float) $invoice->total - (float) $invoice->paid > 0.004)<tr><td>الاستحقاق</td><td class="n">{{ $invoice->due_date->format('Y-m-d') }}</td></tr>@endif
        @if ($food = $invoice->meta['restaurant'] ?? null)
            <tr><td>الطلب</td><td style="text-align:left"><b>#{{ $food['number'] }}</b> · {{ $food['table'] ?? \App\Models\RestaurantOrder::SERVICES[$food['service']] ?? '' }}@if (! empty($food['guests'])) · {{ $food['guests'] }} أشخاص@endif @if (! empty($food['part'])) · جزء من الحساب @endif</td></tr>
            @if (! empty($food['delivery']['phone']))<tr><td>الجوال</td><td class="n">{{ $food['delivery']['phone'] }}</td></tr>@endif
            @if (! empty($food['delivery']['address']))<tr><td>التوصيل</td><td style="text-align:left"><x-na-pin :print="true" /> {{ collect([$food['delivery']['address'], $food['delivery']['landmark'] ?? null, ! empty($food['delivery']['zone']) ? 'منطقة '.$food['delivery']['zone'] : null])->filter()->implode(' — ') }}</td></tr>@endif
            @if (! empty($food['delivery']['time']))<tr><td>الاستلام</td><td class="n">{{ $food['delivery']['time'] }}</td></tr>@endif
        @endif
        @if ($ship = $invoice->meta['delivery'] ?? null)
            <tr><td>التوصيل</td><td style="text-align:left"><x-na-pin :print="true" /> @if ($ship['label'] ?? null){{ $ship['label'] }} — @endif{{ $ship['address'] ?? '—' }}</td></tr>
            @if ($via = \App\Services\PosDelivery::channelLine($ship, true))<tr><td>المنفذ</td><td style="text-align:left">{{ $via }}</td></tr>@endif
        @endif
        @if ($tour = $invoice->tourist())
            <tr><td>السائح</td><td style="text-align:left">{{ $tour['name'] }}</td></tr>
            <tr><td>الجواز</td><td class="n">{{ $tour['passport'] }}@if (! empty($tour['nationality'])) · {{ $tour['nationality'] }}@endif</td></tr>
        @endif
        @if ($on('cashier'))<tr><td>الكاشير</td><td style="text-align:left">{{ $invoice->user->name }}</td></tr>@endif
        @if ($invoice->buyer_name && $on('customer'))<tr><td>العميل</td><td style="text-align:left">{{ $invoice->buyer_name }}</td></tr>@endif
        @if ($invoice->buyer_vat_number)<tr><td>ض.العميل</td><td class="n">{{ $invoice->buyer_vat_number }}</td></tr>@endif
        @if ($invoice->quotation?->order_number)<tr><td>أمر البيع</td><td class="n">{{ $invoice->quotation->order_number }}</td></tr>@endif
        @if ($rx = $invoice->meta['prescription'] ?? null)<tr><td>الوصفة الطبية</td><td class="n">{{ $rx['number'] }}@if (! empty($rx['doctor']))<div style="font-weight:normal">{{ $rx['doctor'] }}</div>@endif</td></tr>@endif
        @if ($invoice->originalInvoice)<tr><td>{{ $invoice->kind === 'prepayment_refund' ? 'عن دفعة مقدمة' : 'عن فاتورة' }}</td><td class="n">{{ $invoice->originalInvoice->number }}</td></tr>@endif
    </table>
