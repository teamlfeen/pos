{{-- «طلب جديد» في طلبات المتجر (TAS-3956): صفحة بتخطيط نقطة البيع — البحث الكبير والأكثر استخدامًا وجدول الأصناف، ولوحة جانبية بالعميل
     وطريقة الاستلام (فرع الاستلام، أو توصيل بعنوان العميل أو عنوان جديد بالخريطة ثم شركة الشحن المفعّلة بسعرها أو مندوب المتجر بمنطقته)
     والدفع والإجمالي. الأسعار بقواعد نقطة البيع من الخادم (manual/preview)، ويدخل الطلب مراحل المتجر وتصدر فاتورته عند التسليم --}}
@php
    $m = $manual; $one = count($m['stores']) === 1;
    $moOld = ['items' => old('items', []), 'payments' => old('payments', []), 'new_address' => old('new_address'), 'address_id' => old('address_id'), 'carrier_id' => old('carrier_id'), 'courier_id' => old('courier_id'), 'zone_id' => old('zone_id'), 'pickup_branch_id' => old('pickup_branch_id')];
    $seg = 'grid auto-cols-fr grid-flow-col gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800';
@endphp
<x-layouts.app :title="__('طلب جديد')" :subtitle="__('الأسعار بقواعد نقطة البيع (سعر الفرع، وقائمة العميل، والعروض). ويدخل الطلب مراحل المتجر وتصدر فاتورته عند التسليم.')">
    <x-slot:actions>
        <button type="button" class="btn btn-ghost max-lg:hidden" onclick="document.getElementById('moKeys').showModal()">{{ __('اختصارات لوحة المفاتيح') }} <kbd class="kbd">F1</kbd></button>
        <a href="{{ route('online-orders.index') }}" class="btn btn-ghost">{{ __('طلبات المتجر') }}</a>
    </x-slot:actions>

    <form id="moForm" method="POST" action="{{ route('online-orders.store') }}" class="grid gap-4 max-lg:pb-24 lg:grid-cols-[minmax(0,1fr)_22rem] xl:grid-cols-[minmax(0,1fr)_25rem]" data-mo>
        @csrf
        <section class="min-w-0">
            {{-- البحث: نتائج تحت الخانة (الأسهم + Enter)، والباركود أو الرمز المطابق يُضاف مباشرة --}}
            <div class="card relative z-20 mb-3 !p-3">
                <input id="moScan" class="input text-lg" data-cam-scan placeholder="{{ __('امسح الباركود أو اكتب اسم الصنف أو رقمه…') }}" autocomplete="off" autofocus role="combobox" aria-expanded="false" aria-controls="moHits" aria-autocomplete="list">
                <div id="moHits" role="listbox" aria-label="{{ __('نتائج البحث') }}" class="absolute inset-x-3 top-full z-30 -mt-1 hidden max-h-[60vh] overflow-y-auto rounded-xl border border-slate-200 bg-white p-1 shadow-xl dark:border-slate-700 dark:bg-slate-900"></div>
            </div>
            {{-- الأكثر استخدامًا في فرع المتجر (كما في نقطة البيع): لمسة أو Shift+F1…F9 تضيف الصنف --}}
            <div id="moFavBox" class="card mb-3 hidden !px-3 !py-2">
                <div class="flex items-center gap-2">
                    <span class="shrink-0 text-xs font-semibold text-slate-500 max-sm:hidden">{{ __('الأكثر استخدامًا') }}</span>
                    <div id="moFav" class="flex min-w-0 flex-1 gap-1.5 overflow-x-auto py-0.5" role="toolbar" aria-label="{{ __('الأكثر استخدامًا') }}"></div>
                </div>
            </div>
            <div class="card !p-0">
                <div class="@container overflow-x-auto px-4 py-2 lg:min-h-[50vh]">
                    <table class="table @max-xl:[&_thead]:hidden @max-xl:[&_tbody_tr]:flex @max-xl:[&_tbody_tr]:flex-wrap @max-xl:[&_tbody_tr]:items-center @max-xl:[&_tbody_tr]:gap-x-2 @max-xl:[&_tbody_tr]:gap-y-1.5 @max-xl:[&_tbody_tr]:border-b @max-xl:[&_tbody_tr]:border-slate-100 @max-xl:[&_tbody_tr]:py-2.5 dark:@max-xl:[&_tbody_tr]:border-slate-800 @max-xl:[&_tbody_td]:border-0 @max-xl:[&_tbody_td]:p-0 [&_tbody_td]:align-middle">
                        <thead><tr><th class="w-6">#</th><th class="min-w-32">{{ __('الصنف') }}</th><th class="w-20">{{ __('الوحدة') }}</th><th class="w-20 text-end">{{ __('السعر') }}</th><th class="w-24 text-center">{{ __('الكمية') }}</th>@if ($m['canDiscount'])<th class="w-20">{{ __('الخصم') }}</th>@endif<th class="w-20 text-end">{{ __('الإجمالي') }}</th><th class="w-6"></th></tr></thead>
                        <tbody id="moLines"></tbody>
                    </table>
                    <x-empty id="moEmpty" icon="receipt" :filtered="false" class="!py-16" :hint="__('امسح الباركود أو ابحث عن صنف لإضافته إلى الطلب.')">{{ __('الطلب فارغ') }}<x-slot:action><span class="flex flex-wrap justify-center gap-x-3 gap-y-1 text-xs text-slate-500 max-md:!hidden"><span><kbd class="kbd">F2</kbd> {{ __('البحث') }}</span><span><kbd class="kbd">F3</kbd> {{ __('العميل') }}</span><span><kbd class="kbd">F4</kbd> {{ __('إنشاء الطلب') }}</span></span></x-slot:action></x-empty>
                </div>
            </div>
        </section>

        <aside class="min-w-0">
            <div class="card flex flex-col !p-0 lg:sticky lg:top-[calc(var(--stick,0px)+1rem)] lg:max-h-[calc(100dvh-var(--stick,0px)-11rem)]">
                <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-4">
                    @if ($one)
                        <input type="hidden" name="online_store_id" id="moStore" value="{{ $m['stores'][0]['id'] }}">
                    @else
                        <div><label class="label" for="moStore">{{ __('المتجر') }}</label><select id="moStore" name="online_store_id" class="input" required>@foreach ($m['stores'] as $s)<option value="{{ $s['id'] }}" @selected(old('online_store_id') == $s['id'])>{{ $s['name'] }}</option>@endforeach</select></div>
                    @endif

                    {{-- طريقة الاستلام أولًا (تصحيح حسن 27/12): تحدد ما بعدها من فرع الاستلام أو عنوان التوصيل وشركته --}}
                    <div>
                        <div class="label">{{ __('طريقة الاستلام') }}</div>
                        <div class="{{ $seg }}" role="radiogroup" aria-label="{{ __('طريقة الاستلام') }}">
                            <label class="pk-seg" data-mo-ful="pickup"><input type="radio" name="fulfilment" value="pickup" class="sr-only" required @checked(old('fulfilment', 'pickup') === 'pickup')><span>{{ __('استلام من الفرع') }}</span></label>
                            <label class="pk-seg" data-mo-ful="delivery"><input type="radio" name="fulfilment" value="delivery" class="sr-only" required @checked(old('fulfilment') === 'delivery')><span>{{ __('توصيل') }}</span></label>
                        </div>
                    </div>
                    {{-- العميل: حقل واحد بالبحث (F3)، والعميل الجديد يُضاف من البحث نفسه بالاسم والجوال كما في نقطة البيع --}}
                    <div>
                        <label class="label" for="moParty">{{ __('العميل') }} <kbd class="kbd max-lg:hidden">F3</kbd></label>
                        <select id="moParty" name="party_id" class="input" data-picker="customer"><option value="">{{ __('اختر العميل…') }}</option>@foreach ($m['parties'] as $p)<option value="{{ $p->id }}" data-phone="{{ $p->phone }}" @selected(old('party_id', $party) == $p->id)>{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }}</option>@endforeach</select>
                    </div>
                    <div id="moPickup" class="space-y-2" hidden>
                        <div class="text-sm font-semibold">{{ __('فرع الاستلام') }}</div>
                        <div id="moBranches" class="grid gap-2" role="radiogroup" aria-label="{{ __('فرع الاستلام') }}"></div>
                        <label id="moSplitBox" class="hidden items-start gap-2 text-xs text-slate-600 dark:text-slate-300"><input type="checkbox" name="split" value="1" class="mt-0.5" @checked(old('split'))> {{ __('تجهيز الطلب من أكثر من فرع إن لم يكفِ المتوفر في فرع الاستلام') }}</label>
                    </div>
                    <div id="moDelivery" class="space-y-4" hidden>
                        <div>
                            <div class="mb-2 flex items-center justify-between gap-2"><span class="text-sm font-semibold">{{ __('عنوان التوصيل') }}</span><button type="button" id="moAddrNew" class="text-sm font-semibold hover:underline" hidden>{{ __('تغيير') }}</button></div>
                            <div id="moAddrs"></div>
                            <div id="moAddrHidden"></div>
                        </div>
                        {{-- شركة التوصيل (TAS-4033): المختارة بسعرها و«تغيير»، والاختيار في نافذة كنافذة التوصيل في نقطة البيع --}}
                        <div>
                            <div class="mb-2 flex items-center justify-between gap-2"><span class="text-sm font-semibold">{{ __('طريقة التوصيل') }}</span><button type="button" id="moShipChange" class="text-sm font-semibold hover:underline" hidden>{{ __('تغيير') }}</button></div>
                            <div id="moShipSum"></div>
                            <input type="hidden" name="carrier_id" id="moCarrier"><input type="hidden" name="courier_id" id="moCourier">
                        </div>
                    </div>
                </div>

                {{-- الملخص والأزرار ظاهرة دائمًا أسفل اللوحة --}}
                <div class="shrink-0 border-t border-slate-200 p-4 dark:border-slate-800">
                    <div class="space-y-1 text-sm">
                        <div id="moBaseRow" class="hidden justify-between"><span>{{ __('الإجمالي قبل الخصم') }}</span><span class="whitespace-nowrap"><span id="moBase" class="tabular-nums">0.00</span> <x-sar class="text-[0.85em] opacity-70" /></span></div>
                        <div id="moDiscRow" class="hidden justify-between text-emerald-700 dark:text-emerald-400"><span>{{ __('الخصم') }}</span><span class="whitespace-nowrap"><span id="moDisc" class="tabular-nums">0.00</span> <x-sar class="text-[0.85em] opacity-70" /></span></div>
                        <div id="moFeeRow" class="hidden justify-between"><span>{{ __('رسوم التوصيل') }}</span><span class="whitespace-nowrap"><span id="moFeeT" class="tabular-nums">0.00</span> <x-sar class="text-[0.85em] opacity-70" /></span></div>
                        <div class="flex justify-between" data-mo-vat><span>{{ __('قبل الضريبة') }}</span><span class="whitespace-nowrap"><span id="moNet" class="tabular-nums">0.00</span> <x-sar class="text-[0.85em] opacity-70" /></span></div>
                        <div class="flex justify-between" data-mo-vat><span>{{ __('الضريبة') }}</span><span class="whitespace-nowrap"><span id="moVat" class="tabular-nums">0.00</span> <x-sar class="text-[0.85em] opacity-70" /></span></div>
                        <div class="flex justify-between text-2xl font-bold"><span>{{ __('الإجمالي') }}</span><span class="whitespace-nowrap"><span id="moTotal" class="tabular-nums">0.00</span> <x-sar class="text-[0.8em]" /></span></div>
                    </div>
                    {{-- خصم الطلب والملاحظة: زر يُظهر الحقل، ويبقى ظاهرًا إن كانت له قيمة --}}
                    <div class="mt-2 flex flex-wrap gap-1">
                        @if ($m['canDiscount'])<button type="button" id="moDiscBtn" class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-sm text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" title="Alt+D">+ {{ __('خصم') }}</button>@endif
                        <button type="button" id="moNoteBtn" class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-sm text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white">+ {{ __('ملاحظة') }}</button>
                    </div>
                    @if ($m['canDiscount'])<div id="moDiscBox" class="mt-2" hidden><label class="label" for="moOdisc">{{ __('خصم على الطلب (مبلغ)') }}</label><input id="moOdisc" name="order_discount" type="number" min="0" step="0.01" inputmode="decimal" dir="ltr" class="input" value="{{ old('order_discount') }}"></div>@endif
                    <div id="moNoteBox" class="mt-2" hidden><label class="label" for="moNotes">{{ __('ملاحظات الطلب') }}</label><textarea id="moNotes" name="notes" maxlength="500" rows="2" class="input">{{ old('notes') }}</textarea></div>
                    <p id="moErr" class="mt-3 hidden rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300" role="alert"></p>
                    @if ($errors->any())<p class="mt-3 rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300" role="alert">{{ $errors->first() }}</p>@endif
                    <div class="mt-4 grid grid-cols-3 gap-2 max-lg:hidden">
                        <button type="button" class="btn btn-ghost" data-mo-clear title="Ctrl + Delete">{{ __('مسح') }}</button>
                        <button class="btn btn-primary col-span-2 py-3 text-base" data-mo-submit>{{ __('إنشاء الطلب') }} <kbd class="kbd !border-current/40 !bg-transparent !text-current">F4</kbd></button>
                    </div>
                </div>
            </div>
        </aside>

        {{-- الجوال واللوحي: الإجمالي وزر الإنشاء ثابتان أسفل الشاشة --}}
        <div class="fixed inset-x-0 bottom-0 z-30 flex items-center gap-3 border-t border-slate-200 bg-white/95 px-4 py-3 backdrop-blur lg:hidden dark:border-slate-800 dark:bg-slate-900/95">
            {{-- الزر في بداية الشريط: زر المساعدة العائم في نهايته --}}
            <button class="btn btn-primary px-6 py-3 text-base" data-mo-submit>{{ __('إنشاء الطلب') }}</button>
            <div class="min-w-0 flex-1 pe-16"><div class="text-xs text-slate-500">{{ __('الإجمالي') }}</div><div class="text-xl font-bold tabular-nums"><span id="moTotalM">0.00</span> <x-sar class="text-[0.8em]" /></div></div>
        </div>

        {{-- نافذة طريقة التوصيل (TAS-4033): العنوان المختار في رأسها، ثم مندوب المتجر بمنطقته ورسومه، وشركات الشحن المفعّلة بأسعارها --}}
        <dialog id="moShipDlg" class="m-auto w-full max-w-lg rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="moShipT">
            <div class="flex max-h-[calc(100dvh-2rem)] flex-col">
                <div class="flex shrink-0 items-start justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <div class="min-w-0"><h3 id="moShipT" class="text-lg font-bold">{{ __('طريقة التوصيل') }}</h3><p class="flex min-w-0 items-center gap-2 text-xs text-slate-500"><span class="truncate" data-ship-addr></span><button type="button" class="shrink-0 font-semibold text-slate-900 hover:underline dark:text-white" data-ship-addrchange>{{ __('تغيير العنوان') }}</button></p></div>
                    <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" data-ship-close aria-label="{{ __('إغلاق') }}">✕</button>
                </div>
                <div class="min-h-0 flex-1 space-y-3 overflow-y-auto p-5">
                    <div id="moShip" class="grid gap-2" role="radiogroup" aria-label="{{ __('طريقة التوصيل') }}"></div>
                    <div id="moOwn" class="grid grid-cols-2 gap-2" hidden>
                        <div id="moZoneBox" hidden><label class="label" for="moZone">{{ __('منطقة التوصيل') }}</label><select id="moZone" name="zone_id" class="input"></select></div>
                        <div><label class="label" for="moFee">{{ __('رسوم التوصيل') }}</label><input id="moFee" name="delivery_fee" type="number" min="0" step="0.01" inputmode="decimal" dir="ltr" class="input" value="{{ old('delivery_fee') }}" placeholder="{{ __('حسب إعداد المتجر') }}"></div>
                    </div>
                </div>
                <div class="shrink-0 border-t border-slate-200 px-5 py-4 dark:border-slate-800"><button type="button" class="btn btn-primary w-full py-3" data-ship-close>{{ __('تم') }}</button></div>
            </div>
        </dialog>

        {{-- خصم السطر (TAS-4033): زر في السطر يفتح هذه النافذة بنسبة أو مبلغ ونسب جاهزة، كلوحة الخصم في نقطة البيع. والمرسل مبلغ دائمًا --}}
        @if ($m['canDiscount'])
        <dialog id="moDiscDlg" class="m-auto w-full max-w-sm rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="moDiscT">
            <div class="space-y-3 p-5">
                <div class="flex items-center justify-between gap-3"><h3 id="moDiscT" class="min-w-0 truncate text-lg font-bold"></h3><button type="button" class="text-slate-400" data-dd-close aria-label="{{ __('إغلاق') }}">✕</button></div>
                <div class="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="radiogroup" aria-label="{{ __('نوع الخصم') }}">
                    <label class="pk-seg"><input type="radio" name="dd_type" value="pct" class="sr-only" form="moDdForm" checked><span>{{ __('نسبة %') }}</span></label>
                    <label class="pk-seg"><input type="radio" name="dd_type" value="amt" class="sr-only" form="moDdForm"><span>{{ __('مبلغ (⃁)') }}</span></label>
                </div>
                <div class="relative"><input id="moDdVal" class="input !py-3 text-center text-3xl font-bold tabular-nums" dir="ltr" inputmode="decimal" autocomplete="off" form="moDdForm" aria-label="{{ __('القيمة') }}"><span id="moDdUnit" class="pointer-events-none absolute inset-y-0 start-4 flex items-center text-2xl font-semibold text-slate-400"></span></div>
                <div id="moDdChips" class="flex flex-wrap gap-1.5"></div>
                <div id="moDdInfo" class="space-y-1 rounded-xl bg-slate-100 px-3 py-2 text-sm dark:bg-slate-800"></div>
                <p id="moDdErr" class="pk-err"></p>
                <div class="grid grid-cols-2 gap-2"><button type="button" id="moDdClear" class="btn btn-ghost">{{ __('إزالة الخصم') }}</button><button type="button" id="moDdOk" class="btn btn-primary">{{ __('تطبيق') }}</button></div>
            </div>
        </dialog>
        @endif

        {{-- نافذة الدفع كنقطة البيع (تصحيح حسن 27/12): «إنشاء الطلب» يفتحها بالمطلوب والعميل والاستلام، وتُختار فيها طريقة الدفع.
             النقد والشبكة والتحويل يقبضها الموظف الآن، و«رابط دفع» يُبقي الطلب مسودة بانتظار الدفع حتى يتأكد، و«عند التسليم» يُحصَّل لاحقًا --}}
        <dialog id="moPayDlg" class="m-auto w-full max-w-lg rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/40 md:max-w-3xl dark:bg-slate-900 dark:text-slate-100" aria-labelledby="moPayT">
            <div class="flex max-h-[calc(100dvh-2rem)] flex-col">
                <div class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800"><h3 id="moPayT" class="text-lg font-bold">{{ __('الدفع') }}</h3><button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" data-mo-payclose aria-label="{{ __('إغلاق') }}">✕</button></div>
                <div class="grid min-h-0 flex-1 gap-4 overflow-y-auto p-5 md:grid-cols-2 md:gap-6">
                    <div class="space-y-3">
                        <div class="rounded-xl bg-slate-50 p-4 text-center dark:bg-slate-800/60">
                            <div class="text-xs text-slate-500">{{ __('المبلغ المطلوب') }}</div>
                            <div class="whitespace-nowrap text-4xl font-bold"><span id="moPayDue" class="tabular-nums">0.00</span> <x-sar class="text-[0.7em]" /></div>
                        </div>
                        <dl class="divide-y divide-slate-100 rounded-xl border border-slate-200 px-3 text-sm dark:divide-slate-800 dark:border-slate-700">
                            <div class="flex items-start justify-between gap-3 py-2"><dt class="shrink-0 text-slate-500">{{ __('العميل') }}</dt><dd id="moPayParty" class="min-w-0 text-end font-semibold"></dd></div>
                            <div class="flex items-start justify-between gap-3 py-2"><dt class="shrink-0 text-slate-500">{{ __('طريقة الاستلام') }}</dt><dd id="moPayFul" class="min-w-0 text-end font-semibold"></dd></div>
                            <div class="flex items-start justify-between gap-3 py-2"><dt class="shrink-0 text-slate-500">{{ __('الأصناف') }}</dt><dd id="moPayItems" class="text-end font-semibold tabular-nums"></dd></div>
                        </dl>
                    </div>
                    <div class="space-y-3">
                        <div class="label !mb-0">{{ __('طريقة الدفع') }}</div>
                    {{-- طرق الدفع المفعّلة في المنشأة (TAS-4033) بترتيب نقطة البيع: نقد، وشبكة إن وُجد جهاز في فرع المتجر، وتحويل بنكي، ومحفظة إلكترونية،
                         وزر لكل مزود «اشترِ الآن وادفع لاحقًا» (تابي، تمارا) إن سمحت به سياسة البيع، ثم «رابط دفع» بطرق LFEEN Pay المفعّلة، ثم «عند التسليم» --}}
                    <input type="hidden" name="payment" id="moPayment" value="{{ old('payment', 'later') }}">
                    <div class="grid grid-cols-3 gap-2 sm:grid-cols-4" id="moPm" role="radiogroup" aria-label="{{ __('طريقة الدفع') }}"></div>
                    <div class="space-y-2" data-mo-now hidden>
                        <div id="moPays" class="space-y-2"></div>
                        <div class="flex items-center justify-between gap-2 text-sm">
                            <button type="button" class="btn btn-ghost !py-1 text-sm" data-mo-addpay>+ {{ __('إضافة طريقة دفع أخرى') }}</button>
                            <span class="tabular-nums text-slate-500">{{ __('الباقي عند التسليم') }}: <b id="moDue">0.00</b></span>
                        </div>
                        <p class="text-xs text-slate-500">{{ __('يُقبض عربونًا للعميل ويُخصم من فاتورة الطلب عند التسليم. وإن أُلغي الطلب يبقى في رصيد العميل لرده.') }}</p>
                    </div>
                    <p class="rounded-xl bg-slate-50 p-3 text-xs leading-5 text-slate-600 dark:bg-slate-800/60 dark:text-slate-300" data-mo-linkhint hidden>{{ __('يبقى الطلب مسودة «بانتظار الدفع» ولا يدخل التجهيز حتى يتأكد دفعه. تفتح صفحته على رابط LFEEN Pay لترسله للعميل، ومنها يمكن تأكيد دفعه بطريقة أخرى.') }}</p>
                    <p class="rounded-xl bg-slate-50 p-3 text-xs leading-5 text-slate-600 dark:bg-slate-800/60 dark:text-slate-300" data-mo-laterhint hidden>{{ __('يدخل الطلب «جديدة» مباشرة، ويُحصَّل المبلغ كاملًا عند التسليم وتصدر فاتورته حينها.') }}</p>
                    </div>
                </div>
                @if ($errors->hasAny(['payment', 'payments', 'payments.*']))<p class="mx-5 mb-3 shrink-0 rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300" role="alert">{{ $errors->first() }}</p>@endif
                <div class="grid shrink-0 grid-cols-3 gap-2 border-t border-slate-200 px-5 py-4 dark:border-slate-800">
                    <button type="button" class="btn btn-ghost" data-mo-payclose>{{ __('رجوع') }}</button>
                    <button class="btn btn-primary col-span-2 py-3 text-base" id="moPayGo" data-mo-go><span data-mo-golabel>{{ __('تأكيد الطلب') }}</span> <kbd class="kbd !border-current/40 !bg-transparent !text-current max-lg:hidden">F4</kbd></button>
                </div>
            </div>
        </dialog>
    </form>

    @include('online-orders.partials.address-dialog')

    <dialog id="moKeys" class="m-auto w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="moKeysT">
        <div class="mb-3 flex items-center justify-between gap-3"><h3 id="moKeysT" class="text-lg font-bold">{{ __('اختصارات لوحة المفاتيح') }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
            @foreach ([['F2', 'البحث / المسح'], ['F3', 'اختيار العميل'], ['F4', 'إنشاء الطلب'], ['Shift+F1..F9', 'إضافة صنف من «الأكثر استخدامًا»'], ['Alt+D', 'خصم على الطلب'], ['3*1002', 'الصنف 1002 بكمية 3'], ['+ / −', 'زيادة/إنقاص البند الأخير'], ['Ctrl + Delete', 'مسح الطلب'], ['Esc', 'إغلاق النافذة']] as [$k, $label])
                <dt><kbd class="kbd">{{ $k }}</kbd></dt><dd>{{ __($label) }}</dd>
            @endforeach
        </dl>
    </dialog>

<script>
    (() => {
        const M = @json($m), OLD = @json($moOld), CUR = @js(\App\Support\Currency::text(auth()->user()->establishment?->currency));
        const form = document.getElementById('moForm'), body = document.getElementById('moLines'), $ = (id) => document.getElementById(id);
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        // رمز الريال الرسمي بجانب المبلغ (كإجمالي الطلب)، ونص العملة يبقى لخيارات القوائم لأن قائمة الجوال الأصلية بخط النظام
        const CURH = @js(\App\Support\Currency::code(auth()->user()->establishment?->currency) === 'SAR') ? `<span class="sar text-[0.85em] opacity-70" role="img" aria-label="${__('ريال سعودي')}">\u20C1</span>` : esc(CUR);
        const money = (v) => (+v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const norm = (s) => String(s || '').toLowerCase().replace(/[ً-ْـ]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).trim();
        const store = () => M.stores.find((s) => s.id == $('moStore').value) || M.stores[0];
        const ful = () => form.querySelector('[name=fulfilment]:checked')?.value || 'pickup';
        const pm = () => form.querySelector('[name=pay_method]:checked')?.value || 'later';
        const pay = () => ['later', 'link'].includes(pm()) ? pm() : 'now';
        let total = 0, last = null;

        // ── الأسطر ──
        function addRow(p, v = {}) {
            const tr = document.createElement('tr');
            tr.innerHTML = `<td class="w-5 text-xs text-slate-400 tabular-nums" data-n></td>
                <td class="min-w-0 @max-xl:flex-1 @max-xl:basis-[calc(100%-3rem)]"><div class="font-semibold leading-5">${esc(p.name)}</div><div class="text-xs text-slate-500">${p.sku ? '#' + esc(p.sku) : ''}</div><div class="text-xs text-emerald-700 dark:text-emerald-400" data-promo></div><input type="hidden" data-f="product_id" value="${p.id}"></td>
                <td class="@max-xl:order-2 @max-xl:ms-7"><select class="input !w-auto max-w-24 !py-1 !ps-2 text-sm" data-f="unit_id" aria-label="${esc(__('الوحدة'))}"><option value="">${esc(p.unit)}</option>${p.units.map((u) => `<option value="${u.id}">${esc(u.name)}</option>`).join('')}</select></td>
                <td class="text-end tabular-nums @max-xl:order-2">${M.canPrice ? `<input class="input !w-[4.5rem] !px-2 !py-1 text-end" type="number" min="0" step="0.01" inputmode="decimal" dir="ltr" data-f="price" aria-label="${esc(__('السعر'))}">` : `<span data-list>${money(p.price)}</span>`}</td>
                <td class="text-center @max-xl:order-2"><div class="inline-flex items-center rounded-lg border border-slate-200 dark:border-slate-700"><button type="button" class="grid size-7 place-items-center" data-step="-1" aria-label="${esc(__('إنقاص'))}">−</button><input class="w-10 border-0 bg-transparent p-0 text-center tabular-nums focus:ring-0" type="number" min="0.001" step="any" inputmode="decimal" dir="ltr" data-f="quantity" aria-label="${esc(__('الكمية'))}" required><button type="button" class="grid size-7 place-items-center" data-step="1" aria-label="${esc(__('زيادة'))}">+</button></div></td>
                ${M.canDiscount ? `<td class="@max-xl:order-2"><input type="hidden" data-f="discount"><span data-dcell></span></td>` : ''}
                <td class="text-end font-semibold tabular-nums @max-xl:order-2 @max-xl:ms-auto" data-total>—</td>
                <td class="@max-xl:order-1"><button type="button" class="text-slate-400 hover:text-rose-600" data-del aria-label="${esc(__('حذف'))}">✕</button></td>`;
            const f = (k) => tr.querySelector(`[data-f="${k}"]`);
            f('unit_id').value = v.unit_id ?? '';
            f('quantity').value = v.quantity ?? 1;
            if (f('price')) f('price').value = v.price ?? '';
            tr._p = p;
            if (f('discount')) { f('discount').value = p.nod ? '' : v.discount ?? ''; tr.dataset.dtype = v.discount > 0 ? 'amt' : ''; discCell(tr); }
            tr.querySelector('[data-del]').onclick = () => { tr.remove(); renumber(); schedule(); };
            tr.querySelectorAll('[data-step]').forEach((b) => b.onclick = () => { const q = f('quantity'); q.value = Math.max(1, (+q.value || 0) + +b.dataset.step); schedule(); });
            body.append(tr);
            last = tr;
            renumber();
        }
        function renumber() {
            [...body.children].forEach((tr, i) => { tr.querySelector('[data-n]').textContent = i + 1; tr.querySelectorAll('[data-f]').forEach((el) => el.name = `items[${i}][${el.dataset.f}]`); });
            $('moEmpty').hidden = body.children.length > 0;
            body.closest('table').hidden = !body.children.length;
        }
        function pick(p, qty = 1) {
            const same = [...body.children].find((tr) => +tr.querySelector('[data-f="product_id"]').value === p.id && !tr.querySelector('[data-f="unit_id"]').value);
            if (same) { const q = same.querySelector('[data-f="quantity"]'); q.value = (+q.value || 0) + qty; last = same; } else addRow(p, { quantity: qty });
            schedule();
        }

        // ── خصم السطر (TAS-4033): «+ خصم» يفتح نافذة الخصم (نسبة أو مبلغ) كنقطة البيع، والخصم المطبّق زر أخضر يفتحها للتعديل أو الإزالة.
        //    الصنف بسعر نهائي بلا زر، والنسبة تتبع الكمية والسعر، والمرسل إلى الخادم مبلغ ──
        const r2 = (v) => Math.round(v * 100) / 100;
        const lineBase = (tr) => (+tr.querySelector('[data-f="quantity"]').value || 0) * (+tr.querySelector('[data-f="price"]')?.value || +tr.dataset.lp || +tr._p.price || 0);
        const pctTxt = (v) => (+v).toLocaleString('en-US', { maximumFractionDigits: 2 });
        function discCell(tr) {
            const c = tr.querySelector('[data-dcell]'); if (!c) return;
            const d = +tr.querySelector('[data-f="discount"]').value || 0;
            c.innerHTML = tr._p.nod ? `<span class="block text-center text-[11px] text-slate-400" title="${esc(__('سعر نهائي لا يقبل الخصم'))}">${esc(__('سعر نهائي'))}</span>`
                : d > 0 ? `<button type="button" data-ldisc dir="ltr" class="w-full whitespace-nowrap rounded-lg border border-emerald-300 bg-emerald-50 px-2 py-1 text-xs font-semibold tabular-nums text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300" aria-label="${esc(__('تعديل الخصم'))}">−${money(d)}${tr.dataset.dtype === 'pct' ? ` <span class="font-normal">(${pctTxt(tr.dataset.dval)}%)</span>` : ''}</button>`
                : `<button type="button" data-ldisc class="btn btn-ghost w-full whitespace-nowrap !px-2 !py-1 text-xs text-slate-500" aria-label="${esc(__('خصم على السطر'))}">${esc(__('+ خصم'))}</button>`;
        }
        function discSync() {
            let changed = false;
            [...body.children].forEach((tr) => {
                if (tr.dataset.dtype !== 'pct') return;
                const el = tr.querySelector('[data-f="discount"]'), v = String(r2(lineBase(tr) * Math.min(100, +tr.dataset.dval) / 100) || '');
                if (el.value !== v) { el.value = v; changed = true; discCell(tr); }
            });
            return changed;
        }
        const ddlg = $('moDiscDlg');
        let dTr = null;
        const ddType = () => ddlg.querySelector('[name=dd_type]:checked').value;
        const ddNum = () => Math.round(+$('moDdVal').value.replace(',', '.').replace(/[٠-٩]/g, (d) => d.charCodeAt(0) - 1632) * 1000) / 1000 || 0;
        function ddDraw() {
            const t = ddType(), v = ddNum(), b = lineBase(dTr), d = t === 'pct' ? b * Math.min(100, Math.max(0, v)) / 100 : Math.min(Math.max(0, v), b);
            $('moDdUnit').textContent = t === 'pct' ? '%' : '⃁';
            $('moDdChips').innerHTML = t === 'pct' ? [5, 10, 15, 20, 25, 50].map((x) => `<button type="button" class="btn btn-ghost !px-3 !py-1 text-sm tabular-nums" data-chip="${x}">${x}%</button>`).join('') : '';
            $('moDdChips').hidden = t !== 'pct';
            $('moDdInfo').innerHTML = `<div class="flex items-center justify-between"><span class="text-slate-500">${esc(__('قيمة السطر'))}</span><b class="tabular-nums">${money(b)} ${CURH}</b></div>`
                + `<div class="flex items-center justify-between text-emerald-700 dark:text-emerald-400"><span>${esc(__('الخصم'))}${b > 0 && d > 0 ? ` (${pctTxt(d / b * 100)}%)` : ''}</span><b class="tabular-nums">−${money(d)} ${CURH}</b></div>`
                + `<div class="flex items-center justify-between border-t border-slate-200 pt-1 text-base dark:border-slate-700"><span>${esc(__('بعد الخصم'))}</span><b class="tabular-nums">${money(b - d)} ${CURH}</b></div>`;
        }
        function lineDisc(tr) {
            if (!ddlg || tr._p.nod) return;
            dTr = tr;
            const d = +tr.querySelector('[data-f="discount"]').value || 0, t = tr.dataset.dtype || 'pct';
            $('moDiscT').textContent = __('خصم السطر — ') + tr._p.name;
            ddlg.querySelector(`[name=dd_type][value=${t}]`).checked = true;
            $('moDdVal').value = d > 0 ? String(t === 'pct' ? +tr.dataset.dval : d) : '';
            $('moDdErr').textContent = ''; $('moDdClear').hidden = !(d > 0); $('moDdOk').classList.toggle('col-span-2', !(d > 0));
            ddDraw(); ddlg.showModal(); $('moDdVal').focus(); $('moDdVal').select();
        }
        function setDisc(tr, t, v) {
            const el = tr.querySelector('[data-f="discount"]');
            el.value = t ? String(t === 'pct' ? r2(lineBase(tr) * v / 100) : v) : '';
            tr.dataset.dtype = t || ''; tr.dataset.dval = t ? v : '';
            discCell(tr); schedule();
        }
        if (ddlg) {
            body.addEventListener('click', (e) => { const b = e.target.closest('[data-ldisc]'); if (b) lineDisc(b.closest('tr')); });
            ddlg.addEventListener('change', (e) => { if (e.target.name === 'dd_type') { $('moDdErr').textContent = ''; ddDraw(); } });
            $('moDdVal').addEventListener('input', () => { $('moDdErr').textContent = ''; ddDraw(); });
            $('moDdChips').addEventListener('click', (e) => { const c = e.target.closest('[data-chip]'); if (c) { $('moDdVal').value = c.dataset.chip; ddDraw(); } });
            const ok = () => {
                const t = ddType(), v = ddNum(), b = lineBase(dTr);
                const er = !(v > 0) ? __('اكتب قيمة الخصم') : t === 'pct' && v > 100 ? __('النسبة لا تتجاوز 100%') : t === 'amt' && v > b + 0.004 ? __('الخصم أكبر من قيمة السطر') : '';
                if (er) { $('moDdErr').textContent = er; return; }
                ddlg.close(); setDisc(dTr, t, v);
            };
            $('moDdOk').onclick = ok;
            $('moDdVal').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); ok(); } });
            $('moDdClear').onclick = () => { ddlg.close(); setDisc(dTr, null); };
            ddlg.querySelector('[data-dd-close]').onclick = () => ddlg.close();
        }

        // ── البحث: قائمة تحت الخانة، والرمز أو الباركود المطابق يضاف مباشرة، و«3*1002» كمية 3 ──
        const scan = $('moScan'), hits = $('moHits');
        let found = [], hi = 0;
        const hay = (p) => p._h ??= norm([p.name, p.sku, p.barcode].filter(Boolean).join(' '));
        function search() {
            const raw = scan.value.trim(), q = norm(raw.replace(/^\d+(\.\d+)?\*/, ''));
            if (!q) return closeHits();
            const words = q.split(/\s+/);
            found = M.products.filter((p) => words.every((w) => hay(p).includes(w))).slice(0, 30);
            hi = 0;
            hits.innerHTML = found.length ? found.map((p, i) => `<button type="button" role="option" data-i="${i}" aria-selected="${i === hi}" class="flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-start aria-selected:bg-slate-100 dark:aria-selected:bg-slate-800"><span class="min-w-0"><span class="block truncate font-medium">${esc(p.name)}</span><span class="text-xs text-slate-500">${[p.sku && '#' + esc(p.sku), esc(p.unit)].filter(Boolean).join(' · ')}</span></span><span class="shrink-0 tabular-nums">${money(p.price)}</span></button>`).join('')
                : `<p class="px-3 py-4 text-center text-sm text-slate-500">${esc(__('لا يوجد صنف بهذا الاسم أو الرمز.'))}</p>`;
            hits.classList.remove('hidden'); scan.setAttribute('aria-expanded', 'true');
        }
        function closeHits() { hits.classList.add('hidden'); hits.innerHTML = ''; found = []; scan.setAttribute('aria-expanded', 'false'); }
        function choose(p) {
            const m = scan.value.trim().match(/^(\d+(?:\.\d+)?)\*/);
            pick(p, m ? +m[1] : 1); scan.value = ''; closeHits(); scan.focus();
        }
        scan.addEventListener('input', search);
        scan.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { if (!found.length) return; e.preventDefault(); hi = (hi + (e.key === 'ArrowDown' ? 1 : found.length - 1)) % found.length; hits.querySelectorAll('[role=option]').forEach((b, j) => { b.setAttribute('aria-selected', j === hi); if (j === hi) b.scrollIntoView({ block: 'nearest' }); }); }
            else if (e.key === 'Enter') {
                e.preventDefault();
                const code = norm(scan.value.trim().replace(/^\d+(\.\d+)?\*/, ''));
                const exact = M.products.find((p) => norm(p.barcode) === code || norm(p.sku) === code);
                if (exact) choose(exact); else if (found[hi]) choose(found[hi]);
            } else if (e.key === 'Escape') closeHits();
            else if ((e.key === '+' || e.key === '-') && !scan.value && last) { e.preventDefault(); last.querySelector(`[data-step="${e.key === '+' ? 1 : -1}"]`).click(); }
        });
        hits.addEventListener('click', (e) => { const b = e.target.closest('[data-i]'); if (b) choose(found[+b.dataset.i]); });
        document.addEventListener('click', (e) => { if (!e.target.closest('#moHits') && e.target !== scan) closeHits(); });

        // ── الأكثر استخدامًا ──
        function favs() {
            const ids = M.favorites?.[store().id] || [], list = ids.map((id) => M.products.find((p) => p.id === id)).filter(Boolean);
            $('moFavBox').classList.toggle('hidden', !list.length);
            $('moFav').innerHTML = list.map((p, i) => `<button type="button" data-fav="${p.id}" class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-slate-200 px-3 py-1 text-sm hover:border-slate-400 dark:border-slate-700 dark:hover:border-slate-500" title="Shift+F${i + 1}"><span class="max-w-40 truncate">${esc(p.name)}</span><kbd class="kbd max-lg:hidden">⇧F${i + 1}</kbd></button>`).join('');
        }
        $('moFav').addEventListener('click', (e) => { const b = e.target.closest('[data-fav]'); if (b) pick(M.products.find((p) => p.id === +b.dataset.fav)); });

        // ── طرق الدفع المفعّلة (TAS-4033) بترتيب نقطة البيع: نقد، وشبكة بجهاز فرع المتجر، وتحويل بنكي، ومحفظة إلكترونية، وزر لكل مزود
        //    «اشترِ الآن وادفع لاحقًا» (تحويل إلى حسابه برقم الطلب)، ثم «رابط دفع» بطرق LFEEN Pay المفعّلة، ثم «عند التسليم». لا يظهر غير المتاح ──
        const ACC = (t) => (M.accounts || []).filter((a) => a.type === t);
        const PM_ICONS = { cash: '<rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9.5v5M18 9.5v5"/>',
            card: '<rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M2.5 10h19M6 15h4"/>',
            bank: '<path d="M3 10 12 4l9 6M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 20h18"/>',
            wallet: '<path d="M4 7h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a1 1 0 0 1-1-1zM4 7l11-3v3M16 13.5h.01"/>',
            bnpl: '<rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4M8 14h2M12 14h2"/>',
            link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
            later: '<path d="M3 7h11v9H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>' };
        function pmList() {
            const s = store();
            return [
                { k: 'cash', m: 'cash', n: __('نقد'), i: 'cash' },
                ...(M.terminals.some((t) => t.branch_id == s.branch_id) ? [{ k: 'card', m: 'card', n: __('شبكة'), i: 'card' }] : []),
                ...(ACC('bank').length ? [{ k: 'bank', m: 'transfer', n: __('تحويل بنكي'), i: 'bank', accs: ACC('bank'), ref: __('رقم التحويل') }] : []),
                ...(ACC('wallet').length ? [{ k: 'wallet', m: 'transfer', n: __('محفظة إلكترونية'), i: 'wallet', accs: ACC('wallet'), ref: __('رقم العملية') }] : []),
                ...(M.bnpl ? ACC('bnpl').map((a) => ({ k: 'bnpl' + a.id, m: 'transfer', n: a.name, i: 'bnpl', accs: [a], ref: __('رقم الطلب') })) : []),
                ...(s.link ? [{ k: 'link', n: __('رابط دفع'), i: 'link', sub: (s.linkLabels || []).join(' · ') }] : []),
                { k: 'later', n: __('عند التسليم'), i: 'later' },
            ];
        }
        // مفتاح الزر من دفعة محفوظة (العودة بخطأ من الخادم): التحويل يتبع نوع حسابه
        const keyOf = (v) => { if (v.method !== 'transfer') return v.method || 'cash'; const a = (M.accounts || []).find((x) => x.id == v.financial_account_id); return !a ? 'bank' : a.type === 'bnpl' ? 'bnpl' + a.id : a.type; };
        let pmStore = null, pmSel = OLD.payment === 'now' ? keyOf(OLD.payments[0] || {}) : (OLD.payment || 'later');
        function renderPm() {
            const list = pmList();
            if (!list.some((x) => x.k === pmSel)) pmSel = 'later';
            $('moPm').innerHTML = list.map((x) => `<label class="flex min-w-0 cursor-pointer flex-col items-center gap-1 rounded-xl border border-slate-200 px-1 py-2.5 text-center text-sm font-semibold transition hover:border-slate-400 has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-slate-400 dark:border-slate-700 dark:hover:border-slate-500 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900" data-pm="${esc(x.k)}"${x.sub ? ` title="${esc(x.sub)}"` : ''}>
                <input type="radio" name="pay_method" value="${esc(x.k)}" class="sr-only" ${x.k === pmSel ? 'checked' : ''}>
                <svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">${PM_ICONS[x.i]}</svg>
                <span class="w-full break-words leading-tight">${esc(x.n)}</span>${x.sub ? `<span class="line-clamp-2 w-full text-[11px] font-normal leading-tight opacity-70">${esc(x.sub)}</span>` : ''}</label>`).join('');
        }

        // ── الدفع الآن: طريقة أو أكثر من المفعّل، والتحويل والمحفظة والتقسيط برقم العملية ──
        function addPay(v = {}) {
            const list = pmList().filter((x) => x.m), terms = M.terminals.filter((t) => t.branch_id == store().branch_id), row = document.createElement('div');
            row.className = 'grid grid-cols-[1fr_7rem_auto] gap-2 rounded-xl border border-slate-200 p-2 dark:border-slate-700';
            row.innerHTML = `<span class="self-center text-sm text-slate-500" data-mlabel hidden>${esc(__('المبلغ المقبوض'))}</span><select class="input !py-1" data-k aria-label="${esc(__('طريقة الدفع'))}">${list.map((x) => `<option value="${esc(x.k)}">${esc(x.n)}</option>`).join('')}</select>
                <input class="input !py-1" type="number" min="0.01" step="0.01" inputmode="decimal" dir="ltr" data-p="amount" aria-label="${esc(__('المبلغ'))}" required>
                <button type="button" class="px-1 text-slate-400 hover:text-rose-600" data-pdel aria-label="${esc(__('حذف'))}">✕</button>
                <input type="hidden" data-p="method">
                <select class="input col-span-3 !py-1" data-p="payment_terminal_id" aria-label="${esc(__('جهاز الشبكة'))}" hidden>${terms.map((t) => `<option value="${t.id}">${esc(t.name)}</option>`).join('')}</select>
                <div class="col-span-3 grid grid-cols-2 gap-2" data-transfer hidden><select class="input !py-1" data-p="financial_account_id" aria-label="${esc(__('الحساب'))}"></select>
                <input class="input !py-1" maxlength="60" dir="ltr" data-p="reference"></div>`;
            const p = (k) => row.querySelector(`[data-p="${k}"]`), k = row.querySelector('[data-k]');
            const sync = () => {
                const x = list.find((y) => y.k === k.value) || list[0], acc = p('financial_account_id'), keep = acc.value || v.financial_account_id;
                p('method').value = x.m;
                p('payment_terminal_id').hidden = x.m !== 'card';
                row.querySelector('[data-transfer]').hidden = x.m !== 'transfer';
                acc.innerHTML = (x.accs || []).map((a) => `<option value="${a.id}">${esc(a.name)}</option>`).join('');
                if ((x.accs || []).some((a) => a.id == keep)) acc.value = keep;
                // حساب واحد (مزود التقسيط، أو بنك وحيد) لا يحتاج قائمة: يبقى مرسلًا ويُخفى بالتنسيق، ويأخذ رقم العملية العرض كله
                acc.classList.toggle('hidden', (x.accs || []).length < 2); p('reference').classList.toggle('col-span-2', (x.accs || []).length < 2);
                p('reference').placeholder = x.ref || ''; p('reference').setAttribute('aria-label', x.ref || ''); p('reference').required = x.m === 'transfer';
                renumberPays();
            };
            k.value = list.some((x) => x.k === (v.k ?? keyOf(v))) ? (v.k ?? keyOf(v)) : 'cash';
            p('amount').value = v.amount ?? '';
            if (v.reference) p('reference').value = v.reference;
            if (v.payment_terminal_id) p('payment_terminal_id').value = v.payment_terminal_id;
            k.onchange = sync;
            p('amount').oninput = due;
            row.querySelector('[data-pdel]').onclick = () => { row.remove(); renumberPays(); due(); };
            $('moPays').append(row);
            sync();
        }
        function renumberPays() {
            // دفعة واحدة: طريقتها هي الزر المختار فتُخفى قائمتها، وتظهر عند التقسيم
            const rows = [...$('moPays').children], one = rows.length === 1;
            rows.forEach((row) => { row.querySelector('[data-k]').classList.toggle('hidden', one); row.querySelector('[data-mlabel]').hidden = !one; row.querySelector('[data-pdel]').classList.toggle('invisible', one); });
            rows.forEach((row, i) => row.querySelectorAll('[data-p]').forEach((el) => { el.name = el.hidden || el.closest('[hidden]') ? '' : `payments[${i}][${el.dataset.p}]`; }));
        }
        function due() {
            const paid = [...$('moPays').querySelectorAll('[data-p="amount"]')].reduce((a, el) => a + (+el.value || 0), 0);
            $('moDue').textContent = money(Math.max(0, total - paid));
        }

        // ── عنوان التوصيل: عناوين العميل المسجل، أو عنوان جديد (يُحفظ مع الطلب للعميل الجديد) ──
        const addr = { list: [], sel: OLD.address_id || null, fresh: OLD.new_address || null };
        async function loadAddrs() {
            const pid = $('moParty').value;
            addr.list = [];
            if (pid) {
                try { const r = await fetch(M.addresses.replace('__P__', pid), { headers: { Accept: 'application/json' } }); addr.list = (await r.json()).addresses || []; } catch {}
                if (!addr.list.some((a) => a.id === addr.sel)) { addr.sel = addr.fresh ? 'new' : (addr.list.find((a) => a.default) || addr.list[0])?.id || null; if (addr.sel) wantShip ||= !ship.picked; }
            } else if (addr.sel !== 'new') addr.sel = addr.fresh ? 'new' : null;
            renderAddrs(); schedule();
        }
        const freshLine = (a) => [a.city, a.district, a.street, a.building && __('مبنى') + ' ' + a.building, a.short_address, a.details].filter(Boolean).join('، ');
        const PIN_SVG = '<svg class="mt-0.5 size-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.2 7 13 7 13s7-7.8 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/></svg>';
        const addrRows = () => [...addr.list.map((a) => ({ id: a.id, label: a.label, line: a.line, pin: a.pin, def: a.default })), ...(addr.fresh ? [{ id: 'new', label: addr.fresh.label, line: freshLine(addr.fresh), pin: !!addr.fresh.lat, isNew: true }] : [])];
        const addrCard = (a, on, tag = 'button') => `<${tag} ${tag === 'button' ? `type="button" role="radio" aria-checked="${on}" data-addr="${esc(a.id)}"` : ''} class="flex w-full items-start gap-2.5 rounded-xl border px-3 py-2.5 text-start text-sm ${on ? 'border-slate-900 ring-1 ring-slate-900 dark:border-white dark:ring-white' : 'border-slate-200 hover:border-slate-400 dark:border-slate-700 dark:hover:border-slate-500'}">${PIN_SVG}
            <span class="min-w-0 flex-1"><b class="block">${esc(a.label)}${a.isNew ? ` <span class="badge !py-0 text-[11px]">${esc(__('جديد'))}</span>` : ''}${a.def ? ` <span class="badge !py-0 text-[11px]">${esc(__('الافتراضي'))}</span>` : ''}</b><span class="block text-xs text-slate-500">${esc(a.line || __('الموقع المحدد على الخريطة'))}</span>${a.pin ? '' : `<span class="text-[11px] text-amber-700 dark:text-amber-400">${esc(__('بلا موقع على الخريطة'))}</span>`}</span></${tag}>`;
        // اللوحة الجانبية: العنوان المختار و«تغيير»، أو زر الإضافة. الاختيار والإضافة في نافذة العنوان
        function renderAddrs() {
            const rows = addrRows();
            if (addr.sel === null && rows.length) addr.sel = rows[0].id;
            const cur = rows.find((a) => a.id === addr.sel);
            $('moAddrs').innerHTML = cur ? `<button type="button" class="block w-full" data-addr-open aria-label="${esc(__('تغيير عنوان التوصيل'))}">${addrCard(cur, true, 'span')}</button>`
                : `<button type="button" class="w-full rounded-xl border-2 border-dashed border-slate-300 p-4 text-sm font-medium text-slate-600 hover:border-slate-500 dark:border-slate-700 dark:text-slate-300" data-addr-open>${esc(__('أضف عنوان التوصيل'))}<span class="mt-0.5 block text-xs font-normal text-slate-500">${esc(__('اختر من عناوين العميل أو حدّد الموقع على الخريطة'))}</span></button>`;
            $('moAddrNew').hidden = !cur;
            // الحقول المرسلة: رقم العنوان المحفوظ، أو حقول العنوان الجديد
            const h = $('moAddrHidden');
            h.innerHTML = addr.sel && addr.sel !== 'new' ? `<input type="hidden" name="address_id" value="${esc(addr.sel)}">`
                : addr.sel === 'new' && addr.fresh ? Object.entries(addr.fresh).filter(([, v]) => v !== null && v !== '').map(([k, v]) => `<input type="hidden" name="new_address[${esc(k)}]" value="${esc(v)}">`).join('') : '';
        }

        // ── نافذة العنوان: العناوين المحفوظة، و«إضافة عنوان جديد» بالخريطة والبحث ──
        const adlg = $('moAddrDlg'), aform = adlg.querySelector('form'), aq = (s) => adlg.querySelector(s), ael = (n) => aform.elements[n];
        const A_FIELDS = ['short_address', 'region', 'city', 'district', 'street', 'building', 'additional_number', 'postal_code', 'details'];
        const OTHER = __('أخرى');
        let other = false, pinSeq = 0;
        const aStatus = (t) => { const s = aq('[data-ma-status]'); s.textContent = t || ''; s.classList.toggle('hidden', !t); };
        const aErr = (t) => { $('maErr').textContent = t || ''; $('maErr').classList.toggle('hidden', !t); };
        const chips = () => {
            adlg.querySelectorAll('[data-ma-chip]').forEach((c) => c.setAttribute('aria-pressed', String(c.dataset.maChip === OTHER ? other : !other && c.dataset.maChip === ael('label').value.trim())));
            ael('label').hidden = !other;
        };
        function view(v) {
            adlg.querySelectorAll('[data-ma-view]').forEach((el) => { el.hidden = el.dataset.maView !== v; });
            const rows = addrRows(), name = $('moParty').value ? $('moParty').selectedOptions?.[0]?.text?.trim() || '' : '';
            aq('#maTitle').textContent = v === 'add' ? __('إضافة عنوان جديد') : __('عنوان التوصيل');
            aq('[data-ma-sub]').textContent = v === 'add' ? __('حدّد الموقع على الخريطة، والعنوان الوطني يُعبّأ تلقائيًا') : name;
            aq('[data-ma-back]').hidden = v !== 'add' || !rows.length;
            if (v === 'list') aq('[data-ma-list]').innerHTML = rows.map((a) => addrCard(a, a.id === addr.sel)).join('');
        }
        function openAddr(add = false) {
            add ||= !addrRows().length;
            if (add) {
                aform.reset(); aErr(''); aStatus('');
                aq('[data-pp-lat]').value = aq('[data-pp-lng]').value = '';
                aq('[data-ms-q]').value = '';
                other = false; ael('label').value = __('المنزل');
                chips();
            }
            view(add ? 'add' : 'list');
            if (!adlg.open) adlg.showModal();
            if (add) setTimeout(() => aq('[data-ms-q]').focus(), 50);
        }
        $('moAddrNew').onclick = () => openAddr();
        $('moAddrs').addEventListener('click', (e) => { if (e.target.closest('[data-addr-open]')) openAddr(); });
        aq('[data-ma-list]').addEventListener('click', (e) => {
            const b = e.target.closest('[data-addr]'); if (!b) return;
            addr.sel = b.dataset.addr; wantShip ||= !ship.picked; adlg.close(); renderAddrs(); schedule();
        });
        aq('[data-ma-add]').onclick = () => openAddr(true);
        aq('[data-ma-back]').onclick = () => view('list');
        adlg.querySelectorAll('[data-ma-close], [data-ma-cancel]').forEach((b) => b.addEventListener('click', () => adlg.close()));
        adlg.querySelectorAll('[data-ma-chip]').forEach((c) => c.addEventListener('click', () => {
            other = c.dataset.maChip === OTHER; ael('label').value = other ? '' : c.dataset.maChip; chips();
            if (other) ael('label').focus();
        }));
        // موقع جديد على الخريطة = عنوان وطني جديد: ما يخص المبنى يُستبدل أو يُفرَّغ، والمدينة والمنطقة تبقيان إن لم تُعرفا
        aq('[data-pp-lat]').addEventListener('change', async () => {
            const lat = +aq('[data-pp-lat]').value, lng = +aq('[data-pp-lng]').value, my = ++pinSeq;
            if (!lat || !window.reverseAddress) return;
            aStatus(__('جارٍ قراءة العنوان…'));
            const v = await window.reverseAddress(lat, lng);
            if (my !== pinSeq) return;
            ['short_address', 'additional_number', 'building', 'street', 'postal_code', 'district'].forEach((k) => { ael(k).value = v[k] || ''; });
            ['region', 'city'].forEach((k) => { if (v[k]) ael(k).value = v[k]; });
            aStatus(v.city || v.district ? __('عُبّئ العنوان من الخريطة — راجعه وعدّل ما يلزم.') : __('حُدّد الموقع — اكتب بقية العنوان في الحقول.'));
        });
        aform.addEventListener('submit', async (e) => {
            e.preventDefault(); aErr('');
            ael('short_address').value = ael('short_address').value.trim().toUpperCase();
            if (!aform.reportValidity()) return;
            const data = Object.fromEntries(A_FIELDS.map((k) => [k, ael(k).value.trim()]).filter(([, v]) => v !== ''));
            data.label = ael('label').value.trim() || __('المنزل');
            if (aq('[data-pp-lat]').value) { data.lat = aq('[data-pp-lat]').value; data.lng = aq('[data-pp-lng]').value; }
            if (!data.city && !data.district && !data.lat) return aErr(__('اكتب المدينة والحي أو حدّد الموقع على الخريطة.'));
            const pid = $('moParty').value;
            if (!pid) { addr.fresh = data; addr.sel = 'new'; wantShip ||= !ship.picked; adlg.close(); renderAddrs(); return schedule(); }
            const btn = aq('[data-ma-save]'); btn.disabled = true;
            try {
                const res = await fetch(M.addressStore.replace('__P__', pid), { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) }, body: JSON.stringify(data) });
                const out = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(Object.values(out.errors || {}).flat()[0] || out.message || __('تعذّر حفظ العنوان.'));
                addr.list = [...addr.list.filter((a) => a.id !== out.address.id), out.address]; addr.sel = out.address.id; wantShip ||= !ship.picked;
                adlg.close(); renderAddrs(); schedule(); window.toast?.(__('تمت إضافة العنوان «:label».').replace(':label', out.address.label), 'success');
            } catch (err) { aErr(err.message); }
            finally { btn.disabled = false; }
        });

        // ── طريقة التوصيل: مندوب المتجر بمنطقته، وشركات الشحن المفعّلة بأسعارها (والسعر الفعلي لمدينة العنوان في شحن لفين) ──
        const ship = { carrier: OLD.carrier_id ? String(OLD.carrier_id) : null, courier: OLD.courier_id || null, data: null, picked: !!(OLD.carrier_id || OLD.courier_id) };
        const logo = (name, src) => `<span class="group relative grid h-9 w-[5.4rem] shrink-0 place-items-center overflow-hidden rounded-lg bg-slate-100 px-1 text-center text-[11px] font-extrabold leading-tight has-[img]:bg-transparent dark:bg-slate-800 dark:has-[img]:bg-transparent" dir="auto"><span class="group-has-[img]:invisible" aria-hidden="true">${esc([...name].slice(0, 2).join(''))}</span>${src ? `<img src="${esc(src)}" alt="" class="absolute inset-0 h-full w-full object-contain" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">` : ''}</span>`;
        const price = (fee, base) => fee > 0 ? `<span class="whitespace-nowrap"><span class="tabular-nums">${money(fee)}</span> ${CURH}</span>` : `${base > 0 ? `<s class="me-1 text-xs font-normal text-slate-400">${money(base)}</s>` : ''}<span class="rounded-md bg-emerald-600 px-2 py-0.5 text-xs text-white">${esc(__('مجاني'))}</span>`;
        const opt = (on, key, inner, off = false) => `<button type="button" role="radio" aria-checked="${on}" ${off ? 'disabled' : ''} data-ship="${esc(key)}" class="flex w-full items-center gap-3 rounded-xl border p-3 text-start text-sm disabled:cursor-not-allowed disabled:opacity-50 ${on ? 'border-slate-900 ring-1 ring-slate-900 dark:border-white dark:ring-white' : 'border-slate-200 hover:border-slate-400 dark:border-slate-700 dark:hover:border-slate-500'}">${inner}</button>`;
        function renderShip() {
            const d = ship.data, s = store();
            if (!d) { $('moShip').innerHTML = ''; return shipSum(); }
            const keys = [];
            if (d.own) keys.push({ key: '', html: (on) => opt(on, '', `<span class="grid h-9 w-[5.4rem] shrink-0 place-items-center rounded-lg bg-slate-100 dark:bg-slate-800"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="6" cy="17" r="2"/><circle cx="18" cy="17" r="2"/><path stroke-linecap="round" stroke-linejoin="round" d="M8 17h8M4 17V7h9v10M13 10h4l3 4v3"/></svg></span><span class="min-w-0 flex-1"><b class="block">${esc(__('مندوب المتجر'))}</b><span class="text-xs text-slate-500">${esc(s.zones.length ? __('حسب منطقة التوصيل') : __('توصيل مباشر من المتجر'))}</span></span>`) });
            d.carriers.forEach((c) => {
                if (c.live) {
                    const q = d.couriers[c.id];
                    if (!q?.options?.length) { keys.push({ msg: `<p class="rounded-xl border border-dashed border-slate-300 p-3 text-sm text-slate-500 dark:border-slate-700">${esc(q?.error || __('اختر عنوانًا فيه المدينة لعرض شركات الشحن وأسعارها.'))}</p>` }); return; }
                    q.options.forEach((o) => keys.push({ key: c.id + '|' + o.id, html: (on) => opt(on, c.id + '|' + o.id, `${logo(o.name, o.logo)}<span class="min-w-0 flex-1"><b class="block">${esc(o.name)}</b><span class="text-xs text-slate-500">${esc(o.eta ? __('التوصيل خلال :eta').replace(':eta', o.eta) : __('شحن إلى العنوان'))}</span></span><span class="shrink-0 font-semibold tabular-nums">${price(o.fee, 0)}</span>`) }));
                    return;
                }
                keys.push({ key: String(c.id), off: !c.covers, html: (on) => opt(on, String(c.id), `${logo(c.name, c.logo)}<span class="min-w-0 flex-1"><b class="block">${esc(c.name)}</b><span class="text-xs text-slate-500">${esc(!c.covers ? __('لا تصل إلى «:city»').replace(':city', d.city) : c.eta ? __('التوصيل خلال :eta').replace(':eta', c.eta) : __('شحن إلى العنوان'))}</span></span><span class="shrink-0 font-semibold tabular-nums">${price(c.fee, c.base)}</span>`, !c.covers) });
            });
            const cur = ship.carrier === null ? null : ship.carrier + (ship.courier ? '|' + ship.courier : '');
            const pickable = keys.filter((k) => 'key' in k && !k.off);
            if (!pickable.some((k) => k.key === cur)) { const k = pickable[0]; [ship.carrier, ship.courier] = k ? [k.key.split('|')[0], k.key.split('|')[1] || null] : [null, null]; }
            const sel = ship.carrier === null ? null : ship.carrier + (ship.courier ? '|' + ship.courier : '');
            $('moShip').innerHTML = keys.length ? keys.map((k) => k.msg || k.html(k.key === sel)).join('') : `<p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950/40 dark:text-amber-300">${esc(__('لا توجد طريقة توصيل مفعّلة في هذا المتجر.'))}</p>`;
            $('moCarrier').value = ship.carrier || ''; $('moCourier').value = ship.courier || '';
            $('moOwn').hidden = ship.carrier !== '';
            [$('moFee'), $('moZone')].forEach((el) => el.disabled = ship.carrier !== '');
            shipSum();
        }
        // اللوحة الجانبية (TAS-4033): الطريقة المختارة بسعرها و«تغيير»، والاختيار في نافذة التوصيل
        const sdlg = $('moShipDlg');
        let wantShip = false, lastFee = 0;
        function shipSum() {
            const b = $('moShip').querySelector('[aria-checked=true]');
            $('moShipChange').hidden = !b;
            if (!addr.sel) { $('moShipSum').innerHTML = `<p class="rounded-xl border border-dashed border-slate-300 p-3 text-xs text-slate-500 dark:border-slate-700">${esc(__('اختر عنوان التوصيل لعرض شركات التوصيل وأسعارها.'))}</p>`; return; }
            const own = ship.carrier === '' && b ? `<span class="shrink-0 font-semibold tabular-nums">${price(lastFee, 0)}</span>` : '';
            $('moShipSum').innerHTML = b ? `<button type="button" class="flex w-full items-center gap-3 rounded-xl border border-slate-900 p-3 text-start text-sm ring-1 ring-slate-900 dark:border-white dark:ring-white" data-ship-open aria-label="${esc(__('تغيير طريقة التوصيل'))}">${b.innerHTML}${own}</button>`
                : `<button type="button" class="w-full rounded-xl border-2 border-dashed border-slate-300 p-3 text-sm font-medium text-slate-600 hover:border-slate-500 dark:border-slate-700 dark:text-slate-300" data-ship-open>${esc(__('اختر طريقة التوصيل'))}</button>`;
        }
        function openShip() {
            const cur = addrRows().find((a) => a.id === addr.sel);
            sdlg.querySelector('[data-ship-addr]').textContent = cur ? [cur.label, cur.line].filter(Boolean).join(' — ') : '';
            if (!sdlg.open) sdlg.showModal();
            setTimeout(() => ($('moShip').querySelector('[aria-checked=true]') || $('moShip').querySelector('[data-ship]:not(:disabled)'))?.focus(), 30);
        }
        $('moShipChange').onclick = openShip;
        $('moShipSum').addEventListener('click', (e) => { if (e.target.closest('[data-ship-open]')) openShip(); });
        sdlg.querySelectorAll('[data-ship-close]').forEach((b) => b.addEventListener('click', () => sdlg.close()));
        sdlg.querySelector('[data-ship-addrchange]').onclick = () => { sdlg.close(); wantShip = true; openAddr(); };
        $('moShip').addEventListener('click', (e) => {
            const b = e.target.closest('[data-ship]'); if (!b || b.disabled) return;
            [ship.carrier, ship.courier] = [b.dataset.ship.split('|')[0], b.dataset.ship.split('|')[1] || null];
            ship.picked = true;
            renderShip(); schedule();
            // شركة الشحن تكفي باختيارها، ومندوب المتجر يبقي النافذة لمنطقته ورسومه
            if (ship.carrier !== '') setTimeout(() => sdlg.close(), 150);
        });

        // ── فرع الاستلام: فروع مصدر المخزون والمتوفر فيها من أصناف الطلب ──
        let branchSel = OLD.pickup_branch_id ? +OLD.pickup_branch_id : null;
        function renderBranches(list) {
            $('moPickup').hidden = ful() !== 'pickup' || list.length < 2;
            if (!list.some((b) => b.id === branchSel)) branchSel = (list.find((b) => b.store) || list[0])?.id ?? null;
            const lines = [...body.children].map((tr) => [+tr.querySelector('[data-f="product_id"]').value, +tr.querySelector('[data-f="quantity"]').value || 0]);
            const short = (b) => lines.some(([id, q]) => b.qty[id] !== undefined && b.qty[id] < q);
            $('moBranches').innerHTML = list.map((b) => { const on = b.id === branchSel, low = short(b); return `<label class="flex cursor-pointer items-center gap-3 rounded-xl border px-3 py-2 text-sm ${on ? 'border-slate-900 ring-1 ring-slate-900 dark:border-white dark:ring-white' : 'border-slate-200 dark:border-slate-700'}"><input type="radio" name="pickup_branch_id" value="${b.id}" class="sr-only" ${on ? 'checked' : ''}><span class="min-w-0 flex-1"><b class="block">${esc(b.name)}</b>${b.address ? `<span class="block truncate text-xs text-slate-500">${esc(b.address)}</span>` : ''}</span><span class="shrink-0 text-xs ${low ? 'text-amber-700 dark:text-amber-400' : 'text-emerald-700 dark:text-emerald-400'}">${esc(low ? __('المتوفر لا يكفي') : __('متوفر'))}</span></label>`; }).join('');
            $('moSplitBox').classList.toggle('hidden', !list.some(short)); $('moSplitBox').classList.toggle('flex', list.some(short));
        }
        $('moBranches').addEventListener('change', (e) => { branchSel = +e.target.value; schedule(); });

        // ── المزامنة ──
        function sync() {
            const s = store();
            form.querySelector('[data-mo-ful="pickup"]').hidden = !s.pickup && s.delivery;
            form.querySelector('[data-mo-ful="delivery"]').hidden = !s.delivery;
            if (ful() === 'delivery' && !s.delivery) form.querySelector('[name=fulfilment][value=pickup]').checked = true;
            $('moDelivery').hidden = ful() !== 'delivery';
            if (ful() !== 'pickup') $('moPickup').hidden = true;
            form.querySelectorAll('#moDelivery input, #moDelivery select').forEach((el) => { if (!['moFee', 'moZone'].includes(el.id)) el.disabled = ful() !== 'delivery'; });
            form.querySelectorAll('#moPickup input').forEach((el) => el.disabled = ful() !== 'pickup');
            $('moZoneBox').hidden = !s.zones.length;
            const zv = $('moZone').value || OLD.zone_id;
            $('moZone').innerHTML = `<option value="">${esc(__('اختر المنطقة'))}</option>` + s.zones.map((z) => `<option value="${z.id}">${esc(z.name)} — ${z.fee ? money(z.fee) + ' ' + esc(CUR) : esc(__('مجاني'))}</option>`).join('');
            $('moZone').value = zv || '';
            // أزرار الدفع المفعّلة لفرع المتجر، تُرسم عند تغيّر المتجر. والمختار إن لم يعد متاحًا يرجع إلى «عند التسليم»
            pmSel = form.querySelector('[name=pay_method]:checked')?.value || pmSel;
            if (pmStore !== s.id) { if (pmStore !== null) $('moPays').innerHTML = ''; pmStore = s.id; renderPm(); }
            $('moPayment').value = pay();
            form.querySelector('[data-mo-now]').hidden = pay() !== 'now';
            form.querySelector('[data-mo-linkhint]').hidden = pay() !== 'link';
            form.querySelector('[data-mo-laterhint]').hidden = pay() !== 'later';
            form.querySelector('[data-mo-golabel]').textContent = { now: __('تأكيد الدفع وإنشاء الطلب'), link: __('إنشاء الطلب ورابط الدفع'), later: __('إنشاء الطلب') }[pay()];
            if (pay() === 'now') {
                // زر الطريقة يضبط الدفعة الأولى بالمبلغ كاملًا، و«+ إضافة طريقة دفع أخرى» يقسّمه
                const first = $('moPays').firstElementChild;
                if (!first) addPay({ k: pm(), amount: total ? total.toFixed(2) : '' });
                else if (first.querySelector('[data-k]').value !== pm()) { const sel = first.querySelector('[data-k]'); sel.value = pm(); sel.onchange(); }
                due();
            }
            $('moPays').querySelectorAll('input,select').forEach((el) => el.disabled = pay() !== 'now');
            favs();
        }

        // ── المعاينة من الخادم بتسعير الطلب نفسه (العروض، وقائمة العميل، وخصم الطلب، والتوصيل وشركاته) ──
        let timer, seq = 0;
        function schedule() { clearTimeout(timer); timer = setTimeout(preview, 250); }
        async function preview() {
            const n = ++seq, err = $('moErr');
            discSync();
            const items = [...body.children].map((tr) => Object.fromEntries([...tr.querySelectorAll('[data-f]')].map((el) => [el.dataset.f, el.disabled ? '' : el.value])));
            const payload = { online_store_id: $('moStore').value, party_id: $('moParty').value || null, items, order_discount: $('moOdisc')?.value || null, fulfilment: ful(), payment: pay(),
                delivery_fee: ship.carrier === '' ? $('moFee').value || null : null, zone_id: ship.carrier === '' ? $('moZone').value || null : null, carrier_id: ship.carrier || null, courier_id: ship.courier,
                address_id: addr.sel && addr.sel !== 'new' ? addr.sel : null, new_address: addr.sel === 'new' ? addr.fresh : null, pickup_branch_id: branchSel };
            const res = await fetch(@js(route('online-orders.manual.preview', [], false)), { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) }, body: JSON.stringify(payload) }).catch(() => null);
            if (n !== seq || !res) return;
            const data = await res.json().catch(() => ({}));
            err.classList.toggle('hidden', res.ok);
            if (!res.ok) { err.textContent = data.error || data.message || __('تحقق من الأسطر.'); return; }
            [...body.children].forEach((tr, i) => {
                const l = data.lines[i];
                tr.querySelector('[data-total]').textContent = l ? money(l.line_total) : '—';
                tr.querySelector('[data-promo]').textContent = l?.promotion_name ? `${__('عرض:')} ${l.promotion_name}` : '';
                const p = tr.querySelector('[data-f="price"]'), lp = tr.querySelector('[data-list]');
                if (p && l) p.placeholder = money(l.list_price);
                if (lp && l) lp.textContent = money(l.list_price);
                if (l) tr.dataset.lp = l.list_price;
            });
            const t = data.totals;
            $('moBase').textContent = money(t.subtotal); $('moDisc').textContent = money(t.discount);
            $('moBaseRow').classList.toggle('hidden', !(t.discount > 0)); $('moBaseRow').classList.toggle('flex', t.discount > 0);
            $('moDiscRow').classList.toggle('hidden', !(t.discount > 0)); $('moDiscRow').classList.toggle('flex', t.discount > 0);
            $('moFeeT').textContent = money(t.fee);
            $('moFeeRow').classList.toggle('hidden', ful() !== 'delivery'); $('moFeeRow').classList.toggle('flex', ful() === 'delivery');
            $('moNet').textContent = money(t.net ?? t.total - t.vat); $('moVat').textContent = money(t.vat);
            form.querySelectorAll('[data-mo-vat]').forEach((el) => el.hidden = !(t.vat > 0));
            $('moTotal').textContent = $('moTotalM').textContent = money(t.total);
            total = +t.total || 0;
            due();
            lastFee = +t.fee || 0;
            ship.data = data.delivery; if (ful() === 'delivery') renderShip();
            // بعد اختيار العنوان تُفتح نافذة شركات التوصيل إن لم يختر الموظف شركة بعد
            // تُفتح حين يكون أمام الموظف اختيار فعلي: أكثر من طريقة، أو مندوب المتجر ومناطقه بلا منطقة مختارة
            if (wantShip && ful() === 'delivery' && ship.data && !document.querySelector('dialog[open]')) {
                wantShip = false;
                if ($('moShip').querySelectorAll('[data-ship]:not(:disabled)').length > 1 || (ship.carrier === '' && store().zones.length && !$('moZone').value)) openShip();
            }
            // النسبة تتبع سعر القائمة الذي وصل الآن من الخادم
            if (discSync()) schedule();
            renderBranches(data.pickup || []);
        }

        // ── الأحداث واختصارات لوحة المفاتيح ──
        form.addEventListener('input', (e) => { if (e.target.closest('#moLines') || ['moOdisc', 'moFee'].includes(e.target.id)) schedule(); });
        form.addEventListener('change', (e) => {
            if (e.target.name === 'fulfilment' || e.target.name === 'pay_method' || e.target.id === 'moStore') { sync(); schedule(); }
            else if (e.target.id === 'moParty') { sync(); loadAddrs(); }
            else if (e.target.closest('#moLines') || e.target.id === 'moZone') schedule();
        });
        form.querySelector('[data-mo-addpay]').onclick = () => { addPay(); due(); };
        const reveal = (btn, box, input) => { $(btn)?.addEventListener('click', () => { $(box).hidden = false; $(btn).hidden = true; $(input).focus(); }); if ($(input)?.value) { $(box).hidden = false; $(btn).hidden = true; } };
        reveal('moDiscBtn', 'moDiscBox', 'moOdisc'); reveal('moNoteBtn', 'moNoteBox', 'moNotes');
        const clear = () => { body.innerHTML = ''; renumber(); schedule(); scan.focus(); };
        form.querySelector('[data-mo-clear]').onclick = () => { if (!body.children.length || confirm(__('مسح كل أصناف الطلب؟'))) clear(); };
        // ── نافذة الدفع: «إنشاء الطلب» يتحقق من الطلب ثم يفتحها، وزر التأكيد فيها يرسل الطلب ──
        const pdlg = $('moPayDlg');
        function openPay() {
            sync();
            const s = store(), b = $('moBranches').querySelector('input:checked')?.closest('label')?.querySelector('b')?.textContent;
            const cur = addrRows().find((a) => a.id === addr.sel), via = $('moShip').querySelector('[aria-checked=true] b')?.textContent;
            $('moPayDue').textContent = money(total);
            $('moPayParty').textContent = $('moParty').selectedOptions?.[0]?.text?.trim() || '';
            $('moPayFul').textContent = ful() === 'delivery' ? [__('توصيل'), cur && (cur.label || cur.line), via].filter(Boolean).join(' · ') : [__('استلام من الفرع'), b || s.branch].filter(Boolean).join(' · ');
            $('moPayItems').textContent = [...body.children].reduce((a, tr) => a + (+tr.querySelector('[data-f="quantity"]').value || 0), 0).toLocaleString('en-US');
            const first = $('moPays').firstElementChild;
            if (pay() === 'now' && first && $('moPays').children.length === 1) { first.querySelector('[data-p="amount"]').value = total ? total.toFixed(2) : ''; due(); }
            if (!pdlg.open) pdlg.showModal();
            setTimeout(() => (form.querySelector('[name=pay_method]:checked') || $('moPayGo')).focus(), 30);
        }
        pdlg.querySelectorAll('[data-mo-payclose]').forEach((b) => b.addEventListener('click', () => pdlg.close()));
        form.addEventListener('submit', (e) => {
            renumberPays();
            const fail = (t) => { e.preventDefault(); if (pdlg.open) pdlg.close(); $('moErr').textContent = t; $('moErr').classList.remove('hidden'); };
            if (!body.children.length) { fail(__('أضف صنفًا واحدًا على الأقل.')); return scan.focus(); }
            if (!$('moParty').value) { fail(__('اختر العميل.')); return ($('moParty-pk') || $('moParty')).click(); }
            if (ful() === 'delivery' && !addr.sel) return fail(__('اختر عنوان التوصيل أو أضف عنوانًا جديدًا.'));
            if (!pdlg.open) { e.preventDefault(); return openPay(); }
            form.querySelectorAll('[data-mo-submit], [data-mo-go]').forEach((b) => b.disabled = true);
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'F4' && pdlg.open) { e.preventDefault(); return form.requestSubmit($('moPayGo')); }
            if (document.querySelector('dialog[open]')) return;
            const fn = /^F([1-9])$/.exec(e.key);
            if (e.shiftKey && fn) { const b = $('moFav').querySelectorAll('[data-fav]')[+fn[1] - 1]; if (b) { e.preventDefault(); b.click(); } return; }
            if (e.key === 'F1') { e.preventDefault(); $('moKeys').showModal(); }
            else if (e.key === 'F2') { e.preventDefault(); scan.focus(); scan.select(); }
            else if (e.key === 'F3') { e.preventDefault(); ($('moParty-pk') || $('moParty')).click(); }
            else if (e.key === 'F4') { e.preventDefault(); form.requestSubmit(); }
            else if (e.altKey && e.code === 'KeyD' && $('moDiscBtn')) { e.preventDefault(); $('moDiscBtn').hidden ? $('moOdisc').focus() : $('moDiscBtn').click(); }
            else if (e.ctrlKey && e.key === 'Delete') { e.preventDefault(); form.querySelector('[data-mo-clear]').click(); }
        });
        addEventListener('DOMContentLoaded', () => {
            OLD.items.forEach((v) => { const p = M.products.find((x) => x.id === +v.product_id); if (p) addRow(p, v); });
            OLD.payments.forEach((v) => addPay(v));
            renumber(); sync(); loadAddrs();
            // خطأ في الدفع من الخادم: تعود النافذة مفتوحة على ما اختاره الموظف
            if (@js($errors->hasAny(['payment', 'payments', 'payments.*']))) setTimeout(() => body.children.length && openPay(), 400);
        });
    })();
</script>
</x-layouts.app>
