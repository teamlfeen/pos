{{-- الطاولات والطلبات المفتوحة: الطاولة المتاحة تُختار للطلب الحالي، والمشغولة تفتح طلبها --}}
<dialog id="rTablesDlg" class="m-auto w-full max-w-4xl rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="rTitle">
    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
        <h3 id="rTitle" class="min-w-0 text-lg font-bold leading-6">{{ __('الطاولات والطلبات المفتوحة') }}</h3>
        <div class="ms-auto flex items-center gap-2">
            @if ($restaurant['tables'])<a href="{{ $restaurant['tables'] }}" class="btn btn-ghost whitespace-nowrap !py-1.5 text-sm max-sm:hidden">{{ __('إدارة الطاولات') }}</a>@endif
            <button type="button" class="btn btn-ghost whitespace-nowrap !py-1.5 text-sm" onclick="POS.rOut()">{{ __('الأصناف النافدة') }} <span class="badge badge-warn hidden !px-1.5 tabular-nums" data-out-count>0</span></button>
            <button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick="POS.tables(true)">{{ __('تحديث') }}</button>
            <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        </div>
    </div>
    <div class="max-h-[70vh] overflow-y-auto px-5 py-4">
        <p id="rHint" class="mb-3 hidden rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-600" role="status"></p>
        {{-- طلبات الضيوف من رمز QR الطاولة: التأكيد يضيفها إلى طلب الطاولة ويرسلها إلى المطبخ --}}
        <div id="rReqWrap" class="mb-4 hidden">
            <h4 class="mb-2 text-sm font-semibold text-slate-500">{{ __('طلبات من الطاولات') }}</h4>
            <div id="rReqs" class="grid gap-2 sm:grid-cols-2"></div>
        </div>
        <div id="rTables"></div>
        <h4 class="mb-2 mt-5 text-sm font-semibold text-slate-500">{{ __('السفري والتوصيل') }}</h4>
        <div id="rOthers" class="grid gap-2 sm:grid-cols-2"></div>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3 text-sm dark:border-slate-800 dark:bg-slate-900/60">
        <label class="flex items-center gap-2"><input type="checkbox" id="rPrint"> {{ __('طباعة تذكرة المطبخ عند الإرسال') }}</label>
        <span class="text-xs text-slate-500">{{ __('الطاولة المتاحة: تختارها للطلب الحالي · المشغولة: تفتح طلبها لتضيف إليه أو تدفعه') }}</span>
    </div>
</dialog>
{{-- تقسيم الحساب: دفع أصناف مختارة أو حصة متساوية بفاتورة مستقلة، ويبقى باقي الطلب مفتوحًا --}}
<dialog id="rSplitDlg" class="m-auto w-full max-w-lg rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="rSplitTitle">
    <form method="dialog" id="rSplitForm">
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
            <h3 id="rSplitTitle" class="text-lg font-bold">{{ __('تقسيم الحساب') }}</h3>
            <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        </div>
        <div class="px-5 py-4">
            <div class="mb-4 grid grid-cols-2 gap-1 rounded-xl border border-slate-200 p-1 dark:border-slate-700" role="radiogroup" aria-label="{{ __('طريقة التقسيم') }}">
                <button type="button" role="radio" data-sm="items" aria-checked="true" class="rounded-lg px-2 py-1.5 text-sm font-semibold text-slate-600 aria-checked:bg-brand-600 aria-checked:text-on-brand dark:text-slate-300">{{ __('حسب الأصناف') }}</button>
                <button type="button" role="radio" data-sm="equal" aria-checked="false" class="rounded-lg px-2 py-1.5 text-sm font-semibold text-slate-600 aria-checked:bg-brand-600 aria-checked:text-on-brand dark:text-slate-300">{{ __('بالتساوي') }}</button>
            </div>
            <div id="rSplitItems">
                <p class="mb-2 text-xs text-slate-500">{{ __('اختر ما يدفعه هذا الشخص الآن، ويبقى الباقي مفتوحًا على الطلب.') }}</p>
                <ul id="rSplitList" class="max-h-[50vh] divide-y divide-slate-100 overflow-y-auto dark:divide-slate-800"></ul>
            </div>
            <div id="rSplitEqual" class="hidden space-y-3">
                <label class="block text-sm font-semibold" for="rSplitN">{{ __('عدد الحصص المتبقية') }}</label>
                <div class="flex items-center gap-2">
                    <button type="button" class="btn btn-ghost size-10 !p-0 text-lg" data-sn="-1" aria-label="{{ __('إنقاص') }}">−</button>
                    <input id="rSplitN" type="number" min="1" max="50" inputmode="numeric" class="input w-20 text-center tabular-nums">
                    <button type="button" class="btn btn-ghost size-10 !p-0 text-lg" data-sn="1" aria-label="{{ __('زيادة') }}">+</button>
                </div>
                <p class="text-xs text-slate-500">{{ __('تُدفع حصة واحدة الآن، وكل صنف يُقسم على عدد الحصص. والحصة الأخيرة تدفع ما بقي كاملًا.') }}</p>
            </div>
        </div>
        <div class="flex items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-5 py-3 dark:border-slate-800 dark:bg-slate-900/60">
            <span class="text-sm">{{ __('المبلغ الآن') }} <b id="rSplitSum" class="tabular-nums"></b></span>
            <button type="submit" id="rSplitGo" class="btn btn-primary">{{ __('متابعة الدفع') }}</button>
        </div>
    </form>
</dialog>
{{-- «نفد»: الصنف غير متاح في الفرع حتى نهاية اليوم --}}
<dialog id="rOutDlg" class="m-auto w-full max-w-md rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="rOutTitle">
    <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
        <h3 id="rOutTitle" class="text-lg font-bold">{{ __('الأصناف النافدة') }}</h3>
        <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
    </div>
    <div class="px-5 py-4">
        <label class="sr-only" for="rOutQ">{{ __('بحث') }}</label>
        <input id="rOutQ" type="search" class="input w-full" placeholder="{{ __('ابحث عن صنف…') }}" autocomplete="off">
        <p class="mt-2 text-xs text-slate-500">{{ __('الصنف النافد لا يُضاف إلى الطلبات في هذا الفرع حتى نهاية اليوم، ثم يعود متاحًا تلقائيًا.') }}</p>
        <ul id="rOutList" class="mt-2 max-h-[55vh] divide-y divide-slate-100 overflow-y-auto dark:divide-slate-800"></ul>
    </div>
</dialog>
