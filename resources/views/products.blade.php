@php $sellsPos = \App\Platform\PosControls::sellsPos(auth()->user()->establishment); $canStock = auth()->user()->can('stock'); $u = auth()->user(); $canCreate = $u->canRoute('products.store', 'POST'); $canImport = $u->canRoute('imports.index'); $canLabels = $u->canRoute('labels.index'); $canCount = auth()->user()->can('stock-count'); $canCost = auth()->user()->can('stock-cost'); $types = \App\Models\Product::digitalFits($u->establishment) ? \App\Models\Product::TYPES : \Illuminate\Support\Arr::except(\App\Models\Product::TYPES, 'digital'); @endphp
@php $listRoute = $materials ? 'products.materials' : 'products'; @endphp
<x-layouts.app :title="$materials ? __('المواد الخام') : __('الأصناف والمخزون')">
    {{-- الأزرار الثانوية في قائمة «الإجراءات» و«+ صنف» وحده ظاهرًا (طلب حسن 02/12) --}}
    <x-slot:actions>
        <details class="relative" data-dropdown>
            <summary class="btn btn-ghost list-none" aria-haspopup="menu">{{ __('الإجراءات') }}<svg class="size-4 transition [[open]>summary>&]:rotate-180" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></summary>
            <div class="absolute end-0 z-40 mt-2 w-60 rounded-2xl border border-slate-200 bg-white p-1.5 shadow-xl dark:border-slate-700 dark:bg-slate-900" role="menu">
                <a role="menuitem" id="listExport" href="{{ request()->fullUrlWithQuery(['export' => 'xlsx', 'page' => null]) }}" class="flex w-full items-center gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 focus-visible:bg-slate-100 focus-visible:outline-none dark:hover:bg-slate-800 dark:focus-visible:bg-slate-800" title="{{ __('تصدير القائمة الحالية إلى Excel بالتصفية والبحث الحاليين، وبأعمدة قالب الاستيراد') }}">{{ __('تصدير Excel') }}</a>
                @if ($canImport)<a role="menuitem" href="{{ route('imports.index', ['type' => 'products']) }}" class="flex w-full items-center gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 focus-visible:bg-slate-100 focus-visible:outline-none dark:hover:bg-slate-800 dark:focus-visible:bg-slate-800">{{ __('استيراد') }}</a>@endif
                @if ($menuOn && ! $materials)<a role="menuitem" href="{{ route('products.waitlist') }}" class="flex w-full items-center gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 focus-visible:bg-slate-100 focus-visible:outline-none dark:hover:bg-slate-800 dark:focus-visible:bg-slate-800" data-waitlist-link>{{ __('بانتظار الإتاحة') }}@if ($waitingCount)<span class="ms-auto rounded-full bg-slate-900 px-2 text-xs font-bold text-white dark:bg-white dark:text-slate-900">{{ $waitingCount }}</span>@endif</a>@endif
                @if ($canLabels && ! $materials)<a role="menuitem" href="{{ route('labels.index') }}" class="flex w-full items-center gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 focus-visible:bg-slate-100 focus-visible:outline-none dark:hover:bg-slate-800 dark:focus-visible:bg-slate-800">{{ __('ملصقات') }}</a>@endif
                @if ($canStock)<button type="button" role="menuitem" class="flex w-full items-center gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 focus-visible:bg-slate-100 focus-visible:outline-none dark:hover:bg-slate-800 dark:focus-visible:bg-slate-800" onclick="this.closest('details').open = false; document.getElementById('dlg-cats').showModal()">{{ __('التصنيفات') }}</button>@endif
                {{-- خدمات المنتجات (TAS-3752، مثل قائمة «خدمات» في سلة) --}}
                @if ($canCount && $u->canRoute('stock-counts.index'))<a role="menuitem" href="{{ route('stock-counts.index') }}" class="flex w-full items-center gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 focus-visible:bg-slate-100 focus-visible:outline-none dark:hover:bg-slate-800 dark:focus-visible:bg-slate-800">{{ __('جرد المنتجات') }}</a>@endif
                @if ($u->can('reports'))<a role="menuitem" href="{{ route('reports.show', 'stock-movements') }}" class="flex w-full items-center gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 focus-visible:bg-slate-100 focus-visible:outline-none dark:hover:bg-slate-800 dark:focus-visible:bg-slate-800">{{ __('سجل الكميات') }}</a>@endif
                @if ($materials && $u->can('reports'))<a role="menuitem" href="{{ route('reports.show', 'material-usage') }}" class="flex w-full items-center gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 focus-visible:bg-slate-100 focus-visible:outline-none dark:hover:bg-slate-800 dark:focus-visible:bg-slate-800" data-usage-report>{{ __('استهلاك الخامات') }}</a>@endif
                @if ($u->canRoute('price-lists.index') && ! $materials)<a role="menuitem" href="{{ route('price-lists.index') }}" class="flex w-full items-center gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 focus-visible:bg-slate-100 focus-visible:outline-none dark:hover:bg-slate-800 dark:focus-visible:bg-slate-800">{{ __('قوائم الأسعار') }}</a>@endif
                @if ($canStock)<button type="button" role="menuitem" class="flex w-full items-center gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 focus-visible:bg-slate-100 focus-visible:outline-none dark:hover:bg-slate-800 dark:focus-visible:bg-slate-800" onclick="this.closest('details').open = false; bulkPickAll()" data-bulk-start>{{ __('تعديل جماعي') }}</button>@endif
                @if ($canStock && ! $materials)<a role="menuitem" href="{{ route('products.pricing') }}" class="flex w-full items-center gap-2 rounded-xl px-3 py-2.5 text-start text-sm hover:bg-slate-100 focus-visible:bg-slate-100 focus-visible:outline-none dark:hover:bg-slate-800 dark:focus-visible:bg-slate-800" data-pricing-link>{{ __('تعديل الأسعار') }}</a>@endif
            </div>
        </details>
        @if ($canCreate && $materials)<button type="button" class="btn btn-primary" onclick="openMaterial()" data-add-material>+ {{ __('خامة') }}</button>
        @elseif ($canCreate)<button type="button" class="btn btn-primary" onclick='openProduct({type: "stock", unit: {{ json_encode(__('حبة')) }}, is_active: 1})'>+ {{ __('صنف') }}</button>@endif
    </x-slot:actions>
    @include('partials.addon-suggest', ['only' => $materials ? ['batches', 'production'] : ['scale', 'batches', 'serials', 'production', 'recalls']])
    @php
        $stat = $materials ? ['products' => [__('الخامات'), $summary['products'], null], 'stock_cost' => [__('قيمة المخزون (بالتكلفة)'), $summary['stock_cost'], true], 'low' => [__('وصل حد الطلب'), $summary['low'], null], 'manufactured' => [__('تدخل في وصفات'), $summary['manufactured'], null]]
            : ['products' => [__('الأصناف'), $summary['products'], null], 'stock_cost' => [__('قيمة المخزون (بالتكلفة)'), $summary['stock_cost'], true], 'stock_retail' => [__('قيمة المخزون (بسعر البيع)'), $summary['stock_retail'], true], 'low' => [__('وصل حد الطلب'), $summary['low'], null], 'manufactured' => [__('أصناف مصنّعة'), $summary['manufactured'], null]];
        if (! $canCost) unset($stat['stock_cost']);
        $selStyle = fn ($v) => filled($v) ? ' f-on' : '';
    @endphp
    @if ($materials)
    {{-- المواد الخام: العدد وقيمتها بالتكلفة وحد الطلب وما يدخل منها في الوصفات (لا سعر بيع لها) --}}
    <div class="mb-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-stats-full data-materials-stats>
        <x-stat :label="__('الخامات')" :value="$summary['products']" :hint="__(':a غير مفعّل', ['a' => $summary['inactive']])" />
        @if ($canCost)<x-stat :label="__('قيمة المخزون (بالتكلفة)')" :value="$summary['stock_cost']" money />@endif
        <x-stat :label="__('وصل حد الطلب')" :value="$summary['low']" :tone="$summary['low'] ? 'warn' : null" :hint="__('خامة × موقع — اضغط للتصفية')" :href="route('products.materials', ['stock' => 'low'])" />
        <x-stat :label="__('تدخل في وصفات')" :value="$summary['manufactured']" :hint="__('مكوّن في وصفة صنف أو طقم')" :href="$u->can('reports') ? route('reports.show', 'material-usage') : null" />
    </div>
    @else
    <div class="mb-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-5" data-stats-full>
        <x-stat :label="__('الأصناف')" :value="$summary['products']" :hint="__(':a غير مفعّل · :b خدمة', ['a' => $summary['inactive'], 'b' => $summary['services']])" />
        @if ($canCost)<x-stat :label="__('قيمة المخزون (بالتكلفة)')" :value="$summary['stock_cost']" money />@endif
        <x-stat :label="__('قيمة المخزون (بسعر البيع)')" :value="$summary['stock_retail']" money tone="good" :hint="$canCost ? __('ربح متوقع :n', ['n' => number_format($summary['stock_retail'] - $summary['stock_cost'], 2)]) : null" />
        <x-stat :label="__('وصل حد الطلب')" :value="$summary['low']" :tone="$summary['low'] ? 'warn' : null" :hint="__('صنف × موقع — اضغط للتصفية')" :href="route('products', ['stock' => 'low'])" />
        <x-stat :label="__('أصناف مصنّعة')" :value="$summary['manufactured']" :hint="__('لها وصفة مكونات')" />
    </div>
    @endif
    {{-- شريط ثابت عند التمرير: البحث والفلاتر والأعمدة، ثم شرائح الفلاتر النشطة وبجانبها أرقام مضغوطة تظهر حين تختفي البطاقات.
         الأرقام في سطر الشرائح الموجود دائمًا، فلا يزيد ارتفاع الشريط عند ظهورها ولا يقفز المحتوى (BUG-5187) --}}
    <div id="listBar" class="list-bar">
        <form method="GET" class="flex flex-wrap items-center gap-2" data-live="products">
            <label class="relative min-w-0 flex-1 basis-48 sm:max-w-md"><input name="q" value="{{ $search }}" type="search" class="input" autocomplete="off" data-cam-scan placeholder="{{ $materials ? __('ابحث باسم الخامة أو رمزها أو الباركود') : __('ابحث بالاسم أو رقم الصنف أو الباركود') }}" aria-label="{{ __('بحث') }}"></label>
            <button type="button" class="btn btn-ghost sm:hidden" data-filters-toggle aria-expanded="false"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M7 12h10M10 18h4"/></svg>{{ __('الفلاتر') }} <span class="tab-count" data-filters-n hidden></span></button>
            <div class="list-filters max-sm:hidden" data-filters>
                @if ($materials)<select name="kind" class="input w-44{{ $selStyle($kind) }}" aria-label="{{ __('نوع الخامة') }}"><option value="">{{ __('كل أنواع الخامات') }}</option>@foreach (App\Models\Product::MATERIAL_KINDS as $k => [$kl])<option value="{{ $k }}" @selected($kind === $k)>{{ __($kl) }}</option>@endforeach</select>
                @else<select name="type" class="input w-40{{ $selStyle(request('type')) }}" aria-label="{{ __('النوع') }}"><option value="">{{ __('كل الأنواع') }}</option>@foreach ($types as $k => [$tl])<option value="{{ $k }}" @selected(request('type') === $k)>{{ __($tl) }}</option>@endforeach</select>@endif
                <select name="status" class="input w-36{{ $selStyle(request('status')) }}" aria-label="{{ __('الحالة') }}"><option value="">{{ __('كل الحالات') }}</option><option value="active" @selected(request('status') === 'active')>{{ __('مفعّل') }}</option><option value="inactive" @selected(request('status') === 'inactive')>{{ __('موقوف') }}</option></select>
                <select name="stock" class="input w-40{{ $selStyle($stockFilter) }}" aria-label="{{ __('المخزون') }}"><option value="">{{ __('كل المخزون') }}</option><option value="available" @selected($stockFilter === 'available')>{{ __('متوفر') }}</option><option value="low" @selected($stockFilter === 'low')>{{ __('وصل حد الطلب') }}</option><option value="out" @selected($stockFilter === 'out')>{{ __('نافد') }}</option></select>
                <select name="category" class="input w-44{{ $selStyle(request('category')) }}" aria-label="{{ __('التصنيف') }}"><option value="">{{ __('كل التصنيفات') }}</option>@if ($uncategorized || request('category') === 'none')<option value="none" @selected(request('category') === 'none')>{{ __('غير مصنفة') }}</option>@endif @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('category') == $c->id)>{{ str_repeat('— ', $c->depth) }}{{ $c->name }}</option>@endforeach</select>
                @php $moreN = collect(['brand', 'supplier', 'storage', 'tracking', 'agent'])->filter(fn ($k) => filled(request($k)))->count() + collect($cf)->filter(fn ($v) => $v !== '')->count(); @endphp
                <details class="relative" data-dropdown data-more-filters>
                    <summary class="btn btn-ghost list-none max-sm:w-full">{{ __('فلاتر أخرى') }} <span class="tab-count" data-more-n @if (! $moreN) hidden @endif>{{ $moreN }}</span><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></summary>
                    <div class="list-more">
                    @if ($brands->isNotEmpty() && ! $materials)<select name="brand" class="input w-40{{ $selStyle(request('brand')) }}" aria-label="{{ __('الماركة') }}"><option value="">{{ __('كل الماركات') }}</option>@foreach ($brands as $b)<option value="{{ $b->id }}" @selected(request('brand') == $b->id)>{{ $b->name }} ({{ $b->products_count }})</option>@endforeach</select>@endif
                    @if ($suppliers->isNotEmpty())<select name="supplier" class="input w-44{{ $selStyle(request('supplier')) }}" aria-label="{{ __('المورد') }}"><option value="">{{ __('كل الموردين') }}</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(request('supplier') == $s->id)>{{ $s->name }}</option>@endforeach</select>@endif
                    <select name="storage" class="input w-44{{ $selStyle(request('storage')) }}" aria-label="{{ __('ظروف التخزين') }}"><option value="">{{ __('كل ظروف التخزين') }}</option>@foreach (App\Models\Product::STORAGE as $k => [$sLabel])<option value="{{ $k }}" @selected(request('storage') === $k)>{{ __($sLabel) }}@if ($k !== 'ambient' && ($storageCounts[$k] ?? 0)) ({{ $storageCounts[$k] }})@endif</option>@endforeach</select>
                    <select name="tracking" class="input w-44{{ $selStyle(request('tracking')) }}" aria-label="{{ __('التتبع') }}"><option value="">{{ $materials ? __('كل طرق التتبع') : __('الدفعات والتسلسلي') }}</option><option value="batch" @selected(request('tracking') === 'batch')>{{ __('بالدفعات') }}</option>@unless ($materials)<option value="serial" @selected(request('tracking') === 'serial')>{{ __('بالرقم التسلسلي') }}</option>@endunless</select>
                    @if (! $materials && ($agents->isNotEmpty() || request('agent')))<select name="agent" class="input w-44{{ $selStyle(request('agent')) }}" aria-label="{{ __('وكيل الضمان') }}"><option value="">{{ __('كل الوكلاء') }}</option>@foreach ($agents as $a)<option value="{{ $a->id }}" @selected(request('agent') == $a->id)>{{ $a->name }}</option>@endforeach</select>@endif
                    @include('partials.custom-filters', ['fields' => $cfFilters, 'selected' => $cf, 'live' => true])
                    </div>
                </details>
            </div>
        </form>
        <div class="mt-2 flex items-start gap-2">
        @fragment('chips')
        @php
            $chips = collect([
                'q' => $search !== '' ? '«'.$search.'»' : null,
                'type' => __(App\Models\Product::TYPES[request('type')][0] ?? '') ?: null,
                'kind' => $kind ? __(App\Models\Product::MATERIAL_KINDS[$kind][0]) : null,
                'status' => ['active' => __('مفعّل'), 'inactive' => __('موقوف')][request('status')] ?? null,
                'stock' => ['available' => __('متوفر'), 'low' => __('وصل حد الطلب'), 'out' => __('نافد')][$stockFilter] ?? null,
                'category' => request('category') === 'none' ? __('غير مصنفة') : $categories->firstWhere('id', request('category'))?->name,
                'brand' => $brands->firstWhere('id', request('brand'))?->name,
                'supplier' => $suppliers->firstWhere('id', request('supplier'))?->name,
                'storage' => isset(App\Models\Product::STORAGE[request('storage')]) ? __(App\Models\Product::STORAGE[request('storage')][0]) : null,
                'tracking' => ['batch' => __('بالدفعات'), 'serial' => __('بالرقم التسلسلي')][request('tracking')] ?? null,
                'agent' => $agents->firstWhere('id', request('agent'))?->name,
            ])->filter();
            foreach ($cfFilters as $f) {
                $cv = $cf[$f->id] ?? '';
                if ($cv !== '') $chips['cf['.$f->id.']'] = $f->label.': '.($cv === '_none' ? __('بدون') : ($f->type === 'checkbox' ? ($cv === '1' ? __('نعم') : __('لا')) : $cv));
            }
        @endphp
        <div id="listChips" class="list-chips" aria-live="polite">
            <span class="text-xs text-slate-500">{{ $materials ? __(':n خامة', ['n' => number_format($products->total())]) : __(':n صنف', ['n' => number_format($products->total())]) }}</span>
            @foreach ($chips as $param => $chip)
                <button type="button" class="chip" data-clear="{{ $param }}" title="{{ __('إزالة الفلتر') }}">{{ $chip }}<svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg></button>
            @endforeach
            @if ($chips->count() > 1)<button type="button" class="text-xs font-medium text-slate-600 underline underline-offset-4 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white" data-clear="*">{{ __('مسح الكل') }}</button>@endif
        </div>
        @endfragment
        <div class="list-mini" data-stats-mini hidden>
            @foreach ($stat as $k => [$sl, $sv, $sm])
                <span class="list-mini-item"><span class="text-slate-500">{{ $sl }}</span> <b @class(['tabular-nums', 'text-amber-600 dark:text-amber-400' => $k === 'low' && $sv])><bdi dir="ltr">{{ $sm ? number_format((float) $sv, 2) : $sv }}</bdi></b></span>
            @endforeach
        </div>
        </div>
    </div>

    @if (! $materials && $materialCount && $u->canRoute('products.materials'))
        {{-- الخامات انتقلت إلى صفحتها (طلب حسن 27/12): دليل لمن يبحث عنها هنا --}}
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800/50" data-materials-hint>
            <span>{{ __('الخامات (:n) في صفحة «المواد الخام»: مكوّنات الوصفات والتغليف ومستهلكات التشغيل.', ['n' => $materialCount]) }}</span>
            <a href="{{ route('products.materials') }}" class="font-medium underline underline-offset-4">{{ __('فتح المواد الخام') }}</a>
        </div>
    @endif
    @if (! $materials && $uncategorized && request('category') !== 'none')
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800/50" data-uncategorized>
            <span>{{ __('لديك :n صنف بلا تصنيف، فلا يظهر في أقسام المتجر والمنيو.', ['n' => $uncategorized]) }}</span>
            <a href="{{ route('products', ['category' => 'none']) }}" class="font-medium underline underline-offset-4">{{ __('عرضها') }}</a>
        </div>
    @endif
    @if ($canStock)
    {{-- شريط التعديل الجماعي (TAS-3752): يظهر عند تحديد صنف أو أكثر --}}
    <div id="bulkBar" class="sticky top-2 z-30 mb-3 flex flex-wrap items-center gap-2 rounded-xl border border-slate-900 bg-white px-3 py-2 shadow-lg dark:border-white dark:bg-slate-900" hidden>
        <b class="text-sm" data-bulk-n></b>
        <button type="button" class="btn btn-ghost !py-1.5" onclick="openBulk('activate')">{{ __('تفعيل') }}</button>
        <button type="button" class="btn btn-ghost !py-1.5" onclick="openBulk('deactivate')">{{ __('إيقاف') }}</button>
        @unless ($materials)<button type="button" class="btn btn-ghost !py-1.5" onclick="openBulk('channels')">{{ __('قنوات العرض') }}</button>@endunless
        <button type="button" class="btn btn-ghost !py-1.5" onclick="openBulk('category')">{{ __('التصنيف') }}</button>
        @unless ($materials)<button type="button" class="btn btn-ghost !py-1.5" onclick="openBulk('price')">{{ __('السعر') }}</button>@endunless
        @unless ($materials)<button type="button" class="btn btn-ghost !py-1.5" onclick="openBulk('preorder')">{{ __('شراء مسبق') }}</button>@endunless
        @unless ($materials)<button type="button" class="btn btn-ghost !py-1.5" onclick="location.href = {{ json_encode(route('products.pricing')) }} + '?ids=' + encodeURIComponent([...bulkSel].join(','))">{{ __('جدول الأسعار') }}</button>@endunless
        <button type="button" class="ms-auto text-sm text-slate-600 underline underline-offset-4 dark:text-slate-300" onclick="bulkClear()">{{ __('إلغاء التحديد') }}</button>
    </div>
    @endif
    <div class="card list-scroll !p-0" data-live-busy>
        <table class="table" data-cols="{{ $materials ? 'materials' : 'products' }}">
            <thead>
            @if ($materials)
                @include('products._material-head')
            @else
            <tr>
                @if ($canStock)<th class="w-8"><input type="checkbox" class="size-4 align-middle" data-pick-all aria-label="{{ __('تحديد كل الأصناف في الصفحة') }}"></th>@endif<th>{{ __('الصنف') }}</th><th>{{ __('التصنيف') }}</th><th>{{ __('الباركود') }}</th><th class="text-end">{{ __('السعر') }}</th>@if ($canCost)<th class="text-end">{{ __('التكلفة') }}</th>@endif
                @foreach ($locations as $location)
                    <th class="whitespace-nowrap text-center">{{ $location->branch->code }}<div class="text-xs font-normal">{{ $location->name }}</div></th>
                @endforeach
                <th class="text-center">{{ __('الإجمالي') }}</th><th></th>
            </tr>
            @endif
            </thead>
            @fragment('rows')
            <tbody id="listRows">
            @if ($materials)
                @include('products._material-rows')
            @else
            @forelse ($products as $product)
                @php
                    $stock = $product->locations->keyBy('id');
                    $isParent = $product->has_variants;
                    // الصنف الأب: الرصيد مجموع متغيراته لكل موقع، والسعر من أقل لأعلى
                    $vStock = $isParent ? $product->variants->flatMap(fn ($v) => $v->locations)->groupBy('id')->map(fn ($g) => $g->sum('pivot.quantity')) : collect();
                    $vPrices = $isParent ? $product->variants->where('is_active', true)->pluck('price')->map(fn ($p) => (float) $p) : collect();
                @endphp
                <tr @class(['cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/40', 'opacity-50' => ! $product->is_active]) data-peek="{{ route('products.show', $product) }}">
                    @if ($canStock)<td class="w-8"><input type="checkbox" class="size-4 align-middle" value="{{ $product->public_id }}" data-pick aria-label="{{ __('تحديد :name', ['name' => $product->name]) }}"></td>@endif
                    <td class="md:min-w-52"><div class="flex items-start gap-3">
                        @php $img = $product->imageUrl(); @endphp
                        <button type="button" @can('stock') onclick="openImage({{ json_encode(['id' => $product->public_id, 'name' => $product->name, 'url' => $img]) }})" @endcan class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-slate-50 text-sm font-bold text-slate-400 dark:border-slate-700 dark:bg-slate-800" title="{{ $img ? __('تغيير الصورة') : __('إضافة صورة') }}" aria-label="{{ __('صورة :name', ['name' => $product->name]) }}">
                            @if ($img)<img src="{{ $img }}" alt="" class="h-full w-full object-cover" loading="lazy">@else{{ mb_substr($product->name, 0, 1) }}@endif
                        </button><div class="min-w-0 break-words [overflow-wrap:anywhere]"><div class="font-medium">{{ $product->name }}@if ($product->rental) <span class="badge ms-1 align-middle text-[11px]">{{ __($product->rental === 'both' ? 'بيع وإيجار' : 'إيجار') }}</span>@endif</div><div class="text-xs text-slate-500">#{{ $product->sku }} · {{ App\Models\Product::unitLabel($product->unit) }}{{ $product->units->isNotEmpty() ? ' + '.$product->units->pluck('name')->join('، ') : '' }}{{ $product->type === 'service' ? ' · '.__('خدمة') : '' }}@if ($product->brand) · <span title="{{ __('الماركة') }}" class="font-medium text-slate-600 dark:text-slate-300">{{ $product->brand->name }}</span>@endif @if ($product->preferredSupplier) · <span title="{{ __('المورد') }}">{{ $product->preferredSupplier->name }}</span>@endif @foreach (\App\Models\CustomField::shown(\App\Models\CustomField::for($product->establishment_id, 'product'), $product->custom_fields, true) as $cfLabel => $cfValue) · <span title="{{ $cfLabel }}">{{ $cfLabel }}: {{ $cfValue }}</span>@endforeach</div>@if ($isParent)<a href="{{ route('products.variants', $product) }}" class="badge mt-1 me-1 whitespace-nowrap hover:underline">{{ App\Models\Product::variantsLabel($product->variants->where('is_active', true)->count()) }} · {{ collect($product->variant_options)->pluck('name')->join(' × ') }}</a>@endif @if ($st = $product->storageLabel())<span class="badge mt-1 me-1 whitespace-nowrap" title="{{ __('ظروف التخزين') }}" data-storage-badge>{{ $st }}</span>@endif @if ($product->type === 'stock' && ($mk = $product->materialKind()) !== 'ingredient')<span class="badge mt-1 me-1 whitespace-nowrap" title="{{ __('نوع الخامة') }}" data-material-badge>{{ __(\App\Models\Product::MATERIAL_KINDS[$mk][0]) }}</span>@endif @if ($product->hasWarranty())<span class="badge mt-1 me-1 whitespace-nowrap" title="{{ $product->warrantyAgent?->contactLine() }}">{{ __('ضمان :n شهر', ['n' => $product->warranty_months]) }} · {{ $product->warranty_by === 'agent' ? __('الوكيل') : __('المحل') }}</span>@endif @if ($product->isBundle())<span class="badge mt-1 whitespace-nowrap" title="{{ $product->components->map(fn ($c) => (float) $c->pivot->quantity.' '.$c->name)->join(' + ') }}">{{ __('طقم') }} · {{ __(':n مكوّن', ['n' => $product->components->count()]) }}@if ($product->components->isNotEmpty()) · {{ __('يوفّر') }} {{ number_format(max(0, $product->components->sum(fn ($c) => (float) $c->price * (float) $c->pivot->quantity) - (float) $product->price), 2) }}@endif</span>@elseif ($product->components->isNotEmpty())<span class="badge mt-1 whitespace-nowrap" title="{{ $product->components->map(fn ($c) => (float) $c->pivot->quantity.' '.$c->name)->join(' + ') }}">{{ __('مصنّع') }} · {{ __(':n مكوّن', ['n' => $product->components->count()]) }}</span>@endif</div></div></td>
                    {{-- كل التصنيفات (TAS-3751): الأساسي والإضافي الأول، والباقي «+n» وأسماؤه في التلميح --}}
                    @php $catNames = collect([$product->category?->name])->merge($product->extraCategories->pluck('name'))->filter()->unique()->values(); @endphp
                    <td>{{ $catNames->take(2)->join('، ') }}@if ($catNames->count() > 2) <span class="badge align-middle text-[11px]" title="{{ $catNames->slice(2)->join('، ') }}">+{{ $catNames->count() - 2 }}</span>@endif</td>
                    <td class="text-xs text-slate-500 tabular-nums" dir="ltr">@if ($isParent)<span dir="rtl">{{ __('على المتغيرات') }}</span>@endif{{ $product->barcodes->map(fn ($b) => $b->barcode.((float) $b->quantity > 1 ? '×'.(float) $b->quantity : ''))->join(', ') }}</td>
                    <td class="text-end tabular-nums whitespace-nowrap">@if ($isParent && $vPrices->isNotEmpty() && $vPrices->min() != $vPrices->max()){{ number_format($vPrices->min(), 2) }} – {{ number_format($vPrices->max(), 2) }}@else{{ number_format($isParent && $vPrices->isNotEmpty() ? $vPrices->min() : $product->price, 2) }}@endif<span class="text-xs text-slate-500"> / {{ App\Models\Product::unitLabel($product->unit) }}</span>
                        @foreach ($product->units as $u)<div class="text-xs text-slate-500" title="{{ $u->barcode }}">{{ number_format($product->salePrice($u), 2) }} / {{ $u->name }} ({{ (float) $u->factor }})</div>@endforeach
                        @if ($product->branch_pricing)<span class="badge mt-1" title="{{ __(':n سعر خاص', ['n' => $product->branchPrices->count()]) }}">{{ __('يختلف حسب الفرع') }}</span>@endif</td>
                    @if ($canCost)<td class="text-end tabular-nums text-slate-500">{{ number_format((float) $product->cost, 2) }}</td>@endif
                    @foreach ($locations as $location)
                        @php $level = $stock[$location->id]->pivot ?? null; @endphp
                        <td class="text-center">
                            @if ($isParent)
                                <a href="{{ route('products.variants', [$product, 'location' => $location->id]) }}" class="tabular-nums rounded px-2 hover:bg-slate-100 dark:hover:bg-slate-800">{{ isset($vStock[$location->id]) ? (float) $vStock[$location->id] : '—' }}</a>
                            @elseif ($product->type === 'stock' && $canCount)
                                <button type="button" title="{{ __('جرد / تعديل الرصيد') }}" onclick='openForm("dlg-adjust", {location_id: {{ $location->id }}, counted: {{ $level ? (float) $level->quantity : 0 }}, reorder_level: {{ $level ? (float) $level->reorder_level : 0 }}}, "{{ route('products.adjust', $product) }}"); document.getElementById("adjName").textContent = {{ json_encode($product->name . ' — ' . $location->branch->code . ' · ' . $location->name) }}' @class(['tabular-nums rounded px-2 hover:bg-slate-100 dark:hover:bg-slate-800', 'font-semibold text-amber-600' => $level && $level->quantity <= $level->reorder_level])>{{ $level ? (float) $level->quantity : '—' }}</button>
                            @else
                                <span class="tabular-nums">{{ $level ? (float) $level->quantity : '—' }}</span>
                            @endif
                        </td>
                    @endforeach
                    <td class="text-center font-bold tabular-nums">{{ (float) ($isParent ? $vStock->sum() : $product->locations->sum('pivot.quantity')) }}</td>
                    <td class="whitespace-nowrap"><div class="flex items-center justify-end gap-1">@if ($isParent)<a href="{{ route('products.variants', $product) }}" class="me-2 text-sm font-medium text-slate-700 hover:text-brand-600 dark:text-slate-200">{{ __('المتغيرات') }}</a>@endif
                        @if ($canStock)<button type="button" class="act" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل') }}" onclick='openProduct({{ json_encode($product->formValues()) }}, "{{ route('products.update', $product) }}")'><x-icon name="edit" class="size-4" /></button>
                        {{-- قائمة «المزيد» لكل صنف (TAS-3752، مثل سلة): التتبع، والتكرار، والقنوات، ونسخ الرابط، والوصفة، والملصق، ونموذج الطلب --}}
                        @php $rowStoreUrl = $storeSlug && $product->is_active && $product->showsIn('store') ? \App\Support\StoreDomain::route('store.product', [$storeSlug, $product->public_id]) : null; @endphp
                        <details class="relative" data-menu data-row-menu>
                            <summary class="act list-none cursor-pointer [&::-webkit-details-marker]:hidden" title="{{ __('المزيد') }}" aria-label="{{ __('المزيد') }}"><svg class="size-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="12" cy="19" r="1.8"/></svg></summary>
                            <div class="absolute end-0 top-full z-40 mt-1 min-w-56 rounded-xl border border-slate-200 bg-white p-1.5 text-slate-800 shadow-xl dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100" role="menu">
                                <a role="menuitem" href="{{ route('products.track', $product) }}" class="menu-item">{{ __('تتبع المنتج') }}<small>{{ __('المبيعات والطلبات والسجل') }}</small></a>
                                <form method="POST" action="{{ route('products.duplicate', $product) }}">@csrf<button role="menuitem" class="menu-item">{{ __('تكرار المنتج') }}</button></form>
                                <button type="button" role="menuitem" class="menu-item" onclick='openForm("dlg-channels", {channels: {{ json_encode(array_values(array_filter(array_keys(App\Models\Product::CHANNELS), fn ($c) => $product->showsIn($c)))) }}}, "{{ route('products.channels', $product) }}"); document.getElementById("chName").textContent = {{ json_encode($product->name) }}'>{{ __('قنوات العرض') }}<small>{{ collect($channels)->keys()->filter(fn ($c) => $product->showsIn($c))->count() }}/{{ count($channels) }}</small></button>
                                @if ($rowStoreUrl)<button type="button" role="menuitem" class="menu-item" data-copy-link="{{ $rowStoreUrl }}">{{ __('نسخ رابط المنتج') }}</button>@endif
                                @if (($product->type === 'stock' || $product->isBundle() || $product->isMade()) && ! $isParent)<button type="button" role="menuitem" class="menu-item" onclick='openRecipe({{ json_encode(["id" => $product->id, "name" => $product->name, "bundle" => $product->isBundle(), "url" => route("products.components", $product), "per" => __($product->recipeUnitLabel()), "yield" => $product->recipeYield(), "portion" => __(App\Models\Product::unitLabel($product->unit)), "rows" => $product->components->map(fn ($c) => $product->recipeRow($c))->values()]) }})'>{{ $product->isBundle() ? __('المكونات') : __('الوصفة') }}</button>@endif
                                @if ($canLabels)<a role="menuitem" href="{{ route('labels.index', ['product' => $product->id]) }}" class="menu-item">{{ __('طباعة ملصق') }}</a>@endif
                                @if (! $isParent || $product->order_form)<a role="menuitem" href="{{ route('products.order-form', $product) }}" class="menu-item" @if ($product->order_form) data-order-form-row @endif>{{ __('نموذج الطلب') }}@if ($product->order_form)<small>{{ __('مفعّل') }}</small>@endif</a>@endif
                            </div>
                        </details>
                        @elseif ($product->order_form)<a href="{{ route('products.order-form', $product) }}" class="text-sm font-medium text-slate-700 hover:text-brand-600 dark:text-slate-200" data-order-form-row>{{ __('نموذج الطلب') }}</a>@endif
                    </div></td>
                </tr>
            @empty
                <x-empty-row :cols="7 + $locations->count() + ($canStock ? 1 : 0)">{{ __('لا توجد أصناف بعد') }}<x-slot:action>@if ($canCreate)<button type="button" class="btn btn-primary" onclick='openProduct({type: "stock", unit: {{ json_encode(__('حبة')) }}, is_active: 1})'>+ {{ __('صنف') }}</button>@endif @if ($canImport)<a href="{{ route('imports.index', ['type' => 'products']) }}" class="btn btn-ghost">{{ __('استيراد') }}</a>@endif</x-slot:action></x-empty-row>
            @endforelse
            @endif
            </tbody>
            @endfragment
        </table>
        @fragment('pager')<div id="listPager" class="px-5 py-3 empty:hidden">{{ $products->links() }}</div>@endfragment
        {{-- مكتبة المنتجات (TAS-2978): نتائجها عند البحث فقط، واختيار المكتبة وتصفحها في صفحتها (products.library) --}}
        @fragment('library')
        <div id="listExtra" class="empty:hidden">@if ($libraryHits->isNotEmpty())
            <section class="border-t border-slate-200 px-5 py-4 dark:border-slate-800" data-library-hits>
                <div class="mb-3 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                    <h2 class="font-bold">{{ __('من مكتبة المنتجات') }}</h2>
                    <p class="text-xs text-slate-500">{{ __('ليست في أصنافك بعد. أضفها بالسعر المقترح أو بسعرك، وعدّلها لاحقًا كأي صنف.') }}</p>
                </div>
                <div class="grid gap-3 md:grid-cols-2 2xl:grid-cols-3">
                    @foreach ($libraryHits as $item)
                        <form method="POST" action="{{ route('products.library.adopt', $item) }}" class="flex items-center gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-library-item>
                            @csrf
                            @if ($item->imageUrl())<img src="{{ $item->imageUrl() }}" alt="" loading="lazy" class="size-12 shrink-0 rounded-lg bg-white object-contain">@else<span class="grid size-12 shrink-0 place-items-center rounded-lg border border-dashed border-slate-300 font-bold text-slate-400 dark:border-slate-600" aria-hidden="true">{{ mb_substr($item->label(), 0, 1) }}</span>@endif
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-medium">{{ $item->label() }}</div>
                                <div class="truncate text-xs text-slate-500">{!! collect([$item->brandLabel(), $item->sizeLabel(), $item->categoryLabel()])->filter()->map(fn ($v) => '<bdi>'.e($v).'</bdi>')->join(' · ') !!}@if ($item->barcode) · <bdi dir="ltr">{{ $item->barcode }}</bdi>@endif</div>
                            </div>
                            <label class="w-24 shrink-0"><span class="sr-only">{{ __('سعر البيع') }}</span><input name="price" type="number" step="0.01" min="0" @if ($item->price > 0) value="{{ app(\App\Services\ProductLibrary::class)->priceFor(auth()->user()->establishment, $item) }}" title="{{ __('السعر المقترح من السوق — عدّله قبل الإضافة إن شئت') }}" @else placeholder="{{ __('سعرك') }}" title="{{ __('لا سعر مقترح لهذا الصنف — اكتب سعر البيع') }}" @endif class="input !py-1.5 text-sm tabular-nums" dir="ltr"></label>
                            <button class="btn btn-primary shrink-0 !px-3 !py-1.5 text-sm">{{ __('إضافة') }}</button>
                        </form>
                    @endforeach
                </div>
            </section>
        @endif</div>
        @endfragment
    </div>

    <x-form-dialog id="dlg-product" :label="__('صنف')" :action="route('products.store')" :hint="__('الاسم والرمز والوحدة والسعر تكفي للبيع — الباقي اختياري.')" wide tabs side multipart>
        <div class="fd-sec">{{ __('التعريف') }}</div>
        {{-- نوع الصنف أولًا (TAS-2887): بطاقات اختيار، وكل نوع تظهر حقوله فقط --}}
        <fieldset class="min-w-0 sm:col-span-2" data-type-cards>
            <legend class="label">{{ __('نوع الصنف') }}</legend>
            <div class="grid grid-cols-2 gap-2 {{ count($types) > 4 ? 'sm:grid-cols-5' : 'sm:grid-cols-4' }}">
                @foreach ($types as $k => [$tLabel, $tHint])
                    <label class="pick-card"><input type="radio" name="type" value="{{ $k }}" class="sr-only" required @checked($k === 'stock')><span class="block text-sm font-semibold">{{ __($tLabel) }}</span><span class="mt-0.5 block text-xs leading-5 text-slate-500">{{ __($tHint) }}</span></label>
                @endforeach
            </div>
        </fieldset>
        {{-- «تفعيل المخزون» لما يُحضَّر عندنا (TAS-3602): يُحضَّر مسبقًا بدفعات ويُخزَّن، وبدونه يُحضَّر عند الطلب بلا رصيد --}}
        <label class="fd-check hidden sm:col-span-2 [form:has([name=type][value=made]:checked)_&]:flex" data-track-stock><input type="hidden" name="track_stock" value="0"><input type="checkbox" name="track_stock" value="1" data-stock-on><span><span class="block font-medium">{{ __('تفعيل المخزون') }}</span><span class="text-xs text-slate-500">{{ __('يُحضَّر مسبقًا ويُخزَّن (كوكيز، حلى، عجين مفرزن): أمر الإنتاج يخصم الخامات ويضيف إلى رصيده. بدونه يُحضَّر عند الطلب بلا رصيد.') }}</span></span></label>
        {{-- «كمية غير محدودة» للجاهز (TAS-3771): منتج يوفّره المورد عند الطلب، يُباع بلا رصيد بدل تحويله إلى «يُحضَّر عندنا» --}}
        <label class="fd-check hidden sm:col-span-2 [form:has([name=type][value=stock]:checked)_&]:flex" data-unlimited-stock><input type="hidden" name="unlimited_stock" value="0"><input type="checkbox" name="unlimited_stock" value="1"><span><span class="block font-medium">{{ __('كمية غير محدودة') }}</span><span class="text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('لا يُتابَع رصيده: يُباع في نقطة البيع والمتجر دون فحص الكمية، ولا يظهر «نفدت الكمية». مناسب لما يوفّره المورد عند الطلب.'), __('لا يُتابَع رصيده: يُباع دون فحص الكمية، ولا يظهر «نفدت الكمية». مناسب لما يوفّره المورد عند الطلب.')) }}</span></span></label>
        <div><label class="label">{{ __('اسم الصنف') }}</label><input name="name" class="input" required></div>
        <div><label class="label">{{ __('الاسم بالإنجليزي') }}</label><input name="name_en" class="input" dir="ltr"></div>
        <div><label class="label">{{ __('رقم الصنف (SKU)') }}</label><input name="sku" class="input" required dir="ltr"></div>
        <div><label class="label">{{ __('التصنيف') }}</label><select name="category_id" class="input" data-on-open onchange="extraCats()"><option value="">—</option>@foreach ($categories as $c)<option value="{{ $c->id }}" title="{{ $c->path_label }}">{{ str_repeat('— ', $c->depth) }}{{ $c->name }}</option>@endforeach</select></div>
        {{-- تصنيفات إضافية (TAS-3751): يظهر الصنف في كل تصنيفاته في المتجر والمنيو ونقطة البيع، والأساسي للتقارير والمطبخ --}}
        @if ($categories->count() > 1)
            <div class="sm:col-span-2" data-extra-cats><input type="hidden" name="categories_form" value="1">
                <div class="flex flex-wrap items-center justify-between gap-2"><label class="label mb-0">{{ __('تصنيفات إضافية') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label>
                    <input type="search" class="input w-48 py-1 text-sm" placeholder="{{ __('ابحث عن تصنيف') }}" aria-label="{{ __('ابحث عن تصنيف') }}" data-extra-cats-q></div>
                <p class="mt-1 text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('يظهر الصنف أيضًا في هذه التصنيفات في المتجر والمنيو ونقطة البيع. التصنيف الأساسي يبقى للتقارير والمطبخ.'), __('يظهر الصنف أيضًا في هذه التصنيفات في المتجر والمنيو. التصنيف الأساسي يبقى للتقارير والمطبخ.')) }}</p>
                <div class="mt-2 flex max-h-32 flex-wrap gap-1.5 overflow-y-auto">
                    @foreach ($categories as $c)
                        <label class="flex cursor-pointer items-center gap-1.5 rounded-full border border-slate-300 px-2.5 py-1 text-xs has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900" title="{{ $c->path_label }}" data-cat-name="{{ mb_strtolower($c->path_label.' '.$c->name_en) }}"><input type="checkbox" name="extra_category_ids[]" value="{{ $c->id }}" class="sr-only"><bdi>{{ $c->path_label }}</bdi></label>
                    @endforeach
                </div>
            </div>
        @endif
        <div><label class="label">{{ __('الماركة') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input name="brand" class="input" list="brandList" maxlength="100" autocomplete="off" placeholder="{{ __('اكتب أو اختر — تُضاف الجديدة تلقائيًا') }}"><datalist id="brandList">@foreach ($brands as $b)<option value="{{ $b->name }}">@endforeach</datalist></div>
        <div><label class="label">{{ __('الوحدة') }}</label><input name="unit" class="input" required list="unitList" autocomplete="off" placeholder="{{ __('حبة / كرتون / كجم') }}"><datalist id="unitList">{{-- الوحدات القياسية (TAS-3963): الخامة بأصغر وحدة (جرام، مل، حبة) لتُكتب الوصفة بها، ووحدة الشراء من «الوحدات» --}}@foreach (['حبة', 'جرام', 'كجم', 'مل', 'لتر', 'علبة', 'كرتون'] as $u)<option value="{{ __($u) }}">@endforeach</datalist></div>
        <div class="sm:col-span-2"><label class="label">{{ __('الوصف') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><textarea name="description" rows="2" class="input" maxlength="5000" dir="auto" placeholder="{{ __('مواصفات الصنف أو ملاحظات عنه') }}"></textarea><p class="mt-1 text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('يظهر تحت اسم الصنف في نقطة البيع والفاتورة'), __('يظهر تحت اسم الصنف في الفاتورة')) }}</p></div>
        <div class="sm:col-span-2" data-simple-only><label class="label">{{ __('باركودات الوحدة الأساسية') }} <span class="text-xs font-normal text-slate-400">({{ __('كل سطر باركود') }})</span></label><div class="relative"><textarea name="barcodes" rows="2" class="input" dir="ltr" data-cam-scan="lines"></textarea></div></div>
        {{-- المنتج الرقمي (TAS-2775): شكله وإعداداته، والرموز والملف من صفحة «المنتجات الرقمية» بعد الحفظ --}}
        <fieldset class="hidden rounded-xl border border-slate-200 p-3 sm:col-span-2 dark:border-slate-700 [form:has([name=type][value=digital]:checked)_&]:block" data-digital>
            <legend class="px-1 text-sm font-semibold">{{ __('المنتج الرقمي') }}</legend>
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="sm:col-span-2"><label class="label">{{ __('الشكل') }}</label><select name="digital_kind" class="input" data-dkind>@foreach (\App\Services\DigitalGoods::KINDS as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach</select></div>
                {{-- الجاهزية (BUG-5113): الجاهز يُسلَّم ويكتمل فور الدفع، وما يُجهَّز يمر بمراحل التنفيذ حتى يسلّمه المتجر --}}
                <div class="sm:col-span-2"><label class="label">{{ __('الجاهزية') }}</label><select name="digital_prep" class="input" data-dprep>@foreach (\App\Services\DigitalGoods::PREPS as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach</select>
                    <p class="mt-1 text-xs text-slate-500">{{ __('الجاهز يحتاج ملفه مرفوعًا. وإذا كتب العميل ملاحظة أو أرفق ملفًا في الطلب فلا يُسلَّم فورًا، ويجهّزه المتجر ثم يسلّمه.') }}</p></div>
                {{-- سياسة الاسترجاع (TAS-3960): يطلبه العميل من صفحة طلبه، ويوافق التاجر فيصدر المرتجع ويُرد المبلغ --}}
                <div><label class="label" for="p-drefund">{{ __('الاسترجاع') }}</label><select id="p-drefund" name="digital_refund" class="input" data-drefund>@foreach (\App\Services\DigitalRefunds::POLICIES as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach</select></div>
                <div class="hidden [form:has([data-drefund]>[value=days]:checked)_&]:block"><label class="label" for="p-drefund-days">{{ __('مدة الاسترجاع (أيام)') }}</label><input id="p-drefund-days" name="digital_refund_days" type="number" min="1" max="365" class="input" dir="ltr" inputmode="numeric" placeholder="7"></div>
                <p class="text-xs leading-5 text-slate-500 sm:col-span-2">{{ __('تظهر السياسة للعميل في صفحة المنتج وعند الدفع. وإذا سمحت بالاسترجاع يطلبه العميل من صفحة طلبه، فتوافق عليه أو ترفضه، وعند الموافقة يصدر المرتجع ويُرد المبلغ ويُلغى وصوله إلى المنتج.') }}</p>
                <div class="hidden [form:has([data-dkind]>[value=codes]:checked)_&]:block"><label class="label">{{ __('تنبيه عند بقاء') }}</label><input name="digital_low_at" type="number" min="0" class="input" dir="ltr" placeholder="5"><p class="mt-1 text-xs text-slate-500">{{ __('رموز أو أقل، والرصيد = الرموز المتاحة.') }}</p></div>
                <div class="hidden [form:has([data-dkind]>[value=file]:checked)_&]:block"><label class="label">{{ __('حد التحميل') }}</label><input name="digital_max_downloads" type="number" min="1" max="100" class="input" dir="ltr" placeholder="5"></div>
                <div class="hidden [form:has([data-dkind]>[value=file]:checked)_&]:block"><label class="label">{{ __('صلاحية الرابط (أيام)') }}</label><input name="digital_link_days" type="number" min="1" max="3650" class="input" dir="ltr" placeholder="7"></div>
                <div class="hidden [form:has([data-dkind]>[value=license]:checked)_&]:block"><label class="label">{{ __('قالب الترخيص') }}</label><input name="digital_pattern" class="input font-mono uppercase" dir="ltr" maxlength="60" placeholder="XXXX-XXXX-XXXX-XXXX"><p class="mt-1 text-xs text-slate-500">{{ __('X حرف، و9 رقم، والشرطة فاصل.') }}</p></div>
                {{-- طريقة التوصيل (TAS-3561): الفارغ يتبع إعداد «المنتجات الرقمية»، وتنبيه حين يُختار البريد بلا بريد مربوط --}}
                @php $dSend = \App\Services\DigitalGoods::storeSend(auth()->user()->establishment); $dMail = $digitalMailReady ?? true; @endphp
                <div class="sm:col-span-2"><label class="label">{{ __('طريقة التوصيل للعميل') }}</label>
                    <select name="digital_send" class="input" data-dsend><option value="default">{{ __('حسب إعداد المتجر (:way)', ['way' => __(\App\Services\DigitalGoods::SENDS[$dSend])]) }}</option>@foreach (\App\Services\DigitalGoods::SENDS as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach</select>
                    <p class="mt-1 text-xs text-slate-500">{{ __('يصل دائمًا في صفحة الطلب وفي «مشترياتي الرقمية»، ويُذكر للعميل في صفحة المنتج.') }}</p>
                    @unless ($dMail)
                        <div class="mt-2 hidden flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-300 bg-amber-50 p-2.5 text-xs dark:border-amber-700 dark:bg-amber-950/40 {{ in_array($dSend, ['email', 'both'], true) ? '[form:has([data-dsend]>[value=default]:checked)_&]:flex' : '' }} [form:has([data-dsend]>[value=email]:checked)_&]:flex [form:has([data-dsend]>[value=both]:checked)_&]:flex" data-dsend-mail>
                            <span>{{ __('لا يوجد بريد مربوط بالمنشأة، فلن يُرسل المنتج بالبريد حتى تربطه.') }}</span>
                            @can('settings')<a href="{{ route('mail-accounts.index') }}" target="_blank" class="font-semibold underline">{{ __('ربط البريد') }}</a>@endcan
                        </div>
                    @endunless
                </div>
                <div class="sm:col-span-2"><label class="label">{{ __('تعليمات الاستخدام للعميل') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><textarea name="digital_instructions" rows="2" maxlength="1000" class="input" placeholder="{{ __('مثل: ادخل إلى المتجر ← استرداد الرمز') }}"></textarea></div>
            </div>
            <p class="mt-2 text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('بعد الحفظ: استورد الرموز أو ارفع الملف من «المخزون ← المنتجات الرقمية». يُسلَّم المنتج في نقطة البيع بفاتورة قسيمة، وفي المتجر بعد تأكيد الدفع.'), __('بعد الحفظ: استورد الرموز أو ارفع الملف من «المخزون ← المنتجات الرقمية». يُسلَّم المنتج في المتجر بعد تأكيد الدفع.')) }}</p>
        </fieldset>
        {{-- مكونات الطقم في النافذة نفسها: تظهر عند اختيار «طقم» --}}
        <fieldset class="hidden rounded-xl border border-slate-200 p-3 sm:col-span-2 dark:border-slate-700 [form:has([name=type][value=bundle]:checked)_&]:block [form:has([name=type][value=made]:checked)_&]:block" data-bundle>
            <legend class="px-1 text-sm font-semibold"><span class="[form:has([name=type][value=made]:checked)_&]:hidden">{{ __('مكونات الطقم') }}</span><span class="hidden [form:has([name=type][value=made]:checked)_&]:inline">{{ __('الوصفة') }}</span></legend>
            <p class="mb-2 text-xs text-slate-500 [form:has([name=type][value=made]:checked)_&]:hidden">{{ __('مكونات طقم واحد. البيع يخصمها من مخزون موقع البيع، والمرتجع يعيدها، والمتاح = أقل عدد من الأطقم تكفيه المكونات. تكلفة الطقم = مجموع تكلفة مكوناته.') }}</p>
            <p class="mb-2 hidden text-xs text-slate-500 [form:has([name=type][value=made]:checked)_&]:block [form:has([data-stock-on]:checked)_&]:!hidden">{{ __('صنف بلا رصيد يُباع دون فحص الكمية (وجبة، عصير، خدمة طباعة…). إذا أضفت وصفة يخصم البيع مكوناتها من المخزون وتصير تكلفته مجموع تكلفتها، ولا تعود المكونات بالمرتجع لأنها استُهلكت.') }}</p>
            <p class="mb-2 hidden text-xs text-slate-500 [form:has([name=type][value=made]:checked):has([data-stock-on]:checked)_&]:block">{{ __('ما يدخل في وحدة واحدة منه بالغرام أو المل أو الحبة (دقيق، زبدة، شوكولاتة…). أمر الإنتاج يخصم الخامات ويضيف الكمية المنتجة إلى الرصيد، والبيع يخصم من الرصيد.') }}</p>
            <div class="space-y-2" id="bundleRows"></div>
            <div class="mt-2 flex items-center justify-between">
                <button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick="addBundleRow()">+ {{ __('مكوّن') }}</button>
                <span class="text-sm text-slate-500"><span class="[form:has([name=type][value=made]:checked)_&]:hidden">{{ __('تكلفة الطقم:') }}</span><span class="hidden [form:has([name=type][value=made]:checked)_&]:inline">{{ __('تكلفة الوحدة من الوصفة:') }}</span> <b class="tabular-nums" id="bundleCost">0.00</b></span>
            </div>
        </fieldset>
        {{-- وقت التحضير (TAS-3967): أساس اختياري لتوزيع الرواتب والمصروفات في تقرير ربحية الأصناف --}}
        <div class="hidden [form:has([name=type][value=made]:checked)_&]:block"><label class="label">{{ __('وقت التحضير (دقيقة)') }}</label><input name="prep_minutes" type="number" step="0.5" min="0" max="1440" class="input" dir="ltr" placeholder="2"><p class="mt-1 text-xs text-slate-500">{{ __('لوحدة واحدة، ويُستخدم لتوزيع الرواتب على الأصناف في تقرير ربحية الأصناف') }}</p></div>
        <div class="fd-sec">{{ __('السعر والضريبة') }}</div>
        <div><label class="label">{{ __('سعر البيع') }}{{ auth()->user()->establishment->prices_include_vat ? ' ('.__('شامل الضريبة').')' : '' }}</label><input name="price" type="number" step="0.01" min="0" class="input" required dir="ltr"></div>
        <div><label class="label">{{ __('أقل سعر بيع') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input name="min_price" type="number" step="0.01" min="0" class="input" dir="ltr"><p class="mt-1 text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('لا يقبل البيع بسعر أقل منه عند تعديل السعر أو الخصم في نقطة البيع'), __('لا يقبل البيع بسعر أقل منه عند تعديل السعر أو الخصم')) }}</p></div>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="no_discount" value="0"><input type="checkbox" name="no_discount" value="1"><span><span class="block font-medium">{{ __('سعر نهائي لا يقبل الخصم') }}</span><span class="text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('لا يظهر زر الخصم لهذا الصنف في نقطة البيع، ولا يدخل في خصم الفاتورة'), __('لا يُطبَّق عليه خصم، ولا يدخل في خصم الفاتورة')) }}</span></span></label>
        <div><label class="label">{{ __('سعر الجملة') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input name="wholesale_price" type="number" step="0.01" min="0" class="input" dir="ltr"><p class="mt-1 text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('يُطبَّق عند اختيار قائمة «سعر الجملة» في نقطة البيع، أو للعملاء المرتبطين بها'), __('يُطبَّق على العملاء المرتبطين بقائمة «سعر الجملة»')) }}</p></div>
        <div><label class="label">{{ __('سعر الأونلاين') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input name="online_price" type="number" step="0.01" min="0" class="input" dir="ltr"><p class="mt-1 text-xs text-slate-500">{{ __('سعره في المتجر الإلكتروني — فارغ = نفس سعر المحل') }}</p></div>
        <div><label class="label">{{ __('السعر قبل الخصم') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input name="compare_price" type="number" step="0.01" min="0" class="input" dir="ltr"><p class="mt-1 text-xs text-slate-500">{{ __('يظهر مشطوبًا بجانب السعر في المتجر الإلكتروني إذا كان أكبر منه') }}</p></div>
        <div><label class="label">{{ __('التكلفة') }}</label><input name="cost" type="number" step="0.0001" min="0" class="input" dir="ltr"></div>
        <div><label class="label">{{ __('نوع الضريبة') }}</label><select name="tax_rate_id" class="input"><option value="">{{ __('الافتراضي للمنشأة') }}</option>@foreach ($taxRates as $t)<option value="{{ $t->id }}">{{ $t->label() }}@if ($t->category !== 'S') — {{ __(\App\Models\TaxRate::CATEGORIES[$t->category]) }}@endif</option>@endforeach</select></div>
        <div class="fd-sec">{{ __('البيع والمخزون') }}</div>
        <label class="fd-check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked><span><span class="block font-medium">{{ __('مفعّل للبيع') }}</span><span class="text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('يظهر في نقطة البيع والمتجر'), __('يظهر في قنوات البيع')) }}</span></span></label>
        <label class="fd-check"><input type="hidden" name="is_sellable" value="0"><input type="checkbox" name="is_sellable" value="1" checked><span><span class="block font-medium">{{ __('يُباع') }}</span><span class="text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('يظهر في نقطة البيع وعروض الأسعار'), __('يظهر في قنوات البيع وعروض الأسعار')) }}</span></span></label>
        {{-- قنوات العرض (TAS-3771): إلغاء «المتجر الإلكتروني» يبقي الصنف في نقطة البيع ويخفيه من المتجر --}}
        <fieldset class="min-w-0 sm:col-span-2" data-product-channels>
            <legend class="label">{{ __('يظهر في') }}</legend>
            <input type="hidden" name="channels_form" value="1">
            <div class="flex flex-wrap gap-2">
                @foreach ($channels as $key => [$cLabel, $cHint])
                    <label class="flex cursor-pointer items-center gap-2 rounded-full border border-slate-300 px-3 py-1.5 text-sm has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900" title="{{ __($cHint) }}"><input type="checkbox" name="channels[]" value="{{ $key }}" class="sr-only" checked>{{ __($cLabel) }}</label>
                @endforeach
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('ألغِ قناة ليختفي منها الصنف ويبقى في غيرها، مثل إخفائه من المتجر الإلكتروني مع بقائه في نقطة البيع.'), __('ألغِ قناة ليختفي منها الصنف ويبقى في غيرها.')) }}</p>
        </fieldset>
        <label class="fd-check [form:has([name=type][value=made]:checked)_&]:hidden"><input type="hidden" name="is_purchasable" value="0"><input type="checkbox" name="is_purchasable" value="1" checked><span><span class="block font-medium">{{ __('يُشترى') }}</span><span class="text-xs text-slate-500">{{ __('يظهر في فواتير الشراء وأوامره') }}</span></span></label>
        {{-- ما تحضّره المنشأة لا مورّد له (TAS-3602): الحقل مخفي ويُفرَّغ عند اختيار النوع --}}
        <div class="sm:col-span-2 [form:has([name=type][value=made]:checked)_&]:hidden" data-supplier-field><label class="label">{{ __('المورد') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><select name="preferred_supplier_id" class="input" data-picker="supplier"><option value="">{{ __('بدون — آخر مورد اشتُري منه') }}</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}" data-phone="{{ $s->phone }}">{{ $s->name }}</option>@endforeach</select><p class="mt-1 text-xs text-slate-500">{{ __('تطلب منه الطلبيات الذكية عند نقص الصنف') }}</p></div>
        {{-- ظروف التخزين للصنف المخزني (TAS-2887): تظهر في بطاقته وقائمة التجهيز والمتجر، وتُفلتر بها الأصناف والجرد --}}
        <fieldset class="hidden min-w-0 sm:col-span-2 [form:has([name=type][value=stock]:checked)_&]:block" data-storage>
            <legend class="label">{{ __('ظروف التخزين') }}</legend>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                @foreach (\App\Models\Product::STORAGE as $k => [$sLabel, $sHint])
                    <label class="pick-card"><input type="radio" name="storage" value="{{ $k }}" class="sr-only" @checked($k === 'ambient')><span class="block text-sm font-semibold">{{ __($sLabel) }}</span><span class="mt-0.5 block text-xs text-slate-500" dir="auto">{{ __($sHint) }}</span></label>
                @endforeach
            </div>
            @if ($storeOn)
                <label class="mt-2 flex items-center gap-2 text-sm"><input type="hidden" name="storage_public" value="0"><input type="checkbox" name="storage_public" value="1"> {{ __('أظهرها للعميل في صفحة المنتج بالمتجر') }}</label>
            @endif
        </fieldset>
        {{-- نوع الخامة (TAS-3963): للمخزني غير المعروض للبيع، ويحدد أين تُستخدم: الوصفة، والإضافات --}}
        <fieldset class="hidden min-w-0 sm:col-span-2 [form:has([name=type][value=stock]:checked)_&]:block [form:has([name=is_sellable][type=checkbox]:checked)_&]:!hidden" data-material-kind>
            <legend class="label">{{ __('نوع الخامة') }}</legend>
            <div class="grid gap-2 sm:grid-cols-3">
                @foreach (\App\Models\Product::MATERIAL_KINDS as $k => [$mLabel, $mHint])
                    <label class="pick-card"><input type="radio" name="material_kind" value="{{ $k }}" class="sr-only" @checked($k === 'ingredient')><span class="block text-sm font-semibold">{{ __($mLabel) }}</span><span class="mt-0.5 block text-xs text-slate-500" dir="auto">{{ __($mHint) }}</span></label>
                @endforeach
            </div>
        </fieldset>
        {{-- طرق الاستلام في نقطة البيع (TAS-2903): للأصناف الكبيرة أو المبردة أو التي لا تُعرض في المعرض --}}
        @if ($sellsPos)
        <fieldset class="hidden min-w-0 sm:col-span-2 [form:has([name=type][value=stock]:checked,[name=type][value=bundle]:checked)_&]:block">
            <legend class="label">{{ __('طرق الاستلام') }}</legend>
            <input type="hidden" name="fulfilment_form" value="1">
            <div class="flex flex-wrap gap-2">
                @foreach (\App\Models\Product::FULFILMENTS as $k => $fLabel)
                    <label class="flex cursor-pointer items-center gap-2 rounded-full border border-slate-300 px-3 py-1.5 text-sm has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900"><input type="checkbox" name="fulfilments[]" value="{{ $k }}" class="sr-only" checked>{{ __($fLabel) }}</label>
                @endforeach
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ __('ما تختاره هنا يظهر للكاشير في سطر الصنف بنقطة البيع.') }}</p>
        </fieldset>
        @endif
        {{-- وزن الشحن (TAS-3774): يُحسب منه وزن الشحنة، وبدونه تقدير ثابت لكل قطعة --}}
        <div class="hidden [form:has([name=type][value=stock]:checked,[name=type][value=bundle]:checked)_&]:block"><label class="label">{{ __('الوزن (كجم)') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input name="weight" type="number" step="0.001" min="0.001" max="1000" class="input" dir="ltr" placeholder="{{ __('مثال: 0.75') }}"><p class="mt-1 text-xs text-slate-500">{{ __('يُحسب منه وزن الشحنة وسعرها: الكمية × الوزن') }}</p></div>
        {{-- الشحن الدولي (TAS-3759): رمز التنسيق الجمركي وبلد المنشأ، وللمخزني والأطقم فقط كالوزن --}}
        <div class="hidden sm:col-span-2 [form:has([name=type][value=stock]:checked,[name=type][value=bundle]:checked)_&]:block" data-intl-fields>
            <p class="text-sm font-semibold">{{ __('الشحن الدولي') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></p>
            <div class="mt-2 grid gap-3 sm:grid-cols-2">
                <div><label class="label" for="p-hs">{{ __('رمز التنسيق الجمركي (HS)') }}</label><input id="p-hs" name="hs_code" list="p-hs-list" class="input tabular-nums" dir="ltr" inputmode="numeric" maxlength="20" autocomplete="off" placeholder="330300">
                    <datalist id="p-hs-list">@foreach (\App\Shipping\HsCodes::ALL as $hsCode => [$hsAr, $hsEn])<option value="{{ $hsCode }}">{{ app()->isLocale('en') ? $hsEn : $hsAr }}</option>@endforeach</datalist>
                    <p class="mt-1 text-xs text-slate-500">{{ __('من 6 إلى 12 رقمًا، وتحتاجه الجمارك في الشحن الدولي') }}</p></div>
                <div><label class="label" for="p-origin">{{ __('بلد المنشأ') }}</label><select id="p-origin" name="origin_country" class="input"><option value="">{{ __('اختر الدولة') }}</option>@foreach (\App\Support\WorldCountries::options() as $cCode => $cName)<option value="{{ $cCode }}">{{ $cName }}</option>@endforeach</select></div>
            </div>
        </div>
        <label class="fd-check [form:has([name=type]:not([value=stock]):checked)_&]:hidden"><input type="hidden" name="track_batches" value="0"><input type="checkbox" name="track_batches" value="1"><span><span class="block font-medium">{{ __('الدفعات والصلاحية') }}</span><span class="text-xs text-slate-500">{{ __('يصرف الأقرب انتهاءً أولًا') }}</span></span></label>
        <label class="fd-check [form:has([name=type]:not([value=stock]):checked)_&]:hidden"><input type="hidden" name="track_serials" value="0"><input type="checkbox" name="track_serials" value="1"><span><span class="block font-medium">{{ __('الرقم التسلسلي / IMEI') }}</span><span class="text-xs text-slate-500">{{ __('لكل قطعة رقم مربوط بالضمان') }}</span></span></label>
        @if (\App\Support\Addons::on(auth()->user()->establishment, 'scale'))
        <label class="fd-check [form:has([name=type]:not([value=stock]):checked)_&]:hidden"><input type="hidden" name="is_weighed" value="0"><input type="checkbox" name="is_weighed" value="1" data-weighed><span><span class="block font-medium">{{ __('منتج موزون') }}</span><span class="text-xs text-slate-500">{{ __('يباع بالكيلو ويُقرأ وزنه من باركود الميزان') }}</span></span></label>
        <div class="hidden [form:has([data-weighed]:checked)_&]:block [form:has([name=type]:not([value=stock]):checked)_&]:hidden"><label class="label">{{ __('رقم الصنف في الميزان (PLU)') }}</label><input name="scale_code" class="input" dir="ltr" inputmode="numeric" maxlength="6" placeholder="{{ __('مثال: 1024') }}"><p class="mt-1 text-xs text-slate-500">{{ __('الرقم نفسه المبرمج في الميزان') }}</p></div>
        @endif
        {{-- الكمية الافتتاحية: عند الإنشاء فقط، للصنف المخزني بلا دفعات ولا أرقام تسلسلية --}}
        <div data-new-only data-opening class="grid grid-cols-2 gap-2 sm:col-span-2">
            <div><label class="label" for="pOpenQty">{{ __('الكمية الافتتاحية') }} <span class="font-normal text-slate-400">{{ __('(اختياري)') }}</span></label><input id="pOpenQty" name="opening_qty" type="number" min="0" step="any" class="input tabular-nums" dir="ltr" placeholder="0"></div>
            <div><label class="label" for="pOpenLoc">{{ __('في الموقع') }}</label><select id="pOpenLoc" name="opening_location_id" class="input">@foreach ($locations as $l)<option value="{{ $l->id }}">{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
            <p class="col-span-2 text-xs text-slate-500">{{ __('تُسجَّل رصيدًا أول بتكلفة الصنف، ويمكن تعديلها لاحقًا بالجرد.') }}</p>
        </div>
        <label class="fd-check" data-new-only><input type="checkbox" name="with_variants" value="1"><span><span class="block font-medium">{{ __('صنف بمتغيرات') }}</span><span class="text-xs text-slate-500">{{ __('لون، مقاس، سعة… لكل تركيبة رمز وباركود ومخزون') }}</span></span></label>
        {{-- الاسترجاع لكل صنف (TAS-3606): يسبق سياسة المنشأة، فحلى بضمان الرضا يُسترجع خلال مدته، والطازج لا يُسترجع --}}
        <fieldset class="sm:col-span-2 grid gap-3 rounded-xl border border-slate-200 p-3 sm:grid-cols-2 dark:border-slate-700 [form:has([name=type][value=digital]:checked)_&]:hidden" data-returns>
            <legend class="px-1 text-sm font-semibold">{{ __('الاسترجاع والاستبدال') }}</legend>
            <div><label class="label" for="p-return-rule">{{ __('قاعدة الصنف') }}</label><select id="p-return-rule" name="return_rule" class="input" data-return-rule>@foreach (\App\Models\Product::RETURN_RULES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
            <div class="hidden [form:has([data-return-rule]>[value=days]:checked)_&]:block"><label class="label" for="p-return-days">{{ __('مدة ضمان الاسترجاع (أيام)') }}</label><input id="p-return-days" name="return_days" type="number" min="0" max="365" class="input" dir="ltr" inputmode="numeric" placeholder="{{ __('0 = يوم الشراء فقط') }}" data-return-days></div>
            <p class="text-xs leading-5 text-slate-500 sm:col-span-2">{{ __('سياسة المنشأة الآن:') }} {{ \App\Support\SalesPolicy::returnsText(auth()->user()->establishment) }} {{ __('«ضمان استرجاع خاص» يقبل إرجاع الصنف إن لم يناسب العميل خلال المدة ولو كانت المنشأة لا تقبل المرتجع، و«لا يُسترجع» يرفضه. وبعدهما يحتاج المرتجع موافقة مدير.') }}</p>
        </fieldset>
        @include('partials.custom-fields', ['entity' => 'product'])
        @if ($sections['video'] === 'basic') @include('partials.product-video') @endif
        @if ($menuOn)
            <div class="fd-sec">{{ __('قائمة الطعام') }}</div>
            <input type="hidden" name="menu_form" value="1">
            <p class="sm:col-span-2 text-xs text-slate-500">{{ __('تظهر في قائمة الطعام التي يفتحها الزبون من رمز QR. الاسم بالإنجليزي في «البيانات الأساسية».') }}</p>
            <div class="sm:col-span-2"><label class="label" for="p-desc-en">{{ __('الوصف بالإنجليزي') }}</label><textarea id="p-desc-en" name="description_en" rows="2" class="input" maxlength="5000" dir="ltr"></textarea></div>
            <fieldset class="sm:col-span-2 min-w-0">
                <legend class="label">{{ __('الشارات') }}</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach (\App\Models\Product::MENU_TAGS as $k => $t)
                        <label class="flex cursor-pointer items-center gap-2 rounded-full border border-slate-300 px-3 py-1.5 text-sm has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900"><input type="checkbox" name="menu_tags[]" value="{{ $k }}" class="sr-only">{{ __($t) }}</label>
                    @endforeach
                </div>
            </fieldset>
            {{-- المنيو الإبداعي (TAS-2973): أيقونة صغيرة بجانب اسم الصنف حين يفعّلها تصميم المنيو --}}
            <fieldset class="sm:col-span-2 min-w-0">
                <legend class="label">{{ __('أيقونة الصنف في المنيو') }}</legend>
                <div class="flex flex-wrap gap-1.5" data-menu-icons>
                    <label class="grid h-9 min-w-9 cursor-pointer place-items-center rounded-lg border border-slate-300 px-2 text-xs has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900"><input type="radio" name="menu_icon" value="" class="sr-only" checked>{{ __('بلا') }}</label>
                    @foreach (\App\Support\MenuArt::iconOptions() as $k => [$n, $svg])
                        <label class="grid size-9 cursor-pointer place-items-center rounded-lg border border-slate-300 has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900" title="{{ $n }}"><input type="radio" name="menu_icon" value="{{ $k }}" class="sr-only" aria-label="{{ $n }}">{!! $svg !!}</label>
                    @endforeach
                </div>
            </fieldset>
            {{-- ملاحظة العميل (TAS-3428): صف «إضافة ملاحظة» في نافذة الصنف، ويُوقف لصنف لا يحتاجها --}}
            <label class="fd-check sm:col-span-2"><input type="hidden" name="menu_note" value="0"><input type="checkbox" name="menu_note" value="1" checked><span><span class="block font-medium">{{ __('ملاحظة العميل في المنيو') }}</span><span class="text-xs text-slate-500">{{ __('صف «إضافة ملاحظة» في نافذة الصنف، يكتب فيه العميل طلبه الخاص') }}</span></span></label>
            {{-- طريقة التحضير (TAS-4284): قصة متحركة في نافذة الصنف بالمنيو، والمدة والحرارة الفارغتان = الافتراضي للنوع --}}
            <div class="grid gap-3 sm:col-span-2 sm:grid-cols-4" data-prep>
                <div><label class="label" for="p-prep">{{ __('طريقة التحضير في المنيو') }}</label>
                    <select id="p-prep" name="prep_story" class="input"><option value="">{{ __('بلا') }}</option>@foreach (\App\Models\Product::PREP_KINDS as $k => [$n])<option value="{{ $k }}">{{ __($n) }}</option>@endforeach</select></div>
                <div><label class="label" for="p-prep-min">{{ __('مدة التسخين أو الخَبز (دقيقة)') }}</label><input id="p-prep-min" name="prep_story_minutes" type="number" min="1" max="240" step="1" class="input" dir="ltr" placeholder="1 / 12"></div>
                <div><label class="label" for="p-prep-temp">{{ __('حرارة الفرن للمفرزن (°م)') }}</label><input id="p-prep-temp" name="prep_story_temp" type="number" min="50" max="300" step="5" class="input" dir="ltr" placeholder="180"></div>
                <div><label class="label" for="p-prep-pcs">{{ __('عدد القطع في العلبة المفرزنة') }}</label><input id="p-prep-pcs" name="prep_story_pieces" type="number" min="1" max="24" step="1" class="input" dir="ltr" placeholder="{{ \App\Models\Product::PREP_PIECES }}"></div>
                {{-- عبوة البراند: صورة الكيس أو العلبة الحقيقية تظهر في القصة بدل العبوة العامة --}}
                <div class="flex flex-wrap items-center gap-3 sm:col-span-4" data-prep-pack>
                    <img alt="" class="hidden size-16 rounded-lg border border-slate-200 bg-slate-50 object-contain dark:border-slate-700 dark:bg-slate-800" data-prep-pack-img>
                    <input type="hidden" name="prep_story_pack_url" data-on-open onchange="const b = this.closest('[data-prep-pack]'), i = b.querySelector('[data-prep-pack-img]'); i.classList.toggle('hidden', !this.value); if (this.value) i.src = this.value; else i.removeAttribute('src'); b.querySelector('[data-prep-pack-rm]').classList.toggle('hidden', !this.value)">
                    <div class="min-w-0 flex-1"><label class="label" for="p-prep-pack">{{ __('صورة عبوة البراند في القصة') }}</label>
                        <input id="p-prep-pack" name="prep_story_pack" type="file" accept="image/png,image/webp,image/jpeg" class="input" onchange="const i = this.closest('[data-prep-pack]').querySelector('[data-prep-pack-img]'); if (this.files[0]) { i.src = URL.createObjectURL(this.files[0]); i.classList.remove('hidden'); }">
                        <span class="text-xs text-slate-500">{{ __('كيس المنتج أو علبته كما يستلمها العميل، ويفضَّل PNG بخلفية شفافة. تحل محل العبوة العامة في أول مشهد.') }}</span></div>
                    <label class="fd-check hidden" data-prep-pack-rm><input type="checkbox" name="prep_story_pack_remove" value="1"><span>{{ __('إزالة الصورة') }}</span></label>
                </div>
                <p class="text-xs text-slate-500 sm:col-span-4">{{ __('يرى العميل في نافذة الصنف قصة متحركة تعمل وحدها: الجاهز يُسخَّن في المايكرويف ثم يُكسر ويؤكل، والمفرزن تُفتح علبته بقطعها ونكهاتها وتُصف على الصينية وتُخبز في الفرن ثم تُقدَّم.') }}</p>
            </div>
            {{-- «غير متاح حاليًا» (TAS-3409): يبقى في المنيو بشارته و«نبّهني عند الإتاحة» ولا يُطلب، حتى تلغيه أو يحين موعد عودته --}}
            <label class="fd-check sm:col-span-2"><input type="hidden" name="unavailable" value="0"><input type="checkbox" name="unavailable" value="1" data-unavailable><span><span class="block font-medium">{{ __('غير متاح حاليًا') }}</span><span class="text-xs text-slate-500">{{ __('يظهر في المنيو بشارة «غير متاح حاليًا» وزر «نبّهني عند الإتاحة»، ويصل تنبيه واحد لمن ينتظره حين تتيحه. يختلف عن «نفد اليوم» في الفرع.') }}</span></span></label>
            <div data-back-at hidden><label class="label" for="p-back">{{ __('موعد العودة (اختياري)') }}</label><input id="p-back" name="back_at" type="datetime-local" class="input" dir="ltr"><p class="mt-1 text-xs text-slate-500">{{ __('يُتاح تلقائيًا في هذا الموعد.') }}</p></div>
            <div><label class="label" for="p-cal">{{ __('السعرات الحرارية') }}</label><input id="p-cal" name="calories" type="number" min="0" max="9999" step="1" class="input" dir="ltr" placeholder="{{ __('مثال: 450') }}"></div>
            @if ($sections['allergens'] === 'menu')
                <input type="hidden" name="allergens_form" value="1">
                @include('partials.product-allergens')
                {{-- الحقائق الغذائية لكل حصة (TAS-3642): تظهر في نافذة الصنف بالمنيو بجدول منسق، ولا يظهر القسم إن بقيت فارغة. والسعرات من حقلها أعلاه --}}
                <fieldset class="sm:col-span-2 min-w-0">
                    <legend class="label">{{ __('الحقائق الغذائية لكل حصة (اختياري)') }}</legend>
                    <input type="hidden" name="nutrition_form" value="1">
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach (\Illuminate\Support\Arr::except(\App\Models\Product::NUTRIENTS, ['energy']) as $k => $n)
                            <div><label class="text-xs text-slate-500" for="p-n-{{ $k }}">{{ __($n[0]) }} ({{ \App\Models\Product::nutrientUnit($n[1]) }})</label><input id="p-n-{{ $k }}" name="nutrition_{{ $k }}" type="number" min="0" step="any" class="input" dir="ltr"></div>
                        @endforeach
                    </div>
                </fieldset>
            @endif
            @if ($sections['video'] === 'menu') @include('partials.product-video') @endif
            @include('products._sizes')
        @endif
        @if ($groceryOn)
            {{-- البقالة والسوبرماركت (TAS-2970): الحجم، وكمية الطلب، والمسببات، والقيمة الغذائية — لأنشطة الأغذية فقط (TAS-3048) --}}
            <div class="fd-sec">{{ __('تفاصيل البقالة') }}</div>
            <input type="hidden" name="grocery_form" value="1">
            <div class="grid grid-cols-[1fr_auto] gap-2"><div><label class="label" for="p-net">{{ __('الحجم أو الوزن الصافي') }}</label><input id="p-net" name="net_amount" type="number" min="0" step="any" class="input" dir="ltr" placeholder="500"></div>
                <div><label class="label" for="p-net-unit">{{ __('الوحدة') }}</label><select id="p-net-unit" name="net_unit" class="input">@foreach (\App\Models\Product::NET_UNITS as $k => $u)<option value="{{ $k }}">{{ __($u) }}</option>@endforeach</select></div></div>
            <div><label class="label" for="p-pack">{{ __('عدد الحبات في العبوة') }}</label><input id="p-pack" name="pack_count" type="number" min="1" max="10000" step="1" class="input" dir="ltr" placeholder="{{ __('مثال: 12') }}"></div>
            <div class="sm:col-span-2 grid grid-cols-3 items-end gap-2">
                <div><label class="label" for="p-step">{{ __('خطوة الكمية') }}</label><input id="p-step" name="order_step" type="number" min="0" step="any" class="input" dir="ltr" placeholder="1"></div>
                <div><label class="label" for="p-omin">{{ __('أقل كمية') }}</label><input id="p-omin" name="order_min" type="number" min="0" step="any" class="input" dir="ltr"></div>
                <div><label class="label" for="p-omax">{{ __('أكثر كمية') }}</label><input id="p-omax" name="order_max" type="number" min="0" step="any" class="input" dir="ltr"></div>
                <p class="col-span-3 text-xs text-slate-500">{{ __('للطلب من المنيو والمتجر. الموزون يُطلب بالكيلو، وخطوته الافتراضية ربع كيلو.') }}</p>
            </div>
            @include('partials.product-allergens')
            <fieldset class="sm:col-span-2 min-w-0">
                <legend class="label">{{ __('القيمة الغذائية لكل 100 غ أو مل (اختياري)') }}</legend>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    @foreach (\App\Models\Product::NUTRIENTS as $k => $n)
                        <div><label class="text-xs text-slate-500" for="p-n-{{ $k }}">{{ __($n[0]) }} ({{ \App\Models\Product::nutrientUnit($n[1]) }})</label><input id="p-n-{{ $k }}" name="nutrition_{{ $k }}" type="number" min="0" step="any" class="input" dir="ltr"></div>
                    @endforeach
                </div>
            </fieldset>
            @if ($sections['video'] === 'grocery') @include('partials.product-video') @endif
        @endif
        @if ($sections['drug'])
            {{-- الصيدلية (TAS-2980): بيانات الدواء، والأصناف بالمادة الفعالة والتركيز نفسيهما بدائل جنيسة لبعضها تلقائيًا --}}
            <div class="fd-sec">{{ __('بيانات الدواء') }}</div>
            <input type="hidden" name="drug_section" value="1">
            <div class="sm:col-span-2"><label class="label" for="p-drug-ing">{{ __('المادة الفعالة') }}</label><input id="p-drug-ing" name="drug_ingredient" class="input" maxlength="190" dir="auto" placeholder="{{ __('مثال: Paracetamol أو Amoxicillin + Clavulanic acid') }}"><p class="mt-1 text-xs text-slate-500">{{ __('الأدوية بالمادة الفعالة والتركيز نفسيهما تظهر بدائل جنيسة لبعضها في نقطة البيع والمتجر.') }}</p></div>
            <div><label class="label" for="p-drug-str">{{ __('التركيز') }}</label><input id="p-drug-str" name="drug_strength" class="input" maxlength="40" dir="ltr" placeholder="500 mg"></div>
            <div><label class="label" for="p-drug-form">{{ __('الشكل الصيدلاني') }}</label><select id="p-drug-form" name="drug_form" class="input"><option value="">—</option>@foreach (\App\Models\Product::DRUG_FORMS as $k => $f)<option value="{{ $k }}">{{ __($f) }}</option>@endforeach</select></div>
            <div><label class="label" for="p-drug-maker">{{ __('الشركة المصنعة') }}</label><input id="p-drug-maker" name="drug_maker" class="input" maxlength="120" dir="auto"></div>
            <div><label class="label" for="p-sfda">{{ __('رقم التسجيل في هيئة الغذاء والدواء') }}</label><input id="p-sfda" name="sfda_no" class="input" maxlength="40" dir="ltr"></div>
            <label class="fd-check sm:col-span-2"><input type="hidden" name="rx_required" value="0"><input type="checkbox" name="rx_required" value="1"><span><span class="block font-medium">{{ __('يُصرف بوصفة طبية') }}</span><span class="text-xs text-slate-500">{{ __('تطلب نقطة البيع رقم الوصفة قبل الدفع، ويُكتب في الفاتورة') }}</span></span></label>
            {{-- الترميز لمنصة نفيس (TAS-3063): الخدمات والفحوص برمز SBS، والدواء برقم هيئة الغذاء والدواء أعلاه --}}
            <div class="fd-sec">{{ __('الترميز لمنصة نفيس') }}</div>
            <div><label class="label" for="p-sbs">{{ __('رمز SBS') }}</label><input id="p-sbs" name="sbs_code" class="input" maxlength="30" dir="ltr" placeholder="83600-00-10"></div>
            <div><label class="label" for="p-nphies-type">{{ __('نوع البند في نفيس') }}</label><select id="p-nphies-type" name="nphies_type" class="input"><option value="">{{ __('تلقائي (دواء أو خدمة)') }}</option>@foreach (\App\Nphies\Codes::ITEM_TYPES as $k => $t)<option value="{{ $k }}">{{ __($t) }}</option>@endforeach</select></div>
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('رمز الخدمة في الترميز السعودي الموحد للفوترة، ويُرسل في الموافقات والمطالبات. الدواء يُرمَّز برقم تسجيله في هيئة الغذاء والدواء.') }}</p>
        @endif
        @if ($storeOn)
            <div class="fd-sec">{{ __('المتجر الإلكتروني') }}</div>
            <input type="hidden" name="store_form" value="1">
            @if ($sections['video'] === 'store') @include('partials.product-video') @endif
            @include('products._specs-gallery')
            @unless ($menuOn) @include('products._modifier-groups') @endunless
            {{-- الشراء المسبق (TAS-2878): يُطلب قبل وصوله، والطلب ينتظر «وصل المنتج» في الطلبات الإلكترونية --}}
            <label class="fd-check sm:col-span-2"><input type="hidden" name="preorder" value="0"><input type="checkbox" name="preorder" value="1"><span><span class="block font-medium">{{ __('شراء مسبق') }}</span><span class="text-xs text-slate-500">{{ __('منتج لم يصل بعد: يظهر في المتجر بزر «اطلب مسبقًا» بدل «أضف للسلة»، ولا يحتاج إلى رصيد') }}</span></span></label>
            <fieldset class="hidden min-w-0 rounded-xl border border-slate-200 p-3 sm:col-span-2 dark:border-slate-700 [form:has([name=preorder]:checked)_&]:block" data-preorder-fields>
                <legend class="px-1 text-sm font-semibold">{{ __('الشراء المسبق') }}</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="label" for="p-pre-eta">{{ __('الوصول المتوقع') }}</label><input id="p-pre-eta" name="preorder_eta" type="date" class="input" dir="ltr"></div>
                    <div><label class="label" for="p-pre-limit">{{ __('أقصى كمية للطلب المسبق') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="p-pre-limit" name="preorder_limit" type="number" min="0" step="any" class="input" dir="ltr" placeholder="{{ __('بلا حد') }}"></div>
                    <div><label class="label" for="p-pre-pay">{{ __('الدفع') }}</label><select id="p-pre-pay" name="preorder_pay" class="input">@foreach (\App\Services\Preorders::PAY as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
                    <div class="hidden [form:has([name=preorder\_pay]>[value=deposit]:checked)_&]:block"><label class="label" for="p-pre-dep">{{ __('نسبة العربون') }} (%)</label><input id="p-pre-dep" name="preorder_deposit" type="number" min="1" max="99" step="1" class="input" dir="ltr" placeholder="30"></div>
                </div>
                <p class="mt-2 text-xs text-slate-500">{{ __('الدفع الكامل والعربون إلكترونيان عند الطلب، فإن لم يكن في المتجر دفع إلكتروني يدفع العميل عند الاستلام. وعند وصول المنتج اضغط «وصل المنتج» في الطلبات الإلكترونية ← طلبات مسبقة.') }}</p>
            </fieldset>
            <label class="fd-check"><input type="hidden" name="store_note" value="0"><input type="checkbox" name="store_note" value="1"><span><span class="block font-medium">{{ __('ملاحظة العميل') }}</span><span class="text-xs text-slate-500">{{ __('حقل «إضافة ملاحظة» في صفحة المنتج تصل مع الطلب') }}</span></span></label>
            <label class="fd-check"><input type="hidden" name="store_gift" value="0"><input type="checkbox" name="store_gift" value="1"><span><span class="block font-medium">{{ __('أرسل كهدية') }}</span><span class="text-xs text-slate-500">{{ __('زر يرسل المنتج هدية باسم المستلم وجواله ورسالة') }}</span></span></label>
            {{-- محركات البحث (TAS-3778): الفارغ يُولَّد من الاسم والوصف --}}
            <div class="sm:col-span-2"><label class="label" for="p-seo-title">{{ __('عنوان الصفحة في محركات البحث') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="p-seo-title" name="seo_title" class="input" maxlength="120" placeholder="{{ __('يُستعمل اسم المنتج واسم المتجر') }}"></div>
            <div class="sm:col-span-2"><label class="label" for="p-seo-desc">{{ __('وصف الصفحة في محركات البحث') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><textarea id="p-seo-desc" name="seo_description" class="input" rows="2" maxlength="320" placeholder="{{ __('يُستعمل أول 160 حرفًا من وصف المنتج') }}"></textarea></div>
            {{-- نموذج الطلب لكل منتج (TAS-2924): صفحة مستقلة للحقول والخدمات الإضافية وإعدادات التنفيذ --}}
            <a id="p-order-form" href="#" class="fd-check hidden no-underline hover:border-slate-400" data-order-form-link><span class="text-lg" aria-hidden="true">☰</span><span><span class="block font-medium">{{ __('نموذج الطلب والخدمات الإضافية') }} <span class="badge hidden" data-order-form-count></span></span><span class="text-xs text-slate-500">{{ __('حقول يملؤها العميل (نص، قوائم، تاريخ، رقم، ملفات) بشروط إظهار، وخدمات مسعّرة، ومدة التنفيذ والمستعجل والتعديلات ونوع التسليم') }}</span></span></a>
        @endif
        @if ($rentOn)
            {{-- معدات الإيجار (TAS-3019): الصنف نفسه يُؤجَّر بأسعاره وتأمينه وقطعه، وصوره ووصفه ومواصفاته تظهر في منيو التأجير ونقطة التأجير --}}
            <div class="fd-sec">{{ __('الإيجار') }}</div>
            <input type="hidden" name="rental_form" value="1">
            <fieldset class="sm:col-span-2 min-w-0">
                <legend class="label">{{ __('هل يُؤجَّر الصنف؟') }}</legend>
                <div class="flex flex-wrap gap-1.5">
                    <label class="chip cursor-pointer"><input type="radio" name="rental" value="none" class="sr-only" checked>{{ __('لا يُؤجَّر') }}</label>
                    @foreach (\App\Services\RentalCatalog::MODES as $k => $l)<label class="chip cursor-pointer"><input type="radio" name="rental" value="{{ $k }}" class="sr-only">{{ __($l) }}</label>@endforeach
                </div>
                <p class="mt-1 text-xs text-slate-500">{{ __('المعدة المؤجَّرة تظهر في نقطة التأجير ومنيو التأجير باسمها وصورها ووصفها ومواصفاتها من هذه البطاقة.') }}</p>
            </fieldset>
            <div class="grid gap-3 sm:col-span-2 sm:grid-cols-2 [form:has([name=rental][value=none]:checked)_&]:hidden" data-rental-fields>
                <div class="grid grid-cols-2 gap-2 sm:col-span-2 sm:grid-cols-4">
                    @foreach (\App\Models\RentalItem::PERIODS as $per => $l)
                        <div><label class="label" for="pr-{{ $per }}">{{ __('سعر :period', ['period' => \App\Models\RentalItem::periodLabel($per)]) }}</label><input id="pr-{{ $per }}" name="rental_rate_{{ $per }}" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr"></div>
                    @endforeach
                </div>
                <div class="min-w-0 sm:col-span-2">
                    <div class="mb-1 flex items-center justify-between gap-2"><span class="label !mb-0">{{ __('وحدات مدة خاصة') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></span><button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick="prAddRate()">+ {{ __('وحدة مدة') }}</button></div>
                    <div id="prRates" class="space-y-2"></div>
                    <p class="mt-1 text-xs text-slate-500">{{ __('مثل نصف يوم أو نهاية أسبوع بسعر خاص. «أوفر سعر» في العقد يجمع بين الأسعار.') }}</p>
                </div>
                <div><label class="label" for="pr-dep">{{ __('التأمين لكل قطعة') }}</label><input id="pr-dep" name="rental_deposit" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" value="0"></div>
                <div><label class="label" for="pr-rep">{{ __('قيمة الاستبدال') }}</label><input id="pr-rep" name="rental_replacement_value" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr"></div>
                <fieldset class="sm:col-span-2 min-w-0">
                    <legend class="label">{{ __('القطع') }}</legend>
                    <div class="flex flex-wrap gap-1.5">@foreach (\App\Models\RentalItem::TRACKING as $k => $l)<label class="chip cursor-pointer"><input type="radio" name="rental_tracking" value="{{ $k }}" class="sr-only" @checked($k === 'quantity')>{{ __($l) }}</label>@endforeach</div>
                </fieldset>
                <div class="[form:has([name=rental\_tracking][value=serial]:checked)_&]:hidden"><label class="label" for="pr-qty">{{ __('عدد القطع') }}</label><input id="pr-qty" name="rental_quantity" type="number" min="0" class="input tabular-nums" dir="ltr" value="1"></div>
                <div class="hidden sm:col-span-2 [form:has([name=rental\_tracking][value=serial]:checked)_&]:block"><label class="label" for="pr-ser">{{ __('الأرقام التسلسلية (رقم في كل سطر)') }}</label><textarea id="pr-ser" name="rental_serials" rows="3" class="input" dir="ltr" placeholder="GEN-001&#10;GEN-002"></textarea></div>
                <fieldset class="sm:col-span-2 min-w-0">
                    <legend class="label">{{ __('ملحقات تُقترح مع المعدة') }}</legend>
                    @if ($rentalChoices->isNotEmpty())
                        <div class="flex flex-wrap gap-1.5" data-rental-acc>
                            @foreach ($rentalChoices as $ri)
                                <label class="chip cursor-pointer" data-ri="{{ $ri->id }}"><input type="checkbox" name="rental_accessories[]" value="{{ $ri->id }}" class="sr-only">{{ $ri->displayName() }}@unless ($ri->is_active) <span class="text-xs opacity-60">({{ __('متوقفة') }})</span>@endunless</label>
                            @endforeach
                        </div>
                    @else
                        <p class="text-xs text-slate-500">{{ __('لا معدات أخرى بعد.') }}</p>
                    @endif
                    <p class="mt-1 text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('مثل سلك التوصيل مع الدرل: الملحق معدة تُؤجَّر وحدها أيضًا، ويُقترح على العميل والكاشير عند اختيار هذه المعدة.'), __('مثل سلك التوصيل مع الدرل: الملحق معدة تُؤجَّر وحدها أيضًا، ويُقترح على العميل عند اختيار هذه المعدة.')) }}</p>
                </fieldset>
                <div class="sm:col-span-2"><label class="label" for="pr-notes">{{ __('ملاحظات داخلية') }}</label><textarea id="pr-notes" name="rental_notes" rows="2" class="input" maxlength="2000"></textarea></div>
                <p class="sm:col-span-2 text-xs text-slate-500"><a href="{{ route('rentals.items') }}" class="underline">{{ __('المعدات وإعدادات الإيجار') }}</a></p>
            </div>
            @unless ($storeOn)
                <input type="hidden" name="specs_form" value="1">
                <div class="contents [form:has([name=rental][value=none]:checked)_&]:hidden">@include('products._specs-gallery')</div>
            @endunless
        @endif
        {{-- البدائل والمنتجات المشابهة (TAS-2980): تظهر في نقطة البيع عند نفاد الصنف، وفي صفحة المنتج بالمتجر --}}
        <div class="fd-sec">{{ __('البدائل والمشابهة') }}</div>
        <input type="hidden" name="relations_form" value="1">
        <div class="sm:col-span-2">
            <p class="mb-2 text-xs text-slate-500">{{ __('البديل والمشابه يظهران في الاتجاهين، و«يُشترى معه» يظهر في صفحة هذا الصنف فقط. إن لم تحدد بديلًا يقترح النظام أصنافًا متوفرة من التصنيف نفسه بسعر قريب.') }}</p>
            <div class="space-y-2" id="relRows"></div>
            <button type="button" class="btn btn-ghost mt-2 !py-1.5 text-sm" onclick="addRelRow()">+ {{ __('صنف مرتبط') }}</button>
        </div>
        <div class="fd-sec">{{ __('الوحدات والفروع والضمان') }}</div>
        <fieldset class="sm:col-span-2 min-w-0 space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
            <legend class="px-1 text-sm font-semibold">{{ __('الوحدات') }}</legend>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="has_units" value="0"><input type="checkbox" name="has_units" value="1" onchange="syncUnits()"> {{ __('هل للصنف أكثر من وحدة؟') }} <span class="text-xs text-slate-500">({{ __('مثل علبة أو كرتون — المخزون يبقى بالوحدة الأساسية') }})</span></label>
            <div data-units hidden>
                <div class="grid grid-cols-12 gap-2 px-1 text-xs text-slate-500"><span class="col-span-2">{{ __('الوحدة') }}</span><span class="col-span-2">{!! __('كم :unit فيها', ['unit' => '<b data-base-name></b>']) !!}</span><span class="col-span-2">{{ __('سعر البيع') }}</span><span class="col-span-2">{{ __('تكلفة الشراء') }}</span><span class="col-span-3">{{ __('الباركود') }}</span><span title="{{ __('الوحدة الافتراضية في فاتورة الشراء') }}">{{ __('شراء') }}</span></div>
                <div id="unitRows" class="mt-1 space-y-2"></div>
                <button type="button" class="btn btn-ghost mt-2" onclick="addUnitRow()">+ {{ __('وحدة') }}</button>
                <p class="mt-1 text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('السعر الفارغ = المعامل × سعر الوحدة الأساسية. مسح باركود الوحدة في نقطة البيع يضيفها مباشرة.'), __('السعر الفارغ = المعامل × سعر الوحدة الأساسية.')) }}</p>
            </div>
        </fieldset>
        <fieldset class="sm:col-span-2 min-w-0 space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
            <legend class="px-1 text-sm font-semibold">{{ __('الأسعار في الفروع') }}</legend>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="branch_pricing" value="0"><input type="checkbox" name="branch_pricing" value="1" onchange="syncUnits()"> {{ __('هل يختلف السعر بين الفروع؟') }}</label>
            <div data-branch hidden class="overflow-x-auto">
                <table class="table text-sm"><thead id="bpHead"></thead><tbody id="bpBody"></tbody></table>
                <p class="mt-1 text-xs text-slate-500">{{ __('اترك الخانة فارغة ليستخدم الفرع السعر العام.') }}</p>
            </div>
        </fieldset>
        {{-- ضمان الأجهزة (إصلاح أو استبدال عند العطل) لا يخص ما تحضّره المنشأة (TAS-3602)، ويبقى للجاهز من مورّد في كل نشاط (مقهى يبيع مطحنة) --}}
        <fieldset class="sm:col-span-2 grid gap-3 rounded-xl border border-slate-200 p-3 sm:grid-cols-3 dark:border-slate-700 [form:has([name=type][value=made]:checked)_&]:hidden" data-warranty>
            <legend class="px-1 text-sm font-semibold">{{ __('الضمان') }}</legend>
            <div><label class="label">{{ __('مدة الضمان (شهر)') }}</label><input name="warranty_months" type="number" min="0" max="120" class="input" dir="ltr" placeholder="{{ __('فارغ = بدون ضمان') }}" oninput="syncWarranty(this.form)"></div>
            <div data-w><label class="label">{{ __('المسؤول عن الضمان') }}</label><select name="warranty_by" class="input" onchange="syncWarranty(this.form)" data-on-open>@foreach (App\Models\Product::WARRANTY_BY as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
            <div data-w data-agent><label class="label">{{ __('الوكيل') }}</label><select name="warranty_agent_id" class="input"><option value="">{{ __('اختر…') }}</option>@foreach ($agents as $a)<option value="{{ $a->id }}">{{ $a->name }}{{ $a->brand ? ' — '.$a->brand : '' }}</option>@endforeach</select>@if ($agents->isEmpty())<a href="{{ route('warranty.index') }}" class="mt-1 block text-xs underline">{{ __('أضف وكيلًا أولًا') }}</a>@endif</div>
            <div data-w class="sm:col-span-3"><label class="label">{{ __('شروط الضمان (تطبع على الفاتورة)') }}</label><input name="warranty_terms" class="input" maxlength="500" placeholder="{{ __('مثال: لا يشمل سوء الاستخدام أو الكسر') }}"></div>
        </fieldset>
    </x-form-dialog>
    <script>
        const BRANCHES = {{ Illuminate\Support\Js::from($branches) }};
        let unitN = 0, bpValues = {};
        const pf = () => document.querySelector('#dlg-product form');
        // التصنيفات الإضافية (TAS-3751): بحث بالاسم، والتصنيف الأساسي لا يتكرر فيها
        const extraCats = () => {
            const box = pf()?.querySelector('[data-extra-cats]');
            if (!box) return;
            const q = box.querySelector('[data-extra-cats-q]').value.trim().toLowerCase(), main = pf().elements.category_id.value;
            box.querySelectorAll('[data-cat-name]').forEach(l => {
                const i = l.querySelector('input'), isMain = i.value === main;
                if (isMain) i.checked = false;
                l.hidden = isMain || (q !== '' && !i.checked && !l.dataset.catName.includes(q));
            });
        };
        document.addEventListener('input', e => e.target.matches?.('[data-extra-cats-q]') && extraCats());
        const escA = v => String(v ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
        function addUnitRow(u = {}) {
            const i = unitN++, row = document.createElement('div');
            row.className = 'grid grid-cols-12 items-center gap-2';
            row.dataset.k = i;
            row.innerHTML = `<input type="hidden" name="units[${i}][id]" value="${u.id ?? ''}">
                <input name="units[${i}][name]" value="${escA(u.name)}" class="input col-span-2" placeholder="${__('كرتون')}" maxlength="40">
                <input name="units[${i}][factor]" value="${u.factor ?? ''}" type="number" step="any" min="0" class="input col-span-2" placeholder="12" dir="ltr">
                <input name="units[${i}][price]" value="${u.price ?? ''}" type="number" step="0.01" min="0" class="input col-span-2" placeholder="${__('تلقائي')}" dir="ltr">
                <input name="units[${i}][cost]" value="${u.cost ?? ''}" type="number" step="0.0001" min="0" class="input col-span-2" placeholder="${__('تلقائي')}" dir="ltr">
                <div class="relative col-span-3"><input name="units[${i}][barcode]" value="${escA(u.barcode)}" class="input" dir="ltr" data-cam-scan="fill"></div>
                <span class="flex items-center gap-1"><input type="checkbox" name="units[${i}][is_default_purchase]" value="1" ${u.is_default_purchase ? 'checked' : ''} title="${__('الوحدة الافتراضية في الشراء')}"><button type="button" class="text-rose-600" title="${__('حذف')}" onclick="this.closest('[data-k]').remove(); syncUnits()">✕</button></span>`;
            document.getElementById('unitRows').append(row);
            row.querySelector('[name$="[name]"]').addEventListener('input', renderBranchPrices);
        }
        // جدول سعر الفروع: صف لكل فرع، وعمود للوحدة الأساسية وكل وحدة
        function renderBranchPrices() {
            const f = pf();
            document.querySelectorAll('#bpBody input').forEach(el => bpValues[el.name] = el.value);
            const cols = [{k: 'base', name: f.unit.value || __('الأساسية')}, ...(f.has_units[1].checked ? [...document.querySelectorAll('#unitRows [data-k]')].map(r => ({k: r.dataset.k, name: r.querySelector('[name$="[name]"]').value || '—'})) : [])];
            document.getElementById('bpHead').innerHTML = `<tr><th>${__('الفرع')}</th>${cols.map(c => `<th>${escA(c.name)}</th>`).join('')}</tr>`;
            document.getElementById('bpBody').innerHTML = BRANCHES.map(b => `<tr><td class="whitespace-nowrap">${escA(b.code)} · ${escA(b.name)}</td>${cols.map(c => { const n = `branch_prices[${b.id}][${c.k}]`; return `<td><input name="${n}" value="${escA(bpValues[n])}" type="number" step="0.01" min="0" class="input !py-1 w-28" placeholder="${__('عام')}" dir="ltr"></td>`; }).join('')}</tr>`).join('');
        }
        function syncUnits() {
            const f = pf();
            f.querySelector('[data-units]').hidden = !f.has_units[1].checked;
            f.querySelector('[data-branch]').hidden = !f.branch_pricing[1].checked;
            f.querySelector('[data-base-name]').textContent = f.unit.value || __('وحدة');
            if (f.has_units[1].checked && !document.querySelector('#unitRows [data-k]')) addUnitRow();
            renderBranchPrices();
        }
        (window.FD_REOPEN ||= {})['dlg-product'] = (v, action) => openProduct({...v, has_units: v.has_units == 1, branch_pricing: v.branch_pricing == 1, units: Object.values(v.units || {}), bundle_rows: Object.values(v.components || {}), spec_rows: Array.isArray(v.specs) || typeof v.specs === 'object' ? Object.values(v.specs || {}) : []}, action);
        // صفوف مكونات الطقم (نفس أصناف الوصفة: المخزنية فقط)
        let bN = 0;
        async function addBundleRow(row = {}) {
            await rLoad();
            const i = bN++, el = document.createElement('div'), self = pf().dataset.productId;
            el.className = 'flex gap-2';
            el.innerHTML = `<select name="components[${i}][component_id]" class="input min-w-0 flex-1" onchange="rUnits(this); bundleCost()" data-picker="product" data-picker-add="0"><option value="">${__('اختر صنفًا')}</option>${rProducts.filter(p => String(p.id) !== self).map(p => `<option value="${p.id}" ${p.id == row.component_id ? 'selected' : ''}>${p.name.replace(/</g, '&lt;')}</option>`).join('')}</select>`
                + `<input name="components[${i}][quantity]" type="number" min="0" step="any" value="${row.quantity ?? 1}" class="input w-24" dir="ltr" oninput="bundleCost()" aria-label="${__('الكمية')}">`
                + rUnitSelect(i, row, 'bundleCost()')
                + `<button type="button" class="w-6 text-slate-400 hover:text-rose-600" onclick="this.parentElement.remove(); bundleCost()" aria-label="${__('حذف')}">✕</button>`;
            document.getElementById('bundleRows').append(el);
            window.picker?.enhance(el.querySelector('select'));
            bundleCost();
        }
        // صفوف البدائل والمنتجات المشابهة (TAS-2980): كل أصناف البيع، والدواء يظهر بمادته الفعالة
        let relN = 0, relProducts = null;
        const REL_KINDS = @js(collect(\App\Services\Alternatives::KINDS)->map(fn ($l, $k) => __($k === 'complement' ? 'يُشترى معه' : $l)));
        async function addRelRow(row = {}) {
            relProducts ??= await fetch(@js(route('products.relation-options')), {headers: {Accept: 'application/json'}}).then(r => r.ok ? r.json() : []).catch(() => []);
            const i = relN++, el = document.createElement('div'), self = pf().dataset.productId, esc = v => String(v ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c]);
            el.className = 'flex gap-2';
            el.innerHTML = `<select name="relations[${i}][related_id]" class="input min-w-0 flex-1" data-picker="product" data-picker-add="0" aria-label="${__('الصنف')}"><option value="">${__('اختر صنفًا')}</option>${relProducts.filter(p => String(p.id) !== self).map(p => `<option value="${p.id}" ${p.id == row.related_id ? 'selected' : ''}>${esc(p.name)}${p.drug ? ' — ' + esc(p.drug) : ''}</option>`).join('')}</select>`
                + `<select name="relations[${i}][kind]" class="input w-36 shrink-0 sm:w-44" aria-label="${__('العلاقة')}">${Object.entries(REL_KINDS).map(([k, l]) => `<option value="${k}" ${k === (row.kind || 'alternative') ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>`
                + `<button type="button" class="w-6 text-slate-400 hover:text-rose-600" onclick="this.parentElement.remove()" aria-label="${__('حذف')}">✕</button>`;
            document.getElementById('relRows').append(el);
            window.picker?.enhance(el.querySelector('select'));
        }
        function bundleCost() {
            let t = 0;
            document.querySelectorAll('#bundleRows > div').forEach(r => { t += rRowCost(r); });
            document.getElementById('bundleCost').textContent = t.toFixed(2);
        }
        function syncBundle(f) {
            if (f.type.value === 'bundle' && !document.querySelector('#bundleRows > div')) addBundleRow();
            // ما تحضّره المنشأة لا مورّد له (TAS-3602)
            const sup = f.preferred_supplier_id;
            if (f.type.value === 'made' && sup && sup.value) { sup.value = ''; sup.dispatchEvent(new Event('change', {bubbles: true})); }
        }
        // معرض صور المتجر: يُرفع مباشرة على الصنف المحفوظ
        let galleryUrl = null, galleryFiles = [];
        function renderGallery(items) {
            const list = document.getElementById('galleryList');
            if (!list) return;
            // الترتيب (TAS-3125): سهما التقديم والتأخير تحت كل صورة، وهو ترتيبها في معرض المنيو والمتجر بعد الرئيسية
            const mv = (k, d, label, path) => `<button type="button" class="grid size-6 place-items-center rounded text-slate-500 hover:bg-slate-100 disabled:opacity-30 dark:hover:bg-slate-800" data-k="${k}" data-d="${d}" onclick="galleryMove(this)" ${k + d < 0 || k + d >= items.length ? 'disabled' : ''} aria-label="${label}"><svg class="size-3.5 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="${path}"/></svg></button>`;
            items = items || []; galleryFiles = items.map(g => g.file);
            list.innerHTML = items.map((g, k) => `<div class="flex flex-col items-center"><div class="relative"><img src="${g.url}" alt="" class="h-16 w-16 rounded-lg border border-slate-200 bg-white object-contain dark:border-slate-700"><button type="button" class="absolute -top-1.5 -end-1.5 flex h-5 w-5 items-center justify-center rounded-full bg-slate-900 text-xs text-white dark:bg-white dark:text-slate-900" data-file="${g.file}" onclick="galleryRemove(this)" aria-label="${__('حذف')}">✕</button></div>${items.length > 1 ? `<div class="flex">${mv(k, -1, __('نقلها قبل'), 'M15 18l-6-6 6-6')}${mv(k, 1, __('نقلها بعد'), 'M9 18l6-6-6-6')}</div>` : ''}</div>`).join('');
            document.getElementById('galleryAdd').classList.toggle('hidden', !galleryUrl);
        }
        async function galleryCall(url, method, body, json) {
            const res = await fetch(url, {method, body: json ? JSON.stringify(json) : body, headers: {Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, ...(json ? {'Content-Type': 'application/json'} : {})}});
            const data = await res.json().catch(() => ({}));
            if (!res.ok) return window.toast(Object.values(data.errors || {}).flat()[0] || data.message || __('تعذر الحفظ'), 'error');
            renderGallery(data.gallery);
            return true;
        }
        // عدة صور معًا: تُرفع واحدة بعد الأخرى بترتيب اختيارها، ويتوقف الرفع عند أول خطأ (مثل بلوغ الحد)
        async function galleryUpload(input) {
            const files = [...input.files]; input.value = '';
            for (const f of files) { const fd = new FormData(); fd.append('image', f); if (!await galleryCall(galleryUrl, 'POST', fd)) break; }
        }
        function galleryMove(b) {
            const k = +b.dataset.k, j = k + +b.dataset.d, files = [...galleryFiles];
            [files[k], files[j]] = [files[j], files[k]];
            galleryCall(galleryUrl, 'PUT', null, {files});
        }
        function galleryRemove(b) { galleryCall(galleryUrl + '/' + b.dataset.file, 'DELETE'); }
        // فيديو الصنف (TAS-2970): رفع مع غلاف اختياري، واستبدال وحذف
        let videoUrl = null;
        function renderVideo(v) {
            const box = document.getElementById('videoBox');
            if (!box) return;
            document.getElementById('videoSaveFirst').classList.toggle('hidden', !!videoUrl);
            box.innerHTML = !videoUrl ? '' : (v ? `<video src="${v.url}" ${v.poster ? `poster="${v.poster}"` : ''} class="h-24 rounded-lg border border-slate-200 bg-black dark:border-slate-700" controls muted playsinline preload="metadata"></video>
                <span class="text-xs text-slate-500 tabular-nums">${v.seconds ? v.seconds + ' ' + __('ث') : ''}</span>
                <button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick="videoRemove()">${__('حذف الفيديو')}</button>` : '')
                + `<label class="btn btn-ghost !py-1.5 text-sm">${v ? __('استبدال الفيديو') : '+ ' + __('إضافة فيديو')}<input type="file" accept="video/mp4,video/webm,video/quicktime,.mov" class="sr-only" onchange="videoPick(this)"></label>
                <label class="btn btn-ghost !py-1.5 text-sm"><span data-poster-name>${__('صورة الغلاف (اختياري)')}</span><input type="file" id="videoPoster" accept="image/*" class="sr-only" onchange="this.previousElementSibling.textContent = this.files[0] ? '🖼 ' + this.files[0].name.slice(0, 24) : __('صورة الغلاف (اختياري)')"></label>`;
        }
        async function videoCall(method, body) {
            const res = await fetch(videoUrl, {method, body, headers: {Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}});
            const data = await res.json().catch(() => ({}));
            if (!res.ok) return window.toast(Object.values(data.errors || {}).flat()[0] || data.message || __('تعذر الحفظ'), 'error');
            renderVideo(data.video || null);
            window.toast(data.video ? __('حُفظ الفيديو') : __('حُذف الفيديو'), 'success');
        }
        function videoPick(input) {
            const file = input.files[0]; input.value = '';
            if (!file) return;
            const fd = new FormData(); fd.append('video', file); if (document.getElementById('videoBox').querySelector('video')) fd.append('replace', '1');
            // صورة الغلاف اختيارية: تُختار قبل الفيديو
            const poster = document.getElementById('videoPoster');
            if (poster?.files[0]) fd.append('poster', poster.files[0]);
            videoCall('POST', fd);
        }
        function videoRemove() { if (confirm(__('حذف فيديو الصنف؟'))) videoCall('DELETE'); }
        // «غير متاح حاليًا» (TAS-3409): موعد العودة يظهر مع الخيار
        function syncBack() { const c = document.querySelector('#dlg-product [data-unavailable]'), b = document.querySelector('#dlg-product [data-back-at]'); if (c && b) b.hidden = !c.checked; }
        document.addEventListener('change', e => { if (e.target.matches?.('[data-unavailable]')) syncBack(); });
        function openProduct(values, action = null) {
            if (!action && !values.type) values = {...values, type: @js($defaultType)};
            openForm('dlg-product', values, action);
            galleryUrl = action ? (values.gallery_url || null) : null; renderGallery(action ? values.gallery : []);
            videoUrl = action ? (values.video_url || null) : null; renderVideo(action ? values.video : null);
            const ofl = document.getElementById('p-order-form'); if (ofl) { ofl.classList.toggle('hidden', !(action && values.order_form_url)); ofl.href = values.order_form_url || '#'; const c = ofl.querySelector('[data-order-form-count]'); c.textContent = values.order_form_count || ''; c.classList.toggle('hidden', !values.order_form_count); }
            const f = pf();
            f.has_units[1].checked = !!values.has_units; f.branch_pricing[1].checked = !!values.branch_pricing;
            document.getElementById('unitRows').innerHTML = ''; unitN = 0; bpValues = {};
            (values.units || []).forEach(u => addUnitRow(u));
            for (const [b, prices] of Object.entries(values.branch_prices || {})) for (const [k, v] of Object.entries(prices)) bpValues[`branch_prices[${b}][${k}]`] = v;
            document.getElementById('bpBody').innerHTML = '';
            syncUnits(); syncWarranty(f); syncBack();
            // الصنف الأب: الباركود والوحدات والنوع على المتغيرات
            f.querySelectorAll('[data-new-only]').forEach(el => el.hidden = !!action);
            syncOpening(f);
            f.dataset.productId = action ? (action.match(/products\/(\d+)/) || [])[1] || '' : '';
            document.getElementById('bundleRows').innerHTML = ''; bN = 0;
            (values.bundle_rows || []).forEach(r => addBundleRow(r));
            document.getElementById('relRows').innerHTML = ''; relN = 0;
            if (values.relations) (Array.isArray(values.relations) ? values.relations : Object.values(values.relations)).forEach(r => addRelRow(r)); // بعد خطأ تحقق
            else if (action && values.relations_url) fetch(values.relations_url, {headers: {Accept: 'application/json'}}).then(r => r.ok ? r.json() : []).then(rows => rows.forEach(r => addRelRow(r))).catch(() => {});
            if (document.getElementById('specRows')) { document.getElementById('specRows').innerHTML = ''; (values.spec_rows || []).forEach(r => addSpecRow(r)); syncSpecs(); }
            // قسم الإيجار (TAS-3019): وحدات المدة الخاصة، والمعدة لا تكون ملحقًا لنفسها
            if (document.getElementById('prRates')) {
                document.getElementById('prRates').innerHTML = ''; Object.values(values.rental_custom_rates || {}).forEach(r => prAddRate(r));
                document.querySelectorAll('[data-rental-acc] [data-ri]').forEach(c => c.hidden = String(values.rental_item_id || '') === c.dataset.ri);
            }
            syncBundle(f);
            f.querySelectorAll('[data-simple-only]').forEach(el => el.hidden = !!values.has_variants);
            f.querySelector('[data-type-cards]').hidden = !!values.has_variants;
            f.querySelector('[data-units]').closest('fieldset').hidden = !!values.has_variants;
            f.querySelector('[data-branch]').closest('fieldset').hidden = !!values.has_variants;
            if (window.renderSizes) renderSizes(values, action);
        }
        // جدول المواصفات (TAS-2887): الأسماء تُعاد ترقيمها بعد كل سحب أو حذف فيصل الترتيب كما يظهر
        const SPEC_TPL = @json(collect(\App\Models\Product::SPEC_TEMPLATES)->map(fn ($t) => $t[1]));
        function syncSpecs() {
            const rows = [...document.querySelectorAll('#specRows > [data-spec]')];
            rows.forEach((row, i) => row.querySelectorAll('[data-k]').forEach(el => el.name = `specs[${i}][${el.dataset.k}]`));
            document.querySelector('[data-spec-empty]').hidden = rows.length > 0;
        }
        function prAddRate(r = {}) {
            const box = document.getElementById('prRates'), i = window.prN = (window.prN || 0) + 1, esc = (v) => String(v ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
            const days = r.hours && r.hours % 24 === 0, count = r.count ?? (r.hours ? (days ? r.hours / 24 : r.hours) : '');
            box.insertAdjacentHTML('beforeend', `<div class="grid grid-cols-2 items-center gap-2 sm:grid-cols-[1fr_1fr_5rem_6rem_7rem_auto]">
                ${r.key ? `<input type="hidden" name="rental_custom_rates[${i}][key]" value="${esc(r.key)}">` : ''}
                <input name="rental_custom_rates[${i}][name]" class="input" maxlength="40" value="${esc(r.name)}" placeholder="${__('الاسم: نصف يوم')}" aria-label="${__('اسم الوحدة')}">
                <input name="rental_custom_rates[${i}][name_en]" class="input" dir="ltr" maxlength="40" value="${esc(r.name_en)}" placeholder="Half day" aria-label="${__('الاسم بالإنجليزية')}">
                <input name="rental_custom_rates[${i}][count]" type="number" min="1" class="input tabular-nums" dir="ltr" value="${esc(count)}" aria-label="${__('المدة')}">
                <select name="rental_custom_rates[${i}][per]" class="input" aria-label="${__('وحدة المدة')}"><option value="hour">${__('ساعات')}</option><option value="day" ${days || r.per === 'day' ? 'selected' : ''}>${__('أيام')}</option></select>
                <input name="rental_custom_rates[${i}][price]" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr" value="${esc(r.price)}" placeholder="${__('السعر')}" aria-label="${__('السعر')}">
                <button type="button" class="btn btn-ghost !px-2" onclick="this.parentElement.remove()" aria-label="${__('حذف')}">✕</button></div>`);
        }
        function addSpecRow(r = {}, focus = false) {
            const row = document.createElement('div');
            row.dataset.spec = '';
            row.className = 'grid grid-cols-[1.5rem_1fr_1.5rem] items-start gap-2 bg-white px-2 py-2 dark:bg-slate-900';
            const inp = (k, ph, ltr) => `<input data-k="${k}" value="${escA(r[k] ?? '')}" maxlength="${k.startsWith('label') ? 60 : 200}" class="input !py-1.5 text-sm" placeholder="${ph}" aria-label="${ph}" ${ltr ? 'dir="ltr"' : 'dir="auto"'}>`;
            row.innerHTML = `<button type="button" class="mt-1.5 cursor-grab touch-none select-none text-center text-slate-400 hover:text-slate-700 dark:hover:text-slate-200" data-drag title="${__('اسحب لتغيير الترتيب، أو استعمل الأسهم')}" aria-label="${__('تغيير الترتيب')}">⋮⋮</button>`
                + `<div class="grid grid-cols-2 gap-2 sm:grid-cols-4">${inp('label', __('الاسم'))}${inp('value', __('القيمة'))}${inp('label_en', 'Name', true)}${inp('value_en', 'Value', true)}</div>`
                + `<button type="button" class="mt-1.5 text-slate-400 hover:text-rose-600" onclick="this.closest('[data-spec]').remove(); syncSpecs()" aria-label="${__('حذف')}">✕</button>`;
            document.getElementById('specRows').append(row);
            syncSpecs();
            if (focus) row.querySelector('input').focus();
            return row;
        }
        addEventListener('DOMContentLoaded', () => {
            const box = document.getElementById('specRows');
            if (!box) return;
            document.querySelector('[data-spec-tpl]').addEventListener('change', (e) => {
                const have = [...box.querySelectorAll('[data-k=label]')].map(i => i.value.trim());
                (SPEC_TPL[e.target.value] || []).filter(([ar]) => !have.includes(ar)).forEach(([ar, en]) => addSpecRow({label: ar, label_en: en}));
                e.target.value = '';
                box.querySelector('[data-spec]:last-child')?.scrollIntoView({block: 'nearest'});
            });
            // السحب بالمؤشر (فأرة أو لمس)، والأسهم أعلى/أسفل من لوحة المفاتيح
            box.addEventListener('pointerdown', (e) => {
                const handle = e.target.closest('[data-drag]');
                if (!handle) return;
                const row = handle.closest('[data-spec]');
                e.preventDefault(); handle.setPointerCapture(e.pointerId); row.classList.add('opacity-60', 'relative', 'z-10', 'shadow-lg');
                const move = (ev) => {
                    const over = document.elementFromPoint(ev.clientX, ev.clientY)?.closest('#specRows > [data-spec]');
                    if (!over || over === row) return;
                    const r = over.getBoundingClientRect();
                    box.insertBefore(row, ev.clientY > r.top + r.height / 2 ? over.nextSibling : over);
                };
                const up = () => { handle.removeEventListener('pointermove', move); row.classList.remove('opacity-60', 'relative', 'z-10', 'shadow-lg'); syncSpecs(); };
                handle.addEventListener('pointermove', move);
                handle.addEventListener('pointerup', up, {once: true}); handle.addEventListener('pointercancel', up, {once: true});
            });
            box.addEventListener('keydown', (e) => {
                const handle = e.target.closest('[data-drag]');
                if (!handle || !['ArrowUp', 'ArrowDown'].includes(e.key)) return;
                e.preventDefault();
                const row = handle.closest('[data-spec]'), sib = e.key === 'ArrowUp' ? row.previousElementSibling : row.nextElementSibling;
                if (sib) { e.key === 'ArrowUp' ? box.insertBefore(row, sib) : box.insertBefore(sib, row); syncSpecs(); handle.focus(); }
            });
        });
        // «+ منتج رقمي» من صفحة المنتجات الرقمية
        addEventListener('DOMContentLoaded', () => { if (new URLSearchParams(location.search).get('new') === 'digital') openProduct({type: 'digital', digital_kind: 'codes'}); });
        addEventListener('DOMContentLoaded', () => { pf().unit.addEventListener('input', syncUnits); pf().addEventListener('change', (e) => { if (e.target.name === 'type') syncBundle(pf()); }); });
        // الكمية الافتتاحية للصنف المخزني الجديد فقط (الدفعات والأرقام التسلسلية تُدخل بفاتورة مشتريات)
        function syncOpening(f) {
            const box = f.querySelector('[data-opening]'), on = f.elements._method.value !== 'PUT' && f.type.value === 'stock' && !f.track_batches?.checked && !f.track_serials?.checked && !f.with_variants?.checked;
            box.hidden = !on; box.querySelectorAll('input,select').forEach(el => el.disabled = !on);
        }
        addEventListener('DOMContentLoaded', () => pf().addEventListener('change', (e) => { if (['type', 'track_batches', 'track_serials', 'with_variants'].includes(e.target.name)) syncOpening(pf()); }));
        function syncWarranty(f) {
            const on = +f.warranty_months.value > 0;
            f.querySelectorAll('[data-w]').forEach(el => el.hidden = !on);
            f.querySelector('[data-agent]').hidden = !on || f.warranty_by.value !== 'agent';
        }
    </script>

    @can('stock')
        <dialog id="dlg-image" class="m-auto w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-0 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
            <form method="POST" enctype="multipart/form-data" class="space-y-4 p-6" id="img-form">@csrf
                <div class="flex items-center justify-between"><h3 class="text-lg font-bold">{{ __('صورة') }} <span id="img-name"></span></h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
                <label class="flex aspect-square cursor-pointer items-center justify-center overflow-hidden rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-800">
                    <img id="img-preview" alt="" class="hidden h-full w-full object-contain">
                    <span id="img-empty">{{ __('اضغط لاختيار صورة أو تصويرها') }}<br><span class="text-xs">{{ __('JPG / PNG / WebP — يُصغَّر حجمها تلقائيًا') }}</span></span>
                    <input type="file" name="image" accept="image/*" class="sr-only" required onchange="const f = this.files[0]; if (f) { const p = document.getElementById('img-preview'); p.src = window.URL.createObjectURL(f); p.classList.remove('hidden'); document.getElementById('img-empty').classList.add('hidden'); }">
                </label>
                <div class="flex justify-between gap-2">
                    <button type="submit" form="img-del" id="img-del-btn" class="btn btn-ghost text-rose-600" onclick="return confirm({{ json_encode(__('حذف الصورة؟')) }})">{{ __('حذف الصورة') }}</button>
                    <span class="flex gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button><button class="btn btn-primary">{{ __('حفظ') }}</button></span>
                </div>
            </form>
            <form method="POST" id="img-del">@csrf @method('DELETE')</form>
        </dialog>
        <script>
            function openImage(p) {
                const d = document.getElementById('dlg-image'), f = document.getElementById('img-form'), pv = document.getElementById('img-preview');
                f.reset(); f.action = `{{ url('/products') }}/${p.id}/image`; document.getElementById('img-del').action = f.action;
                document.getElementById('img-name').textContent = p.name;
                pv.src = p.url || ''; pv.classList.toggle('hidden', !p.url); document.getElementById('img-empty').classList.toggle('hidden', !!p.url);
                f.image.required = true; document.getElementById('img-del-btn').classList.toggle('invisible', !p.url);
                d.showModal();
            }
        </script>
    @endcan

    <x-form-dialog id="dlg-category" :label="__('تصنيف')" :action="route('categories.store')" multipart>
        {{-- شكل التصنيف (TAS-2914): صورة أو أيقونة من المكتبة، خيار واحد ظاهر، ومعاينة بالشكل الذي يظهر في نقطة البيع والمتجر --}}
        <div class="sm:col-span-2 flex items-start gap-4">
            <div class="grid size-20 shrink-0 place-items-center overflow-hidden rounded-2xl border border-dashed border-slate-300 bg-slate-50 text-slate-400 dark:border-slate-700 dark:bg-slate-800/60" data-cat-preview>
                <img alt="" class="hidden size-full object-cover"><span class="hidden text-slate-900 dark:text-white" data-cat-icon></span><svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" data-cat-empty><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/></svg>
            </div>
            <div class="min-w-0 flex-1 space-y-2">
                <div class="inline-flex rounded-lg border border-slate-300 p-0.5 text-sm dark:border-slate-700" role="radiogroup" aria-label="{{ __('شكل التصنيف') }}">
                    @foreach (['image' => __('صورة'), 'icon' => __('أيقونة')] as $v => $l)
                        <label class="cursor-pointer rounded-md px-3 py-1 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900"><input type="radio" name="visual" value="{{ $v }}" class="sr-only" data-on-open @checked($v === 'image')>{{ $l }}</label>
                    @endforeach
                </div>
                <div class="space-y-1.5" data-visual="image">
                    <div class="flex min-w-0 items-center gap-2">
                        <label for="c-image" class="btn btn-ghost cursor-pointer !py-1.5 text-sm">{{ __('اختيار صورة') }}</label>
                        <span class="min-w-0 truncate text-xs text-slate-500" data-cat-file></span>
                        <input id="c-image" name="image" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" data-crop="480x480" data-crop-shape="circle" data-crop-clear data-crop-title="{{ __('صورة التصنيف') }}">
                    </div>
                    <p class="text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('تُصغَّر وتُحفظ بصيغة WebP. تظهر في نقطة البيع والمتجر الإلكتروني وقائمة الطعام.'), __('تُصغَّر وتُحفظ بصيغة WebP. تظهر في المتجر الإلكتروني وقائمة الطعام.')) }}</p>
                    <label class="hidden items-center gap-2 text-sm" data-cat-remove><input type="checkbox" name="remove_image" value="1"> {{ __('حذف الصورة الحالية') }}</label>
                </div>
                <p class="hidden text-xs text-slate-500" data-visual="icon">{{ __('اختر أيقونة من المكتبة. تظهر بلون النص في الوضعين الفاتح والداكن، وتحل محل الصورة إن وُجدت.') }}</p>
            </div>
        </div>
        <div class="sm:col-span-2 hidden space-y-2" data-visual="icon">
            <input type="search" class="input" placeholder="{{ __('ابحث عن أيقونة…') }}" aria-label="{{ __('ابحث عن أيقونة') }}" data-icon-search>
            <div class="max-h-60 space-y-3 overflow-y-auto rounded-xl border border-slate-200 p-3 dark:border-slate-800" data-icon-lib>
                {{-- نتائج المكتبة الكبيرة بالاسم (#47) --}}
                <section class="hidden" data-icon-found>
                    <h4 class="mb-1.5 text-xs font-semibold text-slate-500">{{ __('من مكتبة الأيقونات') }}</h4>
                    <div class="flex flex-wrap gap-1.5" data-icon-found-list></div>
                </section>
                @foreach (\App\Support\CategoryIcons::picker() as [$group, $icons])
                    <section data-icon-group>
                        <h4 class="mb-1.5 text-xs font-semibold text-slate-500">{{ $group }}</h4>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($icons as [$k, $n, $svg])
                                <label class="grid size-10 cursor-pointer place-items-center rounded-lg border border-slate-200 hover:border-slate-400 has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900" title="{{ $n }}" data-icon-name="{{ $n }} {{ $k }}"><input type="radio" name="icon" value="{{ $k }}" class="sr-only" aria-label="{{ $n }}">{!! $svg !!}</label>
                            @endforeach
                        </div>
                    </section>
                @endforeach
                <p class="hidden py-4 text-center text-sm text-slate-500" data-icon-none>{{ __('لا توجد أيقونة بهذا الاسم.') }}</p>
            </div>
        </div>
        <div><label class="label" for="c-name">{{ __('الاسم') }}</label><input id="c-name" name="name" class="input" required maxlength="100"></div>
        <div><label class="label" for="c-name-en">{{ __('الاسم بالإنجليزي') }}</label><input id="c-name-en" name="name_en" class="input" dir="ltr" maxlength="100"></div>
        <div><label class="label" for="c-parent">{{ __('التصنيف الأب') }}</label>
            <select id="c-parent" name="parent_id" class="input"><option value="">{{ __('بلا أب (تصنيف رئيسي)') }}</option>@foreach ($categories as $c)<option value="{{ $c->id }}" data-depth="{{ $c->depth }}" title="{{ $c->path_label }}">{{ str_repeat('— ', $c->depth) }}{{ $c->name }}</option>@endforeach</select>
        </div>
        <div><label class="label" for="c-sort">{{ __('الترتيب') }}</label><input id="c-sort" name="sort" type="number" min="0" max="9999" class="input" dir="ltr"><p class="mt-1 text-xs text-slate-500">{{ __('الأصغر يظهر أولًا بين التصنيفات التي لها الأب نفسه') }}</p></div>
    </x-form-dialog>

    @can('stock')
        <dialog id="dlg-cats" class="m-auto w-full max-w-xl rounded-2xl border border-slate-200 bg-white p-0 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="cats-title">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                <h3 id="cats-title" class="text-lg font-bold">{{ __('التصنيفات') }}</h3>
                <div class="flex items-center gap-2">
                    {{-- التصنيفات الجاهزة التي لم يُضف إليها شيء (TAS-3771): تُحذف معًا، والمتجر لا يعرضها أصلًا --}}
                    @if ($unusedCategories)<form method="POST" action="{{ route('categories.destroy-unused') }}" onsubmit="return confirm(@js(__('حذف :n من التصنيفات غير المستخدمة (بلا أصناف ولا تصنيفات فرعية مستخدمة)؟', ['n' => count($unusedCategories)])))">@csrf @method('DELETE')<button class="btn btn-ghost text-rose-600" data-delete-unused>{{ __('حذف غير المستخدمة (:n)', ['n' => count($unusedCategories)]) }}</button></form>@endif
                    <button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-cats').close(); openCategory({sort: {{ (int) $categories->max('sort') + 1 }}})">+ {{ __('تصنيف') }}</button><button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            </div>
            <ul class="max-h-[65vh] overflow-y-auto py-1" role="tree">
                @forelse ($categories as $c)
                    <li class="flex items-center gap-3 py-2 pe-5 hover:bg-slate-50 dark:hover:bg-slate-800/50" role="treeitem" aria-level="{{ $c->depth + 1 }}" style="padding-inline-start: {{ 1.25 + min($c->depth, 8) * 1.25 }}rem">
                        @if ($c->depth)<span class="shrink-0 text-slate-300 dark:text-slate-600" aria-hidden="true">└</span>@endif
                        <span class="grid size-9 shrink-0 place-items-center overflow-hidden rounded-lg bg-slate-100 text-xs font-bold text-slate-500 dark:bg-slate-800 dark:text-slate-300"><x-cat-visual :category="$c" /></span>
                        <div class="min-w-0 flex-1"><div class="truncate font-semibold">{{ $c->name }}</div><div class="truncate text-xs text-slate-500">@if ($c->name_en)<span dir="ltr">{{ $c->name_en }}</span> · @endif{{ __(':n صنف', ['n' => $c->products_count]) }}@if ($c->child_count) · {{ __(':n فرعي', ['n' => $c->child_count]) }}@endif</div></div>
                        <button type="button" class="shrink-0 text-sm underline-offset-4 hover:underline" onclick='document.getElementById("dlg-cats").close(); openCategory({parent_id: {{ $c->id }}, sort: 1})' title="{{ __('إضافة تصنيف فرعي تحت «:name»', ['name' => $c->name]) }}">{{ __('+ فرعي') }}</button>
                        <button type="button" class="shrink-0 text-sm underline-offset-4 hover:underline" onclick='document.getElementById("dlg-cats").close(); openCategory({{ json_encode($c->only('id', 'name', 'name_en', 'sort', 'parent_id', 'icon') + ['image' => $c->imageUrl()]) }}, @json(route("categories.update", $c)))'>{{ __('تعديل') }}</button>
                        @unless ($c->products_count || $c->child_count)
                            <form method="POST" action="{{ route('categories.destroy', $c) }}" onsubmit="return confirm(@js(__('حذف التصنيف «:name»؟', ['name' => $c->name])))">@csrf @method('DELETE')<button class="text-sm text-rose-600 underline-offset-4 hover:underline">{{ __('حذف') }}</button></form>
                        @endunless
                    </li>
                @empty
                    <li class="px-5 py-8 text-center text-sm text-slate-500">{{ __('لا توجد تصنيفات بعد.') }}</li>
                @endforelse
            </ul>
        </dialog>
        <script>
            // نافذة التصنيف: الصورة الحالية ومعاينة المختارة، والتصنيف نفسه وفروعه معطّلة في قائمة الأب (لا حلقة)
            function openCategory(values, action = null) {
                const dlg = document.getElementById('dlg-category'), sel = dlg.querySelector('[name=parent_id]');
                [...sel.options].forEach(o => o.disabled = false);
                if (values.id) {
                    const opts = [...sel.options], i = opts.findIndex(o => o.value == values.id), d = +opts[i].dataset.depth;
                    for (let j = i; j < opts.length && (j === i || +opts[j].dataset.depth > d); j++) opts[j].disabled = true;
                }
                const { image, id, ...rest } = values;
                openForm('dlg-category', {...rest, visual: rest.icon ? 'icon' : 'image', icon: rest.icon || ''}, action);
                dlg.querySelector('[data-cat-file]').textContent = ''; dlg.querySelector('[data-icon-search]').value = ''; filterIcons('');
                if (rest.icon && !dlg.querySelector(`[data-icon-group] input[name=icon][value="${rest.icon}"]`)) findLibIcons(rest.icon, rest.icon); else findLibIcons('');
                dlg.dataset.saved = image || '';
                const rm = dlg.querySelector('[data-cat-remove]');
                rm.classList.toggle('hidden', !image); rm.classList.toggle('flex', !!image);
                catVisual();
            }
            // المعاينة بالأولوية نفسها في العرض: الصورة (المختارة أو المحفوظة) في وضع الصورة، والأيقونة في وضع الأيقونة
            function catVisual() {
                const dlg = document.getElementById('dlg-category'), f = dlg.querySelector('form'), mode = f.elements.visual.value || 'image';
                dlg.querySelectorAll('[data-visual]').forEach(el => el.classList.toggle('hidden', el.dataset.visual !== mode));
                const box = dlg.querySelector('[data-cat-preview]'), img = box.querySelector('img'), ic = box.querySelector('[data-cat-icon]');
                const file = f.elements.image.files[0], src = mode === 'image' ? (file ? URL.createObjectURL(file) : (f.elements.remove_image.checked ? '' : dlg.dataset.saved)) : '';
                const picked = mode === 'icon' ? f.querySelector('[name=icon]:checked')?.parentElement.querySelector('svg') : null;
                img.classList.toggle('hidden', !src); if (src) img.src = src; else img.removeAttribute('src');
                ic.innerHTML = picked ? picked.outerHTML.replace('size-5', 'size-10') : ''; ic.classList.toggle('hidden', !picked);
                box.querySelector('[data-cat-empty]').classList.toggle('hidden', !!(src || picked));
            }
            function filterIcons(q) {
                const lib = document.querySelector('#dlg-category [data-icon-lib]'); q = q.trim().toLowerCase(); let any = false;
                lib.querySelectorAll('[data-icon-group]').forEach(g => {
                    let n = 0; g.querySelectorAll('[data-icon-name]').forEach(l => { const on = !q || l.dataset.iconName.toLowerCase().includes(q); l.classList.toggle('hidden', !on); n += on; });
                    g.classList.toggle('hidden', !n); any ||= n > 0;
                });
                lib.querySelector('[data-icon-none]').classList.toggle('hidden', any || !lib.querySelector('[data-icon-found]').classList.contains('hidden'));
            }
            // البحث في مكتبة الأيقونات الكبيرة بالاسم العربي أو الإنجليزي (#47)، والمفتاح المحفوظ يُعرض مختارًا
            let iconSeq = 0;
            async function findLibIcons(q, keep = null) {
                const lib = document.querySelector('#dlg-category [data-icon-lib]'), box = lib.querySelector('[data-icon-found]'), list = lib.querySelector('[data-icon-found-list]'), n = ++iconSeq;
                q = q.trim();
                if (q.length < 2) { list.replaceChildren(); box.classList.add('hidden'); filterIcons(lib.closest('dialog').querySelector('[data-icon-search]').value); return []; }
                const icons = await fetch(`{{ route('icons.search', [], false) }}?for=category&q=${encodeURIComponent(q)}`, {headers: {Accept: 'application/json'}}).then(r => r.ok ? r.json() : {icons: []}).then(j => j.icons || []).catch(() => []);
                if (n !== iconSeq) return [];
                const tpl = lib.querySelector('[data-icon-group] label');
                const own = new Set([...lib.querySelectorAll('[data-icon-group] input[name=icon]')].map(i => i.value));
                list.replaceChildren(...icons.filter(i => !own.has(i.key)).map(i => {
                    const l = document.createElement('label'); l.className = tpl.className; l.title = i.name; l.dataset.iconName = i.name + ' ' + i.key;
                    const r = document.createElement('input'); r.type = 'radio'; r.name = 'icon'; r.value = i.key; r.className = 'sr-only'; r.setAttribute('aria-label', i.name); r.checked = i.key === keep;
                    l.append(r); l.insertAdjacentHTML('beforeend', i.svg.replace('size-6', 'size-5')); return l;
                }));
                box.classList.toggle('hidden', !list.children.length);
                filterIcons(lib.closest('dialog').querySelector('[data-icon-search]').value);
                catVisual();
                return icons;
            }
            (() => {
                const dlg = document.getElementById('dlg-category');
                let t = null;
                dlg.querySelector('[data-icon-search]').addEventListener('input', e => { filterIcons(e.target.value); clearTimeout(t); t = setTimeout(() => findLibIcons(e.target.value, dlg.querySelector('[name=icon]:checked')?.value), 250); });
                // الأيقونة تأتي حسب اسم التصنيف ما دام لم تُختر أيقونة
                dlg.querySelector('#c-name').addEventListener('change', async e => {
                    const f = dlg.querySelector('form'), q = e.target.value.trim();
                    if (f.elements.visual.value !== 'icon' || f.querySelector('[name=icon]:checked') || q.length < 2) return;
                    dlg.querySelector('[data-icon-search]').value = q;
                    const [best] = await findLibIcons(q);
                    const r = best && f.querySelector(`[name=icon][value="${best.key}"]`);
                    if (r) { r.checked = true; catVisual(); }
                });
                dlg.querySelector('[data-icon-search]').addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
                dlg.addEventListener('change', e => {
                    if (e.target.id === 'c-image') { const f = e.target.files[0]; dlg.querySelector('[data-cat-file]').textContent = f ? f.name : ''; }
                    if (['visual', 'icon', 'image', 'remove_image'].includes(e.target.name)) catVisual();
                });
            })();
        </script>
    @endcan

    @if ($materials) @include('products._material-dialog') @endif
    <x-form-dialog id="dlg-adjust" :label="__('جرد')" :action="'#'">
        <div class="sm:col-span-2 text-sm text-slate-500" id="adjName"></div>
        <input type="hidden" name="location_id">
        <div><label class="label">{{ __('الكمية الفعلية') }}</label><input name="counted" type="number" step="any" min="0" class="input text-lg" required dir="ltr"></div>
        <div><label class="label">{{ __('حد إعادة الطلب') }}</label><input name="reorder_level" type="number" step="any" min="0" class="input" dir="ltr"></div>
        <p class="sm:col-span-2 text-xs text-slate-500">{{ __('يُسجَّل الفرق عن الرصيد الحالي حركةَ «تسوية جرد» باسمك.') }}</p>
    </x-form-dialog>
    <x-form-dialog id="dlg-recipe" :label="__('وصفة')" :action="'#'" wide>
        <div class="sm:col-span-2 text-sm"><span class="font-semibold" id="recipeName"></span><p class="mt-1 text-xs text-slate-500" id="recipeHint">{{ __('مكونات وحدة واحدة من الصنف. أمر الإنتاج يخصمها من المخزون ويحسب تكلفة الصنف منها. احذف كل المكونات ليعود صنفًا عاديًا.') }}</p></div>
        <p class="sm:col-span-2 hidden rounded-xl border border-slate-200 p-3 text-sm text-slate-600 dark:border-slate-700 dark:text-slate-300" id="recipeNone">{{ __('لا خامات بعد. أضف الخامة صنفًا مخزنيًا وألغِ «يُباع»، فتظهر هنا مكوّنًا للوصفة.') }}</p>
        <div class="sm:col-span-2 space-y-2" id="recipeRows"></div>
        <div class="sm:col-span-2 flex items-center justify-between">
            <button type="button" class="btn btn-ghost" onclick="addRecipeRow()">+ {{ __('مكوّن') }}</button>
            <span class="text-sm text-slate-500">{{ __('تكلفة الوحدة التقديرية:') }} <b class="tabular-nums" id="recipeCost">0.00</b></span>
        </div>
    </x-form-dialog>
    <script>
        // أصناف المخزون للمكونات: تُطلب مرة واحدة عند أول فتح لنافذة الطقم أو الوصفة (لا تُضمَّن في الصفحة)
        let rProducts = [], rLoading = null;
        function rLoad() { return rLoading ||= fetch(@js(route('products.stock-options')), { headers: { Accept: 'application/json' } }).then(r => r.ok ? r.json() : []).then(d => rProducts = d).catch(() => { rLoading = null; return rProducts; }); }
        // الوصفة من الخامات فقط (الأصناف غير المعروضة للبيع)، والطقم من أصناف البيع وغيرها
        let rN = 0, rSelf = null, rBundle = false;
        async function addRecipeRow(row = {}) {
            await rLoad();
            const i = rN++, el = document.createElement('div');
            el.className = 'flex gap-2';
            el.innerHTML = `<select name="components[${i}][component_id]" class="input min-w-0 flex-1" onchange="rUnits(this); recipeCost()" data-picker="product" data-picker-add="0"><option value="">${rBundle ? __('اختر صنفًا') : __('اختر الخامة')}</option>${rProducts.filter(p => p.id !== rSelf && (rBundle || !p.sellable || p.id == row.component_id)).map(p => `<option value="${p.id}" ${p.id === row.component_id ? 'selected' : ''}>${p.name.replace(/</g, '&lt;')}</option>`).join('')}</select>`
                + `<input name="components[${i}][quantity]" type="number" min="0" step="any" value="${row.quantity ?? 1}" class="input w-24" dir="ltr" oninput="recipeCost()" aria-label="${__('الكمية')}">`
                + rUnitSelect(i, row, 'recipeCost()') // السطر الجديد بلا خامة مختارة حتى يختارها التاجر
                + `<button type="button" class="w-6 text-slate-400 hover:text-rose-600" onclick="this.parentElement.remove(); recipeCost()" aria-label="${__('حذف')}">✕</button>`;
            document.getElementById('recipeRows').append(el);
            window.picker?.enhance(el.querySelector('select'));
            recipeCost();
        }
        // وحدة المكوّن في الوصفة (TAS-4024): وحدة مخزونه ووحداته (كرتون، كيكة كاملة) والتحويل القياسي (جرام من الكيلو)، والخادم يحوّلها بمعاملها
        const rEsc = v => String(v ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'})[c]);
        function rUnitOptions(id, cur) {
            const p = rProducts.find(p => p.id == id), list = p?.units?.length ? p.units : [[p?.unit ?? '', 1, p?.unit ?? '']];
            return list.map(([n, f, l]) => `<option value="${rEsc(n)}" data-f="${f}" ${n === cur ? 'selected' : ''}>${rEsc(l)}</option>`).join('');
        }
        function rUnitSelect(i, row, onchange) { return `<select name="components[${i}][unit]" class="input w-28 shrink-0" onchange="${onchange}" aria-label="${__('الوحدة')}" data-unit>${rUnitOptions(row.component_id, row.unit)}</select>`; }
        function rUnits(sel) { const u = sel.closest('div:has(> [data-unit])')?.querySelector('[data-unit]'); if (u) u.innerHTML = rUnitOptions(sel.value); }
        function rRowCost(r) {
            const p = rProducts.find(p => p.id == r.querySelector('select').value), u = r.querySelector('[data-unit]');
            return (p ? +p.cost : 0) * (+r.querySelector('input[type=number]').value || 0) * (+u?.selectedOptions[0]?.dataset.f || 1);
        }
        let rYield = 1, rPortion = '';
        function recipeCost() {
            let t = 0;
            document.querySelectorAll('#recipeRows > div').forEach(r => { t += rRowCost(r); });
            // المُحضَّر المقسَّم: تكلفة الوصفة الكاملة وتكلفة الحصة منها
            document.getElementById('recipeCost').textContent = t.toFixed(2) + (rYield > 1 ? ` · ${__('الحصة')} (${rPortion}): ${(t / rYield).toFixed(2)}` : '');
        }
        function openRecipe(r) {
            rSelf = r.id; rBundle = !!r.bundle; rYield = +r.yield || 1; rPortion = r.portion || '';
            openForm('dlg-recipe', {}, r.url);
            document.getElementById('recipeName').textContent = r.name;
            document.querySelector('#dlg-recipe [data-title]').textContent = r.bundle ? __('مكونات الطقم') : __('وصفة التصنيع');
            document.getElementById('recipeHint').textContent = r.bundle
                ? __('مكونات طقم واحد. البيع يخصمها من مخزون موقع البيع، والمرتجع يعيدها، والمتاح = أقل عدد من الأطقم تكفيه المكونات. تكلفة الطقم = مجموع تكلفة مكوناته.')
                : (rYield > 1 ? __('مكونات 1 :whole، وهي :n :portion. تكلفة الحصة = تكلفة الوصفة ÷ :n، وأمر الإنتاج يخصم المكونات ويضيف الحصص.').replace(':whole', r.per).replaceAll(':n', rYield).replace(':portion', rPortion)
                : __('مكونات وحدة واحدة من الصنف. أمر الإنتاج يخصمها من المخزون ويحسب تكلفة الصنف منها. احذف كل المكونات ليعود صنفًا عاديًا.'));
            document.getElementById('recipeRows').innerHTML = '';
            (r.rows.length ? r.rows : [{}]).forEach(addRecipeRow);
            rLoad().then(() => { const none = !rBundle && !rProducts.some(p => !p.sellable && p.id !== rSelf); document.getElementById('recipeNone').classList.toggle('hidden', !none); });
        }
    </script>
    @if ($canStock)
    {{-- قنوات عرض صنف واحد، والتعديل الجماعي على المحدد (TAS-3752) --}}
    <x-form-dialog id="dlg-channels" :label="__('قنوات العرض')" :title="__('قنوات العرض')" :action="'#'" :submit="__('حفظ القنوات')">
        <div class="sm:col-span-2 text-sm font-semibold" id="chName"></div>
        <p class="sm:col-span-2 -mt-2 text-xs text-slate-500">{{ __('اختر أين يظهر الصنف للبيع. الصنف الموقوف لا يظهر في أي قناة.') }}</p>
        <div class="sm:col-span-2 space-y-2">
            @foreach ($channels as $key => [$cLabel, $cHint])
                <label class="fd-check"><input type="checkbox" name="channels[]" value="{{ $key }}"><span><span class="block font-medium">{{ __($cLabel) }}</span><span class="text-xs text-slate-500">{{ __($cHint) }}</span></span></label>
            @endforeach
        </div>
    </x-form-dialog>
    <x-form-dialog id="dlg-bulk" :label="__('تعديل جماعي')" :title="__('تعديل جماعي')" :action="route('products.bulk')" :submit="__('تطبيق')">
        <p class="sm:col-span-2 text-sm font-semibold" data-bulk-summary></p>
        <div class="sm:col-span-2"><label class="label" for="bulkAction">{{ __('الإجراء') }}</label>
            <select id="bulkAction" name="action" class="input" required data-on-open>
                <option value="activate">{{ __('تفعيل') }}</option><option value="deactivate">{{ __('إيقاف') }}</option>
                <option value="channels">{{ __('قنوات العرض') }}</option><option value="category">{{ __('التصنيف') }}</option><option value="price">{{ __('السعر') }}</option><option value="preorder">{{ __('شراء مسبق') }}</option>
                @can('stock-count')<option value="stock">{{ __('المخزون') }}</option>@endcan
            </select></div>
        @can('stock-count')
            {{-- المخزون جماعيًا (TAS-3771): بحركة تسوية لكل صنف كالجرد الفردي --}}
            <div data-when="action=stock"><label class="label" for="bulkStockLoc">{{ __('الموقع') }}</label>
                <select id="bulkStockLoc" name="stock_location_id" class="input">@foreach ($locations as $l)<option value="{{ $l->id }}">{{ $l->branch->name }} · {{ $l->name }}</option>@endforeach</select></div>
            <div data-when="action=stock"><label class="label" for="bulkStockMode">{{ __('طريقة التعديل') }}</label>
                <select id="bulkStockMode" name="stock_mode" class="input"><option value="set">{{ __('رصيد واحد للكل') }}</option><option value="add">{{ __('إضافة أو خصم كمية') }}</option><option value="zero">{{ __('تصفير الرصيد') }}</option></select></div>
            <div data-when="action=stock"><label class="label" for="bulkStock">{{ __('الكمية') }}</label><input id="bulkStock" name="stock_value" type="number" step="0.001" class="input" dir="ltr" placeholder="0"></div>
            <p class="sm:col-span-2 text-xs text-slate-500" data-when="action=stock">{{ __('يُسجَّل الفرق حركة تسوية لكل صنف كما في الجرد. «إضافة» بقيمة سالبة تخصم ولا تنزل بالرصيد عن صفر، و«تصفير» لا يحتاج إلى كمية. الخدمات والأصناف ذات المتغيرات لا تتغير.') }}</p>
        @endcan
        {{-- الشراء المسبق جماعيًا (TAS-3778) --}}
        <div data-when="action=preorder"><label class="label" for="bulkPre">{{ __('الشراء المسبق') }}</label>
            <select id="bulkPre" name="preorder" class="input"><option value="1">{{ __('تشغيل') }}</option><option value="0">{{ __('إيقاف') }}</option></select></div>
        <div data-when="action=preorder"><label class="label" for="bulkPreEta">{{ __('الوصول المتوقع') }}</label><input id="bulkPreEta" name="preorder_eta" type="date" class="input" dir="ltr"></div>
        <div data-when="action=preorder"><label class="label" for="bulkPrePay">{{ __('الدفع') }}</label>
            <select id="bulkPrePay" name="preorder_pay" class="input">@foreach (\App\Services\Preorders::PAY as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div data-when="action=preorder"><label class="label" for="bulkPreDep">{{ __('نسبة العربون') }} (%)</label><input id="bulkPreDep" name="preorder_deposit" type="number" min="1" max="99" step="1" class="input" dir="ltr" placeholder="30"></div>
        <p class="sm:col-span-2 text-xs text-slate-500" data-when="action=preorder">{{ __('يظهر الصنف في المتجر بزر «اطلب مسبقًا» ولا يحتاج إلى رصيد. الموعد والعربون يُطبَّقان عند التشغيل فقط، وأقصى كمية تبقى لكل صنف كما هي.') }}</p>
        <div class="sm:col-span-2 space-y-2" data-when="action=channels">
            @foreach ($channels as $key => [$cLabel, $cHint])
                <label class="fd-check"><input type="checkbox" name="channels[]" value="{{ $key }}" checked><span><span class="block font-medium">{{ __($cLabel) }}</span><span class="text-xs text-slate-500">{{ __($cHint) }}</span></span></label>
            @endforeach
            <p class="text-xs text-slate-500">{{ __('القنوات المحددة يظهر فيها الصنف، وغير المحددة يُخفى منها.') }}</p>
        </div>
        <div data-when="action=category"><label class="label" for="bulkCat">{{ __('التصنيف') }}</label>
            <select id="bulkCat" name="category_id" class="input" required>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ str_repeat('— ', $c->depth) }}{{ $c->name }}</option>@endforeach</select></div>
        <div data-when="action=category"><label class="label" for="bulkCatMode">{{ __('الطريقة') }}</label>
            <select id="bulkCatMode" name="category_mode" class="input"><option value="primary">{{ __('تصنيف أساسي بدل الحالي') }}</option><option value="add">{{ __('تصنيف إضافي مع الحالي') }}</option></select></div>
        <div data-when="action=price"><label class="label" for="bulkPriceMode">{{ __('طريقة التعديل') }}</label>
            <select id="bulkPriceMode" name="price_mode" class="input"><option value="percent">{{ __('نسبة مئوية') }}</option><option value="amount">{{ __('مبلغ ثابت') }}</option><option value="set">{{ __('سعر واحد للكل') }}</option></select></div>
        <div data-when="action=price"><label class="label" for="bulkPrice">{{ __('القيمة') }}</label><input id="bulkPrice" name="price_value" type="number" step="0.01" class="input" dir="ltr" required></div>
        <p class="sm:col-span-2 text-xs text-slate-500" data-when="action=price">{{ __('القيمة الموجبة زيادة والسالبة خصم (مثل 10 أو −5). يُطبَّق على السعر الأساسي للصنف ومتغيراته، ولا ينزل السعر عن صفر.') }}</p>
    </x-form-dialog>
    <script>
        // التحديد يبقى مع البحث والفلترة الفورية (الصفوف تُستبدل)، ويُرسل بأرقام الأصناف العامة
        const bulkSel = new Set();
        const bulkSync = () => {
            const boxes = [...document.querySelectorAll('[data-pick]')];
            boxes.forEach(b => b.checked = bulkSel.has(b.value));
            const all = document.querySelector('[data-pick-all]');
            if (all) { all.checked = boxes.length > 0 && boxes.every(b => b.checked); all.indeterminate = !all.checked && boxes.some(b => b.checked); }
            const bar = document.getElementById('bulkBar');
            bar.hidden = bulkSel.size === 0;
            bar.querySelector('[data-bulk-n]').textContent = __(':n صنف محدد').replace(':n', bulkSel.size);
        };
        document.addEventListener('change', (e) => {
            if (e.target.matches('[data-pick]')) { e.target.checked ? bulkSel.add(e.target.value) : bulkSel.delete(e.target.value); bulkSync(); }
            if (e.target.matches('[data-pick-all]')) { document.querySelectorAll('[data-pick]').forEach(b => e.target.checked ? bulkSel.add(b.value) : bulkSel.delete(b.value)); bulkSync(); }
        });
        new MutationObserver(bulkSync).observe(document.querySelector('#listRows').closest('table'), { childList: true, subtree: false });
        function bulkPickAll() { document.querySelectorAll('[data-pick]').forEach(b => bulkSel.add(b.value)); bulkSync(); document.getElementById('bulkBar').scrollIntoView({ block: 'nearest' }); }
        function bulkClear() { bulkSel.clear(); bulkSync(); }
        function openBulk(action) {
            if (!bulkSel.size) return window.toast(__('حدد صنفًا واحدًا على الأقل.'), 'warning');
            openForm('dlg-bulk', { action });
            const form = document.querySelector('#dlg-bulk form');
            form.querySelectorAll('[data-bulk-id]').forEach(i => i.remove());
            bulkSel.forEach(id => form.insertAdjacentHTML('beforeend', `<input type="hidden" name="ids[]" value="${String(id).replace(/[^A-Za-z0-9]/g, '')}" data-bulk-id>`));
            form.querySelector('[data-bulk-summary]').textContent = __('يُطبَّق على :n صنف محدد.').replace(':n', bulkSel.size);
        }
        // قائمة «المزيد» داخل جدول يتمرر: تُثبَّت على الشاشة بجانب زرها فلا يقصها إطار الجدول.
        // المساحة المتاحة بين أسفل شريط الفلاتر الثابت وأسفل الشاشة (زر المساعدة العائم يختفي ما دامت القائمة مفتوحة، app.css):
        // تفتح للأسفل إن اتسعت، وإلا للأعلى، وإلا للجهة الأوسع بتمرير داخلي (BUG-5156)
        document.addEventListener('toggle', (e) => {
            const d = e.target;
            if (!d.matches?.('details[data-row-menu]') || !d.open) return;
            const m = d.querySelector('[role=menu]'), r = d.querySelector('summary').getBoundingClientRect();
            m.style.inset = 'auto'; m.style.position = 'fixed'; m.style.maxHeight = ''; m.style.overflowY = '';
            const w = m.offsetWidth, h = m.offsetHeight;
            const left = Math.max(8, Math.min(innerWidth - w - 8, document.dir === 'rtl' ? r.left : r.right - w));
            const bar = d.closest('.list-scroll')?.parentElement?.querySelector('.list-bar')?.getBoundingClientRect();
            const head = document.getElementById('topBar')?.getBoundingClientRect();
            const floor = Math.max(8, head ? head.bottom + 4 : 0), bottom = innerHeight - 8;
            let top = Math.max(floor, bar && bar.height ? bar.bottom + 4 : 0);
            // لا مساحة تكفي في الجهتين تحت الشريط: تعلو القائمة شريط الفلاتر نفسه (الجدول فوقه ما دامت مفتوحة) حتى الشريط العلوي للصفحة
            if (h > bottom - r.bottom - 4 && h > r.top - 4 - top) top = floor;
            const down = bottom - r.bottom - 4, up = r.top - 4 - top;
            const below = h <= down || (h > up && down >= up);
            if (h > (below ? down : up)) { m.style.maxHeight = Math.max(120, below ? down : up) + 'px'; m.style.overflowY = 'auto'; }
            m.style.left = left + 'px';
            m.style.top = (below ? r.bottom + 4 : r.top - 4 - Math.min(h, Math.max(120, up))) + 'px';
        }, true);
        addEventListener('scroll', () => document.querySelectorAll('details[data-row-menu][open]').forEach(d => d.open = false), true);
    </script>
    @endif
</x-layouts.app>
