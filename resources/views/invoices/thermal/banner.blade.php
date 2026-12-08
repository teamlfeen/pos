{{-- لافتة الإيصال (TAS-3226): العنوان الكبير والنص والسطر البارز والصندوق المؤطّر، وفي الإطار الشعار حين يجاورها ($bannerLogo) --}}
@php
    $bf = $tpl['banner_frame'] ?? 'solid';
    $border = ['solid' => '1px solid #000', 'dashed' => '1.5px dashed #000', 'double' => '3px double #000', 'none' => '0'][$bf] ?? '0';
@endphp
<div class="banner" style="border:{{ $border }};padding:{{ $bf === 'none' ? '0' : '2.5mm 2mm' }};margin:{{ $tpl['banner_place'] === 'top' ? '0 0 4px' : '6px 0 0' }}">
    @if ($tpl['banner_title'])<div class="c b" style="font-size:{{ \App\Support\PrintTemplates::BANNER_SCALE[$tpl['banner_size']] ?? 1.5 }}em;line-height:1.25;white-space:pre-line">{{ $tpl['banner_title'] }}</div>@endif
    @if ($tpl['banner_text'])<div class="c" style="margin-top:4px;font-size:1.05em;line-height:1.6;white-space:pre-line">{{ $tpl['banner_text'] }}</div>@endif
    @if ($tpl['banner_tagline'])<div class="c b" style="margin-top:4px;font-size:1.3em;line-height:1.35;white-space:pre-line">{{ $tpl['banner_tagline'] }}</div>@endif
    @if ($tpl['banner_box_title'] || $tpl['banner_box_text'])
        <div class="c" style="margin-top:6px;border:1px solid #000;border-radius:3mm;padding:2mm 2.5mm">
            @if ($tpl['banner_box_title'])<div class="b">{{ $tpl['banner_box_title'] }}</div>@endif
            @if ($tpl['banner_box_text'])<div style="margin-top:2px;line-height:1.6;white-space:pre-line">{{ $tpl['banner_box_text'] }}</div>@endif
        </div>
    @endif
    @if ($bannerLogo)<div class="c" style="margin-top:6px"><img class="logo" src="{{ $terms['logo'] }}" alt=""></div>@endif
</div>
