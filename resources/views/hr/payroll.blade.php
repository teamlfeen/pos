@php use App\Models\PayrollRun; @endphp
<x-layouts.app title="مسيرات الرواتب" subtitle="مسير شهري لكل الفروع أو لفرع: الغياب والتأخير والإضافي والتأمينات، ثم الاعتماد والصرف">
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="card overflow-x-auto !p-0 xl:col-span-2">
            <table class="table">
                <thead><tr><th>المسير</th><th>الشهر</th><th>الفرع</th><th>الموظفين</th><th class="text-end">الإجمالي</th><th class="text-end">الاستقطاعات</th><th class="text-end">الصافي</th><th>الحالة</th></tr></thead>
                <tbody>
                @forelse ($runs as $r)
                    <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/40" onclick="location.href='{{ route('hr.payroll.show', $r) }}'">
                        <td class="whitespace-nowrap"><a href="{{ route('hr.payroll.show', $r) }}" class="font-semibold hover:underline" dir="ltr">{{ $r->number }}</a></td>
                        <td class="whitespace-nowrap">{{ $r->monthLabel() }}</td>
                        <td class="whitespace-nowrap">{{ $r->branch?->name ?? 'كل الفروع' }}</td>
                        <td class="tabular-nums">{{ $r->items_count }}</td>
                        <td class="text-end tabular-nums">{{ number_format((float) $r->total_gross, 2) }}</td>
                        <td class="text-end tabular-nums">{{ number_format((float) $r->total_deductions, 2) }}</td>
                        <td class="text-end tabular-nums font-bold">{{ number_format((float) $r->total_net, 2) }}</td>
                        <td class="whitespace-nowrap"><span class="badge {{ $r->statusBadge() }}">{{ PayrollRun::STATUSES[$r->status] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-10 text-center text-slate-500">لا توجد مسيرات بعد. أنشئ مسير الشهر من اليسار.</td></tr>
                @endforelse
                </tbody>
            </table>
            <div class="p-4">{{ $runs->links() }}</div>
        </div>

        <form method="POST" action="{{ route('hr.payroll.store') }}" class="card h-fit space-y-3">
            @csrf
            <h2 class="font-bold">مسير جديد</h2>
            <div><label class="label">الشهر</label><input type="month" name="month" value="{{ old('month', $defaultMonth) }}" class="input" required></div>
            <div><label class="label">الفرع</label><select name="branch_id" class="input"><option value="">كل الفروع</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->code }} — {{ $b->name }}</option>@endforeach</select></div>
            <p class="text-xs leading-relaxed text-slate-500">يُحسب لكل موظف: الراتب بنسبة أيام خدمته في الشهر، وخصم الغياب بدون عذر والإجازة بدون راتب (الأجر اليومي = الإجمالي ÷ 30)، وخصم دقائق التأخير، والإضافي (أجر الساعة + 50% من الأساسي)، وحصة التأمينات. ويمكنك إضافة مكافأة أو سلفة لكل موظف قبل الاعتماد.</p>
            <button class="btn btn-primary w-full">إنشاء المسير</button>
        </form>
    </div>
</x-layouts.app>
