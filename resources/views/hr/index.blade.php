@php use App\Models\Employee; use App\Services\DutyStatus; @endphp
<x-layouts.app :title="__('الموظفين')" :subtitle="__('ملفات الموظفين ووثائقهم ورواتبهم في كل الفروع')">
    <x-slot:actions>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'xlsx', 'page' => null]) }}" class="btn btn-ghost" title="{{ __('تصدير القائمة الحالية إلى Excel بالتصفية والبحث الحاليين، وبأعمدة قالب الاستيراد') }}">{{ __('تصدير Excel') }}</a>
        @can('hr-employees-manage')
        <a href="{{ route('imports.index', ['type' => 'employees']) }}" class="btn btn-ghost">{{ __('استيراد') }}</a>
        <button type="button" class="btn btn-ghost" onclick='openForm("dlg-hr-settings", {{ json_encode(['leave_balance' => $hrSettings['leave_balance'] ? '1' : '0']) }}, "{{ route('hr.settings') }}")'>{{ __('الإعدادات') }}</button>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-employee')">{{ __('+ موظف') }}</button>
        @endcan
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-3 xl:grid-cols-6">
        <x-stat :label="__('على رأس العمل')" :value="$stats['active']" />
        <x-stat :label="__('السعودة')" :value="($stats['active'] ? round($stats['saudi'] / $stats['active'] * 100) : 0).'%'" :hint="__(':count سعودي', ['count' => $stats['saudi']])" />
        <x-stat :label="__('حضور اليوم')" :value="$stats['present'].' / '.$stats['active']" />
        <x-stat :label="__('في إجازة اليوم')" :value="$stats['on_leave']" :hint="$stats['abroad'] ? __(':count خارج المملكة', ['count' => $stats['abroad']]) : null" />
        <x-stat :label="__('وثائق تنتهي خلال 60 يومًا')" :value="$stats['alerts']" :tone="$stats['alerts'] ? 'warn' : null" />
        @can('hr-salaries')<x-stat :label="__('الرواتب الشهرية')" :value="$stats['payroll']" money :hint="__('إجمالي الأساسي والبدلات')" />@endcan
    </div>

    @if ($alerts->isNotEmpty())
        <div class="card mb-4 !p-4">
            <div class="mb-3 flex items-center justify-between"><h2 class="font-bold">{{ __('تنبيهات الوثائق') }}</h2><a href="{{ route('hr.index', ['docs' => 'expiring']) }}" class="text-sm text-slate-500 hover:underline">{{ __('عرض الكل') }}</a></div>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($alerts as [$e, $docs])
                    <a href="{{ route('hr.employees.show', $e) }}" data-peek="{{ route('hr.employees.show', $e) }}" class="rounded-xl border border-slate-200 p-3 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/40">
                        <div class="mb-1 font-semibold">{{ $e->name }}</div>
                        @foreach ($docs as [$label, $date, $left])
                            <div class="flex items-center justify-between gap-2 text-sm"><span class="text-slate-500">{{ __($label) }}</span><span @class(['badge shrink-0 whitespace-nowrap', 'badge-bad' => $left < 0, 'badge-warn' => $left >= 0])>{{ $left < 0 ? __('منتهية منذ :count يوم', ['count' => abs($left)]) : __('بعد :count يوم', ['count' => $left]) }}</span></div>
                        @endforeach
                    </a>
                @endforeach
            </div>
        </div>
    @endif

        <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 !p-3">
            <div class="min-w-56 flex-1"><label class="label !text-xs">{{ __('بحث') }}</label><input name="q" value="{{ request('q') }}" class="input" placeholder="{{ __('الاسم، الرقم الوظيفي، الهوية، الجوال، المسمى') }}"></div>
            <div><label class="label !text-xs">{{ __('الفرع') }}</label><select name="branch" class="input !w-40"><option value="">{{ __('الكل') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(request('branch') == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
            <div><label class="label !text-xs">{{ __('القسم') }}</label><select name="department" class="input !w-36"><option value="">{{ __('الكل') }}</option>@foreach ($departments as $d)<option value="{{ $d->id }}" @selected(request('department') == $d->id)>{{ $d->name }}</option>@endforeach</select></div>
            <div><label class="label !text-xs">{{ __('الجنسية') }}</label><select name="nationality" class="input !w-40"><option value="">{{ __('الكل') }}</option>
                @if ($nationalities->count() > 1 && $nationalities->has('SA'))<option value="foreign" @selected(request('nationality') === 'foreign')>{{ __('غير سعودي') }} ({{ $nationalities->except('SA')->sum('count') }})</option>@endif
                @foreach ($nationalities as $code => $n)<option value="{{ $code }}" @selected(request('nationality') === $code || ($code === 'SA' && request('nationality') === 'saudi'))>{{ $n['label'] }} ({{ $n['count'] }})</option>@endforeach</select></div>
            <div><label class="label !text-xs">{{ __('الحالة الوظيفية') }}</label><select name="status" class="input !w-36">@foreach (Employee::STATUSES + ['all' => 'الكل'] as $k => $l)<option value="{{ $k }}" @selected(request('status', 'active') === $k)>{{ __($l) }}</option>@endforeach</select></div>
            <div><label class="label !text-xs">{{ __('الدوام اليوم') }}</label><select name="duty" class="input !w-36"><option value="">{{ __('الكل') }}</option>@foreach (DutyStatus::STATES as $k => [$l])@continue(! isset($dutyCounts[$k]) && request('duty') !== $k)<option value="{{ $k }}" @selected(request('duty') === $k)>{{ __($l) }} ({{ $dutyCounts[$k] ?? 0 }})</option>@endforeach</select></div>
            <label class="flex h-10 items-center gap-1.5 text-sm"><input type="checkbox" name="docs" value="expiring" @checked(request('docs') === 'expiring')> {{ __('وثائق تنتهي') }}</label>
            <button class="btn btn-primary">{{ __('بحث') }}</button>
        </form>

        <div class="card overflow-x-auto !p-0">
            <table class="table" data-cols="hr-employees">
                <thead><tr><th>{{ __('الموظف') }}</th><th>{{ __('الفرع / القسم') }}</th><th>{{ __('الجنسية والهوية') }}</th><th>{{ __('أقرب انتهاء') }}</th>@foreach (Employee::DOCUMENTS as $label)<th data-col-hidden>{{ __('انتهاء :doc', ['doc' => __($label)]) }}</th>@endforeach<th data-col-hidden>{{ __('المباشرة') }}</th>@can('hr-salaries')<th class="text-end">{{ __('الراتب') }}</th>@endcan<th>{{ __('الحالة الوظيفية') }}</th><th>{{ __('الدوام اليوم') }}</th></tr></thead>
                <tbody>
                @forelse ($employees as $e)
                    <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/40" data-peek="{{ route('hr.employees.show', $e) }}">
                        <td class="min-w-44">
                            <div class="flex items-center gap-3">
                                <div class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-100 text-sm font-bold dark:bg-slate-800">{{ mb_substr($e->name, 0, 1) }}</div>
                                <div><a href="{{ route('hr.employees.show', $e) }}" data-peek-link class="font-semibold hover:underline">{{ $e->name }}</a><div class="text-xs text-slate-500"><span dir="ltr">{{ $e->code }}</span> · {{ $e->job_title ?? '—' }}</div></div>
                            </div>
                        </td>
                        <td class="whitespace-nowrap">{{ $e->branch->name }}<div class="text-xs text-slate-500">{{ $e->department?->name ?? '—' }}</div></td>
                        <td class="whitespace-nowrap">{{ __($e->nationalityLabel()) }}@if ($e->age()) <span class="text-xs text-slate-500">· {{ __(':count سنة', ['count' => $e->age()]) }}</span>@endif
                            <div class="text-xs text-slate-500"><span dir="ltr">{{ $e->id_number ?? '—' }}</span></div></td>
                        @php $docs = $e->documents(); $near = collect($docs)->filter(fn ($d) => $d['date'])->sortBy('left')->first(); @endphp
                        <td class="whitespace-nowrap">@if ($near)<span class="tabular-nums" dir="ltr">{{ $near['date']->format('Y-m-d') }}</span><div class="mt-0.5 text-xs"><span class="text-slate-500">{{ $near['label'] }}</span> <span @class(['badge !px-1.5 !py-0', 'badge-'.$near['tone'] => $near['tone']])>{{ $near['status'] }}</span></div>@else<span class="text-slate-400">—</span>@endif</td>
                        @foreach ($docs as $d)<td class="whitespace-nowrap">@if ($d['date'])<span class="tabular-nums" dir="ltr">{{ $d['date']->format('Y-m-d') }}</span> <span @class(['badge !px-1.5 !py-0', 'badge-'.$d['tone'] => $d['tone']])>{{ $d['left'] < 0 ? __('منتهية') : __(':count يوم', ['count' => $d['left']]) }}</span>@else<span class="text-slate-400">—</span>@endif</td>@endforeach
                        <td class="whitespace-nowrap tabular-nums">{{ $e->hire_date->format('Y-m-d') }}<div class="text-xs text-slate-500">{{ __(Employee::EMPLOYMENT_TYPES[$e->employment_type] ?? '') }}</div></td>
                        @can('hr-salaries')<td class="whitespace-nowrap text-end tabular-nums font-semibold">{{ number_format($e->gross(), 2) }}</td>@endcan
                        <td class="whitespace-nowrap"><span class="badge {{ $e->statusBadge() }}">{{ __(Employee::STATUSES[$e->status]) }}</span></td>
                        <td class="whitespace-nowrap">@if ($d = $duty[$e->id] ?? null)<span class="badge {{ $d['badge'] }}" @if ($d['note']) title="{{ $d['note'] }}" @endif>{{ $d['label'] }}</span>@else<span class="text-slate-400">—</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="12" class="py-10 text-center text-slate-500">{{ __('لا يوجد موظفون مطابقون للبحث.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
            <div class="p-4">{{ $employees->links() }}</div>
        </div>

    @include('hr._form')
    @can('hr-employees-manage')
    <x-form-dialog id="dlg-hr-settings" :label="__('إعدادات الموظفين')" :action="route('hr.settings')">
        <div class="fd-sec">{{ __('رصيد الإجازة السنوية') }}</div>
        <label class="sm:col-span-2 flex items-start gap-2 text-sm"><input required type="radio" name="leave_balance" value="1" class="mt-1"><span><b>{{ __('متابعة الرصيد') }}</b><span class="block text-slate-500">{{ __('يُحسب لكل موظف رصيد من استحقاقه السنوي، وتُخصم منه الإجازة السنوية ولا تتجاوزه، ويدخل الباقي في تسوية نهاية الخدمة.') }}</span></span></label>
        <label class="sm:col-span-2 flex items-start gap-2 text-sm"><input required type="radio" name="leave_balance" value="0" class="mt-1"><span><b>{{ __('بلا رصيد') }}</b><span class="block text-slate-500">{{ __('تُسجَّل الإجازات دون حد ولا خصم، ولا يظهر الرصيد في ملف الموظف ولا في تطبيقه.') }}</span></span></label>
    </x-form-dialog>
    @endcan
</x-layouts.app>
