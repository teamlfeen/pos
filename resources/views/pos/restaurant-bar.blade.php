{{-- وضع المطعم: نوع الطلب، والطاولة وعدد الأشخاص، والطلب المفتوح المحمّل --}}
<div id="rBar" class="mb-3 space-y-2 border-b border-slate-200 pb-3 dark:border-slate-800">
    {{-- الأنواع المتاحة في الفرع: السحابي توصيل فقط، والاستلام إن فعّله (TAS-2997)، والعادي ما اختاره في إعدادات الطاولات (TAS-3699).
         نوع واحد يُختار تلقائيًا بلا شريط --}}
    <div @class(['gap-1 rounded-xl border border-slate-200 p-1 dark:border-slate-700', count($restaurant['services']) < 2 ? 'hidden' : 'grid']) style="grid-template-columns: repeat({{ count($restaurant['services']) }}, minmax(0, 1fr))" role="radiogroup" aria-label="{{ __('نوع الطلب') }}">
        @foreach ($restaurant['services'] as $key => $label)
            <button type="button" role="radio" data-svc="{{ $key }}" aria-checked="false" class="rounded-lg px-2 py-1.5 text-sm font-semibold text-slate-600 aria-checked:bg-brand-600 aria-checked:text-on-brand dark:text-slate-300">{{ $label }}</button>
        @endforeach
    </div>
    {{-- حقل عميل واحد كما في التجزئة (TAS-3699): بحث واختيار أو «+ عميل جديد»، ومنه جوال الاستلام والتوصيل واسمه.
         حقل #party نفسه ينتقل إلى هنا، ويظهر في الأنواع التي لم يُخفه فيها التاجر من إعدادات الطاولات --}}
    <div id="rCust"></div>
    <div id="rDine" class="flex items-center gap-2">
        <button type="button" id="rTableBtn" class="btn btn-ghost min-w-0 flex-1 justify-between !py-1.5" onclick="POS.tables()"><span class="truncate" id="rTableTxt">{{ $restaurant['pick'] }}</span><svg class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>
        <label class="sr-only" for="rGuests">{{ __('عدد الأشخاص') }}</label>
        <input id="rGuests" type="number" min="1" max="500" inputmode="numeric" class="input w-24 !py-1.5 text-center tabular-nums" placeholder="{{ __('الأشخاص') }}" title="{{ __('عدد الأشخاص') }}">
    </div>
    <div id="rDel" class="hidden grid-cols-2 gap-1.5">
        {{-- الجوال يظهر فقط حين لا يُعرف من العميل (عميل بلا جوال، أو طلب بلا عميل، أو حقل العميل مخفي في هذا النوع)، والاسم يبقى من الطلب --}}
        <label class="sr-only" for="rDelPhone">{{ __('جوال العميل') }}</label>
        <input id="rDelPhone" type="tel" dir="ltr" maxlength="30" autocomplete="off" inputmode="tel" class="input col-span-2 hidden !py-1.5 text-end tabular-nums" placeholder="{{ __('جوال العميل') }}">
        <input id="rDelName" type="hidden">
        {{-- عنوان التوصيل من الخريطة (TAS-2997): الدبوس يملأ الحي والشارع، والمنطقة من مناطق توصيل الفرع --}}
        <div id="rDelGeo" class="col-span-2 flex items-center gap-1.5">
            <label class="sr-only" for="rDelAddr">{{ __('عنوان التوصيل') }}</label>
            <input id="rDelAddr" type="text" maxlength="300" autocomplete="off" class="input min-w-0 flex-1 !py-1.5" placeholder="{{ __('عنوان التوصيل (الحي، الشارع)') }}" title="{{ __('إذا تُرك فارغًا يُؤخذ عنوان التوصيل الافتراضي من ملف العميل') }}">
            <button type="button" id="rMapBtn" class="btn btn-ghost shrink-0 gap-1 border border-slate-300 !px-2.5 !py-1.5 text-sm dark:border-slate-700" onclick="POS.rMap()" title="{{ __('حدد موقع العميل على الخريطة') }}">
                <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg><span>{{ __('الخريطة') }}</span></button>
        </div>
        <label class="sr-only" for="rDelMark">{{ __('علامة مميزة') }}</label>
        <input id="rDelMark" type="text" maxlength="150" autocomplete="off" class="input col-span-2 !py-1.5" placeholder="{{ __('علامة مميزة (اختياري)، مثل: بجوار المسجد، بوابة 2') }}">
        <p id="rDelLoc" class="col-span-2 hidden items-center gap-1.5 text-xs text-slate-600 dark:text-slate-300" role="status"></p>
        {{-- الاستلام: الزبون يتصل ويأتي لأخذ طلبه في الوقت الذي يحدده --}}
        <label id="rDelTimeL" for="rDelTime" class="col-span-2 flex items-center gap-2 text-sm text-slate-500">{{ __('وقت الاستلام') }}
            <input id="rDelTime" type="time" class="input min-w-0 flex-1 !py-1.5" title="{{ __('متى يأتي الزبون لاستلام طلبه (اختياري)') }}">
        </label>
    </div>
    <div id="rOrder" class="hidden flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-600">
        <span class="min-w-0"><b id="rOrderNo" class="block"></b><span id="rOrderMeta" class="block truncate text-xs text-slate-500"></span></span>
        <span class="grid w-full grid-cols-2 justify-items-start gap-x-3 gap-y-1 border-t border-slate-200 pt-1.5 dark:border-slate-700">
            <button type="button" id="rBillBtn" class="text-xs font-semibold underline-offset-4 hover:underline" onclick="POS.rBill()" title="{{ __('حساب الطاولة قبل الدفع (ليس فاتورة)') }}">{{ __('طباعة الحساب') }}</button>
            <button type="button" id="rPagerBtn" class="hidden text-xs font-semibold underline-offset-4 hover:underline" onclick="POS.rPager()" title="{{ __('قسيمة برقم الطلب ورمز يضيفه الزبون إلى محفظة جواله، فيصله تنبيه حين يجهز (بدل جهاز النداء)') }}">{{ __('رمز التنبيه') }}</button>
            <button type="button" id="rLabelsBtn" class="hidden text-xs font-semibold underline-offset-4 hover:underline" onclick="POS.rLabels()" title="{{ __('ملصق لكل كوب وعلبة باسم العميل وترقيم الطلب') }}">{{ __('الملصقات') }}</button>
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

{{-- نافذة موقع التوصيل: نقرة على الخريطة أو سحب العلامة أو «موقعي» تحدد الموقع، والعنوان يُجلب تلقائيًا (TAS-2997) --}}
<dialog id="rMapDlg" class="m-auto w-full max-w-2xl rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="rMapTitle">
    <div class="flex items-center justify-between gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-800">
        <h2 id="rMapTitle" class="font-bold">{{ __('موقع التوصيل') }}</h2>
        <button type="button" class="btn btn-ghost !px-2 !py-1" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
    </div>
    <div class="space-y-2 p-4">
        <form id="rMapFind" class="flex gap-1.5" role="search">
            <label class="sr-only" for="rMapQ">{{ __('ابحث عن حي أو شارع أو معلم') }}</label>
            <input id="rMapQ" type="search" class="input min-w-0 flex-1 !py-1.5" autocomplete="off" placeholder="{{ __('ابحث عن حي أو شارع أو معلم') }}">
            <button class="btn btn-ghost shrink-0 border border-slate-300 !py-1.5 dark:border-slate-700">{{ __('بحث') }}</button>
            <button type="button" id="rMapMe" class="btn btn-ghost shrink-0 border border-slate-300 !py-1.5 dark:border-slate-700" title="{{ __('موقع هذا الجهاز') }}">{{ __('موقعي') }}</button>
        </form>
        <div id="rMapBox" class="h-[min(60vh,26rem)] w-full overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700"></div>
        <p id="rMapInfo" class="min-h-10 text-sm text-slate-600 dark:text-slate-300" role="status">{{ __('انقر موقع العميل على الخريطة أو اسحب العلامة.') }}</p>
    </div>
    <div class="flex justify-end gap-2 border-t border-slate-200 px-4 py-3 dark:border-slate-800">
        <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
        <button type="button" id="rMapOk" class="btn btn-primary" disabled>{{ __('تأكيد الموقع') }}</button>
    </div>
</dialog>
