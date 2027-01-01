{{-- صفوف المواد الخام: الرصيد بوحدة المخزون مع وحدة الشراء، والخلية تحت حد الطلب مميزة، و«تدخل في» أسماء الأصناف التي تستخدمها --}}
@forelse ($products as $product)
    @php
        $stock = $product->locations->keyBy('id');
        $total = (float) $product->locations->sum('pivot.quantity');
        $unitName = App\Models\Product::unitLabel($product->unit);
        $purchase = $product->units->firstWhere('is_default_purchase', true);
        // المُحضَّر المقسَّم (TAS-4024): الرصيد بالحصة، والوحدة الكاملة (كيكة = 8 قطع) تظهر بجوارها
        $whole = $product->portions ? $product->batch_unit : null;
        $kindKey = $product->materialKind();
        $low = $product->locations->contains(fn ($l) => (float) $l->pivot->reorder_level > 0 && (float) $l->pivot->quantity <= (float) $l->pivot->reorder_level);
    @endphp
    <tr @class(['cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/40', 'opacity-50' => ! $product->is_active]) data-peek="{{ route('products.show', $product) }}" data-material-row>
        @if ($canStock)<td class="w-8"><input type="checkbox" class="size-4 align-middle" value="{{ $product->public_id }}" data-pick aria-label="{{ __('تحديد :name', ['name' => $product->name]) }}"></td>@endif
        <td class="md:min-w-56"><div class="flex items-start gap-3">
            @php $img = $product->imageUrl(); @endphp
            <button type="button" @can('stock') onclick="openImage({{ json_encode(['id' => $product->public_id, 'name' => $product->name, 'url' => $img]) }})" @endcan class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-slate-50 text-sm font-bold text-slate-400 dark:border-slate-700 dark:bg-slate-800" title="{{ $img ? __('تغيير الصورة') : __('إضافة صورة') }}" aria-label="{{ __('صورة :name', ['name' => $product->name]) }}">
                @if ($img)<img src="{{ $img }}" alt="" class="h-full w-full object-cover" loading="lazy">@else{{ mb_substr($product->name, 0, 1) }}@endif
            </button>
            <div class="min-w-0 break-words [overflow-wrap:anywhere]">
                <div class="font-medium">{{ $product->name }}@if ($product->is_sellable) <span class="badge ms-1 align-middle text-[11px]" data-for-sale>{{ __('للبيع') }}</span>@endif @unless ($product->is_active) <span class="badge ms-1 align-middle text-[11px]">{{ __('موقوف') }}</span>@endunless</div>
                <div class="text-xs text-slate-500"><bdi dir="ltr">#{{ $product->sku }}</bdi> · {{ __($unitName) }}@if ($whole) · <span data-portions>{{ __('1 :whole = :n × :portion', ['whole' => $whole, 'n' => (float) $product->portions, 'portion' => __($unitName)]) }}</span>@endif @if ($purchase) · {{ __('تُشترى بـ:unit (:n :base)', ['unit' => $purchase->name, 'n' => (float) $purchase->factor, 'base' => $unitName]) }}@endif @if ($product->category) · {{ $product->category->name }}@endif</div>
                @if (($st = $product->storageLabel()) || $product->track_batches)
                    <div class="mt-1 flex flex-wrap gap-1">@if ($st)<span class="badge whitespace-nowrap" title="{{ __('ظروف التخزين') }}" data-storage-badge>{{ $st }}</span>@endif @if ($product->track_batches)<span class="badge whitespace-nowrap">{{ __('بالدفعات والصلاحية') }}</span>@endif</div>
                @endif
            </div>
        </div></td>
        <td class="whitespace-nowrap"><span class="badge" title="{{ __(App\Models\Product::MATERIAL_KINDS[$kindKey][1]) }}" data-material-badge>{{ __(App\Models\Product::MATERIAL_KINDS[$kindKey][0]) }}</span></td>
        @php $made = $product->in_house && $product->components->isNotEmpty(); @endphp
        <td class="text-sm">@if ($made)<span class="text-slate-500" data-made-here>{{ __('تُحضَّر عندنا') }}</span>@else{{ $product->preferredSupplier?->name ?? '—' }}@endif</td>
        @if ($canCost)<td class="text-end tabular-nums whitespace-nowrap">{{ number_format((float) $product->cost, 2) }}<span class="text-xs text-slate-500"> / {{ __($unitName) }}</span>@if ($whole)<div class="text-xs text-slate-500" data-whole-cost>{{ number_format((float) $product->cost * $product->portions, 2) }} / {{ $whole }}</div>@endif @if ($made)<div class="text-xs text-slate-500" title="{{ $product->components->map(fn ($c) => (float) $c->pivot->quantity.' '.App\Models\Product::unitLabel($c->unit).' '.$c->name)->join(' + ') }}" data-cost-components>{{ __('حسب :n مكوّن', ['n' => $product->components->count()]) }}</div>@endif</td>@endif
        @foreach ($locations as $location)
            @php $level = $stock[$location->id]->pivot ?? null; $under = $level && (float) $level->reorder_level > 0 && $level->quantity <= $level->reorder_level; @endphp
            <td class="text-center">
                @if ($canCount)
                    <button type="button" title="{{ $level && (float) $level->reorder_level > 0 ? __('حد الطلب :n', ['n' => (float) $level->reorder_level]) : __('جرد / تعديل الرصيد') }}" onclick='event.stopPropagation(); openForm("dlg-adjust", {location_id: {{ $location->id }}, counted: {{ $level ? (float) $level->quantity : 0 }}, reorder_level: {{ $level ? (float) $level->reorder_level : 0 }}}, "{{ route('products.adjust', $product) }}"); document.getElementById("adjName").textContent = {{ json_encode($product->name . ' — ' . $location->branch->code . ' · ' . $location->name) }}' @class(['tabular-nums rounded px-2 hover:bg-slate-100 dark:hover:bg-slate-800', 'font-semibold text-amber-600 dark:text-amber-400' => $under])>{{ $level ? (float) $level->quantity : '—' }}</button>
                @else
                    <span @class(['tabular-nums', 'font-semibold text-amber-600 dark:text-amber-400' => $under])>{{ $level ? (float) $level->quantity : '—' }}</span>
                @endif
            </td>
        @endforeach
        <td class="text-center whitespace-nowrap"><b class="tabular-nums">{{ $total }}</b> <span class="text-xs text-slate-500">{{ $unitName }}</span>@if (($purchase || $whole) && $total > 0)<div class="text-xs text-slate-500">≈ {{ __(':n :unit', ['n' => round($total / ($whole ? $product->portions : (float) $purchase->factor), 1), 'unit' => $whole ?: $purchase->name]) }}</div>@endif @if ($low)<div><span class="badge mt-1 whitespace-nowrap text-amber-700 dark:text-amber-300">{{ __('وصل حد الطلب') }}</span></div>@endif</td>
        @if ($canCost)<td class="text-end tabular-nums whitespace-nowrap">{{ number_format($total * (float) $product->cost, 2) }}</td>@endif
        <td class="text-sm">
            @if ($product->usedIn->isEmpty())<span class="text-slate-400">—</span>
            @else<span title="{{ $product->usedIn->map(fn ($p) => $p->name.' ('.(float) $p->pivot->quantity.' '.$unitName.')')->join('، ') }}" data-used-in>{{ $product->usedIn->take(2)->pluck('name')->join('، ') }}@if ($product->usedIn->count() > 2) <span class="badge align-middle text-[11px]">+{{ $product->usedIn->count() - 2 }}</span>@endif</span>@endif
        </td>
        <td class="whitespace-nowrap"><div class="flex items-center justify-end gap-1">
            @if ($canStock)
                <button type="button" class="act" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل') }}" onclick='event.stopPropagation(); openMaterial({{ json_encode($product->materialValues()) }}, "{{ route('products.materials.update', $product) }}")'><x-icon name="edit" class="size-4" /></button>
                <details class="relative" data-menu data-row-menu>
                    <summary class="act list-none cursor-pointer [&::-webkit-details-marker]:hidden" title="{{ __('المزيد') }}" aria-label="{{ __('المزيد') }}"><svg class="size-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="12" cy="19" r="1.8"/></svg></summary>
                    <div class="absolute end-0 top-full z-40 mt-1 min-w-56 rounded-xl border border-slate-200 bg-white p-1.5 text-slate-800 shadow-xl dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100" role="menu">
                        <a role="menuitem" href="{{ route('products.track', $product) }}" class="menu-item">{{ __('تتبع الخامة') }}<small>{{ __('المشتريات والاستهلاك والسجل') }}</small></a>
                        @if ($u->canRoute('purchase-orders.create'))<a role="menuitem" href="{{ route('purchase-orders.create', array_filter(['product' => $product->id, 'supplier' => $product->preferred_supplier_id])) }}" class="menu-item" data-material-po>{{ __('أمر شراء') }}</a>@endif
                        <form method="POST" action="{{ route('products.duplicate', $product) }}">@csrf<button role="menuitem" class="menu-item">{{ __('تكرار الخامة') }}</button></form>
                        <button type="button" role="menuitem" class="menu-item" onclick='this.closest("details").open = false; openProduct({{ json_encode($product->formValues()) }}, "{{ route('products.update', $product) }}")' data-material-full>{{ __('كل الإعدادات') }}<small>{{ __('الوحدات الإضافية والحقول الأخرى') }}</small></button>
                    </div>
                </details>
            @endif
        </div></td>
    </tr>
@empty
    <x-empty-row :cols="6 + $locations->count() + ($canStock ? 1 : 0) + ($canCost ? 2 : 0)" icon="box" :hint="__('أضف مكوّنات الوصفات والتغليف ومستهلكات التشغيل لتتابع رصيدها وتكلفتها وما يُستهلك منها.')">{{ __('لا توجد خامات بعد') }}<x-slot:action>@if ($canCreate)<button type="button" class="btn btn-primary" onclick="openMaterial()">+ {{ __('خامة') }}</button>@endif @if ($canImport)<a href="{{ route('imports.index', ['type' => 'products']) }}" class="btn btn-ghost">{{ __('استيراد') }}</a>@endif</x-slot:action></x-empty-row>
@endforelse
