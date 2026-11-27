<x-layouts.app title="العملاء والموردين">
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat label="العملاء" :value="$summary['customers']" />
        <x-stat label="الشركات" :value="$summary['companies']" hint="عملاء وموردين بسجل تجاري" />
        <x-stat label="الموردين" :value="$summary['suppliers']" />
        <x-stat label="مستحق لنا" :value="$summary['receivable']" money tone="warn" :hint="$summary['debtors'].' عميل عليهم مبالغ'" />
        <x-stat label="مستحق علينا" :value="$summary['payable']" money tone="bad" hint="للموردين" />
    </div>
    <div class="mb-4 flex flex-wrap items-center gap-2">
        @foreach (['' => 'الكل', 'customers' => 'العملاء', 'companies' => 'الشركات', 'suppliers' => 'الموردين', 'debtors' => 'عليهم مبالغ'] as $key => $label)
            <a href="{{ route('parties', array_filter(['type' => $key, 'q' => $q])) }}" @class(['btn', 'btn-primary' => $type == $key, 'btn-ghost' => $type != $key])>{{ $label }}</a>
        @endforeach
        <form method="GET" class="ms-auto flex gap-2">
            @if ($type)<input type="hidden" name="type" value="{{ $type }}">@endif
            <input name="q" value="{{ $q }}" class="input w-64" placeholder="الاسم، الجوال، الرقم الضريبي">
        </form>
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-party", {kind: "individual", is_customer: 1})'>+ عميل / مورد</button>
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>الرمز</th><th>الاسم</th><th>النوع</th><th>الصفة</th><th>الجوال</th><th>الرقم الضريبي</th><th class="text-end">الرصيد</th><th></th></tr></thead>
            <tbody>
            @forelse ($parties as $party)
                <tr>
                    <td class="tabular-nums text-slate-500">{{ $party->code }}</td>
                    <td class="font-medium"><a href="{{ route('parties.show', $party) }}" class="hover:underline">{{ $party->name }}</a></td>
                    <td>{{ \App\Models\Party::KINDS[$party->kind] }}</td>
                    <td class="space-x-1 space-x-reverse">
                        @if ($party->is_customer)<span class="badge bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300">عميل</span>@endif
                        @if ($party->is_supplier)<span class="badge border border-slate-300 text-slate-700 dark:border-slate-600 dark:text-slate-300">مورد</span>@endif
                    </td>
                    <td dir="ltr" class="text-end tabular-nums">{{ $party->phone }}</td>
                    <td dir="ltr" class="text-end tabular-nums">{{ $party->vat_number ?? '—' }}</td>
                    <td @class(['text-end font-semibold tabular-nums', 'text-amber-600' => $party->balance > 0, 'text-rose-600' => $party->balance < 0])>{{ number_format($party->balance, 2) }}</td>
                    <td class="whitespace-nowrap text-end">
                        <a href="{{ route('parties.show', $party) }}" class="text-sm text-slate-500 hover:text-brand-600">كشف الحساب</a>
                        <button type="button" class="ms-2 text-sm text-slate-500 hover:text-brand-600" onclick='openForm("dlg-party", {{ json_encode($party->only(["kind", "code", "name", "phone", "email", "vat_number", "cr_number", "credit_limit", "notes", "is_customer", "is_supplier"]) + collect($party->address ?? [])->mapWithKeys(fn ($v, $k) => ["address[$k]" => $v])->all()) }}, "{{ route('parties.update', $party) }}")'>تعديل</button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="py-6 text-center text-slate-500">لا يوجد سجلات.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $parties->links() }}</div>
    </div>

    @include('partials.party-dialog')
</x-layouts.app>
