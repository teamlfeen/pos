{{-- شرح طريقة الطلب تحت الرأس وقبل البحث والأقسام (TAS-3410)، ويتمرر مع الصفحة. بلا حشو: قبل اختيار الطريقة لا يظهر فراغ بين الرأس والبحث --}}
<div class="mx-auto {{ $wrap }} px-4">
    {{-- الطريقة نفسها في الرأس (TAS-3442)، وهنا شرحها: وقتها ورسومها ومكان الاستلام وعنوان التوصيل --}}
    <section aria-label="{{ __('طريقة الطلب') }}" data-way-info>
        <p id="mWayMeta" class="my-2 text-center text-xs text-slate-500 empty:hidden"></p>
        @if (! empty($methods['point']))
            {{-- مكان الاستلام تحت الطرق متى اختار الزبون الاستلام (TAS-3234) --}}
            <button type="button" class="mx-auto my-2 hidden max-w-full items-center gap-1.5 rounded-full border border-slate-300 px-3 py-1.5 text-xs font-semibold dark:border-slate-700" data-points-open data-way-points>
                <svg class="size-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                <span class="min-w-0 truncate">{{ count($methods['points']) > 1 ? __('نقاط الاستلام (:n)', ['n' => count($methods['points'])]) : $methods['point']['name'] }} · <u>{{ __('عرض على الخريطة') }}</u></span>
            </button>
        @endif
        {{-- التوصيل: العنوان أولًا (TAS-3122)، فيعرف الزبون الرسوم والحد ونطاق التوصيل قبل أن يختار أصنافه --}}
        @if (! empty($ways['delivery']['zones']))<button type="button" id="mWhere" onclick="M.where()" class="mx-auto my-2 flex max-w-full items-center gap-2 rounded-full border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-900" hidden></button>@endif
    </section>
</div>
