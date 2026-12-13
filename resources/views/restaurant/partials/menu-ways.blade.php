{{-- بطاقات طريقة الطلب (TAS-3046) تحت الاسم والشعار مباشرة وقبل البحث والأقسام (TAS-3410)، وتتمرر مع الصفحة --}}
<div class="mx-auto {{ $wrap }} px-4 pt-4">
    {{-- يختار الزبون الطريقة بضغطة، ووقتها ورسومها تحتها --}}
    <section class="mb-1" aria-labelledby="mWaysTitle" data-menu-ways>
        <h2 id="mWaysTitle" class="sr-only">{{ __('طريقة الطلب') }}</h2>
        <div class="grid gap-2" style="grid-template-columns: repeat({{ min(count($wayList), 4) }}, minmax(0, 1fr))" role="radiogroup" aria-labelledby="mWaysTitle">
            @foreach ($wayList as $k => $w)
                <button type="button" role="radio" aria-checked="false" data-way-tab="{{ $k }}" @disabled(! $ways) class="md-card flex min-w-0 flex-col items-center justify-start gap-1 border-2 border-transparent bg-white px-1 py-2.5 text-center text-xs font-bold leading-tight disabled:cursor-default sm:text-sm dark:bg-slate-900">
                    <svg class="size-6 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $wayIcons[$k] ?? '' }}"/></svg>
                    <span class="line-clamp-2 max-w-full break-words">{{ $w['label'] }}</span>
                </button>
            @endforeach
        </div>
        <p id="mWayMeta" class="mt-2 text-center text-xs text-slate-500 empty:hidden"></p>
        @if (! empty($methods['point']))
            {{-- مكان الاستلام تحت الطرق متى اختار الزبون الاستلام (TAS-3234) --}}
            <button type="button" class="mx-auto mt-2 hidden max-w-full items-center gap-1.5 rounded-full border border-slate-300 px-3 py-1.5 text-xs font-semibold dark:border-slate-700" data-points-open data-way-points>
                <svg class="size-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                <span class="min-w-0 truncate">{{ count($methods['points']) > 1 ? __('نقاط الاستلام (:n)', ['n' => count($methods['points'])]) : $methods['point']['name'] }} · <u>{{ __('عرض على الخريطة') }}</u></span>
            </button>
        @endif
        {{-- التوصيل: العنوان أولًا (TAS-3122)، فيعرف الزبون الرسوم والحد ونطاق التوصيل قبل أن يختار أصنافه --}}
        @if (! empty($ways['delivery']['zones']))<button type="button" id="mWhere" onclick="M.where()" class="mx-auto mt-2 flex max-w-full items-center gap-2 rounded-full border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-900" hidden></button>@endif
    </section>
</div>
