<x-layouts.admin :title="$library->label()" :subtitle="__('أصناف المكتبة وأسعارها المقترحة (شاملة الضريبة). التعديل هنا لا يغيّر الأصناف التي أضافتها المتاجر من قبل.')">
    <x-slot:actions>
        @if ($library->source === 'openfoodfacts')<form method="POST" action="{{ route('admin.libraries.sync') }}">@csrf<button class="btn btn-ghost">{{ __('تحديث الآن') }}</button></form>@endif
        <button type="button" class="btn btn-ghost" onclick="openLibrary({{ Js::from($library->only('name', 'name_en', 'description', 'is_active', 'kinds')) }}, '{{ route('admin.libraries.update', $library) }}')">{{ __('إعدادات المكتبة') }}</button>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-item', {unit: 'pcs'})">{{ __('إضافة صنف') }}</button>
    </x-slot:actions>

    <div class="card mb-4">@include('admin.partials.library-source', ['lib' => $library->loadMax('items', 'updated_at')])</div>
    <div class="grid gap-4 lg:grid-cols-3">
        <form method="POST" action="{{ route('admin.libraries.import', $library) }}" enctype="multipart/form-data" class="card space-y-3 lg:col-span-1" data-library-import>
            @csrf
            <h2 class="font-bold">{{ __('الاستيراد من ملف') }}</h2>
            <p class="text-sm text-slate-500">{{ __('ملف CSV بترميز UTF-8، صفه الأول عناوين الأعمدة. الصنف الموجود (بالباركود، وإلا بالاسم) يُحدَّث سعره وبياناته.') }}</p>
            <p class="text-xs text-slate-500" dir="ltr">{{ collect($columns)->keys()->join(', ') }}</p>
            <p class="text-xs text-slate-500">{{ __('الحجم مثل «1 لتر» أو «500 g»، والصورة رابط https يُنزَّل ويُحفظ.') }}</p>
            <p class="text-xs text-slate-500">{{ __('الصف الذي لا يتبع قاعدة التسمية (العلامة + المنتج + الحجم بالعربية والإنجليزية) لا يُستورد.') }}</p>
            <input type="file" name="file" accept=".csv,text/csv" class="input" required aria-label="{{ __('الملف') }}">
            @error('file')<p class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
            <button class="btn btn-primary w-full">{{ __('استيراد') }}</button>
        </form>
        <div class="card overflow-hidden p-0 lg:col-span-2">
            <form method="GET" class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-800">
                <input type="search" name="q" value="{{ $q }}" class="input min-w-0 flex-1" placeholder="{{ __('ابحث بالاسم أو الباركود أو التصنيف') }}" aria-label="{{ __('بحث') }}">
                <select name="status" class="input w-auto" aria-label="{{ __('حالة التدقيق') }}" onchange="this.form.submit()">
                    <option value="">{{ __('كل الأصناف') }} ({{ number_format($stats['total']) }})</option>
                    <option value="valid" @selected($status === 'valid')>{{ __('مطابق للقاعدة') }} ({{ number_format($stats['valid']) }})</option>
                    <option value="invalid" @selected($status === 'invalid')>{{ __('يحتاج تصحيحًا') }} ({{ number_format($stats['total'] - $stats['valid']) }})</option>
                    @foreach (\App\Models\ProductLibraryItem::ISSUES as $k => $l)@if ($stats['issues'][$k] ?? 0)<option value="{{ $k }}" @selected($status === $k)>— {{ __($l) }} ({{ number_format($stats['issues'][$k]) }})</option>@endif @endforeach
                </select>
                <span class="text-sm text-slate-500">{{ trans_choice('{0} لا أصناف|{1} صنف واحد|{2} صنفان|[3,10] :count أصناف|[11,*] :count صنفًا', $items->total(), ['count' => number_format($items->total())]) }}</span>
            </form>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('الصنف') }}</th><th>{{ __('الباركود') }}</th><th>{{ __('التصنيف') }}</th><th>{{ __('الحجم') }}</th><th class="text-end">{{ __('السعر المقترح') }}</th><th class="text-end">{{ __('أضافته المتاجر') }}</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($items as $item)
                        <tr data-item="{{ $item->id }}">
                            <td>
                                <div class="flex items-center gap-3">
                                    @if ($item->imageUrl())<img src="{{ $item->imageUrl() }}" alt="" loading="lazy" class="size-10 shrink-0 rounded-md bg-white object-contain">@else<span class="grid size-10 shrink-0 place-items-center rounded-md border border-dashed border-slate-300 text-sm font-bold text-slate-400 dark:border-slate-600" aria-hidden="true">{{ mb_substr($item->name, 0, 1) }}</span>@endif
                                    <div class="min-w-48"><div class="font-medium">{{ $item->name }}</div>@if ($item->name_en && $item->name_en !== $item->name)<div class="text-xs text-slate-500" dir="ltr">{{ $item->name_en }}</div>@endif
                                        @if ($item->issues)<div class="mt-1 flex flex-wrap gap-1" data-issues>@foreach ($item->issues as $k)<span class="badge">{{ __(\App\Models\ProductLibraryItem::ISSUES[$k] ?? $k) }}</span>@endforeach</div>@endif</div>
                                </div>
                            </td>
                            <td class="tabular-nums" dir="ltr">{{ $item->barcode ?? '—' }}</td>
                            <td class="whitespace-nowrap">{{ $item->categoryLabel() ?? '—' }}@if ($item->brandLabel())<div class="text-xs text-slate-500">{{ $item->brandLabel() }}</div>@endif</td>
                            <td class="whitespace-nowrap">{{ $item->sizeLabel() ?? '—' }}</td>
                            <td class="text-end font-bold tabular-nums">@if ($item->price > 0){{ number_format($item->price, 2) }}@else<span class="text-xs font-normal text-slate-500">{{ __('بلا سعر') }}</span>@endif</td>
                            <td class="text-end tabular-nums">{{ number_format($item->adopted) }}</td>
                            <td class="whitespace-nowrap text-end">
                                <button type="button" class="act" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل') }}" onclick="openForm('dlg-item', {{ Js::from($item->only('name', 'name_en', 'brand', 'brand_en', 'barcode', 'category', 'category_en', 'net_amount', 'net_unit', 'pack', 'unit', 'price')) }}, '{{ route('admin.libraries.items.update', [$library, $item]) }}')"><x-icon name="edit" class="size-4" /></button>
                                <form method="POST" action="{{ route('admin.libraries.items.destroy', [$library, $item]) }}" class="inline" onsubmit="return confirm(@js(__('حذف «:name» من المكتبة؟', ['name' => $item->name])))">@csrf @method('DELETE')<button class="act" title="{{ __('حذف') }}" aria-label="{{ __('حذف') }}"><x-icon name="trash" class="size-4" /></button></form>
                            </td>
                        </tr>
                    @empty
                        <x-empty-row :cols="7">{{ $q !== '' ? __('لا توجد نتائج مطابقة') : __('لا أصناف في المكتبة بعد. استوردها من ملف أو أضفها صنفًا صنفًا.') }}</x-empty-row>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 empty:hidden">{{ $items->links() }}</div>
        </div>
    </div>

    <x-form-dialog id="dlg-item" :label="__('صنف في المكتبة')" :action="route('admin.libraries.items.store', $library)" wide multipart>
        <p class="text-sm text-slate-500 sm:col-span-2">{{ __('القاعدة: العلامة + المنتج + النوع أو النكهة + الحجم، مثل «المراعي حليب طازج كامل الدسم 1 لتر» و«Almarai Fresh Full Fat Milk 1L».') }}</p>
        <div><label class="label">{{ __('العلامة التجارية') }}</label><input name="brand" class="input" maxlength="120"></div>
        <div><label class="label">{{ __('العلامة بالإنجليزية') }}</label><input name="brand_en" class="input" dir="ltr" maxlength="120"></div>
        <div><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required maxlength="255"></div>
        <div><label class="label">{{ __('الاسم بالإنجليزية') }}</label><input name="name_en" class="input" dir="ltr" maxlength="255"></div>
        <div><label class="label">{{ __('الباركود') }}</label><input name="barcode" class="input" dir="ltr" inputmode="numeric" maxlength="64" pattern="\d{6,}"></div>
        <div><label class="label">{{ __('السعر المقترح (شامل الضريبة)') }}</label><input name="price" type="number" step="0.01" min="0" class="input" dir="ltr" required></div>
        <div><label class="label">{{ __('التصنيف') }}</label><input name="category" class="input" maxlength="100"></div>
        <div><label class="label">{{ __('التصنيف بالإنجليزية') }}</label><input name="category_en" class="input" dir="ltr" maxlength="100"></div>
        <div class="grid grid-cols-3 gap-2">
            <div><label class="label">{{ __('الحجم') }}</label><input name="net_amount" type="number" step="0.001" min="0" class="input" dir="ltr"></div>
            <div><label class="label">{{ __('وحدة الحجم') }}</label><select name="net_unit" class="input"><option value="">—</option>@foreach (\App\Models\Product::NET_UNITS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
            <div><label class="label">{{ __('عدد العبوات') }}</label><input name="pack" type="number" min="2" max="500" class="input" dir="ltr" placeholder="× 40"></div>
        </div>
        <div><label class="label">{{ __('وحدة البيع') }}</label><select name="unit" class="input" required>@foreach (\App\Models\Product::UNIT_CODES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div class="sm:col-span-2"><label class="label">{{ __('الصورة') }}</label><input type="file" name="image" accept="image/*" class="input"><label class="mt-1 flex items-center gap-2 text-xs text-slate-500"><input type="checkbox" name="remove_image" value="1"> {{ __('حذف الصورة الحالية') }}</label></div>
    </x-form-dialog>
    @include('admin.partials.library-dialog')
</x-layouts.admin>
