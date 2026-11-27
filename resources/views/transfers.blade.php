<x-layouts.app title="تحويل المخزون">
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="التحويلات" :value="$stats['count']" :hint="$range->label()" />
        <x-stat label="الكميات المحوّلة" :value="(float) $stats['units']" :hint="$stats['lines'].' سطر صنف'" />
        <x-stat label="بين الفروع" :value="$stats['inter']" hint="من فرع إلى فرع آخر" />
        <x-stat label="داخل الفرع" :value="$stats['count'] - $stats['inter']" hint="معرض ↔ مستودع" />
    </div>
    <x-filter-bar :range="$range" search="رقم التحويل">
        <div><label class="label !text-xs">الصنف</label><select name="product" class="input !w-48"><option value="">كل الأصناف</option>@foreach ($products as $p)<option value="{{ $p->id }}" @selected(request('product') == $p->id)>{{ $p->name }}</option>@endforeach</select></div>
        <div><label class="label !text-xs">من</label><select name="from_location" class="input !w-52"><option value="">أي موقع</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(request('from_location') == $l->id)>{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
        <div><label class="label !text-xs">إلى</label><select name="to_location" class="input !w-52"><option value="">أي موقع</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(request('to_location') == $l->id)>{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
    </x-filter-bar>
    <div class="mb-4 flex justify-end print:hidden"><button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-new').showModal()">+ تحويل جديد</button></div>
    <div>
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>الرقم</th><th>التاريخ</th><th>من</th><th>إلى</th><th>الأصناف</th><th>بواسطة</th></tr></thead>
                <tbody>
                @forelse ($transfers as $t)
                    <tr>
                        <td dir="ltr" class="text-start">{{ $t->number }}</td>
                        <td class="tabular-nums text-slate-500">{{ $t->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td>
                        <td>{{ $t->fromLocation->branch->name }} · {{ $t->fromLocation->name }}</td>
                        <td>{{ $t->toLocation->branch->name }} · {{ $t->toLocation->name }}</td>
                        <td class="text-sm">{{ count($t->items) }} صنف · <span class="tabular-nums">{{ (float) collect($t->items)->sum('quantity') }}</span> وحدة</td>
                        <td>{{ $t->creator?->name }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-slate-500">لا توجد تحويلات.</td></tr>
                @endforelse
                </tbody>
            </table>
            <div class="mt-4">{{ $transfers->links() }}</div>
        </div>
        <dialog id="dlg-new" class="m-auto w-full max-w-xl rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="POST" action="{{ route('transfers.store') }}" class="space-y-3 p-6 max-h-[90vh] overflow-y-auto">
            <button type="button" class="float-left text-slate-400 hover:text-slate-900 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="إغلاق">✕</button>
            @csrf
            <div class="font-bold">تحويل جديد</div>
            <div><label class="label">من</label><select name="from_location_id" class="input">@foreach ($locations as $l)<option value="{{ $l->id }}" @selected($l->type === 'warehouse' && $loop->index < 3)>{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
            <div><label class="label">إلى</label><select name="to_location_id" class="input">@foreach ($locations as $l)<option value="{{ $l->id }}">{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
            <div id="tItems" class="space-y-2"></div>
            <button type="button" class="btn btn-ghost w-full" onclick="addTItem()">+ صنف</button>
            <button class="btn btn-primary w-full">تحويل</button>
        </form>
        </dialog>
        @if ($errors->any())<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-new').showModal())</script>@endif
    </div>
    <script>
        const tProducts = @json($products);
        let tN = 0;
        function addTItem() {
            const i = tN++, row = document.createElement('div');
            row.className = 'flex gap-2';
            row.innerHTML = `<select name="items[${i}][product_id]" class="input">${tProducts.map(p => `<option value="${p.id}">${p.name.replace(/</g, '&lt;')}</option>`).join('')}</select><input name="items[${i}][quantity]" type="number" min="0" step="any" value="1" class="input w-24">`;
            document.getElementById('tItems').append(row);
        }
        addTItem();
    </script>
</x-layouts.app>
