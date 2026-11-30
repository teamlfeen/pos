@php
    use App\Services\DigitalGoods;
    $tz = config('app.display_timezone');
    $low = $products->filter(fn ($p) => $p->digital_kind === 'codes' && $available[$p->id] <= (int) DigitalGoods::setting($p, 'low_at'));
@endphp
<x-layouts.app :title="__('المنتجات الرقمية')">
    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat :label="__('منتجات رقمية')" :value="number_format($products->count())" :hint="__('رموز وقسائم، وملفات، وتراخيص')" />
        <x-stat :label="__('رموز متاحة للبيع')" :value="number_format(array_sum($available))" :hint="__('غير مباعة وغير منتهية')" />
        <x-stat :label="__('وحدات سُلِّمت')" :value="number_format($sold->sum())" :hint="__('من نقطة البيع والمتجر الإلكتروني')" />
        <x-stat :label="__('قاربت على النفاد')" :value="number_format($low->count())" :tone="$low->isNotEmpty() ? 'bad' : null" :hint="__('رموزها عند حد التنبيه أو أقل')" />
    </div>

    <div class="card mb-4 overflow-x-auto">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-bold">{{ __('المنتجات') }}</h2>
            <div class="flex gap-2"><a href="{{ route('reports.show', 'sales-digital') }}" class="btn btn-ghost !py-1.5">{{ __('تقرير المبيعات') }}</a>@can('stock')<a href="{{ route('products', ['new' => 'digital']) }}" class="btn btn-primary !py-1.5">+ {{ __('منتج رقمي') }}</a>@endcan</div>
        </div>
        <table class="table">
            <thead><tr><th>{{ __('المنتج') }}</th><th>{{ __('الشكل') }}</th><th class="text-end">{{ __('المتاح') }}</th><th class="text-end">{{ __('محجوز') }}</th><th class="text-end">{{ __('المسلَّم') }}</th><th class="text-end">{{ __('ملغى') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($products as $p)
                @php $c = $counts[$p->id] ?? collect(); @endphp
                <tr>
                    <td class="min-w-44"><a href="{{ route('digital.product', $p) }}" class="font-medium hover:text-brand-600">{{ $p->name }}</a><div class="text-xs text-slate-500" dir="ltr">#{{ $p->sku }}</div></td>
                    <td class="whitespace-nowrap text-sm">{{ __(DigitalGoods::KINDS[$p->digital_kind] ?? '—') }}</td>
                    <td class="text-end tabular-nums">@if ($p->digital_kind === 'codes')<span @class(['font-semibold', 'text-rose-600' => $low->contains('id', $p->id)])>{{ number_format($available[$p->id]) }}</span>@elseif ($p->digital_kind === 'file' && empty($p->digital['file']))<span class="badge badge-warn">{{ __('بلا ملف') }}</span>@else<span class="text-slate-400">{{ __('غير محدود') }}</span>@endif</td>
                    <td class="text-end tabular-nums">{{ (int) ($c['reserved'] ?? 0) ?: '—' }}</td>
                    <td class="text-end tabular-nums">{{ number_format($sold[$p->id] ?? 0) }}</td>
                    <td class="text-end tabular-nums">{{ (int) ($c['void'] ?? 0) ?: '—' }}</td>
                    <td class="text-end"><a href="{{ route('digital.product', $p) }}" class="text-sm font-medium text-brand-600 hover:underline">{{ $p->digital_kind === 'codes' ? __('الرموز') : ($p->digital_kind === 'file' ? __('الملف') : __('التسليمات')) }}</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-10 text-center text-slate-500">{{ __('لا توجد منتجات رقمية — أضف صنفًا نوعه «منتج رقمي» من الأصناف.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="card overflow-x-auto">
        <h2 class="mb-3 font-bold">{{ __('آخر التسليمات') }}</h2>
        <table class="table">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('المنتج') }}</th><th>{{ __('العميل') }}</th><th>{{ __('المستند') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
            <tbody>
            @forelse ($recent as $d)
                <tr>
                    <td class="whitespace-nowrap text-sm tabular-nums" dir="ltr">{{ $d->created_at->timezone($tz)->format('Y-m-d H:i') }}</td>
                    <td class="min-w-36">{{ $d->product?->name }}</td>
                    <td class="text-sm">{{ $d->party?->name ?? __('عميل نقدي') }}</td>
                    <td class="whitespace-nowrap text-sm">@if ($d->invoice)<a href="{{ route('invoices.show', $d->invoice) }}" class="hover:underline" dir="ltr">{{ $d->invoice->number }}</a>@elseif ($d->order)<a href="{{ route('online-orders.show', $d->order) }}" class="hover:underline" dir="ltr">{{ $d->order->number }}</a>@else — @endif</td>
                    <td><span class="badge whitespace-nowrap">{{ $d->statusLabel() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-8 text-center text-slate-500">{{ __('لا توجد تسليمات بعد.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.app>
