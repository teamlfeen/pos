{{-- رموز شبكات الدفع (TAS-2771) بشعاراتها الأصلية (public/images/pay، من نظام إقامتك) بلا اسم المزوّد: $only = قائمة الرموز المطلوبة (mada، visa، mastercard، applepay، tabby، tamara) --}}
@php
    $only ??= ['mada', 'visa', 'mastercard', 'applepay'];
    // الخلفية بيضاء في الوضعين حتى تبقى ألوان الشعار الأصلية واضحة
    $chip = 'inline-flex h-7 min-w-11 items-center justify-center rounded-md border border-slate-200 bg-white px-1.5 text-slate-900 shadow-xs dark:border-slate-600';
    $img = fn (string $file, string $h = 'h-4') => '<img src="'.asset('images/pay/'.$file).'" alt="" class="'.$h.' w-auto" loading="lazy" decoding="async" draggable="false">';
@endphp
<span class="inline-flex max-w-full shrink-0 flex-wrap items-center gap-1.5" dir="ltr" style="direction: ltr" data-pay-icons>
    @foreach ($only as $icon)
        @switch($icon)
            @case('mada')
                <span class="{{ $chip }}" role="img" aria-label="mada" title="{{ __('مدى') }}">{!! $img('mada.png') !!}</span>
                @break
            @case('visa')
                <span class="{{ $chip }}" role="img" aria-label="Visa" title="Visa">{!! $img('visa.png', 'h-3') !!}</span>
                @break
            @case('mastercard')
                <span class="{{ $chip }}" role="img" aria-label="Mastercard" title="Mastercard">{!! $img('mastercard.svg', 'h-5') !!}</span>
                @break
            @case('applepay')
                <span class="{{ $chip }}" title="Apple Pay"><svg direction="ltr" viewBox="0 0 44 18" class="h-3.5" aria-label="Apple Pay"><path fill="currentColor" d="M8.3 4.2c-.5.6-1.3 1-2 1-.1-.8.3-1.6.7-2.1.5-.6 1.3-1 2-1 .1.8-.2 1.6-.7 2.1zm.7 1.1c-1.1-.1-2.1.6-2.6.6-.6 0-1.4-.6-2.2-.6C3 5.3 2 6 1.5 7c-1.2 2-.3 5 .8 6.6.6.8 1.2 1.7 2.1 1.6.8 0 1.2-.5 2.2-.5s1.3.5 2.2.5c.9 0 1.5-.8 2-1.6.6-.9.9-1.8.9-1.9 0 0-1.8-.7-1.8-2.7 0-1.7 1.4-2.5 1.4-2.6-.8-1.2-2-1.3-2.4-1.3z"/><text x="13" y="13.5" font-family="Arial,sans-serif" font-weight="600" font-size="12" fill="currentColor">Pay</text></svg></span>
                @break
            @case('tabby')
                <span class="inline-flex h-7 items-center" role="img" aria-label="tabby" title="{{ __('تابي') }}">{!! $img('tabby.png', 'h-7 rounded-md') !!}</span>
                @break
            @case('tamara')
                <span class="inline-flex h-7 items-center" role="img" aria-label="tamara" title="{{ __('تمارا') }}">{!! $img('tamara.png', 'h-7 rounded-md') !!}</span>
                @break
        @endswitch
    @endforeach
</span>
