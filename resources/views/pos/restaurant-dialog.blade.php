{{-- الطاولات والطلبات المفتوحة: الطاولة المتاحة تُختار للطلب الحالي، والمشغولة تفتح طلبها --}}
<dialog id="rTablesDlg" class="m-auto w-full max-w-4xl rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="rTitle">
    <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
        <h3 id="rTitle" class="min-w-0 text-lg font-bold leading-6">{{ __('الطاولات والطلبات المفتوحة') }}</h3>
        <div class="flex items-center gap-2">
            @if ($restaurant['tables'])<a href="{{ $restaurant['tables'] }}" class="btn btn-ghost whitespace-nowrap !py-1.5 text-sm max-sm:hidden">{{ __('إدارة الطاولات') }}</a>@endif
            <button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick="POS.tables(true)">{{ __('تحديث') }}</button>
            <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        </div>
    </div>
    <div class="max-h-[70vh] overflow-y-auto px-5 py-4">
        <p id="rHint" class="mb-3 hidden rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-600" role="status"></p>
        <div id="rTables"></div>
        <h4 class="mb-2 mt-5 text-sm font-semibold text-slate-500">{{ __('السفري والتوصيل') }}</h4>
        <div id="rOthers" class="grid gap-2 sm:grid-cols-2"></div>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3 text-sm dark:border-slate-800 dark:bg-slate-900/60">
        <label class="flex items-center gap-2"><input type="checkbox" id="rPrint"> {{ __('طباعة تذكرة المطبخ عند الإرسال') }}</label>
        <span class="text-xs text-slate-500">{{ __('الطاولة المتاحة: تختارها للطلب الحالي · المشغولة: تفتح طلبها لتضيف إليه أو تدفعه') }}</span>
    </div>
</dialog>
