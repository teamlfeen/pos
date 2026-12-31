{{-- زر «أضف للسلة» الذي يصير بعد الإضافة حذفًا (أو إنقاصًا فوق الواحد) والعدد وزيادة (طلب حسن chat:59834، وفي كل المنتجات TAS-4280).
     يحدّثه Cart.badge() من السلة نفسها، فيبقى صحيحًا بعد التحديث وبين الصفحات. ومع خيارات البطاقة (الألوان) يتبع المنتج المختار.
     $id المنتج، و$stock، و$addClass وأسلوب الزر، و$ctlClass للعداد، و$stepClass لزرّيه، و$label (null = أيقونة فقط)، و$attrs سمات إضافية للزر --}}
@php
    $svg = fn (string $d, string $attr = '') => '<svg class="h-4 w-4 shrink-0" '.$attr.' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.$d.'"/></svg>';
    $label ??= null;
    $attrs ??= '';
@endphp
<div class="contents" data-stepper="{{ $id }}">
    <button type="button" class="{{ $addClass }}" data-add="{{ $id }}" data-stock="{{ $stock }}" data-step-add {!! $attrs !!} @if ($label === null) aria-label="{{ $aria ?? __('أضف للسلة') }}" title="{{ $aria ?? __('أضف للسلة') }}" @endif>{!! $icon ?? '' !!}@if ($label !== null)<span data-card-cart-label>{{ $label }}</span>@endif</button>
    <div class="{{ $ctlClass }}" data-step-ctl hidden>
        <button type="button" class="{{ $stepClass }}" data-step-dec="{{ $id }}" aria-label="{{ __('إنقاص الكمية') }}">{!! $svg('M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3', 'data-step-trash') !!}{!! $svg('M5 12h14', 'data-step-minus hidden') !!}</button>
        <span class="min-w-6 text-center text-sm font-bold tabular-nums" data-cart-qty="{{ $id }}">0</span>
        <button type="button" class="{{ $stepClass }}" data-add="{{ $id }}" data-stock="{{ $stock }}" data-step-inc aria-label="{{ __('زيادة الكمية') }}">{!! $svg('M12 5v14M5 12h14') !!}</button>
    </div>
</div>
