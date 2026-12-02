@php use App\Support\Vehicles; @endphp
<x-layouts.app :title="__('سيارات المعرض')">
    <x-slot:subtitle>{{ __('كل سيارة صنف بفئاتها وألوانها (متغيراته)، ومن صفحتها تُكتب مواصفاتها وتُصنَّف صورها وتُختار مزاياها لكل فئة.') }}</x-slot:subtitle>
    <x-slot:actions>
        @can('settings')<a href="{{ route('vehicles.settings') }}" class="btn btn-ghost">{{ __('المواصفات والتمويل') }}</a>@endcan
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-car')">+ {{ __('إضافة سيارة') }}</button>
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <x-stat :label="__('كل السيارات')" :value="$counts['all']" :href="route('vehicles.index')" />
        <x-stat :label="__('جديدة')" :value="$counts['new']" :href="route('vehicles.index', ['c' => 'new'])" />
        <x-stat :label="__('مستعملة')" :value="$counts['used']" :href="route('vehicles.index', ['c' => 'used'])" />
    </div>

    @if ($cars->isEmpty())
        <div class="card">
            <x-empty :hint="__('اختر صنفًا من أصنافك (والأفضل أن تكون فئاته وألوانه متغيرات) واجعله سيارة جديدة أو مستعملة.')">{{ __('لا توجد سيارات بعد') }}</x-empty>
            <div class="mt-3 flex justify-center"><button type="button" class="btn btn-primary" onclick="openForm('dlg-car')">+ {{ __('إضافة سيارة') }}</button></div>
        </div>
    @else
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" data-cars>
            @foreach ($cars as $car)
                @php
                    $d = Vehicles::data($car);
                    $vals = $d['values'];
                    $chips = collect(['year', 'mileage', 'fuel', 'transmission'])->filter(fn ($k) => isset($vals[$k], $fields[$k]))->map(fn ($k) => Vehicles::display($fields[$k], $vals[$k]));
                    $from = $car->variants->isNotEmpty() ? (float) $car->variants->min('price') : (float) $car->price;
                @endphp
                <a href="{{ route('vehicles.show', $car) }}" class="card group flex gap-3 !p-3 transition hover:border-slate-400 dark:hover:border-slate-500" data-car="{{ $car->public_id }}">
                    <div class="grid h-24 w-32 shrink-0 place-items-center overflow-hidden rounded-xl bg-slate-100 dark:bg-slate-800">
                        @if ($car->thumbUrl())<img src="{{ $car->thumbUrl() }}" alt="" class="h-full w-full object-cover">@else @include('vehicles._icon', ['i' => 'car', 'class' => 'h-8 w-8 text-slate-400']) @endif
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="truncate font-bold group-hover:underline">{{ $car->name }}</div>
                                <div class="truncate text-xs text-slate-500">{{ $car->brand?->name ?? '—' }}@if ($car->variants->isNotEmpty()) · {{ __(':n متغير', ['n' => $car->variants->count()]) }}@endif</div>
                            </div>
                            <span class="shrink-0 rounded-full border px-2 py-0.5 text-[11px] font-semibold {{ $d['condition'] === 'new' ? 'border-slate-900 dark:border-slate-100' : 'border-slate-300 text-slate-600 dark:border-slate-600 dark:text-slate-300' }}">{{ __(Vehicles::CONDITIONS[$d['condition']]) }}</span>
                        </div>
                        @if ($chips->isNotEmpty())<div class="mt-1.5 flex flex-wrap gap-1">@foreach ($chips as $c)<span class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] dark:bg-slate-800">{{ $c }}</span>@endforeach</div>@endif
                        <div class="mt-1.5 text-sm font-semibold tabular-nums">@if ($car->variants->count() > 1){{ __('من') }} @endif{{ number_format($from, 2) }} <x-sar /></div>
                    </div>
                </a>
            @endforeach
        </div>
    @endif

    <x-form-dialog id="dlg-car" :label="__('سيارة')" :action="route('vehicles.store')" :hint="__('السيارة صنف من أصنافك، وفئاتها وألوانها متغيراته. أضف الصنف أولًا من صفحة الأصناف إن لم يكن موجودًا.')">
        <div class="sm:col-span-2">
            <label class="label" for="car-p">{{ __('الصنف') }}</label>
            <select id="car-p" name="product_id" class="input" required>
                <option value="">{{ __('اختر') }}</option>
                @foreach ($choices as $c)<option value="{{ $c->id }}">{{ $c->name }}@if ($c->sku) — {{ $c->sku }}@endif</option>@endforeach
            </select>
            @if ($choices->isEmpty())<p class="mt-1 text-xs text-slate-500">{{ __('كل أصنافك سيارات بالفعل أو لا أصناف بعد.') }} <a href="{{ route('products') }}" class="underline">{{ __('الأصناف') }}</a></p>@endif
        </div>
        <div class="sm:col-span-2">
            <span class="label">{{ __('الحالة') }}</span>
            <div class="flex gap-2">
                @foreach (Vehicles::CONDITIONS as $k => $l)
                    <label class="flex flex-1 cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100"><input type="radio" name="condition" value="{{ $k }}" @checked($k === 'new') required> {{ __($l) }}</label>
                @endforeach
            </div>
        </div>
    </x-form-dialog>
</x-layouts.app>
