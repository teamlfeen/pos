@php use App\Support\InvoiceView as V; @endphp
    {{-- الدفع والإجماليات: الدفع يمينًا (أو يسارًا إن عُكست الجهتان)، والإجماليات وحدها إن أُخفيت بطاقة الدفع --}}
    @php $summarySides = $on('payment') ? (in_array('summary', $tpl['swap'] ?? [], true) ? ['totals', 'payment'] : ['payment', 'totals']) : ['totals']; @endphp
    <table class="stack" style="margin-top:12px">
        <tr>
        @if (count($summarySides) === 1)<td style="width:50%"></td>@endif
        @foreach ($summarySides as $si => $side)
            <td style="width:50%;{{ $si || count($summarySides) === 1 ? 'padding-right:6px' : 'padding-left:6px' }}">
            @if ($side === 'payment')
                <table class="cardt"><tr><td>
                    <div class="card-h">الدفع <span class="en">Payment</span> <span class="pill {{ $status[2] }}" style="margin-inline-start:6px">{{ $status[0] }}</span></div>
                    <table class="kv">
                        @forelse ($invoice->payments as $p)
                            <tr>
                                <td class="k" style="width:60%">{{ $p->methodLabel($methods) }}
                                    @if ($p->terminal)<div class="en" style="text-align:right">{{ $p->terminal->name }} · TID {{ $p->terminal->terminal_id }}</div>@endif
                                    @if ($p->financialAccount)<div class="en" style="text-align:right">{{ $p->financialAccount->name }}</div>@endif
                                    @if ($p->giftCard)<div class="en" style="text-align:right">{{ $p->giftLabel() }}</div>@endif
                                    @if ($p->reference)<div class="en" style="text-align:right">مرجع {{ $p->reference }}</div>@endif
                                    @if ($refs = $p->onlineRefs())<div class="en" style="text-align:right">{{ $refs }}</div>@endif
                                </td>
                                <td class="v num">{{ V::money($invoice->tendered($p)) }}</td>
                            </tr>
                        @empty
                            <tr><td class="k" colspan="2">لا توجد دفعات</td></tr>
                        @endforelse
                        @if ((float) $invoice->change_due > 0)<tr><td class="k">الباقي للعميل <span class="en">Change</span></td><td class="v num">{{ V::money($invoice->change_due) }}</td></tr>@endif
                    </table>
                    @if ($loyalty)
                        <div style="margin-top:6px;padding-top:6px;border-top:1px solid #f4f4f5">
                            <b>نقاط الولاء</b> <span class="en">Loyalty</span><br>
                            @if ($loyalty['used']){{ $loyalty['used'] < 0 ? 'مستخدمة' : 'مُرجعة' }} <b class="mono">{{ number_format(abs($loyalty['used'])) }}</b> · @endif
                            @if ($loyalty['earned']){{ $loyalty['earned'] > 0 ? 'مكتسبة' : 'ملغاة' }} <b class="mono">{{ number_format(abs($loyalty['earned'])) }}</b> · @endif
                            الرصيد <b class="mono">{{ number_format($loyalty['balance']) }}</b>
                        </div>
                    @endif
                    @if ($cashback ?? null)
                        <div style="margin-top:6px;padding-top:6px;border-top:1px solid #f4f4f5">
                            <b>كاش باك</b> <span class="en">Cashback</span><br>
                            @if ($cashback['used']){{ $cashback['used'] < 0 ? 'مستعمل' : 'مُرجع' }} <b class="mono">{{ number_format(abs($cashback['used']), 2) }}</b> · @endif
                            @if ($cashback['earned']){{ $cashback['earned'] > 0 ? 'مكتسب' : 'ملغى' }} <b class="mono">{{ number_format(abs($cashback['earned']), 2) }}</b> · @endif
                            الرصيد <b class="mono">{{ number_format($cashback['balance'], 2) }}</b>
                        </div>
                    @endif
                </td></tr></table>
            @else
                <table class="cardt"><tr><td style="padding:0">
                    <table class="tot">
                        @php $split = V::discountSplit($invoice); @endphp
                        @if ($split)
                        <tr><td class="k" style="padding-top:9px">الإجمالي قبل الخصم <span class="en">Total before discount</span></td><td class="num" style="padding-top:9px">{!! V::sar(10) !!} {{ V::money($split['before']) }}</td></tr>
                        <tr><td class="k">الخصم <span class="en">Discount</span></td><td class="num">({{ V::money($split['discount']) }})</td></tr>
                        @if ($pc = V::promoCodeLine($invoice, $split))<tr><td class="k">منه كود الخصم {{ $pc['code'] }} <span class="en">Incl. code {{ $pc['code'] }}</span></td><td class="num">({{ V::money($pc['discount']) }})</td></tr>@endif
                        @endif
                        @unless ($taxFree)
                        <tr><td class="k" style="padding-top:{{ $split ? 0 : 9 }}px">{{ $split ? 'الإجمالي بعد الخصم قبل الضريبة' : 'الإجمالي قبل الضريبة' }} <span class="en">{{ $split ? 'Total after discount excl. VAT' : 'Total excl. VAT' }}</span></td><td class="num" style="padding-top:{{ $split ? 0 : 9 }}px">{!! V::sar(10) !!} {{ V::money($invoice->subtotal) }}</td></tr>
                        <tr><td class="k" style="padding-bottom:9px">ضريبة القيمة المضافة <span class="en">VAT</span></td><td class="num" style="padding-bottom:9px">{!! V::sar(10) !!} {{ V::money($invoice->vat) }}</td></tr>
                        @endunless
                        <tr class="grand"><td>@if ($taxFree)الإجمالي<br><span class="en">Total</span>@else الإجمالي شامل الضريبة<br><span class="en">Total incl. VAT</span>@endif</td><td class="num">{!! $cur === 'SAR' ? V::sar(15, true) : e($cur) !!} {{ V::money($invoice->total) }}</td></tr>
                        @foreach ($prepaid as $pp)
                            <tr><td class="k" style="padding-top:7px">يُخصم: دفعة مقدمة <span class="mono">{{ $pp['number'] }}</span>@unless ($taxFree)<span class="en">خاضع {{ V::money($pp['net']) }} · ضريبة {{ V::money($pp['vat']) }}</span>@endunless</td><td class="num" style="padding-top:7px">({{ V::money($pp['amount']) }})</td></tr>
                        @endforeach
                        @if ($prepaidTotal > 0)<tr class="grand"><td>المستحق بعد الدفعات المقدمة<br><span class="en">Amount due</span></td><td class="num">{!! $cur === 'SAR' ? V::sar(15, true) : e($cur) !!} {{ V::money($due) }}</td></tr>@endif
                    </table>
                    @if ((float) $invoice->discount > 0 && $on('savings'))<div class="words">وفّرت في هذه الفاتورة خصومات بقيمة <b class="mono">{{ V::money($invoice->discount) }}</b> <span class="en">You saved</span></div>@endif
                    @if ($on('words'))<div class="words" style="padding-bottom:8px">{{ \App\Support\Tafqeet::sar((float) ($prepaidTotal > 0 ? $due : $invoice->total)) }}</div>@else<div style="height:4px"></div>@endif
                </td></tr></table>
            @endif
            </td>
        @endforeach
        </tr>
    </table>
