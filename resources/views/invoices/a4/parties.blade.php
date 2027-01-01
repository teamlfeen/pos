{{-- البائع والمشتري: البائع يمينًا، أو يسارًا إن عُكست جهتا القسم (swap) --}}
    <table class="stack" style="margin-top:10px">
        <tr>
        @foreach (in_array('parties', $tpl['swap'] ?? [], true) ? ['buyer', 'seller'] : ['seller', 'buyer'] as $si => $side)
            <td style="width:50%;{{ $si ? 'padding-right:5px' : 'padding-left:5px' }}">
            @if ($side === 'seller')
                <table class="cardt"><tr><td>
                    <div class="card-h">البائع <span class="en">Seller</span></div>
                    <table class="kv">
                        <tr><td class="k">الاسم <span class="en">Name</span></td><td class="v">{{ $est->name }}</td></tr>
                        @if ($est->name_en)<tr><td class="k"></td><td class="v en" style="text-align:right;font-size:10px">{{ $est->name_en }}</td></tr>@endif
                        @unless ($taxFree)<tr><td class="k">الرقم الضريبي <span class="en">VAT No.</span></td><td class="v mono" style="text-align:right">{{ $est->vat_number ?: '—' }}</td></tr>@endunless
                        @if ($est->cr_number && $on('seller_cr'))<tr><td class="k">السجل التجاري <span class="en">CR No.</span></td><td class="v mono" style="text-align:right">{{ $est->cr_number }}</td></tr>@endif
                        @if ($estAddress && $on('seller_address'))<tr><td class="k">العنوان <span class="en">Address</span></td><td class="v" style="font-weight:normal">{{ $estAddress }}@if (! empty($sellerAddr['note']))<div class="muted">{{ $sellerAddr['note'] }}</div>@endif</td></tr>@endif
                        @if ($on('seller_branch'))<tr><td class="k">الفرع <span class="en">Branch</span></td><td class="v" style="font-weight:normal">{{ $invoice->branch->name }}@if ($invoice->cashRegister) · {{ $invoice->cashRegister->name }}@endif @if ($invoice->branch->phone) · <span class="mono">{{ $invoice->branch->phone }}</span>@endif</td></tr>@endif
                    </table>
                </td></tr></table>
            @else
                <table class="cardt"><tr><td>
                    <div class="card-h">المشتري <span class="en">Buyer</span></div>
                    <table class="kv">
                        <tr><td class="k">الاسم <span class="en">Name</span></td><td class="v">{{ $invoice->buyer_name ?? 'عميل نقدي' }}</td></tr>
                        @if ($tour = $invoice->tourist())
                            <tr><td class="k">رقم الجواز <span class="en">Passport No.</span></td><td class="v mono" style="text-align:right">{{ $tour['passport'] }}</td></tr>
                            @if (! empty($tour['nationality']))<tr><td class="k">الجنسية <span class="en">Nationality</span></td><td class="v" style="font-weight:normal">{{ \App\Services\TouristSales::COUNTRIES[$tour['nationality']][0] ?? $tour['nationality'] }} <span class="en">{{ \App\Services\TouristSales::COUNTRIES[$tour['nationality']][1] ?? '' }}</span></td></tr>@endif
                        @endif
                        @if ($invoice->buyer_vat_number)<tr><td class="k">الرقم الضريبي <span class="en">VAT No.</span></td><td class="v mono" style="text-align:right">{{ $invoice->buyer_vat_number }}</td></tr>@endif
                        @if ($invoice->party?->cr_number)<tr><td class="k">السجل التجاري <span class="en">CR No.</span></td><td class="v mono" style="text-align:right">{{ $invoice->party->cr_number }}</td></tr>@endif
                        @if ($invoice->party?->phone && $on('buyer_phone'))<tr><td class="k">الجوال <span class="en">Mobile</span></td><td class="v mono" style="text-align:right">{{ $invoice->party->phone }}</td></tr>@endif
                        @if ($buyerAddressText && ($on('buyer_address') || ! $simplified))<tr><td class="k">العنوان <span class="en">Address</span></td><td class="v" style="font-weight:normal"><x-na-pin :print="true" /> {{ $buyerAddressText }}</td></tr>@endif
                        @if ($dl = $invoice->meta['restaurant']['delivery'] ?? null)
                            @if (! empty($dl['phone']) && $dl['phone'] !== $invoice->party?->phone)<tr><td class="k">{{ empty($dl['address']) ? 'جوال الزبون' : 'جوال التوصيل' }} <span class="en">{{ empty($dl['address']) ? 'Customer mobile' : 'Delivery mobile' }}</span></td><td class="v mono" style="text-align:right">{{ $dl['phone'] }}</td></tr>@endif
                            @if (! empty($dl['address']))<tr><td class="k">التوصيل إلى <span class="en">Deliver to</span></td><td class="v" style="font-weight:normal"><x-na-pin :print="true" /> {{ collect([$dl['address'], $dl['landmark'] ?? null, ! empty($dl['zone']) ? 'منطقة '.$dl['zone'] : null])->filter()->implode(' — ') }}</td></tr>@endif
                            @if (! empty($dl['time']))<tr><td class="k">وقت الاستلام <span class="en">Pickup time</span></td><td class="v mono" style="text-align:right">{{ $dl['time'] }}</td></tr>@endif
                        @endif
                        @if ($ship = $invoice->meta['delivery'] ?? null)
                            <tr><td class="k">التوصيل إلى <span class="en">Deliver to</span></td><td class="v" style="font-weight:normal"><x-na-pin :print="true" /> @if ($ship['label'] ?? null)<b>{{ $ship['label'] }}</b> — @endif{{ $ship['address'] ?? '—' }}@if ($ship['phone'] ?? null) · <span class="mono">{{ $ship['phone'] }}</span>@endif</td></tr>
                            @if ($via = \App\Services\PosDelivery::channelLine($ship, true))<tr><td class="k">منفذ التوصيل <span class="en">Delivery by</span></td><td class="v" style="font-weight:normal">{{ $via }}</td></tr>@endif
                        @endif
                        @if ($invoice->quotation?->order_number)<tr><td class="k">أمر البيع <span class="en">Sales order</span></td><td class="v mono" style="text-align:right">{{ $invoice->quotation->order_number }}</td></tr>@endif
                        @if ($rx = $invoice->meta['prescription'] ?? null)<tr><td class="k">الوصفة الطبية <span class="en">Prescription</span></td><td class="v" style="text-align:right"><span class="mono">{{ $rx['number'] }}</span>@if (! empty($rx['doctor'])) · {{ $rx['doctor'] }}@endif</td></tr>@endif
                        @if ($invoice->originalInvoice)<tr><td class="k">{{ $originalLabel }} <span class="en">Original invoice</span></td><td class="v mono" style="text-align:right">{{ $invoice->originalInvoice->number }}</td></tr>@endif
                    </table>
                </td></tr></table>
            @endif
            </td>
        @endforeach
        </tr>
    </table>
