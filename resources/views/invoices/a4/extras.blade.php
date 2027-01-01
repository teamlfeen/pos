@php use App\Support\InvoiceView as V; @endphp
    {{-- الضمان والملاحظات (يخفيهما القالب)، والقسائم تُطبع دائمًا --}}
    @php $warranties = $invoice->kind === 'sale' && $on('extras') ? $invoice->items->filter->hasWarranty() : collect(); @endphp
    @if ($warranties->isNotEmpty())
        <div class="note">
            <b>الضمان</b> <span class="en">Warranty</span>
            @foreach ($warranties as $item)
                <div style="margin-top:4px">
                    <b>{{ $item->name }}</b>@if ($item->serials) <span class="muted mono">SN {{ implode(' · ', $item->serials) }}</span>@elseif ($item->serial_number) <span class="muted mono">S/N {{ $item->serial_number }}</span>@endif — {{ $item->warrantyText() }}
                    @if ($item->warranty_by === 'agent' && $item->warrantyAgent)
                        <div class="muted">الوكيل: {{ $item->warrantyAgent->name }}@if ($item->warrantyAgent->phone) · <span class="mono">{{ $item->warrantyAgent->phone }}</span>@endif @if ($item->warrantyAgent->service_center ?: $item->warrantyAgent->address) · {{ $item->warrantyAgent->service_center ?: trim($item->warrantyAgent->city.' '.$item->warrantyAgent->address) }}@endif</div>
                    @endif
                    @if ($item->product?->warranty_terms)<div class="muted">الشروط: {{ $item->product->warranty_terms }}</div>@endif
                </div>
            @endforeach
        </div>
    @endif

    {{-- الإضافات المجانية من الخامات (TAS-3965): بلا سعر، على السطر أو على الفاتورة --}}
    @if (! empty($free))<div class="note"><b>إضافات مجانية</b> <span class="en">Free extras</span>@foreach ($free as $f)<div style="margin-top:2px">@if ($f['for']){{ $f['for'] }}: @endif{{ implode('، ', $f['items']) }}</div>@endforeach</div>@endif
    @if ($invoice->notes && $on('extras'))<div class="note"><b>ملاحظات</b> <span class="en">Notes</span><div style="margin-top:2px">{{ $invoice->notes }}</div></div>@endif

    {{-- القسائم الصادرة مع الفاتورة (مكافأة هدف الشراء، أو رصيد الاسترجاع) --}}
    @foreach ($coupons ?? [] as $cp)
        <table class="cardt" style="margin-top:10px;border:1.5px dashed #18181b"><tr>
            <td style="width:62%">
                <div class="card-h">{{ $cp['title'] }} <span class="en">{{ $cp['type'] === 'credit' ? 'Store credit' : 'Reward voucher' }}</span></div>
                <div style="font-size:20px;font-weight:bold" class="num">{!! $cur === 'SAR' ? V::sar(15, true) : e($cur) !!} {{ V::money($cp['amount']) }}</div>
                <div class="mono" style="font-size:13px;font-weight:bold;letter-spacing:1px;text-align:right">{{ $cp['code'] }}@if ($cp['pin']) <span class="muted" style="font-weight:normal">· PIN {{ $cp['pin'] }}</span>@endif</div>
                <div class="muted" style="margin-top:3px">الصلاحية: <span class="mono">{{ $cp['expires'] ?? 'بدون انتهاء' }}</span> · تُستخدم كطريقة دفع في فروعنا، ولا تُستبدل نقدًا.</div>
                <div style="margin-top:5px"><img src="{{ $cp['barcode'] }}" style="height:28px;width:180px" alt=""></div>
            </td>
            <td style="width:38%;text-align:left;vertical-align:middle"><img src="{{ $cp['qr'] }}" style="width:80px;height:80px" alt=""><div class="en" style="text-align:left">Scan to check balance</div></td>
        </tr></table>
    @endforeach
