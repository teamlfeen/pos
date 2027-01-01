{{-- شبكة شركة الشحن (TAS-3370): الفروع ومراكز الفرز ونقاط الاستلام والخزائن الذكية بخاناتها، والبحث والتصفية بالنوع --}}
@php
    $icons = ['branch' => 'M3 21h18M5 21V10l7-5 7 5v11M9 21v-5h6v5', 'hub' => 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8',
        'point' => 'M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11zM12 12.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z', 'locker' => 'M4 3h16v18H4zM12 3v18M4 9h8M4 15h8M12 12h8M15 7h1M7 6h1M7 12h1M7 18h1M15 16h1'];
    $by = $all->groupBy('type');
    $lockerIds = $all->where('type', 'locker')->pluck('id');
    $form = fn ($p) => [
        'type' => $p->type, 'code' => $p->code, 'name' => $p->name, 'name_en' => $p->name_en, 'operator' => $p->operator, 'branch_id' => $p->branch_id,
        'hub_id' => $p->hub_id, 'city' => $p->city, 'district' => $p->district, 'national_address' => $p->national_address, 'address' => $p->address,
        'lat' => $p->lat, 'lng' => $p->lng, 'phone' => $p->phone, 'services' => $p->services ?? [], 'always' => ($p->hours['always'] ?? false) ? 1 : 0,
        'open' => $p->hours['open'] ?? null, 'close' => $p->hours['close'] ?? null, 'days' => $p->hours['days'] ?? [], 'max_weight' => $p->max_weight, 'hold_days' => $p->hold_days,
        'capacity' => $p->capacity, 'is_active' => $p->is_active ? 1 : 0,
        'cold' => $p->type === 'locker' ? $p->compartments->where('is_cold', true)->pluck('size')->unique()->values()->all() : [],
    ] + collect(\App\Models\LockerCompartment::SIZES)->mapWithKeys(fn ($d, $s) => ["counts[$s]" => (int) ($sizes[$p->id] ?? collect())->firstWhere('size', $s)?->n])->all();
@endphp
<x-layouts.app :title="__('الشبكة والخزائن')">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-point", {type: "point", is_active: 1, services: ["dropoff", "pickup", "returns"], days: [0, 1, 2, 3, 4, 6], open: "09:00", close: "22:00"})'>+ {{ __('نقطة خدمة') }}</button>
    </x-slot:actions>
    @include('courier._nav')

    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat icon="truck" :label="__('الفروع')" :value="number_format($by->get('branch', collect())->count())" :href="route('courier.network.index', ['type' => 'branch'])" />
        <x-stat icon="box" :label="__('مراكز الفرز')" :value="number_format($by->get('hub', collect())->count())" :href="route('courier.network.index', ['type' => 'hub'])" />
        <x-stat icon="inbox" :label="__('نقاط الاستلام')" :value="number_format($by->get('point', collect())->count())" :href="route('courier.network.index', ['type' => 'point'])" />
        <x-stat icon="columns" :label="__('الخزائن الذكية')" :value="number_format($by->get('locker', collect())->count())"
            :hint="__(':free خانة فارغة من :all', ['free' => number_format($all->where('type', 'locker')->sum('free_count')), 'all' => number_format($all->where('type', 'locker')->sum('compartments_count'))])"
            :href="route('courier.network.index', ['type' => 'locker'])" />
    </div>

    <form method="GET" class="mb-3 flex flex-wrap items-center gap-2">
        <a href="{{ route('courier.network.index', array_filter(['q' => $q])) }}" @class(['chip', 'chip-on' => ! $type])>{{ __('الكل') }} <span class="tab-count">{{ $all->count() }}</span></a>
        @foreach (\App\Models\ServicePoint::TYPES as $k => $label)
            <a href="{{ route('courier.network.index', array_filter(['type' => $k, 'q' => $q])) }}" @class(['chip', 'chip-on' => $type === $k])>{{ Str::ucfirst(__($label)) }} <span class="tab-count">{{ $by->get($k, collect())->count() }}</span></a>
        @endforeach
        @if ($type)<input type="hidden" name="type" value="{{ $type }}">@endif
        <input type="search" name="q" value="{{ $q }}" class="input ms-auto max-w-xs" placeholder="{{ __('ابحث بالاسم أو الرمز أو المدينة أو العنوان الوطني') }}">
    </form>

    <div class="card !p-0">
        @forelse ($points as $p)
            @php $hasSizes = $p->type === 'locker' ? ($sizes[$p->id] ?? collect()) : collect(); @endphp
            <div @class(['flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-0 dark:border-slate-800', 'opacity-60' => ! $p->is_active])>
                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800">
                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icons[$p->type] }}"/></svg>
                </span>
                <div class="min-w-0 flex-1">
                    <div class="font-semibold">{{ $p->displayName() }} <span class="text-xs font-normal text-slate-500" dir="ltr">{{ $p->code }}</span>
                        <span class="badge">{{ $p->typeLabel() }}</span>@unless ($p->is_active)<span class="badge">{{ __('موقوفة') }}</span>@endunless</div>
                    <div class="mt-0.5 flex flex-wrap gap-x-3 text-sm text-slate-500">
                        @if ($p->operator)<span>{{ __('لدى: :name', ['name' => $p->operator]) }}</span>@endif
                        <span>{{ collect([$p->city, $p->district])->filter()->join('، ') }}</span>
                        @if ($p->national_address)<span dir="ltr">{{ $p->national_address }}</span>@endif
                        @if ($p->hub)<span>{{ __('يتبع: :name', ['name' => $p->hub->displayName()]) }}</span>@endif
                        <span>{{ $p->alwaysOpen() ? __('على مدار الساعة') : (($p->hours['open'] ?? null) ? ($p->hours['open'].' – '.$p->hours['close']) : __('بلا ساعات عمل')) }}</span>
                        @if ($p->type === 'locker')
                            <span>{{ __(':free فارغة من :all', ['free' => $p->free_count, 'all' => $p->compartments_count]) }}</span>
                            <span dir="ltr">{{ $hasSizes->map(fn ($r) => $r->size.' '.$r->n)->join(' · ') }}</span>
                        @endif
                    </div>
                    @if ($p->services)
                        <div class="mt-1 flex flex-wrap gap-1">@foreach ($p->services as $s)<span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs dark:bg-slate-800">{{ __(\App\Models\ServicePoint::SERVICES[$s] ?? $s) }}</span>@endforeach</div>
                    @endif
                </div>
                <div class="flex w-full flex-wrap justify-end gap-1.5 sm:w-auto">
                    @if ($p->mapUrl())<a href="{{ $p->mapUrl() }}" target="_blank" rel="noopener" class="btn btn-ghost !py-1.5">{{ __('الخريطة') }}</a>@endif
                    @if ($p->type === 'locker')<a href="{{ route('courier.network.show', $p) }}" class="btn btn-ghost !py-1.5">{{ __('الخانات') }}</a>@endif
                    <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-point", @json($form($p)), @json(route("courier.network.update", $p)))'>{{ __('تعديل') }}</button>
                    <form method="POST" action="{{ route('courier.network.destroy', $p) }}" onsubmit="return confirm(@js(__('حذف النقطة من الشبكة؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !py-1.5 !text-rose-600">{{ __('حذف') }}</button></form>
                </div>
            </div>
        @empty
            <p class="px-5 py-10 text-center text-sm text-slate-500">{{ $all->isEmpty() ? __('لا نقاط بعد. أضف فروعك ومراكز الفرز ونقاط الاستلام والخزائن.') : __('لا نتائج مطابقة.') }}</p>
        @endforelse
    </div>

    <x-form-dialog id="dlg-point" :label="__('نقطة خدمة')" :action="route('courier.network.store')" wide :tabs="true">
        <div class="fd-sec">{{ __('البيانات') }}</div>
        <div><label class="label" for="pt-type">{{ __('النوع') }}</label>
            <select id="pt-type" name="type" class="input" required data-on-open>@foreach (\App\Models\ServicePoint::TYPES as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach</select></div>
        <div><label class="label" for="pt-code">{{ __('الرمز') }}</label><input id="pt-code" name="code" class="input uppercase" dir="ltr" required maxlength="20" placeholder="RUH-01"></div>
        <div><label class="label" for="pt-name">{{ __('الاسم') }}</label><input id="pt-name" name="name" class="input" required maxlength="120"></div>
        <div><label class="label" for="pt-en">{{ __('الاسم بالإنجليزية') }}</label><input id="pt-en" name="name_en" class="input" dir="ltr" maxlength="120"></div>
        <div data-when="type=point"><label class="label" for="pt-op">{{ __('الشريك المستضيف') }}</label><input id="pt-op" name="operator" class="input" maxlength="120" placeholder="{{ __('مثل: صيدلية أو بقالة') }}"></div>
        <div data-when="type=branch,hub"><label class="label" for="pt-branch">{{ __('فرع المنشأة') }}</label>
            <select id="pt-branch" name="branch_id" class="input"><option value="">{{ __('بدون') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        <div data-when="type=branch,point,locker"><label class="label" for="pt-hub">{{ __('مركز الفرز') }}</label>
            <select id="pt-hub" name="hub_id" class="input"><option value="">{{ __('بدون') }}</option>@foreach ($hubs as $h)<option value="{{ $h->id }}">{{ $h->name }}</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500">{{ __('تُجمع شحنات النقطة فيه للفرز.') }}</p></div>
        <div><label class="label" for="pt-phone">{{ __('الجوال') }}</label><input id="pt-phone" name="phone" class="input" dir="ltr" maxlength="20"></div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('تعمل الآن') }}</label>

        <div class="fd-sec">{{ __('الموقع') }}</div>
        <div><label class="label" for="pt-city">{{ __('المدينة') }}</label><input id="pt-city" name="city" class="input" required maxlength="80"></div>
        <div><label class="label" for="pt-district">{{ __('الحي') }}</label><input id="pt-district" name="district" class="input" maxlength="80"></div>
        <div><label class="label" for="pt-na">{{ __('العنوان الوطني المختصر') }}</label><input id="pt-na" name="national_address" class="input uppercase" dir="ltr" maxlength="9" placeholder="RRRD2929"></div>
        <div><label class="label" for="pt-addr">{{ __('العنوان') }}</label><input id="pt-addr" name="address" class="input" maxlength="250"></div>
        <div><label class="label" for="pt-lat">{{ __('خط العرض') }}</label><input id="pt-lat" name="lat" type="number" step="any" min="-90" max="90" class="input tabular-nums" dir="ltr"></div>
        <div><label class="label" for="pt-lng">{{ __('خط الطول') }}</label><input id="pt-lng" name="lng" type="number" step="any" min="-180" max="180" class="input tabular-nums" dir="ltr"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('انسخ الإحداثيات من خرائط Google بالضغط المطوّل على الموقع.') }}</p>

        <div class="fd-sec">{{ __('الخدمات والساعات') }}</div>
        <div class="sm:col-span-2"><span class="label">{{ __('ما تقبله النقطة') }}</span>
            <div class="flex flex-wrap gap-3">@foreach (\App\Models\ServicePoint::SERVICES as $k => $label)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="services[]" value="{{ $k }}"> {{ __($label) }}</label>@endforeach</div></div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2" data-when="type=branch,hub,point"><input type="hidden" name="always" value="0"><input type="checkbox" name="always" value="1"> {{ __('تعمل على مدار الساعة') }}</label>
        <div data-when="type=branch,hub,point"><label class="label" for="pt-open">{{ __('من الساعة') }}</label><input id="pt-open" name="open" type="time" class="input" dir="ltr"></div>
        <div data-when="type=branch,hub,point"><label class="label" for="pt-close">{{ __('إلى الساعة') }}</label><input id="pt-close" name="close" type="time" class="input" dir="ltr"></div>
        <div class="sm:col-span-2" data-when="type=branch,hub,point"><span class="label">{{ __('أيام العمل') }}</span>
            <div class="flex flex-wrap gap-3">@foreach (\App\Models\ServicePoint::DAYS as $i => $d)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="days[]" value="{{ $i }}"> {{ __($d) }}</label>@endforeach</div></div>
        <div><label class="label" for="pt-mw">{{ __('أقصى وزن للقطعة (كجم)') }}</label><input id="pt-mw" name="max_weight" type="number" step="0.1" min="0" class="input tabular-nums"></div>
        <div data-when="type=locker"><label class="label" for="pt-hold">{{ __('مدة الحفظ في الخزانة (أيام)') }}</label><input id="pt-hold" name="hold_days" type="number" min="1" max="30" class="input tabular-nums" value="3"></div>
        <div data-when="type=branch,hub,point"><label class="label" for="pt-cap">{{ __('السعة (عدد الشحنات)') }}</label><input id="pt-cap" name="capacity" type="number" min="0" class="input tabular-nums"></div>

        <div class="fd-sec" data-when="type=locker">{{ __('خانات الخزانة') }}</div>
        @foreach (\App\Models\LockerCompartment::SIZES as $s => [$label, $dims])
            <div><label class="label" for="pt-c{{ $s }}">{{ __(':size (:dims سم)', ['size' => __($label), 'dims' => implode('×', $dims)]) }}</label>
                <input id="pt-c{{ $s }}" name="counts[{{ $s }}]" type="number" min="0" max="200" class="input tabular-nums" value="0"></div>
        @endforeach
        <div class="sm:col-span-2"><span class="label">{{ __('مقاسات مبرّدة') }}</span>
            <div class="flex flex-wrap gap-3">@foreach (\App\Models\LockerCompartment::SIZES as $s => [$label])<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="cold[]" value="{{ $s }}"> {{ __($label) }}</label>@endforeach</div>
            <p class="mt-1 text-xs text-slate-500">{{ __('الخزانة تعمل على مدار الساعة. وتقليل العدد يحذف الخانات الفارغة فقط.') }}</p></div>
    </x-form-dialog>
</x-layouts.app>
