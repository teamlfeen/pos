{{-- شارة السعر في المنيو الإبداعي (TAS-2973): الرقم كبيرًا وتحته العملة، بشكل وردة أو دائرة أو شريط --}}
@php $v = (float) $p['price']; @endphp
<span class="md-price md-price-{{ $art['price'] }} {{ $class ?? '' }}" data-price-badge>
    <b class="md-t tabular-nums">{{ fmod($v, 1) == 0 ? number_format($v, 0) : number_format($v, 2) }}</b>
    <small>@if (! empty($p['from'])){{ __('يبدأ من') }} @endif{{ ($art['price_cur'] ?? 'auto') === 'symbol' ? '⃁'.($p['q']['weighed'] ? '/'.__('كغ') : '') : ($p['q']['weighed'] ? __('ريال/كغ') : (app()->getLocale() === 'ar' ? 'ريال' : 'SAR')) }}</small>
</span>
