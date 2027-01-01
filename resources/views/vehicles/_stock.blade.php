{{-- تبويب «المخزون والفروع» في صفحة السيارة (TAS-2931، #89) --}}
@php
    $models = $car->variants->isNotEmpty() ? $car->variants : collect([$car]);
    $untracked = $models->reject(fn ($v) => $v->track_serials)->count();
    $colourOpt = \App\Support\Vehicles::colourOption($car);
    $labelOf = fn ($v) => $v->parent_id ? (string) (((array) $v->variant_values)[$colourOpt] ?? implode(' · ', array_values((array) $v->variant_values))) : $car->name;
    $fullLabel = fn ($v) => $v->parent_id ? implode(' · ', array_values((array) $v->variant_values)) : $car->name;
    $byId = $models->keyBy('id');
    $cell = collect($units)->groupBy(fn ($u) => $u['variant'].'-'.$u['branch'])->map->countBy('state');
    $tz = config('app.display_timezone');
    $groups = $trims->isNotEmpty() ? $trims->map(fn ($t) => ['label' => $t['label'], 'ids' => $t['ids']]) : collect([['label' => null, 'ids' => $models->pluck('id')->all()]]);
    $states = ['available' => 'متاحة', 'reserved' => 'محجوزة بعربون', 'transit' => 'في الطريق'];
@endphp
@if ($untracked)
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm dark:border-amber-700/60 dark:bg-amber-950/30">
        <p>{{ __('رقم الهيكل غير مفعّل لـ :n من متغيرات السيارة. فعّله ليظهر التوفر في كل فرع للعميل، ولتُحجز السيارة برقم هيكلها عند دفع العربون.', ['n' => $untracked]) }}</p>
        <form method="POST" action="{{ route('vehicles.track', $car) }}">@csrf<button class="btn btn-primary">{{ __('تفعيل رقم الهيكل') }}</button></form>
    </div>
@endif
<div class="mb-4 flex flex-wrap items-center justify-between gap-2">
    <p class="text-sm text-slate-500">{{ __('السيارة تُستلم برقم هيكلها في فاتورة الشراء، وتُنقل بين الفروع بتحويل المخزون، وتُحجز بالعربون من المتجر.') }}</p>
    <div class="flex gap-2">
        @can('purchase')<a href="{{ route('purchases.index') }}" class="btn btn-ghost">{{ __('استلام سيارات') }}</a>@endcan
        @if (\App\Support\StockSites::canTransfer(auth()->user()->establishment))<a href="{{ route('transfers.index') }}" class="btn btn-ghost">{{ __('نقل بين الفروع') }}</a>@endif
    </div>
</div>

@if ($branches->isEmpty())
    <x-empty>{{ __('لا توجد فروع لها محل.') }}</x-empty>
@else
    <div class="space-y-4">
        @foreach ($groups as $g)
            <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700" data-stock-grid>
                <table class="w-full min-w-[28rem] text-sm">
                    <caption class="border-b border-slate-200 px-3 py-2 text-start font-bold dark:border-slate-700">{{ $g['label'] ?? __('اللون × الفرع') }}</caption>
                    <thead class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-800/60">
                        <tr><th class="px-3 py-2 text-start font-semibold">{{ __('اللون') }}</th>@foreach ($branches as $b)<th class="px-3 py-2 text-center font-semibold">{{ $b->name }}</th>@endforeach<th class="px-3 py-2 text-center font-semibold">{{ __('الإجمالي') }}</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($g['ids'] as $vid)
                            @continue(! $byId->has($vid))
                            @php $sum = 0; @endphp
                            <tr>
                                <th scope="row" class="px-3 py-2 text-start font-medium">{{ $labelOf($byId[$vid]) }}</th>
                                @foreach ($branches as $b)
                                    @php $c = $cell[$vid.'-'.$b->id] ?? collect(); $a = (int) ($c['available'] ?? 0); $sum += $a; @endphp
                                    <td class="px-3 py-2 text-center tabular-nums">
                                        <span class="{{ $a ? 'font-bold' : 'text-slate-400' }}">{{ $a ?: '—' }}</span>
                                        @if ($c['reserved'] ?? 0)<span class="block text-[11px] text-amber-700 dark:text-amber-400">{{ __(':n محجوزة', ['n' => $c['reserved']]) }}</span>@endif
                                        @if ($c['transit'] ?? 0)<span class="block text-[11px] text-slate-500">{{ __(':n في الطريق', ['n' => $c['transit']]) }}</span>@endif
                                    </td>
                                @endforeach
                                <td class="px-3 py-2 text-center font-bold tabular-nums">{{ $sum }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    </div>
@endif

<h3 class="mb-2 mt-6 font-bold">{{ __('السيارات برقم الهيكل') }} <span class="text-sm font-normal text-slate-500 tabular-nums">{{ count($units) }}</span></h3>
@if (! $units)
    <x-empty :hint="__('سجّل أرقام الهيكل عند استلام السيارات في فاتورة الشراء.')">{{ __('لا توجد سيارات في المخزون') }}</x-empty>
@else
    <div class="overflow-x-auto">
        <table class="table" data-units>
            <thead><tr><th>{{ __('رقم الهيكل') }}</th><th>{{ __('الفئة واللون') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('الحالة') }}</th><th class="text-end">{{ __('أيام في المخزون') }}</th></tr></thead>
            <tbody>
                @foreach ($units as $u)
                    <tr>
                        <td class="font-mono" dir="ltr">{{ $u['serial'] }}</td>
                        <td>{{ $byId->has($u['variant']) ? $fullLabel($byId[$u['variant']]) : '—' }}</td>
                        <td>{{ $branches->firstWhere('id', $u['branch'])?->name ?? '—' }}</td>
                        <td>
                            <span class="badge {{ $u['state'] === 'available' ? 'badge-good' : ($u['state'] === 'reserved' ? 'badge-warn' : '') }}">{{ __($states[$u['state']]) }}</span>
                            @if ($u['state'] === 'reserved')
                                <span class="ms-1 text-xs text-slate-500">{{ __('حتى :date', ['date' => \Illuminate\Support\Carbon::parse($u['until'])->setTimezone($tz)->format('Y-m-d H:i')]) }}
                                    @if ($o = $orders[$u['order']] ?? null) · <a class="underline" href="{{ route('online-orders.show', $o) }}">{{ $o->number }}</a>@endif</span>
                            @endif
                        </td>
                        <td class="text-end tabular-nums">{{ $u['days'] ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
