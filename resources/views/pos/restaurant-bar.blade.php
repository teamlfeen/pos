{{-- وضع المطعم: نوع الطلب، والطاولة وعدد الأشخاص، والطلب المفتوح المحمّل --}}
<div id="rBar" class="mb-3 space-y-2 border-b border-slate-200 pb-3 dark:border-slate-800">
    <div class="grid grid-cols-4 gap-1 rounded-xl border border-slate-200 p-1 dark:border-slate-700" role="radiogroup" aria-label="{{ __('نوع الطلب') }}">
        @foreach ($restaurant['services'] as $key => $label)
            <button type="button" role="radio" data-svc="{{ $key }}" aria-checked="false" class="rounded-lg px-2 py-1.5 text-sm font-semibold text-slate-600 aria-checked:bg-brand-600 aria-checked:text-on-brand dark:text-slate-300">{{ $label }}</button>
        @endforeach
    </div>
    <div id="rDine" class="flex items-center gap-2">
        <button type="button" id="rTableBtn" class="btn btn-ghost min-w-0 flex-1 justify-between !py-1.5" onclick="POS.tables()"><span class="truncate" id="rTableTxt">{{ __('اختر الطاولة') }}</span><svg class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>
        <label class="sr-only" for="rGuests">{{ __('عدد الأشخاص') }}</label>
        <input id="rGuests" type="number" min="1" max="500" inputmode="numeric" class="input w-24 !py-1.5 text-center tabular-nums" placeholder="{{ __('الأشخاص') }}" title="{{ __('عدد الأشخاص') }}">
    </div>
    <div id="rDel" class="hidden grid-cols-2 gap-1.5">
        <label class="sr-only" for="rDelPhone">{{ __('جوال العميل') }}</label>
        <input id="rDelPhone" type="tel" dir="ltr" maxlength="30" autocomplete="off" inputmode="tel" class="input !py-1.5 text-end tabular-nums" placeholder="{{ __('جوال العميل') }}">
        <label class="sr-only" for="rDelName">{{ __('اسم المستلم') }}</label>
        <input id="rDelName" type="text" maxlength="120" autocomplete="off" class="input !py-1.5" placeholder="{{ __('اسم المستلم') }}">
        <label class="sr-only" for="rDelAddr">{{ __('عنوان التوصيل') }}</label>
        <input id="rDelAddr" type="text" maxlength="300" autocomplete="off" class="input col-span-2 !py-1.5" placeholder="{{ __('عنوان التوصيل (الحي، الشارع، علامة مميزة)') }}" title="{{ __('إذا تُرك فارغًا يُؤخذ عنوان التوصيل الافتراضي من ملف العميل') }}">
        {{-- الاستلام: الزبون يتصل ويأتي لأخذ طلبه في الوقت الذي يحدده --}}
        <label id="rDelTimeL" for="rDelTime" class="col-span-2 flex items-center gap-2 text-sm text-slate-500">{{ __('وقت الاستلام') }}
            <input id="rDelTime" type="time" class="input min-w-0 flex-1 !py-1.5" title="{{ __('متى يأتي الزبون لاستلام طلبه (اختياري)') }}">
        </label>
    </div>
    <div id="rOrder" class="hidden flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-600">
        <span class="min-w-0"><b id="rOrderNo" class="block"></b><span id="rOrderMeta" class="block truncate text-xs text-slate-500"></span></span>
        <span class="grid w-full grid-cols-2 justify-items-start gap-x-3 gap-y-1 border-t border-slate-200 pt-1.5 dark:border-slate-700">
            <button type="button" id="rBillBtn" class="text-xs font-semibold underline-offset-4 hover:underline" onclick="POS.rBill()" title="{{ __('حساب الطاولة قبل الدفع (ليس فاتورة)') }}">{{ __('طباعة الحساب') }}</button>
            <button type="button" id="rSplitBtn" class="text-xs font-semibold underline-offset-4 hover:underline" onclick="POS.rSplit()" title="{{ __('دفع جزء من الطلب بفاتورة مستقلة') }}">{{ __('تقسيم الحساب') }}</button>
            <button type="button" class="text-xs text-slate-500 underline-offset-4 hover:underline" onclick="POS.rDetach()" title="{{ __('يبقى الطلب مفتوحًا على طاولته') }}">{{ __('طلب جديد') }}</button>
            <button type="button" class="text-xs text-rose-600 underline-offset-4 hover:underline" onclick="POS.rCancel()">{{ __('إلغاء الطلب') }}</button>
        </span>
    </div>
    <div id="rSplitBar" class="hidden items-center justify-between gap-3 rounded-lg bg-slate-900 px-3 py-2 text-sm text-white dark:bg-white dark:text-slate-900" role="status">
        <span id="rSplitTxt" class="min-w-0"></span>
        <button type="button" class="shrink-0 text-xs font-semibold underline underline-offset-4" onclick="POS.rSplitOff()">{{ __('إلغاء التقسيم') }}</button>
    </div>
</div>
