{{-- علم لغة زر التبديل (طلب حسن 01/12): السعودية للعربية، والولايات المتحدة للإنجليزية --}}
@if ($lang === 'ar')
    <svg class="h-[15px] w-[22px] shrink-0 rounded-[3px] ring-1 ring-black/10" viewBox="0 0 30 20" aria-hidden="true" data-flag="sa">
        <rect width="30" height="20" fill="#006c35"/>
        <path d="M8 6.2c.6-.9 1.3.2 1.9-.6.4.7 1 .1 1.5-.4.5.8 1.2.3 1.7-.3.4.6 1 .5 1.4 0 .5.7 1.1.3 1.6-.2.4.6 1 .4 1.5 0 .4.6 1 .4 1.5-.3.5.8 1.1.2 1.7-.2.5.6 1 .2 1.4-.5M9 8.6c.8-.5 1.6.3 2.4-.3.8.6 1.6.1 2.4-.3.8.5 1.6.3 2.4-.2.8.5 1.6.4 2.4-.1.8.4 1.6.2 2.4-.3" fill="none" stroke="#fff" stroke-width=".75" stroke-linecap="round"/>
        <path d="M7.5 13.2h14.2l1.3-.7v1.4l-1.3-.7" fill="none" stroke="#fff" stroke-width=".9" stroke-linejoin="round"/>
        <path d="M9.2 12.4v1.6" stroke="#fff" stroke-width=".9"/>
    </svg>
@else
    <svg class="h-[15px] w-[22px] shrink-0 rounded-[3px] ring-1 ring-black/10" viewBox="0 0 38 20" aria-hidden="true" data-flag="us">
        <rect width="38" height="20" fill="#fff"/>
        <path d="M0 0h38v1.54H0zm0 3.08h38v1.54H0zm0 3.08h38V7.7H0zm0 3.07h38v1.54H0zm0 3.08h38v1.54H0zm0 3.08h38v1.54H0zm0 3.07h38V20H0z" fill="#b22234"/>
        <rect width="15.2" height="10.77" fill="#3c3b6e"/>
        <g fill="#fff">@foreach ([[2,2],[5,2],[8,2],[11,2],[3.5,4],[6.5,4],[9.5,4],[12.5,4],[2,6],[5,6],[8,6],[11,6],[3.5,8],[6.5,8],[9.5,8],[12.5,8]] as [$x, $y])<circle cx="{{ $x }}" cy="{{ $y }}" r=".55"/>@endforeach</g>
    </svg>
@endif
