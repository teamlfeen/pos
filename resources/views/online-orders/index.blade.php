@php
    use App\Models\OnlineOrder;
    use App\Http\Controllers\OnlineOrderController;
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone');
@endphp
<x-layouts.app :title="__('طلبات المتجر الإلكتروني')" :subtitle="\App\Platform\PosControls::sellsPos(auth()->user()->establishment) ? __('طلبات العملاء من رابط المتجر: اقبلها لحجز الكمية، جهّزها، وسلّمها من نقطة البيع لتصبح فاتورة.') : __('طلبات العملاء من رابط المتجر: اقبلها لحجز الكمية، وجهّزها، وسلّمها لتصدر فاتورتها.')">
    <x-slot:actions>
        @if ($manual)<button type="button" class="btn btn-primary" onclick="openForm('manual-order')" data-manual-order>+ {{ __('طلب جديد') }}</button>@endif
        <a href="{{ route('online-orders.drivers') }}" class="btn btn-ghost">{{ __('عهدة المندوبين') }}</a>
        @can('reports')<a href="{{ route('reports.show', 'online-orders') }}" class="btn btn-ghost">{{ __('التقرير') }}</a>@endcan
        @can('settings')<a href="{{ route('online-stores.index') }}" class="btn btn-ghost">{{ __('إعدادات المتجر') }}</a>@endcan
        @foreach ($stores->where('is_active', true)->take(2) as $s)<a href="{{ $s->url() }}" target="_blank" class="btn btn-ghost">{{ __('فتح :name', ['name' => $s->name]) }} ↗</a>@endforeach
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('بانتظار القبول')" :value="$counts['new'] ?? 0" :tone="($counts['new'] ?? 0) ? 'warn' : null" :hint="__('الأقدم أولًا')" />
        <x-stat :label="__('قيد التجهيز والجاهزة')" :value="($counts['accepted'] ?? 0) + ($counts['ready'] ?? 0)" :hint="__('الكمية محجوزة لها في المخزون')" />
        <x-stat :label="__('طلبات اليوم')" :value="$today['count']" />
        <x-stat :label="__('مبيعات اليوم من المتجر')" :value="$today['sales']" money />
    </div>

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-3 !p-3">
        <div class="min-w-64 flex-1"><label class="label !text-xs" for="oo-q">{{ __('رقم الطلب أو الجوال أو الاسم') }}</label><input id="oo-q" name="q" value="{{ request('q') }}" class="input" autocomplete="off"></div>
        @if ($stores->count() > 1)
            <div><label class="label !text-xs" for="oo-store">{{ __('المتجر') }}</label><select id="oo-store" name="store" class="input !w-48"><option value="">{{ __('الكل') }}</option>@foreach ($stores as $s)<option value="{{ $s->id }}" @selected(request('store') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        @endif
        <input type="hidden" name="tab" value="{{ $tab }}">
        <button class="btn btn-primary">{{ __('بحث') }}</button>
    </form>

    <div class="mb-3 flex flex-wrap gap-1 border-b border-slate-200 dark:border-slate-800">
        @foreach (OnlineOrderController::TABS as $k => $l)
            {{-- «بانتظار الدفع» (LFEEN Pay) يظهر حين يوجد فيه طلب (مراجعة TAS-2824) --}}
            @continue($k === 'awaiting_pay' && ! ($counts['awaiting_pay'] ?? 0) && $tab !== 'awaiting_pay')
            <a href="{{ request()->fullUrlWithQuery(['tab' => $k, 'page' => null]) }}" @class(['-mb-px border-b-2 px-3 py-2 text-sm', 'border-slate-900 font-semibold dark:border-white' => $tab === $k, 'border-transparent text-slate-500 hover:text-slate-900 dark:hover:text-white' => $tab !== $k])>
                {{ __($l) }} <span class="text-xs text-slate-400 tabular-nums">{{ $counts[$k] ?? 0 }}</span></a>
        @endforeach
    </div>

    @if ($tab === 'preorder')
        {{-- الشراء المسبق (TAS-2878): عند وصول المنتج تتحوّل طلباته إلى «جديد» ويصل العملاء تنبيه --}}
        <div class="card mb-4 overflow-x-auto" data-preorders>
            <div class="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="font-bold">{{ __('المنتجات المطلوبة مسبقًا') }}</h2>
                <p class="text-xs text-slate-500">{{ __('فعّل الشراء المسبق من نافذة الصنف ← المتجر الإلكتروني. وعند وصول المنتج اضغط «وصل المنتج».') }}</p>
            </div>
            <table class="table">
                <thead><tr><th>{{ __('المنتج') }}</th><th>{{ __('الوصول المتوقع') }}</th><th>{{ __('الدفع') }}</th><th class="text-end">{{ __('الطلبات المنتظرة') }}</th><th class="text-end">{{ __('الكمية') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($preorders as $row)
                    @php $p = $row['product']; @endphp
                    <tr data-preorder-product="{{ $p->public_id }}">
                        <td class="font-semibold">{{ $p->label() }}@unless ($p->preorder) <span class="badge">{{ __('موقوف') }}</span>@endunless</td>
                        <td class="text-sm tabular-nums">{{ $p->preorder_eta ? \App\Services\Preorders::etaLabel($p->preorder_eta) : '—' }}</td>
                        <td class="text-sm">{{ __(\App\Services\Preorders::PAY[$p->preorder_pay] ?? '') }}@if ($p->preorder_pay === 'deposit' && $p->preorder_deposit) ({{ $p->preorder_deposit }}{{ app()->isLocale('en') ? '%' : '٪' }})@endif</td>
                        <td class="text-end tabular-nums">{{ $row['orders'] }}</td>
                        <td class="text-end tabular-nums">{{ rtrim(rtrim(number_format($row['qty'], 3, '.', ''), '0'), '.') }}@if ($p->preorder_limit !== null)<span class="text-xs text-slate-500"> / {{ rtrim(rtrim(number_format($p->preorder_limit, 3, '.', ''), '0'), '.') }}</span>@endif</td>
                        <td class="text-end">
                            <form method="POST" action="{{ route('online-orders.preorders.arrive', $p) }}" onsubmit="return confirm(@js(__('وصل «:name»؟ يتوقف الشراء المسبق له، وتتحوّل طلباته المنتظرة (:n) إلى «جديد» ويصل أصحابها تنبيه.', ['name' => $p->label(), 'n' => $row['orders']])))">@csrf<button class="btn btn-primary !py-1 text-sm">{{ __('وصل المنتج') }}</button></form>
                        </td>
                    </tr>
                @empty
                    <x-empty-row cols="6">{{ __('لا توجد منتجات بالشراء المسبق.') }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
        </div>
    @endif

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>{{ __('الطلب') }}</th><th>{{ __('العميل') }}</th><th>{{ __('الاستلام') }}</th><th>{{ __('الأصناف') }}</th><th class="text-end">{{ __('الإجمالي') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($orders as $o)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('online-orders.show', $o) }}" class="font-semibold tabular-nums hover:underline" dir="ltr">{{ $o->number }}</a>@if ($o->source) <span class="badge">{{ __(\App\Models\StoreIntegration::PROVIDERS[$o->source] ?? $o->source) }}</span>@endif @if ($o->created_by) <span class="badge" title="{{ __('أدخله موظف') }}">{{ __('يدوي') }}</span>@endif
                        <div class="text-xs text-slate-500 tabular-nums">{{ $o->created_at->timezone($tz)->format('Y-m-d H:i') }} · {{ $o->created_at->locale(app()->getLocale())->diffForHumans(short: true) }}</div></td>
                    <td class="text-sm">{{ $o->customer_name }}<div class="text-xs text-slate-500" dir="ltr" style="text-align:right">{{ $o->customer_phone }}</div></td>
                    <td class="text-sm">{{ __(OnlineOrder::FULFILMENTS[$o->fulfilment]) }}@if ($o->zone_name) · {{ $o->zone_name }}@endif @if ($o->driver)<div class="text-xs">🛵 {{ $o->driver->name }}</div>@endif @if ($o->address)<div class="max-w-56 truncate text-xs text-slate-500" title="{{ $o->address }}"><x-na-pin /> {{ $o->address }}</div>@endif</td>
                    <td class="max-w-72 text-sm">{{ $o->items->take(3)->map(fn ($i) => (float) $i->quantity.' × '.$i->name)->implode('، ') }}@if ($o->items->count() > 3)<span class="text-slate-500"> +{{ $o->items->count() - 3 }}</span>@endif</td>
                    <td class="text-end font-bold tabular-nums">{{ $f($o->total) }}@if ((float) $o->balance_used > 0)<div class="text-xs font-normal text-slate-500">{{ __('من الرصيد :x', ['x' => $f($o->balance_used)]) }}</div>@elseif ($o->pay_amount !== null && $o->paid_online)<div class="text-xs font-normal text-slate-500">{{ __('عربون :x', ['x' => $f($o->pay_amount)]) }}</div>@endif</td>
                    <td class="whitespace-nowrap"><span class="{{ OnlineOrder::TONES[$o->status] }}">{{ $o->statusLabel() }}</span>@if ($o->status === 'preorder' && $o->preorder_eta)<div class="text-xs text-slate-500">{{ __('المتوقع :date', ['date' => \App\Services\Preorders::etaLabel($o->preorder_eta)]) }}</div>@endif @if ($o->isLate()) <span class="badge badge-bad">{{ __('متأخر') }}</span>@elseif ($o->arrived_at && $o->status === 'out_for_delivery') <span class="badge">{{ __('وصل') }}</span>@endif @if ($o->invoice)<div class="mt-0.5 text-xs text-slate-500" dir="ltr">{{ $o->invoice->number }}</div>@endif</td>
                    <td class="whitespace-nowrap text-end">
                        @if ($o->status === 'new')
                            <form method="POST" action="{{ route('online-orders.action', [$o, 'accept']) }}" class="inline">@csrf<button class="btn btn-primary !py-1 text-sm">{{ __('قبول') }}</button></form>
                        @elseif ($o->status === 'accepted')
                            <form method="POST" action="{{ route('online-orders.action', [$o, 'ready']) }}" class="inline">@csrf<button class="btn btn-ghost !py-1 text-sm">{{ __('جاهز') }}</button></form>
                        @endif
                        <a href="{{ route('online-orders.show', $o) }}" class="btn btn-ghost !py-1 text-sm">{{ __('التفاصيل') }}</a>
                    </td>
                </tr>
            @empty
                <x-empty-row cols="7">{{ __('لا توجد طلبات في هذا التبويب') }}<x-slot:action>@if ($stores->isEmpty()) @can('settings')<a href="{{ route('online-stores.index') }}" class="btn btn-primary">{{ __('أنشئ متجر الفرع') }}</a>@endcan @endif</x-slot:action></x-empty-row>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $orders->links() }}</div>
    </div>
    @if ($manual)
        @include('online-orders.manual-dialog')
    @endif
    @if ($tab === 'active' || $tab === 'new')<script>setTimeout(() => { if (!document.querySelector('dialog[open]')) location.reload(); }, 60000);</script>@endif
</x-layouts.app>
