{{-- الطاولات والطلبات المفتوحة: الطاولة المتاحة تُختار للطلب الحالي، والمشغولة تفتح طلبها --}}
<dialog id="rTablesDlg" class="m-auto w-full max-w-4xl rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="rTitle">
    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
        <h3 id="rTitle" class="min-w-0 text-lg font-bold leading-6">{{ $restaurant['dining'] ? __('الطاولات والطلبات المفتوحة') : __('الطلبات المفتوحة') }}</h3>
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
            <h4 class="mb-2 text-sm font-semibold text-slate-500">{{ __('طلبات الضيوف') }}</h4>
            <div id="rReqs" class="grid gap-2 sm:grid-cols-2"></div>
        </div>
        @if ($restaurant['dining'])
            {{-- مخطط الطاولات (TAS-3616): تبويب لكل طابق، وتصفية بالنوع، والطاولات مجمّعة حسب القسم --}}
            {{-- طرق الجلوس بالإدخال الحر (TAS-3703): يكتب الكاشير رقم الطاولة أو الجلسة أو الغرفة بلا قائمة --}}
            @foreach (collect($restaurant['seating'])->where('mode', 'free') as $fs)
                <form data-rfree="{{ $fs['key'] }}" class="mb-3 flex flex-wrap items-end gap-2 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                    <div class="min-w-0 flex-1 basis-48"><label class="label" for="rFree-{{ $fs['key'] }}">{{ $fs['unit'] }}: {{ __('الرقم أو الاسم') }}</label>
                        <input id="rFree-{{ $fs['key'] }}" name="label" class="input" maxlength="50" autocomplete="off" placeholder="{{ __('مثل: 7') }}"></div>
                    <button class="btn btn-primary">{{ __('اختيار') }}</button>
                </form>
            @endforeach
            <div id="rFloorBar" class="mb-3 flex flex-wrap items-center gap-x-3 gap-y-2"></div>
            <div id="rTables"></div>
            {{-- الطلبات المحلية بلا طاولة من القائمة (جلسة أو غرفة بالإدخال الحر): باسم مكانها لا مع السفري --}}
            <div id="rSeatsWrap" class="mt-5 hidden">
                <h4 class="mb-2 text-sm font-semibold text-slate-500">{{ __('الطلبات المحلية المفتوحة') }}</h4>
                <div id="rSeats" class="grid items-start gap-2 sm:grid-cols-2"></div>
            </div>
        @endif
        <h4 @class(['mb-2 text-sm font-semibold text-slate-500', 'mt-5' => $restaurant['dining']])>{{ __('السفري والتوصيل') }}</h4>
        <div id="rOthers" class="grid items-start gap-2 sm:grid-cols-2"></div>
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
{{-- صنف الطلب (TAS-2988): قائمة ⋮ بجوار السعر، والضغط على السطر يفتح النافذة (الكمية والملاحظة والخصم والإضافات والحذف) --}}
<div id="rLineMenu" role="menu" hidden class="fixed z-50 w-52 rounded-xl border border-slate-200 bg-white p-1 shadow-xl dark:border-slate-700 dark:bg-slate-900"></div>
<dialog id="rItemDlg" class="m-auto w-full max-w-md rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="rItemTitle">
    <form id="rItemForm" novalidate>
        <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
            <div class="min-w-0">
                <h3 id="rItemTitle" class="break-words text-lg font-bold leading-6"></h3>
                <p id="rItemMeta" class="mt-0.5 text-xs tabular-nums text-slate-500 dark:text-slate-400"></p>
            </div>
            <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        </div>
        <div class="space-y-4 px-5 py-4">
            <div class="flex items-center justify-between gap-3">
                <label for="rItemQty" class="text-sm font-semibold">{{ __('الكمية') }}</label>
                <div class="flex items-stretch overflow-hidden rounded-xl border border-slate-300 dark:border-slate-600">
                    <button type="button" data-iq="-1" class="w-11 text-xl leading-none text-slate-600 hover:bg-slate-100 disabled:opacity-40 dark:text-slate-300 dark:hover:bg-slate-800" aria-label="{{ __('إنقاص') }}">−</button>
                    <input id="rItemQty" type="text" inputmode="decimal" autocomplete="off" dir="ltr" class="w-16 border-0 bg-transparent px-0 py-2 text-center text-lg font-bold tabular-nums focus:ring-0">
                    <button type="button" data-iq="1" class="w-11 text-xl leading-none text-slate-600 hover:bg-slate-100 disabled:opacity-40 dark:text-slate-300 dark:hover:bg-slate-800" aria-label="{{ __('زيادة') }}">+</button>
                </div>
            </div>
            {{-- الوحدة (TAS-4024): الصنف الذي له وحدات (قطعة، كيكة كاملة) يُباع بأي منها بسعرها --}}
            <div id="rItemUnitRow" hidden class="flex items-center justify-between gap-3">
                <span class="text-sm font-semibold">{{ __('الوحدة') }}</span>
                <div id="rItemUnits" role="radiogroup" aria-label="{{ __('الوحدة') }}" class="flex flex-wrap justify-end gap-1.5"></div>
            </div>
            <div>
                <div class="flex items-center justify-between gap-2">
                    <label for="rItemNote" class="text-sm font-semibold">{{ __('ملاحظة للمطبخ') }}</label>
                    <span id="rItemSent"></span>
                </div>
                <textarea id="rItemNote" rows="2" maxlength="120" class="input mt-1.5 w-full resize-none" placeholder="{{ ($noteHint = \App\Support\NoteHints::forBranch($register->branch))['kitchen'] }}"></textarea>
                <div class="mt-1.5 flex flex-wrap gap-1.5">
                    @foreach ($noteHint['chips'] as $chip)
                    <button type="button" data-chip="{{ $chip }}" class="rounded-full border border-slate-300 px-2.5 py-0.5 text-xs text-slate-600 hover:border-slate-500 hover:text-slate-900 dark:border-slate-600 dark:text-slate-300 dark:hover:border-slate-400 dark:hover:text-white">{{ $chip }}</button>
                    @endforeach
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" id="rItemDisc" class="btn btn-ghost !py-1.5 text-sm"></button>
                <button type="button" id="rItemMods" class="btn btn-ghost !py-1.5 text-sm">{{ __('الإضافات') }}</button>
            </div>
        </div>
        <div class="flex items-center justify-between gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
            <button type="button" id="rItemDel" class="btn btn-ghost !px-3 text-rose-600">{{ __('حذف الصنف') }}</button>
            <div class="flex items-center gap-3">
                <span class="text-sm text-slate-500">{{ __('الإجمالي') }} <b id="rItemSum" class="text-base text-slate-900 tabular-nums dark:text-white"></b></span>
                <button type="submit" class="btn btn-primary">{{ __('حفظ') }}</button>
            </div>
        </div>
    </form>
</dialog>
{{-- اقتراح تعديل طلب مجدول من المنيو (TAS-3403): الأصناف والموعد والملاحظة بسبب، ويوافق عليه العميل من إيصاله --}}
<dialog id="rChgDlg" class="m-auto w-full max-w-lg rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="rChgTitle">
    <form method="dialog" id="rChgForm">
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
            <div class="min-w-0">
                <h3 id="rChgTitle" class="text-lg font-bold">{{ __('اقتراح تعديل على الطلب') }}</h3>
                <p class="text-xs text-slate-500">{{ __('يصل العميل ليقبله أو يرفضه، والرفض يلغي الطلب ويرد المبلغ المدفوع.') }}</p>
            </div>
            <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        </div>
        <div class="max-h-[65vh] space-y-4 overflow-y-auto px-5 py-4">
            <section>
                <h4 class="mb-2 text-sm font-semibold text-slate-500">{{ __('الأصناف') }}</h4>
                <ul id="rChgItems" class="divide-y divide-slate-200 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-700"></ul>
                <div class="mt-2 flex gap-2">
                    <select id="rChgAdd" class="input min-w-0 flex-1" aria-label="{{ __('إضافة صنف') }}"></select>
                    <button type="button" id="rChgAddBtn" class="btn btn-ghost shrink-0">{{ __('إضافة') }}</button>
                </div>
            </section>
            <section class="grid gap-3 sm:grid-cols-2">
                <label class="block text-sm font-semibold">{{ __('الموعد') }}<select id="rChgAt" class="input mt-1 w-full"></select></label>
                <div class="text-sm"><div class="font-semibold">{{ __('الإجمالي') }}</div><div class="mt-2 tabular-nums"><span id="rChgFrom"></span> ← <b id="rChgTo"></b></div></div>
            </section>
            <label class="block text-sm font-semibold">{{ __('ملاحظة الطلب') }}<textarea id="rChgNotes" rows="2" maxlength="300" class="input mt-1 w-full"></textarea></label>
            <label class="block text-sm font-semibold">{{ __('سبب التعديل') }}<input id="rChgReason" required maxlength="300" class="input mt-1 w-full" placeholder="{{ __('مثال: نفد صنف، أو الموعد ممتلئ') }}"></label>
        </div>
        <div class="flex gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
            <button type="submit" class="btn btn-primary flex-1 justify-center">{{ __('أرسل الاقتراح إلى العميل') }}</button>
            <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
        </div>
    </form>
</dialog>
