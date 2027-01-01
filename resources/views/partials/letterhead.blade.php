{{--
    ترويسة المستندات الرسمية A4 (TAS-3230، App\Support\Letterhead): الشعار بجانب الاسم، أو وسط ترويسة ثنائية اللغة، أو فوق الاسم.
    المتغيرات: $est، و$branch، و$doc، و$part (top | bottom: شريط التواصل في آخر المستند)، و$title و$number و$date لعنوان المستند.
--}}
@php
    $pb = \App\Support\PrintTemplates::forDocument($est ?? null, $doc, 'a4');
    $o = $pb['options'];
    $lh = \App\Support\Letterhead::data($est ?? null, $branch ?? null, $o, $o['logo_place'] === 'none' ? null : $pb['logo']);
    $layout = $o['lh_layout'];
    $rule = ['thick' => '2px solid #000', 'double' => '3px double #000', 'thin' => '1px solid #000', 'none' => '0'][$o['lh_rule']];
    // البنود في صف يلتف دون فواصل معلّقة في أطراف السطر، والقيم اللاتينية معزولة الاتجاه
    $strip = fn (array $rows, string $align = 'flex-start') => '<div style="display:flex;flex-wrap:wrap;justify-content:'.$align.';column-gap:16px;row-gap:1px">'.collect($rows)->map(fn ($r) => '<span style="white-space:nowrap"><b>'.e($r[1]).':</b> '.($r[4] ? '<bdi dir="ltr">'.e($r[3]).'</bdi>' : e($r[3])).'</span>')->join('').'</div>';
    $logo = $lh['logo'] ? '<img class="lh-logo" src="'.e($lh['logo']).'" alt="'.e($lh['name']).'" style="max-height:'.$o['logo_size'].'mm;max-width:'.($layout === 'bilingual' ? '38mm' : '45mm').';height:auto;display:block">' : '';
    $contactsTop = $o['lh_contacts'] === 'header' && $lh['contacts'];
@endphp
@if ($part === 'top')
    <header class="lh lh-{{ $layout }}" style="border-bottom:{{ $rule }};padding-bottom:10px">
        @if ($layout === 'bilingual')
            <div style="display:grid;grid-template-columns:1fr auto 1fr;align-items:center;gap:14px">
                <div style="min-width:0;line-height:1.5">
                    <div style="font-size:19px;font-weight:800">{{ $lh['name'] }}</div>
                    @if ($lh['tagline'])<div style="font-size:14px;font-weight:600">{{ $lh['tagline'] }}</div>@endif
                    @if ($lh['branch'])<div>{{ $lh['branch'] }}</div>@endif
                    @foreach ($lh['legal'] as $r)<div style="font-size:12px"><b>{{ $r[1] }}:</b> <bdi dir="ltr">{{ $r[3] }}</bdi></div>@endforeach
                </div>
                <div style="display:flex;justify-content:center">{!! $logo !!}</div>
                <div dir="ltr" style="min-width:0;line-height:1.5;text-align:left">
                    @if ($lh['name_en'])<div style="font-size:17px;font-weight:800">{{ $lh['name_en'] }}</div>@endif
                    @if ($lh['tagline_en'])<div style="font-size:13px;font-weight:600">{{ $lh['tagline_en'] }}</div>@endif
                    @if ($lh['branch_en'])<div>{{ $lh['branch_en'] }}</div>@endif
                    @foreach ($lh['legal'] as $r)<div style="font-size:12px"><b>{{ $r[2] }}:</b> {{ $r[3] }}</div>@endforeach
                </div>
            </div>
            @if ($contactsTop)<div style="margin-top:8px;padding-top:6px;border-top:1px solid #d4d4d8;text-align:center;font-size:11.5px;line-height:1.8">{!! $strip($lh['contacts'], 'center') !!}</div>@endif
        @else
            @if ($layout === 'stacked' && $logo)<div style="display:flex;justify-content:center;margin-bottom:8px">{!! $logo !!}</div>@endif
            <div style="display:flex;align-items:center;gap:14px">
                @if ($layout === 'side' && $logo)<div style="flex:none">{!! $logo !!}</div>@endif
                <div style="flex:1;min-width:0;line-height:1.5">
                    <div style="font-size:19px;font-weight:800">{{ $lh['name'] }}</div>
                    @if ($lh['name_en'])<div dir="ltr" style="text-align:right;font-size:13px;font-weight:700">{{ $lh['name_en'] }}</div>@endif
                    @if ($lh['tagline'])<div style="font-size:14px;font-weight:600">{{ $lh['tagline'] }}@if ($lh['tagline_en'])<span style="font-weight:400;color:#3f3f46"> · <bdi dir="ltr">{{ $lh['tagline_en'] }}</bdi></span>@endif</div>@endif
                    @if ($lh['branch'])<div>{{ $lh['branch'] }}@if ($lh['branch_en'])<span style="color:#3f3f46"> · <bdi dir="ltr">{{ $lh['branch_en'] }}</bdi></span>@endif</div>@endif
                    @if ($lh['legal'])<div style="font-size:12px">{!! $strip($lh['legal']) !!}</div>@endif
                    @if ($contactsTop)<div style="font-size:11.5px;line-height:1.7">{!! $strip($lh['contacts']) !!}</div>@endif
                </div>
                <div style="flex:none;text-align:left;line-height:1.5">
                    <div style="font-size:20px;font-weight:800">{{ $title }}</div>
                    <div dir="ltr" style="font-size:17px;font-weight:700">{{ $number }}</div>
                    <div dir="ltr">{{ $date }}</div>
                </div>
            </div>
        @endif
    </header>
    @if ($layout === 'bilingual')
        <div style="display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin-top:8px;padding:6px 10px;border:1px solid #000;border-radius:6px">
            <span style="font-size:18px;font-weight:800">{{ $title }}</span>
            <span dir="ltr" style="font-size:16px;font-weight:700">{{ $number }}</span>
            <span dir="ltr">{{ $date }}</span>
        </div>
    @endif
@elseif ($o['lh_contacts'] === 'footer' && $lh['contacts'])
    <footer class="lh-strip" style="margin-top:14px;padding-top:6px;border-top:{{ $rule === '0' ? '1px solid #000' : $rule }};font-size:11.5px;line-height:1.8">{!! $strip($lh['contacts'], 'center') !!}</footer>
@endif
