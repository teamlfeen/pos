@php
    $customer = $role === 'customer';
    $route = $customer ? 'customers' : 'suppliers';
    $tabs = $customer
        ? ['' => 'كل العملاء', 'individuals' => 'أفراد', 'companies' => 'شركات', 'debtors' => 'عليهم مبالغ', 'over-limit' => 'تجاوزوا حد الائتمان']
        : ['' => 'كل الموردين', 'companies' => 'شركات', 'individuals' => 'أفراد', 'payable' => 'لهم مستحقات'];
    $f = fn ($v) => number_format((float) $v, 2);
    $dlg = $customer ? 'dlg-customer' : 'dlg-supplier';
    $edit = fn ($party) => json_encode($party->formValues($role));
@endphp
<x-layouts.app :title="$customer ? 'العملاء' : 'الموردين'">
    <x-slot:actions>@can($customer ? 'sell' : 'purchase')<a href="{{ route('imports.index', ['type' => $customer ? 'customers' : 'suppliers']) }}" class="btn btn-ghost">استيراد</a>@endcan<button type="button" class="btn btn-primary" onclick='openForm("{{ $dlg }}")'>+ {{ $customer ? 'عميل' : 'مورد' }}</button></x-slot:actions>
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @if ($customer)
            <x-stat label="العملاء" :value="$summary['count']" :hint="$summary['companies'].' شركة'" />
            <x-stat label="مستحق لنا" :value="$summary['receivable']" money tone="warn" :hint="$summary['debtors'].' عميل عليهم مبالغ'" />
            <x-stat label="تجاوزوا حد الائتمان" :value="$summary['over_limit']" :tone="$summary['over_limit'] ? 'bad' : null" hint="البيع الآجل لهم موقوف" />
            <x-stat label="مبيعات العملاء هذا الشهر" :value="$summary['month']" money :hint="$summary['month_count'].' فاتورة باسم عميل'" />
        @else
            <x-stat label="الموردين" :value="$summary['count']" :hint="$summary['companies'].' شركة'" />
            <x-stat label="مستحق علينا" :value="$summary['payable']" money tone="bad" :hint="$summary['creditors'].' مورد لهم مستحقات'" />
            <x-stat label="مشتريات هذا الشهر" :value="$summary['month']" money :hint="$summary['month_count'].' فاتورة مشتريات'" />
            <div class="card flex flex-col justify-center gap-2 !p-4">
                @can('purchase')<a href="{{ route('purchases.index') }}" class="btn btn-ghost">فواتير المشتريات</a>@endcan
                @can('reports')<a href="{{ route('reports.show', 'purchases-by-supplier') }}" class="btn btn-ghost">تقرير المشتريات حسب المورد</a>@endcan
            </div>
        @endif
    </div>

    <div class="mb-4 flex flex-wrap items-center gap-2">
        @foreach ($tabs as $key => $label)
            <a href="{{ route($route, array_filter(['tab' => $key, 'q' => $q])) }}" @class(['btn', 'btn-primary' => $tab == $key, 'btn-ghost' => $tab != $key])>{{ $label }}</a>
        @endforeach
        <form method="GET" class="ms-auto flex gap-2">
            @if ($tab)<input type="hidden" name="tab" value="{{ $tab }}">@endif
            <input name="q" value="{{ $q }}" class="input w-64" placeholder="الاسم، الجوال، الرمز، الرقم الضريبي">
        </form>
        <a href="{{ route($route, array_filter(['tab' => $tab, 'q' => $q, 'export' => 'csv'])) }}" class="btn btn-ghost" title="تصدير القائمة الحالية (بنفس الفلتر والبحث) لإكسل">تصدير</a>
        <div data-cols-slot="{{ $customer ? 'customers' : 'suppliers' }}"></div>
    </div>

    <div class="card overflow-x-auto">
        <table class="table" data-cols="{{ $customer ? 'customers' : 'suppliers' }}">
            <thead><tr>
                <th>الرمز</th><th>الاسم</th><th>النوع</th><th>الجوال</th><th>الرقم الضريبي</th>
                @if ($customer)
                    <th class="text-end">الفواتير</th><th class="text-end">إجمالي المبيعات</th><th>آخر شراء</th><th class="text-end">حد الائتمان</th><th class="text-end">مستحق لنا</th>
                @else
                    <th class="text-end">الفواتير</th><th class="text-end">إجمالي المشتريات</th><th>آخر توريد</th><th class="text-end">مستحق له</th>
                @endif
                <th></th>
            </tr></thead>
            <tbody>
            @forelse ($parties as $party)
                @php $over = $customer && (float) $party->credit_limit > 0 && $party->balance > $party->credit_limit; @endphp
                <tr>
                    <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $party->code }}</td>
                    <td class="font-medium">
                        <a href="{{ route('parties.show', $party) }}" class="hover:underline">{{ $party->name }}</a>
                        @if ($party->is_customer && $party->is_supplier)<span class="badge ms-1">{{ $customer ? 'ومورد' : 'وعميل' }}</span>@endif
                        @if ($cfList = \App\Models\CustomField::shown(\App\Models\CustomField::for($party->establishment_id, $customer ? 'customer' : 'supplier'), $party->custom_fields, true))<div class="mt-0.5 text-xs font-normal text-slate-500">{{ collect($cfList)->map(fn ($v, $k) => $k.': '.$v)->join(' · ') }}</div>@endif
                        @if ($customer && ($party->priceList || $party->group))<div class="mt-0.5 text-xs font-normal text-slate-500">{{ collect([$party->group?->name, $party->priceList ? 'قائمة: '.$party->priceList->name : ($party->group?->priceList ? 'قائمة: '.$party->group->priceList->name : null)])->filter()->join(' · ') }}</div>@endif
                    </td>
                    <td>{{ \App\Models\Party::KINDS[$party->kind] }}</td>
                    <td dir="ltr" class="text-end tabular-nums">{{ $party->phone ?? '—' }}</td>
                    <td dir="ltr" class="text-end tabular-nums">{{ $party->vat_number ?? '—' }}</td>
                    @if ($customer)
                        <td class="text-end tabular-nums">{{ $party->sales_count }}</td>
                        <td class="text-end tabular-nums">{{ $f($party->sales_total) }}</td>
                        <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $party->last_sale_at ? \Illuminate\Support\Carbon::parse($party->last_sale_at)->timezone(config('app.display_timezone'))->format('Y-m-d') : '—' }}</td>
                        <td class="text-end tabular-nums text-slate-500">{{ (float) $party->credit_limit > 0 ? $f($party->credit_limit) : 'بدون حد' }}</td>
                        <td @class(['text-end font-semibold tabular-nums', 'text-amber-600' => $party->balance > 0 && ! $over, 'text-rose-600' => $over])>
                            {{ $f(max(0, $party->balance)) }}@if ($over)<span class="badge badge-bad ms-1">تجاوز الحد</span>@endif
                        </td>
                    @else
                        <td class="text-end tabular-nums">{{ $party->purchases_count }}</td>
                        <td class="text-end tabular-nums">{{ $f($party->purchases_sum_total) }}</td>
                        <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $party->last_purchase_at ? \Illuminate\Support\Carbon::parse($party->last_purchase_at)->timezone(config('app.display_timezone'))->format('Y-m-d') : '—' }}</td>
                        <td @class(['text-end font-semibold tabular-nums', 'text-rose-600' => $party->balance < 0])>{{ $f(max(0, -$party->balance)) }}</td>
                    @endif
                    <td class="whitespace-nowrap text-end">
                        <a href="{{ route('parties.show', $party) }}" class="text-sm text-slate-500 hover:text-brand-600">كشف الحساب</a>
                        <button type="button" class="ms-2 text-sm text-slate-500 hover:text-brand-600" onclick='openForm("{{ $dlg }}", {{ $edit($party) }}, "{{ route('parties.update', $party) }}")'>تعديل</button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ $customer ? 11 : 10 }}" class="py-6 text-center text-slate-500">{{ $q ? 'لا توجد نتائج لبحثك.' : ($customer ? 'لا يوجد عملاء بعد.' : 'لا يوجد موردين بعد.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $parties->links() }}</div>
    </div>

    @include($customer ? 'partials.customer-dialog' : 'partials.supplier-dialog')
</x-layouts.app>
