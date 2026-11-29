@php
    use App\Models\Employee;
    $docs = $e->documents();
    $worst = collect($docs)->pluck('tone')->filter()->sortBy(fn ($t) => ['bad' => 0, 'warn' => 1, 'good' => 2][$t])->first();
    $years = intdiv($e->serviceDays(), 365);
    $months = intdiv($e->serviceDays() % 365, 30);
@endphp
<x-peek :title="$e->name" :avatar="mb_substr($e->name, 0, 1)" :badge="__(Employee::STATUSES[$e->status])" :tone="$e->statusBadge() === 'badge-good' ? 'good' : ($e->statusBadge() === 'badge-warn' ? 'warn' : 'bad')"
    :subtitle="$e->code.' · '.($e->job_title ?? __('بدون مسمى')).' · '.$e->branch->name.($e->department ? ' / '.$e->department->name : '')" :href="route('hr.employees.show', $e)">
    <section>
        <div class="mb-2 flex items-center justify-between">
            <h4 class="font-bold">{{ __('الوثائق') }}</h4>
            @if ($worst === 'bad')<span class="badge badge-bad">{{ __('وثائق منتهية') }}</span>@elseif ($worst === 'warn')<span class="badge badge-warn">{{ __('وثائق تنتهي قريبًا') }}</span>@elseif ($worst)<span class="badge badge-good">{{ __('كل الوثائق سارية') }}</span>@endif
        </div>
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach ($docs as $d)
                <div @class(['rounded-xl border p-3',
                    'border-rose-200 bg-rose-50/60 dark:border-rose-900 dark:bg-rose-950/30' => $d['tone'] === 'bad',
                    'border-amber-200 bg-amber-50/60 dark:border-amber-900 dark:bg-amber-950/30' => $d['tone'] === 'warn',
                    'border-slate-200 dark:border-slate-800' => ! in_array($d['tone'], ['bad', 'warn'], true)])>
                    <div class="flex items-start justify-between gap-2">
                        <span class="text-sm font-semibold">{{ $d['label'] }}</span>
                        <span @class(['badge shrink-0', 'badge-'.$d['tone'] => $d['tone']])>{{ $d['status'] }}</span>
                    </div>
                    <div class="mt-2 flex items-end justify-between gap-2 text-sm">
                        <span class="truncate text-slate-500" dir="ltr">{{ $d['number'] ?? '' }}</span>
                        <span class="shrink-0 text-end"><span class="block text-[11px] text-slate-500">{{ __('تاريخ الانتهاء') }}</span><b class="tabular-nums" dir="ltr">{{ $d['date']?->format('Y-m-d') ?? '—' }}</b></span>
                    </div>
                </div>
            @endforeach
            @if ($visa = $e->openExitVisa())
                <div @class(['rounded-xl border p-3', 'border-rose-200 bg-rose-50/60 dark:border-rose-900 dark:bg-rose-950/30' => $visa->state() === 'overdue',
                    'border-amber-200 bg-amber-50/60 dark:border-amber-900 dark:bg-amber-950/30' => $visa->state() === 'out', 'border-slate-200 dark:border-slate-800' => ! in_array($visa->state(), ['out', 'overdue'], true)])>
                    <div class="flex items-start justify-between gap-2">
                        <span class="text-sm font-semibold">{{ __('تأشيرة خروج وعودة :type', ['type' => $visa->typeLabel()]) }}</span>
                        <span class="badge shrink-0 {{ $visa->stateBadge() }}">{{ $visa->stateLabel() }}</span>
                    </div>
                    <div class="mt-2 flex items-end justify-between gap-2 text-sm">
                        <span class="truncate text-slate-500" dir="ltr">{{ $visa->number ?? '' }}</span>
                        <span class="shrink-0 text-end"><span class="block text-[11px] text-slate-500">{{ __('العودة المتوقعة') }}</span><b class="tabular-nums" dir="ltr">{{ $visa->return_by?->format('Y-m-d') ?? '—' }}</b></span>
                    </div>
                </div>
            @endif
        </div>
    </section>

    <section class="grid gap-x-6 gap-y-5 sm:grid-cols-2">
        <div>
            <h4 class="mb-2 font-bold">{{ __('البيانات الشخصية') }}</h4>
            <dl class="peek-dl">
                <dt>{{ __('الجنسية') }}</dt><dd>{{ __($e->nationalityLabel()) }}</dd>
                <dt>{{ __(Employee::ID_TYPES[$e->id_type] ?? 'الهوية') }}</dt><dd dir="ltr">{{ $e->id_number ?? '—' }}</dd>
                <dt>{{ __('الجوال') }}</dt><dd dir="ltr">@if ($e->phone)<a href="tel:{{ $e->phone }}" class="hover:underline">{{ $e->phone }}</a>@else—@endif</dd>
                <dt>{{ __('العمر') }}</dt><dd>{{ $e->age() ? __(':count سنة', ['count' => $e->age()]) : '—' }}</dd>
                @if ($e->profession_on_iqama)<dt>{{ __('المهنة في الإقامة') }}</dt><dd>{{ $e->profession_on_iqama }}</dd>@endif
                <dt>{{ __('التأمين الطبي') }}</dt><dd>{{ $e->insurance_provider ?? '—' }}@if ($e->insurance_class) · {{ __('فئة') }} {{ $e->insurance_class }}@endif</dd>
            </dl>
        </div>
        <div>
            <h4 class="mb-2 font-bold">{{ __('العمل') }}</h4>
            <dl class="peek-dl">
                <dt>{{ __('جهة العمل') }}</dt><dd>{{ $e->employerLabel() }}</dd>
                <dt>{{ __('نوع الدوام') }}</dt><dd>{{ __(Employee::EMPLOYMENT_TYPES[$e->employment_type] ?? '—') }}</dd>
                <dt>{{ __('المباشرة') }}</dt><dd><span dir="ltr" class="tabular-nums">{{ $e->hire_date->format('Y-m-d') }}</span></dd>
                <dt>{{ __('مدة الخدمة') }}</dt><dd>{{ __(':years سنة :months شهر', ['years' => $years, 'months' => $months]) }}</dd>
                <dt>{{ __('التأمينات الاجتماعية') }}</dt><dd>{{ $e->gosi_registered ? __('مسجّل') : __('غير مسجّل') }}</dd>
                @if ($e->end_date)<dt>{{ __('انتهاء الخدمة') }}</dt><dd><span dir="ltr">{{ $e->end_date->format('Y-m-d') }}</span></dd>@endif
            </dl>
        </div>
    </section>

    <section class="grid grid-cols-2 gap-2 text-center sm:grid-cols-3">
        @if ($duty)<div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50"><div class="text-xs text-slate-500">{{ __('الدوام اليوم') }}</div><span class="badge {{ $duty['badge'] }}">{{ $duty['label'] }}</span>@if ($duty['note'])<div class="mt-1 text-[11px] text-slate-500">{{ $duty['note'] }}</div>@endif</div>@endif
        @can('hr-salaries')<div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50"><div class="text-xs text-slate-500">{{ __('الراتب الشهري') }}</div><b class="tabular-nums">{{ number_format($e->gross(), 2) }}</b></div>@endcan
        @if ($balance['tracked'])<div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50"><div class="text-xs text-slate-500">{{ __('رصيد الإجازة') }}</div><b class="tabular-nums">{{ __(':count يوم', ['count' => $balance['balance']]) }}</b></div>@endif
        <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50"><div class="text-xs text-slate-500">{{ __('السلف المتبقية') }}</div><b @class(['tabular-nums', 'text-amber-600 dark:text-amber-400' => $advance > 0])>{{ number_format($advance, 2) }}</b></div>
    </section>

    <x-slot:actions>
        @can('hr-employees-manage')<button type="button" class="btn btn-ghost border border-slate-200 dark:border-slate-700" data-peek-close onclick='openForm("dlg-employee", {{ json_encode($e->formValues()) }}, "{{ route('hr.employees.update', $e) }}")'>{{ __('تعديل البيانات') }}</button>@endcan
    </x-slot:actions>
</x-peek>
