{{-- رموز شبكات الدفع (TAS-2771) بلا اسم المزوّد: $only = قائمة الرموز المطلوبة (mada، visa، mastercard، applepay، tabby، tamara) --}}
@php
    $only ??= ['mada', 'visa', 'mastercard', 'applepay'];
    $chip = 'inline-flex h-6 min-w-9 items-center justify-center rounded-md border border-slate-300 bg-white px-1.5 text-slate-900 dark:border-slate-600';
@endphp
<span class="inline-flex shrink-0 items-center gap-1" dir="ltr" style="direction: ltr" data-pay-icons>
    @foreach ($only as $icon)
        @switch($icon)
            @case('mada')
                <span class="{{ $chip }}" title="{{ __('مدى') }}"><svg direction="ltr" viewBox="0 0 44 16" class="h-3.5" aria-label="mada"><rect x="0" y="1" width="12" height="5" rx="1" fill="#84b740"/><rect x="0" y="9" width="12" height="5" rx="1" fill="#259bd6"/><text x="15" y="12.5" font-family="Arial,sans-serif" font-weight="700" font-size="11" fill="currentColor">mada</text></svg></span>
                @break
            @case('visa')
                <span class="{{ $chip }}" title="Visa"><svg direction="ltr" viewBox="0 0 40 14" class="h-3" aria-label="Visa"><text x="1" y="12" font-family="Arial,sans-serif" font-style="italic" font-weight="900" font-size="13" fill="#1a1f71">VISA</text></svg></span>
                @break
            @case('mastercard')
                <span class="{{ $chip }}" title="Mastercard"><svg direction="ltr" viewBox="0 0 30 18" class="h-4" aria-label="Mastercard"><circle cx="11" cy="9" r="7" fill="#eb001b"/><circle cx="19" cy="9" r="7" fill="#f79e1b" fill-opacity=".9"/></svg></span>
                @break
            @case('applepay')
                <span class="{{ $chip }}" title="Apple Pay"><svg direction="ltr" viewBox="0 0 44 18" class="h-3.5" aria-label="Apple Pay"><path fill="currentColor" d="M8.3 4.2c-.5.6-1.3 1-2 1-.1-.8.3-1.6.7-2.1.5-.6 1.3-1 2-1 .1.8-.2 1.6-.7 2.1zm.7 1.1c-1.1-.1-2.1.6-2.6.6-.6 0-1.4-.6-2.2-.6C3 5.3 2 6 1.5 7c-1.2 2-.3 5 .8 6.6.6.8 1.2 1.7 2.1 1.6.8 0 1.2-.5 2.2-.5s1.3.5 2.2.5c.9 0 1.5-.8 2-1.6.6-.9.9-1.8.9-1.9 0 0-1.8-.7-1.8-2.7 0-1.7 1.4-2.5 1.4-2.6-.8-1.2-2-1.3-2.4-1.3z"/><text x="13" y="13.5" font-family="Arial,sans-serif" font-weight="600" font-size="12" fill="currentColor">Pay</text></svg></span>
                @break
            @case('tabby')
                <span class="{{ $chip }} !border-transparent !bg-[#3bffc1] !text-black" title="{{ __('تابي') }}"><b class="font-sans text-[11px] tracking-tight">tabby</b></span>
                @break
            @case('tamara')
                <span class="{{ $chip }} !border-transparent !bg-gradient-to-r from-[#f7b29e] via-[#e8a5d6] to-[#a5b8f5] !text-black" title="{{ __('تمارا') }}"><b class="font-sans text-[11px] tracking-tight">tamara</b></span>
                @break
        @endswitch
    @endforeach
</span>
