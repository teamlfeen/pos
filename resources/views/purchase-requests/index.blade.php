@php
    use App\Models\PurchaseRequest as PR;
    use App\Http\Controllers\PurchaseRequestController as C;
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
@endphp
<x-layouts.app :title="__('طلبات الشراء الداخلية')">
    <x-slot:actions>
        @can('request-purchase')<a href="{{ route('purchase-requests.create') }}" class="btn btn-primary">+ {{ __('طلب شراء') }}</a>@endcan
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="__('بانتظار الاعتماد')" :value="$counts['pending'] ?? 0" :tone="($counts['pending'] ?? 0) ? 'warn' : null" :hint="$urgent ? __(':n عاجل', ['n' => $urgent]) : __('لا يوجد عاجل')" />
        <x-stat :label="__('معتمدة لم تُطلب')" :value="$counts['approved'] ?? 0" :hint="__('حوّلها لأمر شراء')" />
        <x-stat :label="__('تم طلبها من المورد')" :value="$counts['ordered'] ?? 0" />
        <x-stat :label="__('طلبات العملاء')" :value="$customers" :tone="$waiting ? 'warn' : null" :hint="$waiting ? __(':n وصلت بانتظار التسليم', ['n' => $waiting]) : \App\Platform\PosControls::words(__('من نقطة البيع'), __('من الموظفين'))" />
    </div>

    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
            @foreach (C::TABS as $k => $l)
                <a href="{{ route('purchase-requests.index', array_filter(['tab' => $k, 'q' => request('q')])) }}" @class(['whitespace-nowrap rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $tab === $k, 'text-slate-500' => $tab !== $k])>{{ __($l) }} <span class="text-xs tabular-nums text-slate-400">{{ $k === 'all' ? $counts->sum() : ($k === 'customer' ? $customers : ($counts[$k] ?? 0)) }}</span></a>
            @endforeach
        </div>
        <form class="flex gap-2"><input type="hidden" name="tab" value="{{ $tab }}"><input name="q" value="{{ request('q') }}" class="input !w-44 !py-1.5 text-sm" placeholder="{{ __('ابحث برقم الطلب') }}"></form>
    </div>

    <form method="GET" action="{{ route('purchase-orders.create') }}" id="pr-merge">
        @if ($reviewer && $tab === 'approved' && $requests->count())
            <div class="card mb-3 flex flex-wrap items-center justify-between gap-2 !py-3 text-sm">
                <span class="text-slate-500">{{ __('اختر طلبات معتمدة للموقع نفسه وحوّلها إلى أمر شراء واحد — تُجمع الأصناف المتكررة.') }}</span>
                <button class="btn btn-primary" id="pr-merge-btn" disabled>{{ __('إنشاء أمر شراء من المحدد') }}</button>
            </div>
        @endif
        @error('requests')<div class="mb-3 rounded-lg bg-rose-50 p-2 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $message }}</div>@enderror
        <div class="card overflow-x-auto !p-0">
            <table class="table">
                <thead><tr>@if ($reviewer && $tab === 'approved')<th class="w-8"></th>@endif<th>{{ __('الطلب') }}</th><th>{{ __('الموقع') }}</th><th>{{ __('الطالب') }}</th><th>{{ __('الأصناف') }}</th><th>{{ __('مطلوب قبل') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                    @forelse ($requests as $r)
                        <tr>
                            @if ($reviewer && $tab === 'approved')<td><input type="checkbox" name="requests[]" value="{{ $r->id }}" data-loc="{{ $r->location_id }}" class="pr-pick size-4" aria-label="{{ __('تحديد :n', ['n' => $r->number]) }}"></td>@endif
                            <td class="whitespace-nowrap"><a href="{{ route('purchase-requests.show', $r) }}" class="font-medium hover:underline" dir="ltr">{{ $r->number }}</a>
                                @if ($r->priority === 'urgent')<span class="badge badge-bad ms-1">{{ __('عاجل') }}</span>@endif
                                <div class="text-xs tabular-nums text-slate-400">{{ $r->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}{{ $r->source === 'app' ? ' · '.__('من التطبيق') : ($r->source === 'pos' ? ' · '.__('من نقطة البيع') : '') }}</div>
                                @if ($r->forCustomer())<div class="mt-0.5 text-xs"><span class="badge">{{ __('طلب عميل') }}</span> {{ $r->customer_name }} <span class="tabular-nums text-slate-500" dir="ltr">{{ $r->customer_phone }}</span></div>@endif</td>
                            <td class="text-sm">{{ $r->location->name }}<div class="text-xs text-slate-400">{{ $r->location->branch->name }}</div></td>
                            <td class="text-sm">{{ $r->requester->name }}</td>
                            <td class="max-w-72 text-sm">{{ $r->items->take(3)->map(fn ($i) => ($i->product->name ?? '').' × '.$qty($i->finalQuantity()))->implode(__('، ')) }}@if ($r->items->count() > 3)<span class="text-slate-400"> +{{ $r->items->count() - 3 }}</span>@endif</td>
                            <td @class(['whitespace-nowrap tabular-nums text-sm', 'font-semibold text-rose-600' => $r->needed_by && $r->needed_by->isPast() && in_array($r->status, ['pending', 'approved'], true)])>{{ $r->needed_by?->toDateString() ?? '—' }}</td>
                            <td><span class="badge {{ PR::TONES[$r->status] }} whitespace-nowrap">{{ __(PR::STATUSES[$r->status]) }}</span>@if ($r->purchaseOrder)<div class="text-xs"><a href="{{ route('purchase-orders.show', $r->purchaseOrder) }}" class="text-slate-500 hover:underline" dir="ltr">{{ $r->purchaseOrder->number }}</a></div>@endif</td>
                        </tr>
                    @empty
                        <x-empty-row cols="7">{{ $tab !== 'all' ? __('لا توجد طلبات هنا.') : __('لا توجد طلبات.') }} {{ __('يطلب الموظف الأصناف التي يحتاجها فرعه (من هنا أو من التطبيق)، ويعتمدها مسؤول المشتريات ويحوّلها إلى أمر شراء للمورد.') }}</x-empty-row>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>
    <div class="mt-3">{{ $requests->links() }}</div>

    <script>
        document.querySelectorAll('.pr-pick').forEach(cb => cb.addEventListener('change', () => {
            const on = [...document.querySelectorAll('.pr-pick:checked')], loc = on[0]?.dataset.loc;
            document.querySelectorAll('.pr-pick').forEach(x => x.disabled = !!loc && x.dataset.loc !== loc && !x.checked);
            const b = document.getElementById('pr-merge-btn'); if (b) { b.disabled = !on.length; b.textContent = on.length ? __('إنشاء أمر شراء من :n طلب').replace(':n', on.length) : __('إنشاء أمر شراء من المحدد'); }
        }));
    </script>
</x-layouts.app>
