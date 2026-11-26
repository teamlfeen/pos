<x-layouts.app title="العملاء والموردين">
    <div class="mb-4 flex flex-wrap gap-2">
        @foreach (['' => 'الكل', 'customers' => 'العملاء', 'companies' => 'الشركات', 'suppliers' => 'الموردين'] as $key => $label)
            <a href="{{ route('parties', array_filter(['type' => $key])) }}" @class(['btn', 'btn-primary' => $type == $key, 'btn-ghost' => $type != $key])>{{ $label }}</a>
        @endforeach
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>الرمز</th><th>الاسم</th><th>النوع</th><th>الصفة</th><th>الجوال</th><th>الرقم الضريبي</th><th class="text-end">الرصيد</th></tr></thead>
            <tbody>
            @forelse ($parties as $party)
                <tr>
                    <td class="tabular-nums text-slate-500">{{ $party->code }}</td>
                    <td class="font-medium">{{ $party->name }}</td>
                    <td>{{ \App\Models\Party::KINDS[$party->kind] }}</td>
                    <td class="space-x-1 space-x-reverse">
                        @if ($party->is_customer)<span class="badge bg-brand-50 text-brand-700 dark:bg-brand-700/20 dark:text-brand-100">عميل</span>@endif
                        @if ($party->is_supplier)<span class="badge bg-violet-100 text-violet-700 dark:bg-violet-900/40 dark:text-violet-300">مورد</span>@endif
                    </td>
                    <td dir="ltr" class="text-end tabular-nums">{{ $party->phone }}</td>
                    <td dir="ltr" class="text-end tabular-nums">{{ $party->vat_number ?? '—' }}</td>
                    <td class="text-end tabular-nums">{{ number_format($party->balance, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-slate-500">لا يوجد سجلات.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $parties->links() }}</div>
    </div>
</x-layouts.app>
