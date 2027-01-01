    <div class="c" style="margin-top:4px;font-weight:bold">{{ $terms['closing'] }}</div>
    @if ($terms['footer'] && $place['footer'] === 'bottom')<div class="c" style="margin-top:3px;white-space:pre-line">{{ $terms['footer'] }}</div>@endif
    @if ($terms['logo'] && $place['logo'] === 'bottom' && empty($bannerLogo))<div class="c" style="margin-top:4px"><img class="logo" src="{{ $terms['logo'] }}" alt=""></div>@endif
