{{--
    الشعار ورسالة التذييل وملاحظة المستند حسب قالب المستند (PrintTemplates::forDocument).
    المتغيرات: $est، و$doc (مفتاح في PrintTemplates::DOCUMENTS)، و$part (top أعلى الصفحة | bottom آخرها)، و$fmt (a4 | 80 | 58، الافتراضي a4)، و$letterhead (true: الشعار في الترويسة لا هنا).
    A4: الشعار وسط الرأس أو يمينه، والتذييل أعلى (تحت الشعار) أو أسفل. الحراري: الشعار والتذييل أعلى الإيصال أو أسفله.
--}}
@php
    $fmt = (string) ($fmt ?? 'a4');
    $pb = \App\Support\PrintTemplates::forDocument($est ?? null, $doc, $fmt);
    $o = $pb['options'];
    $thermal = $fmt !== 'a4';
    // المستند بترويسة (partials/letterhead) يطبع شعاره فيها
    $showLogo = empty($letterhead) && $pb['logo'] && $o['logo_place'] !== 'none' && ($part === 'top' ? in_array($o['logo_place'], ['center', 'start', 'top'], true) : $o['logo_place'] === 'bottom');
    $logoHtml = $showLogo ? '<div class="pb-logo" style="text-align:'.($o['logo_place'] === 'start' ? 'right' : 'center').';margin:'.($part === 'top' ? '0 0 8px' : '8px 0 0').'"><img src="'.e($pb['logo']).'" alt="'.e($est?->name).'" style="max-height:'.$o['logo_size'].'mm;max-width:'.($thermal ? '100%' : '60%').';height:auto"></div>' : '';
    $footer = $pb['footer'] && $o['footer_place'] === $part;
@endphp
@if ($part === 'top')
    {!! $logoHtml !!}
    @if ($footer)<div class="pb-footer" style="text-align:center;white-space:pre-line;color:#3f3f46;margin:0 0 {{ $thermal ? '6px' : '10px' }}">{{ $pb['footer'] }}</div>@endif
@else
    @if ($o['note'])<div class="pb-note" style="white-space:pre-line;color:#3f3f46;margin-top:{{ $thermal ? '6px' : '12px' }};padding-top:6px;border-top:1px dashed #d4d4d8">{{ $o['note'] }}</div>@endif
    @if ($footer)<div class="pb-footer" style="text-align:center;white-space:pre-line;color:#3f3f46;margin-top:{{ $thermal ? '6px' : '10px' }}">{{ $pb['footer'] }}</div>@endif
    {!! $logoHtml !!}
@endif
