{{-- الاستلام ومناطق التوصيل لمتجر واحد (TAS-2954): انتقلت من صفحة المتاجر إلى «الشحن والتوصيل» --}}
@php
    $s = $store;
    $f = fn ($v) => number_format((float) $v, 2);
    // شركات الشحن لكل منطقة (TAS-3723): شركات المتجر المفعّلة، والعودة بعد الحفظ إلى الصفحة التي فُتحت منها
    $zoneCarriers ??= $s->shippingCarriers()->where('is_active', true)->get();
    $zoneTo ??= null;
    $carrierName = fn (string $code) => optional($zoneCarriers->firstWhere('code', $code))->displayName() ?? __(\App\Shipping\Carriers::name($code));
@endphp
<section class="card scroll-mt-20" id="zones" data-zones>
    <div class="flex flex-wrap items-center gap-2">
        <h2 class="text-lg font-bold">{{ __('الاستلام والتوصيل') }}</h2>
        <span @class(['badge', 'badge-good' => $s->pickup])>{{ $s->pickup ? __('الاستلام من الفرع متاح') : __('بلا استلام من الفرع') }}</span>
        <span @class(['badge', 'badge-good' => $s->delivery])>{{ $s->delivery ? __('التوصيل متاح') : __('التوصيل غير مفعّل') }}</span>
        <a href="{{ route('online-stores.index') }}" class="btn btn-ghost ms-auto !py-1 text-sm">{{ __('تغييرها من «تعديل» المتجر') }}</a>
    </div>
    <p class="mt-2 text-sm text-slate-500">{{ $s->prep_minutes !== null ? __('مدة التجهيز :count دقيقة', ['count' => $s->prep_minutes]) : __('مدة التجهيز غير محددة') }}@if ((float) $s->min_order) · {{ __('أقل طلب') }} {{ $f($s->min_order) }}@endif @if ($s->delivery && $s->zones->isEmpty()) · {{ __('رسوم التوصيل') }} {{ (float) $s->delivery_fee ? $f($s->delivery_fee) : __('مجاني') }}@endif</p>
                @if ($s->delivery)
                    <div class="mt-4 border-t border-slate-200 pt-3 dark:border-slate-800">
                        <div class="mb-1 flex flex-wrap items-center gap-x-2 gap-y-1"><h4 class="font-semibold">{{ __('مناطق التوصيل') }}</h4><span class="text-xs text-slate-500">{{ $s->zones->isEmpty() ? __('بدون مناطق: رسوم واحدة لكل العناوين') : __('العميل يختار منطقته، والرسوم حسبها') }}</span><button type="button" class="btn btn-ghost ms-auto !py-1 text-sm" onclick="openForm('dlg-zone', {is_active: 1}, '{{ route('online-stores.zones.store', $s) }}', 'POST')">+ {{ __('منطقة') }}</button></div>
                        @if ($s->zones->isNotEmpty())
                            <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                                @foreach ($s->zones as $z)
                                    @php
                                        $zMin = $z->min_order !== null && (float) $z->min_order > (float) $s->min_order ? $f($z->min_order) : ((float) $s->min_order ? $f($s->min_order) : null);
                                        $zFree = $z->free_over !== null ? $f($z->free_over) : ($s->free_delivery_over !== null ? $f($s->free_delivery_over) : null);
                                    @endphp
                                    <li @class(['flex flex-wrap items-start gap-x-3 gap-y-1 py-2', 'opacity-50' => ! $z->is_active])>
                                        <div class="min-w-0 flex-1">
                                            <div class="font-medium">{{ $z->name }}@unless ($z->is_active) <span class="badge">{{ __('متوقفة') }}</span>@endunless</div>
                                            @if ($z->cities)<div class="mt-0.5 flex flex-wrap gap-1" data-zone-cities>@foreach ($z->cityNames() as $cn)<span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-xs dark:bg-slate-800">{{ $cn }}</span>@endforeach</div>@else<div class="text-xs text-amber-700 dark:text-amber-300">{{ __('بلا مدينة: عدّلها واختر مدنها.') }}</div>@endif
                                            @if ($z->areas)<div class="truncate text-xs text-slate-500" title="{{ $z->areas }}">{{ $z->areas }}</div>@endif
                                            <div class="mt-1 text-xs text-slate-500" data-zone-carriers>{{ __('شركات الشحن') }}: <span class="text-slate-800 dark:text-slate-100">{{ ! is_array($z->carriers) ? __('كل شركات المتجر') : ($z->carriers ? implode('، ', array_map($carrierName, $z->carriers)) : __('بلا شركات')) }}</span>@unless ($z->own_delivery) · <span>{{ __('بلا مندوب المتجر') }}</span>@endunless</div>
                                            @if ($z->own_delivery)
                                            <div class="mt-1 flex flex-wrap gap-x-3 text-xs text-slate-500">
                                                <span>{{ __('مندوب المتجر') }}: {{ __('الرسوم') }} <b class="tabular-nums text-slate-800 dark:text-slate-100">{{ (float) $z->fee ? $f($z->fee) : __('مجاني') }}</b></span>
                                                @if ($zMin)<span>{{ __('أقل طلب') }} <span class="tabular-nums">{{ $zMin }}</span></span>@endif
                                                @if ($zFree && (float) $z->fee)<span>{{ __('مجاني فوق') }} <span class="tabular-nums">{{ $zFree }}</span></span>@endif
                                                @if ($z->eta_minutes)<span>{{ __(':count دقيقة', ['count' => $z->eta_minutes]) }}</span>@endif
                                            </div>
                                            @endif
                                        </div>
                                        <div class="flex shrink-0 items-center gap-3 text-xs">
                                            <button type="button" class="underline" onclick="openForm('dlg-zone', {{ json_encode($z->only(['name', 'areas', 'eta_minutes', 'sort']) + ['cities' => $z->cities ?? [], 'carriers_mode' => ! is_array($z->carriers) ? 'all' : ($z->carriers ? 'pick' : 'none'), 'carriers' => $z->carriers ?? [], 'own_delivery' => $z->own_delivery, 'fee' => (float) $z->fee, 'min_order' => $z->min_order, 'free_over' => $z->free_over, 'is_active' => $z->is_active]) }}, '{{ route('online-stores.zones.update', [$s, $z]) }}')">{{ __('تعديل') }}</button>
                                            <form method="POST" action="{{ route('online-stores.zones.destroy', [$s, $z]) }}" onsubmit="return confirm('{{ __('حذف منطقة :name؟', ['name' => $z->name]) }}')">@csrf @method('DELETE')@if ($zoneTo)<input type="hidden" name="_to" value="{{ $zoneTo }}">@endif<button class="text-rose-600 underline">{{ __('حذف') }}</button></form>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif
</section>

    <x-form-dialog id="dlg-zone" :label="__('منطقة توصيل')" :action="'#'">
        @include('partials.city-picker', ['id' => 'z-cities', 'label' => __('المدن'), 'empty' => __('لم تُختر مدينة بعد.'), 'hint' => __('العميل الذي عنوانه في إحدى هذه المدن تُختار له المنطقة تلقائيًا.')])
        <div class="sm:col-span-2"><label class="label" for="z-areas">{{ __('الأحياء (اختياري)') }}</label><input id="z-areas" name="areas" class="input" maxlength="500" placeholder="{{ __('الملقا، الياسمين، النرجس، حطين') }}"><div class="mt-1 text-xs text-slate-500">{{ __('لتقسيم المدينة الواحدة إلى مناطق برسوم مختلفة. تظهر للعميل تحت المنطقة.') }}</div></div>
        <div class="sm:col-span-2"><label class="label" for="z-name">{{ __('اسم المنطقة (اختياري)') }}</label><input id="z-name" name="name" class="input" maxlength="120" placeholder="{{ __('يُكتب تلقائيًا من المدن، مثل: شمال الرياض') }}"></div>
        {{-- من يوصل المنطقة (TAS-3723): شركات الشحن برسوم كل شركة، و/أو مندوب المتجر برسوم المنطقة --}}
        <fieldset class="space-y-3 sm:col-span-2" data-zone-carrier-pick>
            <legend class="label">{{ __('من يوصل لهذه المنطقة؟') }}</legend>
            <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                <div class="text-sm font-semibold">{{ __('شركات الشحن') }}</div>
                <div class="mt-2 flex flex-wrap gap-4 text-sm">
                    <label class="flex items-center gap-2"><input type="radio" name="carriers_mode" value="all" checked> {{ __('كل شركات المتجر') }}</label>
                    <label class="flex items-center gap-2"><input type="radio" name="carriers_mode" value="pick"> {{ __('شركات محددة') }}</label>
                    <label class="flex items-center gap-2"><input type="radio" name="carriers_mode" value="none"> {{ __('بلا شركات') }}</label>
                </div>
                <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3" data-when="carriers_mode=pick">
                    @forelse ($zoneCarriers as $c)
                        <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-2.5 py-2 text-sm dark:border-slate-800"><input type="checkbox" name="carriers[]" value="{{ $c->code }}"> {{ $c->displayName() }}</label>
                    @empty
                        <p class="col-span-full text-xs text-slate-500">{{ __('لا توجد شركة شحن مفعّلة بعد.') }}</p>
                    @endforelse
                </div>
                <p class="mt-2 text-xs text-slate-500">{{ __('رسوم الشحن هي سعر كل شركة كما ضبطته في «شركات الشحن»، فلا رسوم للمنطقة.') }}</p>
            </div>
            <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                <label class="flex items-center gap-2 text-sm font-semibold"><input type="hidden" name="own_delivery" value="0"><input type="checkbox" name="own_delivery" value="1" checked data-on-open onchange="zoneWho(this.form)"> {{ __('مندوب المتجر') }}</label>
                <p class="mt-1 text-xs text-slate-500">{{ __('يوصل مندوبك برسوم المنطقة وشروطها أدناه.') }}</p>
            </div>
        </fieldset>
        <div data-own-only><label class="label" for="z-fee">{{ __('رسوم التوصيل') }}</label><input id="z-fee" name="fee" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('0 = مجاني') }}"></div>
        <div data-own-only><label class="label" for="z-eta">{{ __('مدة التوصيل (دقيقة)') }}</label><input id="z-eta" name="eta_minutes" type="number" min="0" max="1440" class="input" dir="ltr" placeholder="{{ __('بعد التجهيز') }}"></div>
        <div data-own-only><label class="label" for="z-min">{{ __('أقل قيمة للطلب') }}</label><input id="z-min" name="min_order" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('حد المتجر') }}"></div>
        <div data-own-only><label class="label" for="z-free">{{ __('توصيل مجاني فوق') }}</label><input id="z-free" name="free_over" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('حد المتجر') }}"></div>
        <div><label class="label" for="z-sort">{{ __('الترتيب') }}</label><input id="z-sort" name="sort" type="number" min="0" max="999" class="input" dir="ltr" placeholder="{{ __('تلقائي') }}"></div>
        <label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('التوصيل متاح لها') }}</label>
        @if ($zoneTo)<input type="hidden" name="_to" value="{{ $zoneTo }}">@endif
        <p class="text-xs text-slate-500 sm:col-span-2" data-own-only>{{ __('الحقل الفارغ يأخذ شرط المتجر العام. لا يقل أقل طلب للمنطقة عن حد المتجر.') }}</p>
    </x-form-dialog>
    <script>
        // حقول رسوم المنطقة لمندوب المتجر وحده (TAS-3723)
        function zoneWho(form) {
            const own = form.querySelector('input[type=checkbox][name=own_delivery]').checked;
            form.querySelectorAll('[data-own-only]').forEach(el => { el.hidden = !own; el.querySelectorAll('input').forEach(i => i.disabled = !own); });
        }
    </script>
