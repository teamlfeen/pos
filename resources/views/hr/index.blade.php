@php use App\Models\Employee; @endphp
<x-layouts.app title="الموظفين" subtitle="ملفات الموظفين ووثائقهم ورواتبهم في كل الفروع">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-employee')">+ موظف</button>
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-3 xl:grid-cols-6">
        <x-stat label="على رأس العمل" :value="$stats['active']" />
        <x-stat label="السعودة" :value="($stats['active'] ? round($stats['saudi'] / $stats['active'] * 100) : 0).'%'" :hint="$stats['saudi'].' سعودي'" />
        <x-stat label="حضور اليوم" :value="$stats['present'].' / '.$stats['active']" />
        <x-stat label="في إجازة اليوم" :value="$stats['on_leave']" />
        <x-stat label="وثائق تنتهي خلال 60 يومًا" :value="$stats['alerts']" :tone="$stats['alerts'] ? 'warn' : null" />
        <x-stat label="الرواتب الشهرية" :value="$stats['payroll']" money hint="إجمالي الأساسي والبدلات" />
    </div>

    @if ($alerts->isNotEmpty())
        <div class="card mb-4 !p-4">
            <div class="mb-3 flex items-center justify-between"><h2 class="font-bold">تنبيهات الوثائق</h2><a href="{{ route('hr.index', ['docs' => 'expiring']) }}" class="text-sm text-slate-500 hover:underline">عرض الكل</a></div>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($alerts as [$e, $docs])
                    <a href="{{ route('hr.employees.show', $e) }}" class="rounded-xl border border-slate-200 p-3 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/40">
                        <div class="mb-1 font-semibold">{{ $e->name }}</div>
                        @foreach ($docs as [$label, $date, $left])
                            <div class="flex items-center justify-between gap-2 text-sm"><span class="text-slate-500">{{ $label }}</span><span @class(['badge', 'badge-bad' => $left < 0, 'badge-warn' => $left >= 0])>{{ $left < 0 ? 'منتهية منذ '.abs($left).' يوم' : 'بعد '.$left.' يوم' }}</span></div>
                        @endforeach
                    </a>
                @endforeach
            </div>
        </div>
    @endif

        <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 !p-3">
            <div class="min-w-56 flex-1"><label class="label !text-xs">بحث</label><input name="q" value="{{ request('q') }}" class="input" placeholder="الاسم، الرقم الوظيفي، الهوية، الجوال، المسمى"></div>
            <div><label class="label !text-xs">الفرع</label><select name="branch" class="input !w-40"><option value="">الكل</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(request('branch') == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
            <div><label class="label !text-xs">القسم</label><select name="department" class="input !w-36"><option value="">الكل</option>@foreach ($departments as $d)<option value="{{ $d->id }}" @selected(request('department') == $d->id)>{{ $d->name }}</option>@endforeach</select></div>
            <div><label class="label !text-xs">الجنسية</label><select name="nationality" class="input !w-32"><option value="">الكل</option><option value="saudi" @selected(request('nationality') === 'saudi')>سعودي</option><option value="foreign" @selected(request('nationality') === 'foreign')>غير سعودي</option></select></div>
            <div><label class="label !text-xs">الحالة</label><select name="status" class="input !w-36">@foreach (Employee::STATUSES + ['all' => 'الكل'] as $k => $l)<option value="{{ $k }}" @selected(request('status', 'active') === $k)>{{ $l }}</option>@endforeach</select></div>
            <label class="flex h-10 items-center gap-1.5 text-sm"><input type="checkbox" name="docs" value="expiring" @checked(request('docs') === 'expiring')> وثائق تنتهي</label>
            <button class="btn btn-primary">بحث</button>
        </form>

        <div class="card overflow-x-auto !p-0">
            <table class="table">
                <thead><tr><th>الموظف</th><th>الفرع / القسم</th><th>الجنسية والهوية</th><th>المباشرة</th><th class="text-end">الراتب</th><th>الحالة</th></tr></thead>
                <tbody>
                @forelse ($employees as $e)
                    @php $docAlerts = $e->documentAlerts(); @endphp
                    <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/40" onclick="location.href='{{ route('hr.employees.show', $e) }}'">
                        <td class="min-w-44">
                            <div class="flex items-center gap-3">
                                <div class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-100 text-sm font-bold dark:bg-slate-800">{{ mb_substr($e->name, 0, 1) }}</div>
                                <div><a href="{{ route('hr.employees.show', $e) }}" class="font-semibold hover:underline">{{ $e->name }}</a><div class="text-xs text-slate-500"><span dir="ltr">{{ $e->code }}</span> · {{ $e->job_title ?? '—' }}</div></div>
                            </div>
                        </td>
                        <td class="whitespace-nowrap">{{ $e->branch->name }}<div class="text-xs text-slate-500">{{ $e->department?->name ?? '—' }}</div></td>
                        <td class="whitespace-nowrap">{{ $e->nationalityLabel() }}@if ($e->age()) <span class="text-xs text-slate-500">· {{ $e->age() }} سنة</span>@endif
                            <div class="text-xs text-slate-500"><span dir="ltr">{{ $e->id_number ?? '—' }}</span>@foreach ($docAlerts as [$label, $date, $left]) <span @class(['badge !px-1.5 !py-0', 'badge-bad' => $left < 0, 'badge-warn' => $left >= 0])>{{ $label }} {{ $left < 0 ? 'منتهية' : 'بعد '.$left.' يوم' }}</span>@endforeach</div></td>
                        <td class="whitespace-nowrap tabular-nums">{{ $e->hire_date->format('Y-m-d') }}<div class="text-xs text-slate-500">{{ Employee::EMPLOYMENT_TYPES[$e->employment_type] ?? '' }}</div></td>
                        <td class="whitespace-nowrap text-end tabular-nums font-semibold">{{ number_format($e->gross(), 2) }}</td>
                        <td class="whitespace-nowrap"><span class="badge {{ $e->statusBadge() }}">{{ $onLeave->contains($e->id) ? 'في إجازة' : Employee::STATUSES[$e->status] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center text-slate-500">لا يوجد موظفون مطابقون للبحث.</td></tr>
                @endforelse
                </tbody>
            </table>
            <div class="p-4">{{ $employees->links() }}</div>
        </div>

    @include('hr._form')
</x-layouts.app>
