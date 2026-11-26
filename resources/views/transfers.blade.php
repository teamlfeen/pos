<x-layouts.app title="تحويل المخزون">
    @if ($errors->any())<div class="mb-4 rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="card overflow-x-auto xl:col-span-2">
            <table class="table">
                <thead><tr><th>الرقم</th><th>التاريخ</th><th>من</th><th>إلى</th><th>الأصناف</th><th>بواسطة</th></tr></thead>
                <tbody>
                @forelse ($transfers as $t)
                    <tr>
                        <td dir="ltr" class="text-start">{{ $t->number }}</td>
                        <td class="tabular-nums text-slate-500">{{ $t->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td>
                        <td>{{ $t->fromLocation->branch->name }} · {{ $t->fromLocation->name }}</td>
                        <td>{{ $t->toLocation->branch->name }} · {{ $t->toLocation->name }}</td>
                        <td>{{ count($t->items) }}</td>
                        <td>{{ $t->creator?->name }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-slate-500">لا توجد تحويلات.</td></tr>
                @endforelse
                </tbody>
            </table>
            <div class="mt-4">{{ $transfers->links() }}</div>
        </div>
        <form method="POST" action="{{ route('transfers.store') }}" class="card h-fit space-y-3">
            @csrf
            <div class="font-bold">تحويل جديد</div>
            <div><label class="label">من</label><select name="from_location_id" class="input">@foreach ($locations as $l)<option value="{{ $l->id }}" @selected($l->type === 'warehouse' && $loop->index < 3)>{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
            <div><label class="label">إلى</label><select name="to_location_id" class="input">@foreach ($locations as $l)<option value="{{ $l->id }}">{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
            <div id="tItems" class="space-y-2"></div>
            <button type="button" class="btn btn-ghost w-full" onclick="addTItem()">+ صنف</button>
            <button class="btn btn-primary w-full">تحويل</button>
        </form>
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
