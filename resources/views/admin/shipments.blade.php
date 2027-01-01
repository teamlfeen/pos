@php
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone', 'Asia/Riyadh');
    $stages = \App\Http\Controllers\Admin\ShipmentsController::STAGES;
    $tones = ['awaiting' => 'badge-warn', 'transit' => '', 'delivered' => 'badge-good', 'problem' => 'badge-bad'];
@endphp
<x-layouts.admin title="سجل الشحنات" subtitle="كل بوليصة صدرت لطلبات المتاجر الإلكترونية: الشركة والحالة، وما خُصم من محفظة المتجر، وتكلفتها لدى المزود للشحنات عبر حساب المنصة.">
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5" data-shipment-stats>
        <x-stat :label="__('شحنات هذا الشهر')" :value="$stats['month']" icon="truck" :hint="__('الإجمالي :n', ['n' => $stats['total']])" />
        <x-stat :label="__('بانتظار الاستلام')" :value="$stats['awaiting']" icon="clock" tone="warn" :href="route('admin.shipments.index', ['stage' => 'awaiting'])" />
        <x-stat :label="__('في الطريق')" :value="$stats['transit']" icon="box" :href="route('admin.shipments.index', ['stage' => 'transit'])" />
        <x-stat :label="__('تم التوصيل')" :value="$stats['delivered']" icon="check" tone="good" :href="route('admin.shipments.index', ['stage' => 'delivered'])" />
        <x-stat :label="__('تكلفة الشحن على المتاجر هذا الشهر')" :value="$f($stats['charged'])" :money="true" icon="wallet" />
    </div>

    <form method="GET" class="card mt-5 grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4" data-shipment-filters>
        <div class="sm:col-span-2"><label class="label" for="s-q">{{ __('بحث') }}</label><input id="s-q" name="q" value="{{ $filters['q'] }}" class="input" placeholder="{{ __('رقم الطلب أو البوليصة أو المتجر') }}"></div>
        <div><label class="label" for="s-stage">{{ __('الحالة') }}</label><select id="s-stage" name="stage" class="input"><option value="">{{ __('الكل') }}</option>@foreach ($stages as $k => $l)<option value="{{ $k }}" @selected($filters['stage'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label" for="s-carrier">{{ __('الشركة') }}</label><select id="s-carrier" name="carrier" class="input"><option value="">{{ __('الكل') }}</option>@foreach ($carriers as $k => $l)<option value="{{ $k }}" @selected($filters['code'] === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label class="label" for="s-via">{{ __('الحساب') }}</label><select id="s-via" name="via" class="input"><option value="">{{ __('الكل') }}</option><option value="platform" @selected($filters['via'] === 'platform')>{{ __('عبر حساب المنصة') }}</option>@foreach (array_keys(\App\Shipping\Carriers::PROVIDERS) as $p)<option value="{{ $p }}" @selected($filters['via'] === $p)>{{ __('عبر :provider بحساب المنصة', ['provider' => __(\App\Shipping\ShipmentSource::providerName($p))]) }}</option>@endforeach<option value="own" @selected($filters['via'] === 'own')>{{ __('بحساب المتجر') }}</option></select></div>
        <div><label class="label" for="s-from">{{ __('من تاريخ') }}</label><input id="s-from" type="date" name="from" value="{{ $filters['from'] }}" class="input" dir="ltr"></div>
        <div><label class="label" for="s-to">{{ __('إلى تاريخ') }}</label><input id="s-to" type="date" name="to" value="{{ $filters['to'] }}" class="input" dir="ltr"></div>
        <div class="flex gap-2"><button class="btn btn-primary flex-1">{{ __('عرض') }}</button>@if (array_filter($filters))<a href="{{ route('admin.shipments.index') }}" class="btn btn-ghost">{{ __('مسح') }}</a>@endif</div>
    </form>

    <section class="card mt-5 overflow-x-auto p-0" data-shipments>
        <table class="table">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('المتجر') }}</th><th>{{ __('الطلب') }}</th><th>{{ __('الشركة') }}</th><th>{{ __('رقم البوليصة') }}</th><th>{{ __('الحالة') }}</th><th class="text-end">{{ __('على المتجر') }}</th><th class="text-end">{{ __('تكلفة المزود') }}</th></tr></thead>
            <tbody>
            @forelse ($list as $o)
                @php
                    $stage = \App\Http\Controllers\Admin\ShipmentsController::stageOf($o);
                    $logo = $o->shipping_company ? ($logos[$o->shipping_company] ?? null) : null;
                    $name = \App\Shipping\ShipmentSource::name($o);
                    $paid = isset($charged[$o->id]) ? -(float) $charged[$o->id] : null;
                    $viaPlatform = isset($platformIds[$o->shipping_carrier_id]);
                @endphp
                <tr class="whitespace-nowrap" data-shipment="{{ $o->public_id }}">
                    <td><bdi dir="ltr">{{ ($o->shipped_at ?? $o->created_at)->timezone($tz)->format('Y-m-d H:i') }}</bdi></td>
                    <td class="font-semibold">{{ $o->store?->name ?? '—' }}</td>
                    <td><bdi dir="ltr">{{ $o->number }}</bdi>@if ($o->city)<div class="text-xs text-slate-500">{{ $o->city }}</div>@endif</td>
                    <td>
                        <div class="flex items-center gap-2.5">
                            <span class="relative flex size-8 shrink-0 items-center justify-center overflow-hidden rounded-md bg-slate-100 ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700"><span class="text-[10px] font-bold uppercase text-slate-500" aria-hidden="true">{{ mb_substr($name, 0, 2) }}</span>@if ($logo)<img src="{{ $logo }}" alt="" class="absolute inset-0 size-full bg-white object-contain p-0.5" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">@endif</span>
                            <span><span class="block">{{ $name }}</span><span class="block text-xs text-slate-500">{{ $viaPlatform ? ($o->shipping_provider ? __('عبر :provider بحساب المنصة', ['provider' => __(\App\Shipping\ShipmentSource::providerName($o->shipping_provider))]) : __('عبر حساب المنصة')) : __('بحساب المتجر') }}</span></span>
                        </div>
                    </td>
                    <td><bdi dir="ltr" class="font-mono text-xs">{{ $o->awb }}</bdi></td>
                    <td><span class="badge {{ $tones[$stage] }}">{{ $stage === 'problem' ? __(\App\Shipping\Carrier::STATUSES[$o->shipment_status] ?? $stages[$stage]) : __($stages[$stage]) }}</span></td>
                    <td class="text-end font-semibold tabular-nums">@if ($paid !== null)<bdi dir="ltr">{{ $f($paid) }}</bdi>@else<span class="text-slate-400">—</span>@endif</td>
                    <td class="text-end tabular-nums">@if ($viaPlatform && $o->provider_cost !== null)<bdi dir="ltr">{{ $f($o->provider_cost) }}</bdi>@else<span class="text-slate-400">—</span>@endif</td>
                </tr>
            @empty
                <x-empty-row cols="8">{{ array_filter($filters) ? __('لا توجد شحنات تطابق البحث.') : __('لا توجد شحنات بعد.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </section>
    <div class="mt-4">{{ $list->links() }}</div>
</x-layouts.admin>
