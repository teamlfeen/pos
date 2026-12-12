{{-- تقويم التوفر: صف لكل قطعة تسلسلية (أو للصنف بالكمية: المشغول من العدد)، وعمود لكل يوم، والخلية بحالة العقد الذي يشغلها --}}
@php
    $tz = config('app.display_timezone');
    $dayList = collect(range(0, $days - 1))->map(fn ($i) => $from->copy()->addDays($i));
    $today = now($tz)->toDateString();
    // نهاية إشغال السطر: إرجاعه هو (الإرجاع الجزئي، TAS-3029)، أو إرجاع العقد، أو الآن للمتأخر، أو موعد الإرجاع
    $span = function ($l) {
        $c = $l->contract;
        $end = $l->returned_at ?? $c->returned_at ?? ($c->status === 'active' && $c->ends_at->isPast() ? now() : $c->ends_at);
        return [$c->starts_at, $end];
    };
    $state = fn ($c) => $c->status === 'returned' ? 'returned' : $c->state();
    $cellClass = ['reserved' => 'bg-slate-200 text-slate-800 dark:bg-slate-700 dark:text-slate-100', 'active' => 'bg-slate-900 text-white dark:bg-white dark:text-slate-900',
        'overdue' => 'bg-rose-600 text-white', 'returned' => 'bg-slate-100 text-slate-400 dark:bg-slate-800/60 dark:text-slate-500'];
    $hits = function ($rows, $d) use ($span, $tz) {
        $a = $d->copy()->timezone(config('app.timezone'));
        $b = $d->copy()->addDay()->timezone(config('app.timezone'));
        return $rows->filter(function ($l) use ($span, $a, $b) { [$s, $e] = $span($l); return $s->lt($b) && $e->gt($a); });
    };
    $byUnit = $lines->groupBy('rental_unit_id');
    $byItem = $lines->whereNull('rental_unit_id')->groupBy('rental_item_id');
    $nav = fn ($shift) => route('rentals.calendar', ['from' => $from->copy()->addDays($shift)->toDateString(), 'days' => $days]);
@endphp
<x-layouts.app :title="__('تقويم التوفر')">
    <x-slot:actions>
        <a href="{{ route('rentals.index') }}" class="btn btn-ghost">{{ __('عقود الإيجار') }}</a>
    </x-slot:actions>

    <div class="card">
        <div class="mb-3 flex flex-wrap items-center gap-2">
            <a href="{{ $nav(-$days) }}" class="btn btn-ghost" aria-label="{{ __('السابق') }}">→</a>
            <a href="{{ route('rentals.calendar', ['days' => $days]) }}" class="btn btn-ghost">{{ __('اليوم') }}</a>
            <a href="{{ $nav($days) }}" class="btn btn-ghost" aria-label="{{ __('التالي') }}">←</a>
            <span class="text-sm font-semibold"><bdi dir="ltr">{{ $from->format('Y-m-d') }}</bdi> — <bdi dir="ltr">{{ $to->copy()->subDay()->format('Y-m-d') }}</bdi></span>
            <div class="ms-auto flex gap-1.5">@foreach ([7, 14, 30] as $n)<a href="{{ route('rentals.calendar', ['from' => $from->toDateString(), 'days' => $n]) }}" @class(['chip', 'chip-on' => $days === $n])>{{ __(':n يومًا', ['n' => $n]) }}</a>@endforeach</div>
        </div>
        <div class="mb-3 flex flex-wrap gap-3 text-xs">
            @foreach (['reserved' => __('محجوز'), 'active' => __('مؤجَّر'), 'overdue' => __('متأخر'), 'returned' => __('مُرجَع')] as $k => $l)
                <span class="flex items-center gap-1.5"><span class="inline-block size-3 rounded {{ $cellClass[$k] }}"></span>{{ $l }}</span>
            @endforeach
            <span class="flex items-center gap-1.5"><span class="inline-block size-3 rounded border border-slate-300 dark:border-slate-600"></span>{{ __('متاح') }}</span>
        </div>
        @if ($items->isEmpty())
            <p class="py-10 text-center text-slate-500">{{ __('لا توجد معدات بعد.') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full border-separate border-spacing-0.5 text-xs">
                    <thead>
                        <tr><th class="sticky start-0 z-10 min-w-40 bg-white p-1 text-start dark:bg-slate-900">{{ __('المعدة') }}</th>
                            @foreach ($dayList as $d)<th @class(['min-w-11 p-1 font-normal', 'font-bold' => $d->toDateString() === $today])><div>{{ $d->translatedFormat('D') }}</div><div class="tabular-nums" dir="ltr">{{ $d->format('d/m') }}</div></th>@endforeach</tr>
                    </thead>
                    <tbody>
                    @foreach ($items as $item)
                        @if ($item->isSerial())
                            <tr><th colspan="{{ $days + 1 }}" class="sticky start-0 bg-white pt-3 text-start text-sm dark:bg-slate-900">{{ $item->displayName() }} <span class="font-normal text-slate-500">· {{ $item->category }}</span></th></tr>
                            @foreach ($item->units as $u)
                                <tr>
                                    <td class="sticky start-0 z-10 bg-white p-1 dark:bg-slate-900" dir="ltr"><span @class(['line-through text-slate-400' => $u->status === 'retired', 'text-amber-700 dark:text-amber-400' => $u->status === 'maintenance'])>{{ $u->serial }}</span></td>
                                    @foreach ($dayList as $d)
                                        @php $l = $hits($byUnit[$u->id] ?? collect(), $d)->sortBy(fn ($x) => $x->contract->status === 'returned')->first(); @endphp
                                        @if ($l)
                                            <td class="p-0"><a href="{{ route('rentals.show', $l->contract) }}" title="{{ $l->contract->number }} · {{ $l->contract->party?->name }}" class="block h-7 rounded {{ $cellClass[$state($l->contract)] }}"></a></td>
                                        @else
                                            <td class="p-0"><div @class(['h-7 rounded border border-slate-200 dark:border-slate-700', 'bg-amber-50 dark:bg-amber-900/20' => $u->status === 'maintenance', 'bg-slate-100 dark:bg-slate-800' => $u->status === 'retired'])></div></td>
                                        @endif
                                    @endforeach
                                </tr>
                            @endforeach
                        @else
                            <tr>
                                <td class="sticky start-0 z-10 bg-white p-1 dark:bg-slate-900"><div class="font-semibold">{{ $item->displayName() }}</div><div class="text-slate-500">{{ __(':n قطعة', ['n' => $item->fleet()]) }}</div></td>
                                @foreach ($dayList as $d)
                                    @php
                                        $day = $hits($byItem[$item->id] ?? collect(), $d)->reject(fn ($x) => $x->contract->status === 'returned');
                                        $used = (int) $day->sum('quantity'); $fleet = max(1, $item->fleet());
                                        $tone = $used === 0 ? '' : $cellClass[$day->contains(fn ($x) => $x->contract->isOverdue()) ? 'overdue' : ($day->contains(fn ($x) => $x->contract->status === 'active') ? 'active' : 'reserved')];
                                        $full = $used >= $fleet;
                                    @endphp
                                    <td class="p-0"><div @class(['grid h-9 place-items-center rounded border tabular-nums', 'border-slate-200 dark:border-slate-700' => ! $full, 'border-rose-600 font-bold ring-2 ring-rose-600/40' => $full && $used, $tone => $tone !== ''])  title="{{ $day->map(fn ($x) => $x->contract->number.' × '.$x->quantity)->implode('، ') }}">{{ $used ? $used.'/'.$item->fleet() : '' }}</div></td>
                                @endforeach
                            </tr>
                        @endif
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-xs text-slate-500">{{ __('للأصناف بالكمية: الرقم = المشغول من العدد في ذلك اليوم بحالة أحدث عقد، والخلية المحاطة بإطار أحمر = لا يتبقى شيء.') }}</p>
        @endif
    </div>
</x-layouts.app>
