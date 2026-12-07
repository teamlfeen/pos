@props(['est' => null, 'type' => 'retail'])
{{-- شارة «صُنع بحب في لفين» أسفل كل متجر ومنيو وصفحة عامة (TAS-3191): تفتح صفحة لفين للاشتراك في تبويب جديد،
     وتحمل رقم المتجر لتُحسب النقرة ويُنسب إليه من يشترك. تأخذ لون النص، فتناسب كل ثيم وكل وضع --}}
<div {{ $attributes->merge(['class' => 'flex justify-center px-4 py-3']) }} data-made-with-lfeen>
    <a href="{{ \App\Platform\MadeWithLfeen::url($est, $type) }}" target="_blank" rel="noopener" class="group inline-flex max-w-full items-center gap-2 rounded-full border border-current/15 py-1 ps-3 pe-1 text-xs opacity-80 transition hover:border-current/40 hover:opacity-100" title="{{ __('أنشئ متجرك على نظام لفين') }}">
        <svg class="size-3.5 shrink-0 transition group-hover:scale-110" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 21s-7.5-4.6-9.6-9.3C.9 8.4 3 4.5 6.8 4.5c2.1 0 3.5 1.1 5.2 3 1.7-1.9 3.1-3 5.2-3 3.8 0 5.9 3.9 4.4 7.2C19.5 16.4 12 21 12 21z"/></svg>
        <span class="inline-flex items-center gap-1.5 whitespace-nowrap font-medium">{{ __('صُنع بحب في') }}<x-lfeen-logo class="!h-3 shrink-0" /></span>
        <span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full bg-current/10 px-2.5 py-1 font-bold transition group-hover:bg-current/20">{{ __('أنشئ متجرك') }}<svg class="size-3 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
    </a>
</div>
