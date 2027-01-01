{{-- جدول القطع والخدمات في أوراق أمر الشغل ($order، و$final = تقرير التسليم بلا كلمة «تقديرية») --}}
@php $prods = \App\Models\Product::with('units')->whereIn('id', array_column($order->items, 'product_id'))->get()->keyBy('id'); @endphp
<div class="wo-sec">
    <div class="wo-h">{{ ! empty($final) ? __('القطع والخدمات') : __('القطع والخدمات (تقديرية)') }}</div>
    <table class="wo-t">
        <thead><tr><th>{{ __('الصنف أو الخدمة') }}</th><th class="w-16">{{ __('الكمية') }}</th><th class="w-20">{{ __('السعر') }}</th><th class="w-24">{{ __('الإجمالي') }}</th></tr></thead>
        <tbody>
            @foreach ($order->items as $i)
                @php $pp = $prods[$i['product_id']] ?? null; $price = (float) ($i['price'] ?? ($pp ? $pp->salePrice($pp->units->firstWhere('id', $i['unit_id'] ?? null)) : 0)); @endphp
                <tr><td>{{ $pp?->name }}</td><td class="tabular-nums">{{ (float) $i['quantity'] }}</td><td class="tabular-nums">{{ number_format($price, 2) }}</td><td class="tabular-nums">{{ number_format(max(0, $price * $i['quantity'] - ($i['discount'] ?? 0)), 2) }}</td></tr>
            @endforeach
            <tr class="wo-soft"><td colspan="3" class="font-bold">{{ ! empty($final) ? __('الإجمالي') : __('الإجمالي التقريبي') }}</td><td class="font-bold tabular-nums">{{ number_format($order->itemsTotal(), 2) }}</td></tr>
        </tbody>
    </table>
</div>
