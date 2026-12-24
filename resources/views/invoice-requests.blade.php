<x-layouts.app :title="__('طلبات إصدار الفاتورة')">
    <x-slot:actions><button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-new').showModal()">+ {{ __('طلب إصدار فاتورة') }}</button></x-slot:actions>
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat :label="__('كل الطلبات')" :value="(int) $counts->sum()" :hint="$range->label()" />
        <x-stat :label="__('بانتظار الصندوق')" :value="(int) ($counts['pending'] ?? 0)" :tone="($counts['pending'] ?? 0) ? 'warn' : null" />
        <x-stat :label="__('صدرت لها فاتورة')" :value="(int) ($counts['accepted'] ?? 0)" tone="good" />
        <x-stat :label="__('قيمة الفواتير الصادرة')" :value="$invoiced" money />
        <x-stat :label="__('مرفوض / ملغي')" :value="(int) ($counts['rejected'] ?? 0) + (int) ($counts['cancelled'] ?? 0)" :tone="($counts['rejected'] ?? 0) ? 'bad' : null" />
    </div>
    <x-filter-bar :range="$range" :search="__('ابحث برقم الطلب')" :keep="['status' => request('status')]">
        <div><label class="label !text-xs">{{ __('الصندوق') }}</label><select name="register" class="input !w-52"><option value="">{{ __('كل الصناديق') }}</option>@foreach ($registers as $reg)<option value="{{ $reg->id }}" @selected(request('register') == $reg->id)>{{ $reg->branch->name }} · {{ $reg->name }}</option>@endforeach</select></div>
        @can('sell')<div><label class="label !text-xs">{{ __('الموظف') }}</label><select name="requester" class="input !w-44"><option value="">{{ __('الكل') }}</option>@foreach ($requesters as $u)<option value="{{ $u->id }}" @selected(request('requester') == $u->id)>{{ $u->name }}</option>@endforeach</select></div>@endcan
    </x-filter-bar>
    <div>
        <div class="card overflow-x-auto">
            <div class="mb-3 flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
                @foreach (['' => 'الكل'] + \App\Models\InvoiceRequest::STATUSES as $k => $l)
                    <a href="{{ request()->fullUrlWithQuery(['status' => $k ?: null, 'page' => null]) }}" @class(['rounded-lg px-3 py-1.5', 'bg-white font-semibold shadow-sm dark:bg-slate-900' => request('status', '') === $k, 'text-slate-500' => request('status', '') !== $k])>{{ __($l) }} <span class="text-xs text-slate-400">{{ $k === '' ? (int) $counts->sum() : (int) ($counts[$k] ?? 0) }}</span></a>
                @endforeach
            </div>
            <table class="table">
                <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('الموظف') }}</th><th>{{ __('الصندوق') }}</th><th>{{ __('العميل') }}</th><th>{{ __('الأصناف') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($requests as $r)
                    <tr>
                        <td dir="ltr" class="text-start">{{ $r->number }}<div class="text-xs text-slate-500">{{ $r->created_at->timezone(config('app.display_timezone'))->format('m-d H:i') }}</div></td>
                        <td>{{ $r->requester->name }}</td>
                        <td>{{ $r->cashRegister->branch->name }} · {{ $r->cashRegister->name }}</td>
                        <td>{{ $r->party?->name ?? '—' }}</td>
                        <td>{{ count($r->items) }}</td>
                        <td><span @class(['badge whitespace-nowrap', 'badge-warn' => $r->status === 'pending', 'badge-good' => $r->status === 'accepted', 'badge-bad' => $r->status === 'rejected'])>{{ __(\App\Models\InvoiceRequest::STATUSES[$r->status]) }}</span>
                            @if ($r->invoice)<a class="block text-xs text-brand-600" dir="ltr" href="{{ route('invoices.show', $r->invoice) }}">{{ $r->invoice->number }}</a>@endif
                            @if ($r->reject_reason)<div class="text-xs text-rose-600">{{ $r->reject_reason }}</div>@endif
                        </td>
                        <td class="whitespace-nowrap">
                            @if ($r->status === 'pending')
                                @can('sell')
                                    <a class="btn btn-primary !px-3 !py-1" href="{{ route('pos', ['register' => $r->cash_register_id, 'request' => $r->id]) }}">{{ __('تحصيل') }}</a>
                                    <form method="POST" action="{{ route('invoice-requests.reject', $r) }}" class="inline" onsubmit="const x=prompt('{{ __('سبب الرفض') }}');if(!x)return false;this.reason.value=x">@csrf<input type="hidden" name="reason"><button class="btn btn-ghost !px-3 !py-1">{{ __('رفض') }}</button></form>
                                @endcan
                                @if ($r->requested_by === auth()->id())
                                    <form method="POST" action="{{ route('invoice-requests.cancel', $r) }}" class="inline">@csrf<button class="btn btn-ghost !px-3 !py-1">{{ __('إلغاء') }}</button></form>
                                @endif
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-row cols="7">{{ __('لا توجد طلبات.') }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
            <div class="mt-4">{{ $requests->links() }}</div>
        </div>

        <dialog id="dlg-new" class="m-auto w-full max-w-xl rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="POST" action="{{ route('invoice-requests.store') }}" class="space-y-3 p-6 max-h-[90vh] overflow-y-auto">
            <button type="button" class="float-left text-slate-400 hover:text-slate-900 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            @csrf
            <div class="font-bold">{{ __('طلب فاتورة جديد') }}</div>
            <p class="text-xs text-slate-500">{{ __('يصل الطلب إلى شاشة الصندوق، ويحصّل الكاشير المبلغ ويصدر الفاتورة.') }}</p>
            <select name="cash_register_id" class="input" required>@foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->branch->name }} · {{ $r->name }}</option>@endforeach</select>
            <select name="party_id" class="input" data-picker="customer"><option value="">{{ __('بدون عميل') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}" data-phone="{{ $p->phone }}">{{ $p->name }}</option>@endforeach</select>
            <div id="reqItems" class="space-y-2"></div>
            <button type="button" class="btn btn-ghost w-full" onclick="addReqItem()">+ {{ __('صنف') }}</button>
            <textarea name="notes" class="input" rows="2" placeholder="{{ __('ملاحظات') }}"></textarea>
            <button class="btn btn-primary w-full">{{ __('إرسال للصندوق') }}</button>
        </form>
        </dialog>
        @if ($errors->any())<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-new').showModal())</script>@endif
    </div>
    <script>
        const reqProducts = @json($products);
        let reqN = 0;
        function addReqItem() {
            const i = reqN++;
            const row = document.createElement('div');
            row.className = 'flex gap-2';
            const esc = t => String(t).replace(/</g, '&lt;');
            row.innerHTML = `<select name="items[${i}][product_id]" class="input" data-picker="product" data-picker-add="0">${reqProducts.map(p => `<option value="${p.id}">${esc(p.name)} · ${(+p.price).toFixed(2)} ⃁</option>`).join('')}</select><select name="items[${i}][unit_id]" class="input w-36"></select><input name="items[${i}][quantity]" type="number" min="0.001" step="any" value="1" class="input w-24">`;
            const [ps, us] = row.querySelectorAll('select');
            const fill = () => { const p = reqProducts.find(x => x.id === +ps.value); if (!p) { us.innerHTML = ''; us.disabled = true; return; } us.innerHTML = `<option value="">${esc(p.unit)}</option>` + p.units.map(u => `<option value="${u.id}">${esc(u.name)} — ${(+u.price).toFixed(2)}</option>`).join(''); us.disabled = !p.units.length; };
            ps.onchange = fill; fill();
            document.getElementById('reqItems').append(row);
            window.picker?.enhance(ps);
        }
        addReqItem();
    </script>
</x-layouts.app>
