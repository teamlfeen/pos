<x-layouts.app title="طلبات إصدار الفاتورة">
    @if ($errors->any())<div class="mb-4 rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="card overflow-x-auto xl:col-span-2">
            <div class="mb-3 flex gap-2 text-sm">
                @foreach (['' => 'الكل'] + \App\Models\InvoiceRequest::STATUSES as $k => $l)
                    <a href="?status={{ $k }}" @class(['btn', 'btn-primary' => request('status', '') === $k, 'btn-ghost' => request('status', '') !== $k])>{{ $l }}</a>
                @endforeach
            </div>
            <table class="table">
                <thead><tr><th>الرقم</th><th>الموظف</th><th>الصندوق</th><th>العميل</th><th>الأصناف</th><th>الحالة</th><th></th></tr></thead>
                <tbody>
                @forelse ($requests as $r)
                    <tr>
                        <td dir="ltr" class="text-start">{{ $r->number }}<div class="text-xs text-slate-500">{{ $r->created_at->timezone(config('app.display_timezone'))->format('m-d H:i') }}</div></td>
                        <td>{{ $r->requester->name }}</td>
                        <td>{{ $r->cashRegister->branch->name }} · {{ $r->cashRegister->name }}</td>
                        <td>{{ $r->party?->name ?? '—' }}</td>
                        <td>{{ count($r->items) }}</td>
                        <td>{{ \App\Models\InvoiceRequest::STATUSES[$r->status] }}
                            @if ($r->invoice)<a class="block text-xs text-brand-600" dir="ltr" href="{{ route('invoices.show', $r->invoice) }}">{{ $r->invoice->number }}</a>@endif
                            @if ($r->reject_reason)<div class="text-xs text-rose-600">{{ $r->reject_reason }}</div>@endif
                        </td>
                        <td class="whitespace-nowrap">
                            @if ($r->status === 'pending')
                                @can('sell')
                                    <a class="btn btn-primary !px-3 !py-1" href="{{ route('pos', ['register' => $r->cash_register_id]) }}">تحصيل</a>
                                    <form method="POST" action="{{ route('invoice-requests.reject', $r) }}" class="inline" onsubmit="const x=prompt('سبب الرفض');if(!x)return false;this.reason.value=x">@csrf<input type="hidden" name="reason"><button class="btn btn-ghost !px-3 !py-1">رفض</button></form>
                                @endcan
                                @if ($r->requested_by === auth()->id())
                                    <form method="POST" action="{{ route('invoice-requests.cancel', $r) }}" class="inline">@csrf<button class="btn btn-ghost !px-3 !py-1">إلغاء</button></form>
                                @endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-6 text-center text-slate-500">لا توجد طلبات.</td></tr>
                @endforelse
                </tbody>
            </table>
            <div class="mt-4">{{ $requests->links() }}</div>
        </div>

        <form method="POST" action="{{ route('invoice-requests.store') }}" class="card h-fit space-y-3">
            @csrf
            <div class="font-bold">طلب فاتورة جديد</div>
            <p class="text-xs text-slate-500">يوصل الطلب لشاشة الصندوق، والكاشير يحصّل المبلغ ويصدر الفاتورة.</p>
            <select name="cash_register_id" class="input" required>@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->branch->name }} · {{ $r->name }}</option>@endforeach</select>
            <select name="party_id" class="input"><option value="">بدون عميل</option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
            <div id="reqItems" class="space-y-2"></div>
            <button type="button" class="btn btn-ghost w-full" onclick="addReqItem()">+ صنف</button>
            <textarea name="notes" class="input" rows="2" placeholder="ملاحظات"></textarea>
            <button class="btn btn-primary w-full">إرسال للصندوق</button>
        </form>
    </div>
    <script>
        const reqProducts = @json($products);
        let reqN = 0;
        function addReqItem() {
            const i = reqN++;
            const row = document.createElement('div');
            row.className = 'flex gap-2';
            row.innerHTML = `<select name="items[${i}][product_id]" class="input">${reqProducts.map(p => `<option value="${p.id}">${p.name.replace(/</g, '&lt;')} — ${(+p.price).toFixed(2)}</option>`).join('')}</select><input name="items[${i}][quantity]" type="number" min="0.001" step="any" value="1" class="input w-24">`;
            document.getElementById('reqItems').append(row);
        }
        addReqItem();
    </script>
</x-layouts.app>
