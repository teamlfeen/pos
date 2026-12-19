{{-- تقارير النادي (TAS-3615): الاشتراكات والتجديد والحضور في الفترة، وقوائم المتابعة (تنتهي قريبًا، وانتهت ولم تُجدَّد، والمنقطعون) --}}
@php
    $tz = config('app.display_timezone');
    $k = $r['kpi'];
    $weekdays = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
    $dayMax = max(1, ...array_values($r['attendance']['days']));
    $hourMax = max(1, ...$r['attendance']['hours']);
    $weekMax = max(1, ...$r['attendance']['weekdays']);
    $nDays = count($r['attendance']['days']);
    $step = $nDays > 31 ? 14 : ($nDays > 14 ? 7 : 1);
    $lastVisit = fn ($m) => $m->last_checkin_at ? $m->last_checkin_at->timezone($tz)->format('Y-m-d') : __('لم يحضر بعد');
@endphp
<x-layouts.app :title="__('تقارير النادي')">
    @include('gym._nav')

    <form method="GET" class="mb-4 flex flex-wrap items-center gap-2" data-gym-period>
        @foreach (\App\Services\GymReport::PRESETS as $key => $label)
            <a href="{{ route('gym.reports', ['range' => $key]) }}" data-ws="same" @class(['chip', 'chip-on' => $range === (string) $key])>{{ __($label) }}</a>
        @endforeach
        <input type="hidden" name="range" value="custom">
        <input type="date" name="from" value="{{ $from->toDateString() }}" class="input !w-auto" aria-label="{{ __('من') }}">
        <input type="date" name="to" value="{{ $to->toDateString() }}" class="input !w-auto" aria-label="{{ __('إلى') }}">
        <button class="btn btn-ghost">{{ __('عرض') }}</button>
    </form>

    <div class="mb-4 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
        <x-stat :label="__('اشتراكات جديدة')" :value="number_format($k['new'])" icon="star" />
        <x-stat :label="__('تمديدات وتجديدات')" :value="number_format($k['extended'])" icon="calendar" />
        <x-stat :label="__('نسبة التجديد')" :value="$k['renewal_rate'] === null ? '—' : $k['renewal_rate'].'%'" icon="trend" :tone="$k['renewal_rate'] === null ? null : ($k['renewal_rate'] >= 50 ? 'good' : 'warn')"
            :hint="__(':renewed من :due عضوية حلّت نهايتها', ['renewed' => $r['renewal']['renewed'], 'due' => $r['renewal']['due']])" />
        <x-stat :label="__('الزيارات')" :value="number_format($k['visits'])" icon="check" :href="route('gym.checkins')" />
        <x-stat :label="__('مشتركون حضروا')" :value="number_format($k['visitors'])" icon="users" :hint="$k['visitors'] ? __(':avg زيارة لكل مشترك', ['avg' => number_format($k['visits'] / $k['visitors'], 1)]) : null" />
        <x-stat :label="__('دخول مرفوض')" :value="number_format($k['denied'])" icon="alert" :tone="$k['denied'] ? 'bad' : null" :href="route('gym.checkins', ['denied' => 1])" />
    </div>

    <div class="mb-4 grid gap-4 xl:grid-cols-3">
        <section class="card xl:col-span-2" aria-labelledby="gr-days">
            <h2 id="gr-days" class="font-bold">{{ __('الحضور اليومي') }}</h2>
            <div class="mt-4 flex h-40 items-end gap-px" dir="ltr">
                @foreach ($r['attendance']['days'] as $d => $n)
                    <div class="flex h-full min-w-0 flex-1 items-end" title="{{ $d }}: {{ $n }}"><div class="w-full rounded-t bg-slate-900 dark:bg-white" style="height: {{ $n ? max(2, round($n / $dayMax * 100)) : 0 }}%"></div></div>
                @endforeach
            </div>
            <div class="mt-1 flex gap-px text-[10px] text-slate-500 tabular-nums" dir="ltr">
                @foreach (array_keys($r['attendance']['days']) as $i => $d)<div class="min-w-0 flex-1 whitespace-nowrap">{{ $i % $step === 0 ? substr($d, 5) : '' }}</div>@endforeach
            </div>
        </section>
        <section class="card" aria-labelledby="gr-week">
            <h2 id="gr-week" class="font-bold">{{ __('حسب يوم الأسبوع') }}</h2>
            <div class="mt-3 space-y-2 text-sm">
                @foreach ($r['attendance']['weekdays'] as $i => $n)
                    <div class="flex items-center gap-3"><span class="w-20 shrink-0">{{ __($weekdays[$i]) }}</span><div class="h-2.5 flex-1 rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-2.5 rounded-full bg-slate-900 dark:bg-white" style="width: {{ round($n / $weekMax * 100) }}%"></div></div><span class="w-10 text-end tabular-nums">{{ $n }}</span></div>
                @endforeach
            </div>
        </section>
    </div>

    <section class="card mb-4" aria-labelledby="gr-hours">
        <h2 id="gr-hours" class="font-bold">{{ __('ساعات الذروة') }}</h2>
        <div class="mt-4 flex h-28 items-end gap-0.5" dir="ltr">
            @foreach ($r['attendance']['hours'] as $h => $n)
                <div class="flex h-full min-w-0 flex-1 items-end" title="{{ sprintf('%02d:00', $h) }}: {{ $n }}"><div @class(['w-full rounded-t', 'bg-slate-900 dark:bg-white' => $n === $hourMax && $n, 'bg-slate-400 dark:bg-slate-500' => $n !== $hourMax]) style="height: {{ $n ? max(3, round($n / $hourMax * 100)) : 0 }}%"></div></div>
            @endforeach
        </div>
        <div class="mt-1 flex gap-0.5 text-[10px] text-slate-500 tabular-nums" dir="ltr">
            @foreach (range(0, 23) as $h)<div class="min-w-0 flex-1 text-center">{{ $h % 3 === 0 ? sprintf('%02d', $h) : '' }}</div>@endforeach
        </div>
    </section>

    {{-- قوائم المتابعة: للتواصل والتجديد --}}
    <div class="mb-4 grid gap-4 xl:grid-cols-3">
        @foreach ([
            ['expiring', __('تنتهي خلال 14 يومًا'), __('لا عضويات تنتهي قريبًا.')],
            ['lapsed', __('انتهت خلال 30 يومًا ولم تُجدَّد'), __('كل من انتهت عضويته جدّد.')],
            ['idle', __('منقطعون عن الحضور'), __('كل المشتركين النشطين حضروا خلال 14 يومًا.')],
        ] as [$key, $title, $empty])
            <section class="card !p-0" aria-labelledby="gr-{{ $key }}">
                <div class="flex items-baseline justify-between gap-2 px-4 pt-4">
                    <h2 id="gr-{{ $key }}" class="font-bold">{{ $title }}</h2>
                    <span class="badge tabular-nums">{{ $key === 'idle' ? $r['idle_count'] : $r[$key]->count() }}</span>
                </div>
                @if ($key === 'idle')<p class="px-4 text-xs text-slate-500">{{ __('عضوية نشطة بلا زيارة منذ 14 يومًا أو أكثر.') }}</p>@endif
                <ul class="mt-2 max-h-96 divide-y divide-slate-100 overflow-y-auto dark:divide-slate-800">
                    @forelse ($r[$key] as $m)
                        <li class="flex items-center gap-3 px-4 py-2.5 text-sm">
                            <div class="min-w-0 flex-1">
                                <a href="{{ route('gym.show', $m) }}" class="block truncate font-semibold">{{ $m->holderName() }}</a>
                                <div class="truncate text-xs text-slate-500">{{ $m->plan->displayName() }}@if ($m->party?->phone) · <a href="tel:{{ $m->party->phone }}" dir="ltr" class="underline-offset-2 hover:underline">{{ $m->party->phone }}</a>@endif</div>
                            </div>
                            <div class="shrink-0 text-end text-xs">
                                @if ($key === 'idle')
                                    <div class="text-slate-500">{{ __('آخر زيارة') }}</div><div class="tabular-nums" dir="ltr">{{ $lastVisit($m) }}</div>
                                @else
                                    <div class="text-slate-500">{{ $key === 'expiring' ? __('تنتهي في') : __('انتهت في') }}</div><div class="tabular-nums" dir="ltr">{{ $m->ends_on->format('Y-m-d') }}</div>
                                @endif
                            </div>
                        </li>
                    @empty
                        <li class="px-4 py-8 text-center text-sm text-slate-500">{{ $empty }}</li>
                    @endforelse
                </ul>
            </section>
        @endforeach
    </div>

    <div class="grid gap-4 xl:grid-cols-2">
        <section class="card !p-0" aria-labelledby="gr-plans">
            <h2 id="gr-plans" class="px-4 pt-4 font-bold">{{ __('الباقات') }}</h2>
            <div class="overflow-x-auto">
                <table class="table w-full text-sm">
                    <thead><tr><th>{{ __('الباقة') }}</th><th class="text-end">{{ __('نشطة الآن') }}</th><th class="text-end">{{ __('جديدة') }}</th><th class="text-end">{{ __('تمديدات') }}</th></tr></thead>
                    <tbody>
                        @forelse ($r['plans'] as $p)
                            <tr>
                                <td>{{ $p['plan']->displayName() }}@if ($p['plan']->category)<div class="text-xs text-slate-500">{{ $p['plan']->displayCategory() }}</div>@endif</td>
                                <td class="text-end tabular-nums"><a href="{{ route('gym.index', ['state' => 'active', 'plan' => $p['plan']->public_id]) }}">{{ $p['active'] }}</a></td>
                                <td class="text-end tabular-nums">{{ $p['new'] }}</td>
                                <td class="text-end tabular-nums">{{ $p['extended'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-8 text-center text-slate-500">{{ __('لا باقات.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <section class="card !p-0" aria-labelledby="gr-trainers">
            <h2 id="gr-trainers" class="px-4 pt-4 font-bold">{{ __('المدربون والحصص') }}</h2>
            <p class="px-4 text-xs text-slate-500">{{ __('مواعيد المشتركين المغطاة بعضوياتهم في الفترة.') }}</p>
            <div class="overflow-x-auto">
                <table class="table w-full text-sm">
                    <thead><tr><th>{{ __('المدرب') }}</th><th>{{ __('الخدمة') }}</th><th class="text-end">{{ __('المواعيد') }}</th><th class="text-end">{{ __('حضر') }}</th><th class="text-end">{{ __('لم يحضر') }}</th></tr></thead>
                    <tbody>
                        @forelse ($r['trainers'] as $t)
                            <tr>
                                <td>{{ $t['provider']?->displayName() }}</td>
                                <td>{{ $t['service']?->displayName() }}<div class="text-xs text-slate-500">{{ $t['service']?->gym_cover === 'pt' ? __('تدريب شخصي') : __('حصة جماعية') }}</div></td>
                                <td class="text-end tabular-nums">{{ $t['total'] }}</td>
                                <td class="text-end tabular-nums">{{ $t['arrived'] }}</td>
                                <td class="text-end tabular-nums">{{ $t['no_show'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-8 text-center text-slate-500">{{ __('لا مواعيد للمشتركين في هذه الفترة.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    @if ($r['denied']->isNotEmpty())
        <section class="card mt-4" aria-labelledby="gr-denied">
            <h2 id="gr-denied" class="font-bold">{{ __('أسباب رفض الدخول') }}</h2>
            <div class="mt-3 flex flex-wrap gap-2 text-sm">
                @foreach ($r['denied'] as $reason => $n)<span class="badge">{{ __(\App\Models\GymCheckin::REASONS[$reason] ?? $reason) }} · <span class="tabular-nums">{{ $n }}</span></span>@endforeach
            </div>
        </section>
    @endif
</x-layouts.app>
