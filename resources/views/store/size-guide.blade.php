{{-- نافذة دليل المقاسات في صفحة المنتج (TAS-2872) --}}
<dialog id="sizeGuide" aria-labelledby="sizeGuideTitle" class="m-auto max-h-[calc(100dvh-1.5rem)] w-[min(40rem,calc(100%-1.5rem))] overflow-y-auto rounded-2xl bg-white p-0 text-slate-900 shadow-2xl backdrop:bg-black/50 dark:bg-slate-900 dark:text-slate-100">
    <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
        <h2 id="sizeGuideTitle" class="text-base font-bold">{{ __('دليل المقاسات') }}</h2>
        <div class="flex items-center gap-2">
            <div class="inline-flex rounded-full border border-slate-300 p-0.5 text-xs font-bold dark:border-slate-700" role="group" aria-label="{{ __('وحدة القياس') }}">
                <button type="button" data-guide-unit="cm" aria-pressed="true" class="rounded-full px-3 py-1 aria-pressed:bg-slate-900 aria-pressed:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900">{{ __('سم') }}</button>
                <button type="button" data-guide-unit="in" aria-pressed="false" class="rounded-full px-3 py-1 aria-pressed:bg-slate-900 aria-pressed:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900">{{ __('إنش') }}</button>
            </div>
            <button type="button" class="grid h-9 w-9 place-items-center rounded-full hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        </div>
    </div>
    <div class="p-5">@include('store.size-guide-table', ['guide' => $guide])</div>
</dialog>
