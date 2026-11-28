@php
    use App\Models\SerialNumber;
    $f = fn ($v) => number_format((float) $v, 2);
    $tones = ['in_stock' => 'badge-good', 'in_transit' => 'badge-warn', 'sold' => 'badge', 'supplier_return' => 'badge-bad', 'removed' => 'badge-bad'];
    $tabs = ['in_stock' => __('في المخزون'), 'in_transit' => __('في الطريق'), 'sold' => __('مباعة'), 'supplier_return' => __('مردودة للمورد'), 'removed' => __('مستبعدة'), 'all' => __('الكل')];
    $c = fn ($k) => (int) ($counts[$k]->c ?? 0);
@endphp
<x-layouts.app :title="__('الأرقام التسلسلية / IMEI')">
    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="card !p-5">
            <div class="text-xs font-medium text-slate-500">{{ __('قطع في المخزون') }}</div>
            <div class="mt-2 text-3xl font-bold tabular-nums">{{ number_format($c('in_stock')) }}</div>
            <div class="text-sm text-slate-500">{{ __('بالتكلفة') }} <span class="tabular-nums">{{ $f($counts['in_stock']->v ?? 0) }}</span></div>
        </div>
        <div class="card !p-5">
            <div class="text-xs font-medium text-slate-500">{{ __('في الطريق بين الفروع') }}</div>
            <div class="mt-2 text-3xl font-bold tabular-nums text-amber-600">{{ number_format($c('in_transit')) }}</div>
            <div class="text-sm text-slate-500">{{ __('تحويلات لم تُستلم') }}</div>
        </div>
        <div class="card !p-5">
            <div class="text-xs font-medium text-slate-500">{{ __('مباعة للعملاء') }}</div>
            <div class="mt-2 text-3xl font-bold tabular-nums">{{ number_format($c('sold')) }}</div>
            <div class="text-sm text-slate-500">{{ __('بالضمان من فاتورتها') }}</div>
        </div>
        <div class="card !p-5">
            <div class="text-xs font-medium text-slate-500">{{ __('مردودة / مستبعدة') }}</div>
            <div class="mt-2 text-3xl font-bold tabular-nums text-rose-600">{{ number_format($c('supplier_return') + $c('removed')) }}</div>
            <div class="text-sm text-slate-500">{{ __('للمورد أو تالف/جرد') }}</div>
        </div>
    </div>

    <form method="GET" class="card mb-4 space-y-3">
        <div class="flex flex-wrap gap-1">@foreach ($tabs as $k => $label)<a href="{{ route('serials.index', ['status' => $k] + request()->only('location', 'product', 'q')) }}" @class(['btn !py-1.5', 'btn-primary' => $status === $k, 'btn-ghost' => $status !== $k])>{{ $label }}@if ($k !== 'all') <span class="tabular-nums opacity-70">{{ $c($k) }}</span>@endif</a>@endforeach</div>
        <input type="hidden" name="status" value="{{ $status }}">
        <div class="flex flex-wrap gap-2">
            <div class="flex w-full min-w-0 gap-2 sm:w-auto sm:min-w-64 sm:flex-1"><input name="q" value="{{ request('q') }}" class="input min-w-0 flex-1 !py-1.5 font-mono placeholder:font-sans" dir="ltr" placeholder="{{ __('امسح أو اكتب الرقم التسلسلي / IMEI') }}" autofocus aria-label="{{ __('الرقم التسلسلي') }}"><button class="btn btn-primary !py-1.5">{{ __('بحث') }}</button></div>
            <select name="product" class="input w-full !py-1.5 sm:!w-56" data-picker="product" data-picker-add="0" onchange="this.form.submit()" aria-label="{{ __('الصنف') }}"><option value="">{{ __('كل الأصناف المتتبَّعة') }}</option>@foreach ($products as $p)<option value="{{ $p->id }}" @selected(request('product') == $p->id)>{{ $p->name }}</option>@endforeach</select>
            <select name="location" class="input w-full !py-1.5 sm:w-auto" onchange="this.form.submit()" aria-label="{{ __('الموقع') }}"><option value="">{{ __('كل المواقع') }}</option>@foreach ($locations as $l)<option value="{{ $l->id }}" @selected(request('location') == $l->id)>{{ $l->branch->code }} · {{ $l->name }}</option>@endforeach</select>
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الموقع') }}</th><th>{{ __('المورد / الشراء') }}</th><th>{{ __('العميل / الفاتورة') }}</th><th class="text-end">{{ __('التكلفة') }}</th></tr></thead>
            <tbody>
            @forelse ($list as $s)
                <tr>
                    <td><a href="{{ route('serials.show', ['serial' => $s->serial]) }}" class="whitespace-nowrap font-mono font-semibold text-brand-600 hover:underline" dir="ltr">{{ $s->serial }}</a>@if (SerialNumber::validImei($s->serial))<div class="text-[11px] text-slate-500">IMEI</div>@endif</td>
                    <td class="min-w-40"><div class="font-medium">{{ $s->product?->name }}</div><div class="text-xs text-slate-500" dir="ltr">#{{ $s->product?->sku }}</div></td>
                    <td><span class="badge {{ $tones[$s->status] ?? '' }} whitespace-nowrap">{{ __($s->statusLabel()) }}</span></td>
                    <td class="whitespace-nowrap text-sm">{{ $s->location ? $s->location->branch->code.' · '.$s->location->name : '—' }}</td>
                    <td class="min-w-36 text-sm">{{ $s->supplier?->name ?? '—' }}@if ($s->purchase)<div>@can('purchase')<a href="{{ route('purchases.show', $s->purchase) }}" class="text-xs text-slate-500 hover:underline" dir="ltr">{{ $s->purchase->number }}</a>@else<bdi class="text-xs text-slate-500" dir="ltr">{{ $s->purchase->number }}</bdi>@endcan <bdi class="text-xs text-slate-500" dir="ltr">{{ $s->received_on?->format('Y-m-d') }}</bdi></div>@endif</td>
                    <td class="min-w-36 text-sm">{{ $s->customer?->name ?? ($s->invoice ? __('عميل نقدي') : '—') }}@if ($s->invoice)<div><a href="{{ route('invoices.show', $s->invoice) }}" class="text-xs text-slate-500 hover:underline" dir="ltr">{{ $s->invoice->number }}</a> <bdi class="text-xs text-slate-500" dir="ltr">{{ $s->sold_at?->timezone(config('app.display_timezone'))->format('Y-m-d') }}</bdi></div>@endif</td>
                    <td class="text-end tabular-nums">{{ $f($s->cost) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-10 text-center text-slate-500">{{ request('q') ? __('لا توجد قطع بهذا الرقم') : __('لا توجد قطع') }} — {{ __('فعّل «تتبع الرقم التسلسلي» في الصنف وسجّل الأرقام عند الشراء.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-3">{{ $list->links() }}</div>
    </div>
</x-layouts.app>
