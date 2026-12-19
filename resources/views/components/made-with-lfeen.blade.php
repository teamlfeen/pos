@props(['est' => null, 'type' => 'retail', 'plain' => false, 'cta' => true])
{{-- شارة «صُنع بحب في لفين» أسفل كل متجر ومنيو وصفحة عامة (TAS-3191): تفتح صفحة لفين للاشتراك في تبويب جديد،
     وتحمل رقم المتجر لتُحسب النقرة ويُنسب إليه من يشترك. تأخذ لون النص، فتناسب كل ثيم وكل وضع.
     cta=false: صفحات المنيو للزبون، فلا تظهر فيها دعوة «أنشئ متجرك» الموجهة للتجار (طلب حسن، TAS-3645)
     plain: لصفحات المستندات بلا Tailwind (الفاتورة وعرض السعر والسند والكشف) بأنماط مضمّنة، ولا تظهر في الطباعة --}}
@if ($plain)
<div data-made-with-lfeen style="display:flex;justify-content:center;padding:18px 12px 10px;color:#64748b">
    <style>@media print { [data-made-with-lfeen] { display: none !important; } }</style>
    <a href="{{ \App\Platform\MadeWithLfeen::url($est, $type) }}" target="_blank" rel="noopener" title="{{ __('أنشئ متجرك على نظام لفين') }}" style="display:inline-flex;max-width:100%;align-items:center;gap:8px;border:1px solid #e2e8f0;border-radius:999px;padding-block:4px;padding-inline:12px 4px;font-size:12px;line-height:1.4;color:inherit;text-decoration:none;background:#fff">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" style="flex-shrink:0"><path d="M12 21s-7.5-4.6-9.6-9.3C.9 8.4 3 4.5 6.8 4.5c2.1 0 3.5 1.1 5.2 3 1.7-1.9 3.1-3 5.2-3 3.8 0 5.9 3.9 4.4 7.2C19.5 16.4 12 21 12 21z"/></svg>
        <span style="display:inline-flex;align-items:center;gap:6px;white-space:nowrap;font-weight:500">{{ __('صُنع بحب في') }}<x-lfeen-logo class="" style="height:12px;width:auto;flex-shrink:0" /></span>
        <span style="display:inline-flex;align-items:center;gap:4px;white-space:nowrap;border-radius:999px;background:#f1f5f9;color:#0f172a;padding:4px 10px;font-weight:700">{{ __('أنشئ متجرك') }}<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" @if (app()->getLocale() !== 'en') style="transform:scaleX(-1)" @endif><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
    </a>
</div>
@else
<div {{ $attributes->merge(['class' => 'flex justify-center px-4 py-3 print:hidden']) }} data-made-with-lfeen>
    <a href="{{ \App\Platform\MadeWithLfeen::url($est, $type) }}" target="_blank" rel="noopener" class="group inline-flex max-w-full items-center gap-2 rounded-full border border-current/15 ps-3 text-xs opacity-80 {{ $cta ? 'py-1 pe-1' : 'py-1.5 pe-3' }} transition hover:border-current/40 hover:opacity-100" @if ($cta) title="{{ __('أنشئ متجرك على نظام لفين') }}" @endif>
        <svg class="size-3.5 shrink-0 transition group-hover:scale-110" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 21s-7.5-4.6-9.6-9.3C.9 8.4 3 4.5 6.8 4.5c2.1 0 3.5 1.1 5.2 3 1.7-1.9 3.1-3 5.2-3 3.8 0 5.9 3.9 4.4 7.2C19.5 16.4 12 21 12 21z"/></svg>
        <span class="inline-flex items-center gap-1.5 whitespace-nowrap font-medium">{{ __('صُنع بحب في') }}<x-lfeen-logo class="!h-3 shrink-0" /></span>
        @if ($cta)
        <span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full bg-current/10 px-2.5 py-1 font-bold transition group-hover:bg-current/20">{{-- على الجوالات حتى 380px يبقى السهم وحده، فلا تتجاوز الشارة عرض الشاشة بالإنجليزية (BUG-4257) --}}<span class="max-[379px]:sr-only">{{ __('أنشئ متجرك') }}</span><svg class="size-3 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
        @endif
    </a>
</div>
@endif
