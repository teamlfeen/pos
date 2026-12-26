{{-- عنصر من زوج في سطر الملصق بمحاذاته (TAS-3150): الشعار، واسم العلامة، والسعر، والرمز --}}
@switch($k)
    @case('logo')<img class="logo" src="{{ $logo }}" alt="">@break
    @case('brand')<span class="brand" dir="auto">{{ $brand }}</span>@break
    @case('price')<span class="price"><span class="cur">⃁</span> {{ number_format($l['price'], 2) }}@if (isset($l['per_kg']) && ! isset($l['weight']))<span class="cur"> / {{ __('كجم') }}</span>@endif</span>@break
    @case('sku')<span class="meta" dir="ltr">{{ $l['sku'] }}</span>@break
@endswitch
