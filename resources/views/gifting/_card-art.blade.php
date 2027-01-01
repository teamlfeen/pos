{{-- زخرفة قالب بطاقة الإهداء (TAS-2934): SVG بلون النص (currentColor) فتطبع بالأسود وتظهر في الوضع الداكن، و$mini للمعاينة الصغيرة --}}
@php
    $flower = fn ($x, $y, $r) => collect(range(0, 5))->map(fn ($i) => '<ellipse cx="'.round($x + cos($i * M_PI / 3) * $r, 1).'" cy="'.round($y + sin($i * M_PI / 3) * $r, 1).'" rx="'.round($r * .62, 1).'" ry="'.round($r * .38, 1).'" transform="rotate('.($i * 60).' '.round($x + cos($i * M_PI / 3) * $r, 1).' '.round($y + sin($i * M_PI / 3) * $r, 1).')"/>')->join('').'<circle cx="'.$x.'" cy="'.$y.'" r="'.round($r * .4, 1).'" fill="currentColor"/>';
    $heart = fn ($x, $y, $s) => '<path transform="translate('.$x.' '.$y.') scale('.$s.')" d="M0 3C-2-2-9-1-9 4c0 5 9 10 9 10s9-5 9-10c0-5-7-6-9-1z"/>';
    $star = fn ($x, $y, $s) => '<path transform="translate('.$x.' '.$y.') scale('.$s.')" d="M0-6l1.8 4 4.2.4-3.2 2.8 1 4.2L0 3.2-3.8 5.4l1-4.2L-6-1.6l4.2-.4z"/>';
@endphp
<svg viewBox="0 0 300 200" class="{{ ($mini ?? false) ? 'h-full w-full' : 'gc-art' }}" fill="none" stroke="currentColor" aria-hidden="true" preserveAspectRatio="none">
    @switch($card)
        @case('floral')
            <g stroke-width="1.2">{!! $flower(26, 26, 9) !!}{!! $flower(48, 14, 5) !!}{!! $flower(14, 50, 5) !!}{!! $flower(274, 174, 9) !!}{!! $flower(252, 186, 5) !!}{!! $flower(286, 150, 5) !!}</g>
            <path d="M40 40q30 10 50 0M260 160q-30-10-50 0" stroke-width="1"/>
            @break
        @case('minimal')
            <path d="M120 182h60" stroke-width="1.5"/>
            @break
        @case('congrats')
            <g fill="currentColor" stroke="none">{!! $star(30, 30, 1.4) !!}{!! $star(270, 34, 1.1) !!}{!! $star(52, 172, 1) !!}{!! $star(258, 168, 1.5) !!}{!! $star(150, 18, .8) !!}</g>
            <g stroke-width="1.5" stroke-linecap="round"><path d="M70 24l6 8M232 20l-4 9M22 110l9 2M278 96l-8 4M100 184l5-7M206 186l-6-6"/></g>
            @break
        @case('love')
            <g stroke-width="1.3">{!! $heart(30, 22, 1.4) !!}{!! $heart(52, 34, .8) !!}{!! $heart(268, 162, 1.4) !!}{!! $heart(246, 176, .8) !!}</g>
            <path d="M14 100h20M266 100h20" stroke-width="1"/>
            @break
        @case('baby')
            <path d="M40 18a16 16 0 1 0 14 26a13 13 0 1 1-14-26z" stroke-width="1.3"/>
            <g fill="currentColor" stroke="none">{!! $star(70, 22, .7) !!}{!! $star(262, 30, .9) !!}{!! $star(240, 176, .7) !!}{!! $star(30, 170, .8) !!}</g>
            <path d="M120 186q15-8 30 0t30 0" stroke-width="1.2"/>
            @break
        @default
            <rect x="8" y="8" width="284" height="184" rx="3" stroke-width="1.5"/>
            <rect x="14" y="14" width="272" height="172" rx="2" stroke-width=".6"/>
            <path d="M14 30q16 0 16-16M286 30q-16 0-16-16M14 170q16 0 16 16M286 170q-16 0-16 16" stroke-width=".8"/>
    @endswitch
</svg>
