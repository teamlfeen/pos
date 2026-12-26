{{-- شريط البحث في الخريطة و«موقعي» (TAS-3047): يربطه place-picker.js → mapSearch(). $me = محدد زر «موقعي» عائم على الخريطة بدل الزر هنا --}}
<div class="relative flex flex-wrap gap-2" data-map-search{!! isset($me) ? ' data-me="'.e($me).'"' : '' !!}>
    <label class="relative min-w-0 flex-1 basis-48">
        <span class="sr-only">{{ __('ابحث عن حي أو عنوان') }}</span>
        <input type="search" class="input !pe-11" placeholder="{{ __('مكان أو حي أو رابط خرائط Google') }}" autocomplete="off" enterkeyhint="search" data-ms-q>
        <button type="button" class="absolute end-1 top-1/2 grid size-9 -translate-y-1/2 place-items-center rounded-full text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" title="{{ __('بحث') }}" aria-label="{{ __('بحث') }}" data-ms-go>
            <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        </button>
    </label>
    @empty($me)
    <button type="button" class="btn btn-ghost shrink-0 border border-slate-300 dark:border-slate-700" data-ms-me>
        <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/><circle cx="12" cy="12" r="7"/></svg>
        {{ __('موقعي') }}
    </button>
    @endempty
    <ul class="absolute inset-x-0 top-full z-[500] mt-1 max-h-64 overflow-auto rounded-xl border border-slate-200 bg-white py-1 shadow-lg dark:border-slate-700 dark:bg-slate-900" hidden data-ms-hits></ul>
</div>
