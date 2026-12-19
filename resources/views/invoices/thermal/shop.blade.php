    {{-- علامة الفرع (TAS-2971) بخط كبير، ثم اسم المنشأة القانوني صاحب الرقم الضريبي --}}
    @if (! empty($branchBrand))<div class="c b lg">{{ $branchBrand }}</div><div class="c" style="font-size:90%">{{ $est->name }}</div>@else<div class="c b lg">{{ $est->name }}</div>@endif
    @if ($on('branch'))<div class="c">{{ $invoice->branch->name }}</div>@endif
    @php $sellerAddr = $invoice->branch->sellerAddress(); $addrLine = \App\Models\Branch::addressLine($sellerAddr); @endphp
    @if ($addrLine && $on('address'))<div class="c" style="font-size:90%">{{ $addrLine }}</div>@endif
    @if (! empty($sellerAddr['note']) && $on('address'))<div class="c" style="font-size:85%">{{ $sellerAddr['note'] }}</div>@endif
    @if ($est->vat_number)<div class="c">الرقم الضريبي: <span dir="ltr">{{ $est->vat_number }}</span></div>@endif
    @if ($terms['footer'] && $place['footer'] === 'top')<div class="c" style="margin-top:3px;white-space:pre-line">{{ $terms['footer'] }}</div>@endif
