            {{-- سلة الفاتورة: في التجزئة بطاقة تحت البحث، وفي المطعم داخل لوحة الطلب (TAS-2968) --}}
            <div @class(['card !p-0' => ! $restaurant, 'mb-3 rounded-xl border border-slate-200 dark:border-slate-700' => $restaurant]) id="cartCard">
                <div id="cartBox" @class(['@container overflow-x-auto', 'min-h-[50vh] px-4 py-2' => ! $restaurant, 'min-h-28 px-2 py-1' => $restaurant])>
                    {{-- حسب عرض السلة نفسها (container): الضيقة سطر الصنف صفّان — الاسم كامل العرض يلتف بحرية، ثم الوحدة/السعر/الكمية/الخصم/الإجمالي
     (والسعر ينتقل تحت الاسم في الجوال)؛ والواسعة أعمدة كاملة. فلا تمرير أفقي على أي شاشة --}}
                    @if ($restaurant)
                    {{-- المطعم (TAS-2988): سطر مضغوط لكل صنف — الكمية × الاسم والسعر وقائمة ⋮، والضغط على السطر يفتح نافذة الصنف --}}
                    <div id="cart" role="list" aria-label="{{ __('أصناف الطلب') }}"></div>
                    @else
                    <table class="table @max-3xl:[&_thead]:hidden @max-3xl:[&_tbody_tr]:grid @max-3xl:[&_tbody_tr]:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_5.75rem_3.75rem_minmax(0,1fr)_1rem] @max-md:[&_tbody_tr]:grid-cols-[minmax(0,1.3fr)_5.75rem_3.5rem_minmax(0,1fr)_1rem] @max-3xl:[&_tbody_tr]:items-center @max-3xl:[&_tbody_tr]:gap-x-2 @max-3xl:[&_tbody_tr]:border-b @max-3xl:[&_tbody_tr]:border-slate-100 @max-3xl:[&_tbody_tr]:p-2 dark:@max-3xl:[&_tbody_tr]:border-slate-800 @max-3xl:[&_tbody_td]:border-0 @max-3xl:[&_tbody_td]:p-0 [&_tbody_td]:align-top [&_tbody_td]:pt-3">
                        <thead><tr><th class="w-6">#</th><th class="min-w-44">{{ __('الصنف') }}</th><th class="w-28">{{ __('الوحدة') }}</th><th class="w-20 text-end">{{ __('السعر') }}</th><th class="w-28 text-center">{{ __('الكمية') }}</th><th class="w-20">{{ __('الخصم') }}</th><th class="w-24 text-end">{{ __('الإجمالي') }}</th><th class="w-6"></th></tr></thead>
                        <tbody id="cart"></tbody>
                    </table>
                    @endif
                    @if ($restaurant)
                    {{-- المطعم (TAS-3001): حالة فارغة مضغوطة تترك المساحة للطلب والملخص --}}
                    <x-empty id="empty" icon="receipt" :filtered="false" class="!py-4 [&_.empty-state-hint]:hidden [&_.empty-state-icon]:mb-0 [&_.empty-state-icon]:size-10 [&_.empty-state-icon_svg]:size-5" hint="">{{ __('الطلب فارغ') }}</x-empty>
                    @else
                    <x-empty id="empty" icon="receipt" :filtered="false" class="!py-16" :hint="__('امسح الباركود أو ابحث عن صنف لبدء الفاتورة.')">{{ __('الفاتورة فارغة') }}<x-slot:action><span class="pos-keys-only flex flex-wrap max-md:!hidden justify-center gap-x-3 gap-y-1 text-xs text-slate-500"><span><kbd class="kbd">F2</kbd> {{ __('البحث') }}</span><span><kbd class="kbd">F4</kbd> {{ __('الدفع') }}</span></span></x-slot:action></x-empty>
                    @endif
                </div>
                @if ($freeCfg ?? null)
                {{-- الإضافة المجانية من الخامات (TAS-3965): ما أُضيف على الفاتورة كلها، والزر يفتح النافذة (Alt+A) --}}
                <div class="flex min-h-9 items-center justify-between gap-2 border-t border-slate-100 px-3 py-1.5 text-xs dark:border-slate-800">
                    <span id="freeBar" class="min-w-0 truncate text-slate-600 dark:text-slate-300"></span>
                    <button type="button" class="inline-flex shrink-0 items-center gap-1.5 font-medium text-slate-600 underline-offset-4 hover:text-slate-900 hover:underline dark:text-slate-300 dark:hover:text-white" onclick="POS.free()" title="Alt+A">{{ __('+ إضافة مجانية') }} <kbd class="kbd max-sm:hidden">Alt+A</kbd></button>
                </div>
                @endif
            </div>
