@php
    use App\Models\Product;
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone');
    $type = match ($product->kind()) { 'service' => __('خدمة'), 'made' => __('يُحضَّر عند البيع'), 'produced' => __('يُحضَّر عندنا · بمخزون'), 'bundle' => __('طقم / باقة'), 'digital' => __('منتج رقمي'), default => __('صنف مخزني') };
    $price = (float) $product->price;
    $cost = (float) $product->cost;
    $margin = $price > 0 && $cost > 0 ? round(($price - $cost) / $price * 100, 1) : null;
    $tracksStock = $product->type === 'stock';
    $total = (float) $product->locations->sum('pivot.quantity');
    $low = $tracksStock ? $product->locations->filter(fn ($l) => (float) $l->pivot->reorder_level > 0 && (float) $l->pivot->quantity <= (float) $l->pivot->reorder_level) : collect();
    $expired = $batches->filter(fn ($b) => $b->state() === 'expired')->count();
    $soon = $batches->filter(fn ($b) => $b->state() === 'soon')->count();
    [$badge, $tone] = match (true) {
        ! $product->is_active => [__('موقوف'), 'bad'],
        $expired > 0 => [__('دفعات منتهية الصلاحية'), 'bad'],
        $tracksStock && $total <= 0 => [__('نفد المخزون'), 'bad'],
        $soon > 0 => [__('صلاحية تقترب'), 'warn'],
        $low->isNotEmpty() => [__('تحت حد الطلب'), 'warn'],
        default => [null, null],
    };
    $img = $product->imageUrl();
    $multi = $product->locations->pluck('branch_id')->unique()->count() > 1;
    $place = fn ($l) => $l ? ($multi && $l->branch ? $l->branch->name.' · ' : '').$l->name : '';
@endphp
<x-peek :title="$product->name" :avatar="$img ? null : mb_substr($product->name, 0, 1)" :badge="$badge" :tone="$tone"
    :subtitle="'#'.$product->sku.' · '.$type.($product->storageLabel() ? ' · '.$product->storageLabel() : '').($product->category ? ' · '.$product->category->name : '').($product->brand ? ' · '.$product->brand->name : '')">
    @if ($img || $product->description)
        <section class="flex items-start gap-3">
            @if ($img)<img src="{{ $img }}" alt="" class="size-20 shrink-0 rounded-xl border border-slate-200 object-cover dark:border-slate-800">@endif
            @if ($product->description)<p class="whitespace-pre-line text-sm text-slate-600 dark:text-slate-300">{{ $product->description }}</p>@endif
        </section>
    @endif

    <section class="grid grid-cols-2 gap-2 text-center sm:grid-cols-4">
        <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50"><div class="text-xs text-slate-500">{{ __('سعر البيع') }}</div><b class="text-lg tabular-nums">{{ $f($price) }}</b></div>
        @can('stock-cost')<div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50"><div class="text-xs text-slate-500">{{ __('التكلفة') }}</div><b class="text-lg tabular-nums">{{ $f($cost) }}</b>@if ($margin !== null)<div @class(['text-[11px]', 'text-rose-600' => $margin < 0, 'text-slate-500' => $margin >= 0])>{{ __('هامش :p%', ['p' => $margin]) }}</div>@endif</div>@endcan
        <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50"><div class="text-xs text-slate-500">{{ $tracksStock ? __('الرصيد') : __('المخزون') }}</div><b @class(['text-lg tabular-nums', 'text-rose-600 dark:text-rose-400' => $tracksStock && $total <= 0])>{{ $tracksStock ? (float) $total : __('بلا رصيد') }}</b><div class="text-[11px] text-slate-500">{{ Product::unitLabel($product->unit) }}</div></div>
        <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50"><div class="text-xs text-slate-500">{{ __('مبيع 30 يومًا') }}</div><b class="text-lg tabular-nums">{{ (float) $sold }}</b><div class="text-[11px] text-slate-500">{{ $lastSale ? __('آخر بيع :date', ['date' => \Carbon\Carbon::parse($lastSale)->timezone($tz)->format('Y-m-d')]) : __('لم يُبع بعد') }}</div></div>
    </section>

    @if ($batches->isNotEmpty())
        <section>
            <h4 class="mb-2 font-bold">{{ __('الدفعات والصلاحية') }}</h4>
            <div class="space-y-1.5">
                @foreach ($batches as $b)
                    @php $left = $b->daysLeft(); $st = $b->state(); @endphp
                    <div @class(['flex items-center justify-between gap-2 rounded-xl border px-3 py-2 text-sm',
                        'border-rose-200 bg-rose-50/60 dark:border-rose-900 dark:bg-rose-950/30' => $st === 'expired',
                        'border-amber-200 bg-amber-50/60 dark:border-amber-900 dark:bg-amber-950/30' => $st === 'soon',
                        'border-slate-200 dark:border-slate-800' => ! in_array($st, ['expired', 'soon'], true)])>
                        <span class="min-w-0"><span dir="ltr" class="font-medium">{{ $b->batch_no ?? "—" }}</span> <span class="text-xs text-slate-500">· {{ $place($b->location) }} · {{ (float) $b->quantity }}</span></span>
                        <span class="flex shrink-0 items-center gap-2">
                            <span class="tabular-nums text-xs" dir="ltr">{{ $b->expires_on?->format('Y-m-d') ?? '—' }}</span>
                            @if ($st === 'expired')<span class="badge badge-bad">{{ __('منتهية منذ :count يوم', ['count' => -$left]) }}</span>@elseif ($st === 'soon')<span class="badge badge-warn">{{ __('تنتهي بعد :count يوم', ['count' => $left]) }}</span>@elseif ($st === 'ok')<span class="badge badge-good">{{ __('سارية') }}</span>@endif
                        </span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if ($product->drug_ingredient)
        {{-- بيانات الدواء (TAS-2980) --}}
        <section>
            <h4 class="mb-2 font-bold">{{ __('بيانات الدواء') }} @if ($product->rx_required)<span class="badge ms-1">{{ __('بوصفة طبية') }}</span>@endif</h4>
            <dl class="peek-dl">
                <dt>{{ __('المادة الفعالة') }}</dt><dd dir="auto">{{ $product->drugLabel() }}</dd>
                @if ($product->drug_maker)<dt>{{ __('الشركة المصنعة') }}</dt><dd dir="auto">{{ $product->drug_maker }}</dd>@endif
                @if ($product->sfda_no)<dt>{{ __('رقم التسجيل في هيئة الغذاء والدواء') }}</dt><dd dir="ltr">{{ $product->sfda_no }}</dd>@endif
            </dl>
        </section>
    @endif

    @if ($alternatives->isNotEmpty())
        <section>
            <h4 class="mb-2 font-bold">{{ __('البدائل والمشابهة') }}</h4>
            <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-800">
                @foreach ($alternatives as $a)
                    <div class="flex items-center justify-between gap-3 px-3 py-2">
                        <span class="min-w-0"><span class="font-medium">{{ $a['product']->name }}</span> <span class="badge ms-1">{{ $a['label'] }}</span>@if ($a['product']->drug_ingredient)<span class="block text-xs text-slate-500" dir="auto">{{ $a['product']->drugLabel() }}</span>@endif</span>
                        <span class="shrink-0 text-end tabular-nums"><span class="block font-semibold">{{ $f($a['product']->price) }}</span><span @class(['block text-xs', 'text-slate-500' => $a['stock'] === null || $a['stock'] > 0, 'text-rose-600' => $a['stock'] !== null && $a['stock'] <= 0])>{{ $a['stock'] === null ? __('خدمة') : ($a['stock'] > 0 ? __('متوفر · :n', ['n' => $a['stock']]) : __('نفد')) }}</span></span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <section class="grid gap-x-6 gap-y-5 sm:grid-cols-2">
        <div>
            <h4 class="mb-2 font-bold">{{ __('الأسعار') }}</h4>
            <dl class="peek-dl">
                @if ($product->wholesaleItem)<dt>{{ __('سعر الجملة') }}</dt><dd class="tabular-nums">{{ $f($product->wholesaleItem->price) }}</dd>@endif
                @if ($product->onlineItem)<dt>{{ __('سعر الأونلاين') }}</dt><dd class="tabular-nums">{{ $f($product->onlineItem->price) }}</dd>@endif
                @if ((float) $product->min_price > 0)<dt>{{ __('أقل سعر بيع') }}</dt><dd class="tabular-nums">{{ $f($product->min_price) }}</dd>@endif
                @if ($product->no_discount)<dt>{{ __('الخصم') }}</dt><dd>{{ __('سعر نهائي لا يقبل الخصم') }}</dd>@endif
                <dt>{{ __('الباركود') }}</dt><dd dir="ltr">{{ $product->barcodes->pluck('barcode')->join(', ') ?: '—' }}</dd>
                @if ($product->preferredSupplier)<dt>{{ __('المورد') }}</dt><dd>{{ $product->preferredSupplier->name }}</dd>@endif
                @if ($product->components->isNotEmpty())<dt>{{ $product->isBundle() ? __('المكونات') : __('الوصفة') }}</dt><dd>{{ $product->components->map(fn ($c) => $c->name.' × '.(float) $c->pivot->quantity)->join('، ') }}</dd>@endif
            </dl>
        </div>
        @if ($tracksStock && $product->locations->isNotEmpty())
            <div>
                <h4 class="mb-2 font-bold">{{ __('الرصيد حسب الموقع') }}</h4>
                <dl class="peek-dl">
                    @foreach ($product->locations as $l)
                        <dt>{{ $place($l) }}</dt>
                        <dd class="tabular-nums">{{ (float) $l->pivot->quantity }} @if ((float) $l->pivot->reorder_level > 0 && (float) $l->pivot->quantity <= (float) $l->pivot->reorder_level)<span class="badge badge-warn">{{ __('تحت حد الطلب :n', ['n' => (float) $l->pivot->reorder_level]) }}</span>@endif</dd>
                    @endforeach
                </dl>
            </div>
        @endif
    </section>

    <x-slot:actions>
        <a href="{{ route('labels.index', ['product' => $product->id]) }}" class="btn btn-ghost">{{ __('ملصق') }}</a>
        @can('stock')<button type="button" class="btn btn-primary" data-peek-close onclick='typeof openProduct === "function" && openProduct({{ json_encode($product->formValues()) }}, "{{ route('products.update', $product) }}")'>{{ __('تعديل الصنف') }}</button>@endcan
    </x-slot:actions>
</x-peek>
