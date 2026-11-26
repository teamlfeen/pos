<x-layouts.app title="الأصناف والمخزون">
    <form method="GET" class="mb-4 flex gap-2">
        <input name="q" value="{{ $search }}" class="input max-w-md" placeholder="ابحث بالاسم أو رقم الصنف أو الباركود">
        <button class="btn btn-primary">بحث</button>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead>
            <tr>
                <th>الصنف</th><th>التصنيف</th><th>الباركود</th><th class="text-end">السعر</th>
                @foreach ($locations as $location)
                    <th class="whitespace-nowrap text-center">{{ $location->branch->code }}<div class="text-xs font-normal">{{ $location->name }}</div></th>
                @endforeach
                <th class="text-center">الإجمالي</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($products as $product)
                @php $stock = $product->locations->keyBy('id'); @endphp
                <tr>
                    <td><div class="font-medium">{{ $product->name }}</div><div class="text-xs text-slate-500">#{{ $product->sku }}</div></td>
                    <td>{{ $product->category?->name }}</td>
                    <td class="text-xs text-slate-500" dir="ltr">{{ $product->barcodes->pluck('barcode')->join(', ') }}</td>
                    <td class="text-end tabular-nums">{{ number_format($product->price, 2) }}</td>
                    @foreach ($locations as $location)
                        @php $level = $stock[$location->id]->pivot ?? null; @endphp
                        <td @class(['text-center tabular-nums', 'font-semibold text-amber-600' => $level && $level->quantity <= $level->reorder_level])>
                            {{ $level ? (float) $level->quantity : '—' }}
                        </td>
                    @endforeach
                    <td class="text-center font-bold tabular-nums">{{ (float) $product->locations->sum('pivot.quantity') }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ 5 + $locations->count() }}" class="py-6 text-center text-slate-500">لا توجد أصناف.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $products->links() }}</div>
    </div>
</x-layouts.app>
