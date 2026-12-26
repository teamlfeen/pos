{{-- فلاتر صفحة الأقسام والبحث (TAS-2756): في العمود الجانبي على الشاشات الواسعة، وفي لوحة «تصفية» على الجوال ($fid يميّز النسختين) --}}
@php
    $keep = array_filter(['q' => $q, 'c' => $cat ?: null, 'sort' => request('sort')]);
    $groupCls = 'store-filter border-b border-slate-200 py-4 first:pt-0 last:border-0 dark:border-slate-800';
@endphp
<form method="get" action="{{ \App\Support\StoreDomain::route('store.products', $store->slug) }}" class="store-filters text-sm" data-filter-form="{{ $fid }}" @if (! $mobile) data-auto @endif>
    @foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
    @if ($facets['price'])
        <div class="{{ $groupCls }}" role="group" aria-label="{{ __('السعر') }}" data-filter="price">
            <h3 class="mb-2 font-bold">{{ __('السعر') }} <span class="text-xs font-normal text-slate-500">({{ $cur }})</span></h3>
            <div class="flex items-center gap-2">
                <input type="number" name="min" inputmode="decimal" min="0" step="any" value="{{ $chosen['min'] !== null ? +$chosen['min'] : '' }}" placeholder="{{ +$facets['price']['min'] }}" class="input !py-1.5 tabular-nums" aria-label="{{ __('من') }}">
                <span class="text-slate-400">–</span>
                <input type="number" name="max" inputmode="decimal" min="0" step="any" value="{{ $chosen['max'] !== null ? +$chosen['max'] : '' }}" placeholder="{{ +$facets['price']['max'] }}" class="input !py-1.5 tabular-nums" aria-label="{{ __('إلى') }}">
                @unless ($mobile)<button class="btn btn-ghost !px-3 !py-1.5" aria-label="{{ __('تطبيق السعر') }}">{{ __('تطبيق') }}</button>@endunless
            </div>
        </div>
    @endif
    @if ($facets['rating'])
        {{-- التقييم (TAS-2841): اختيار واحد، 5 نجوم أو «4 فأكثر»… --}}
        <div class="{{ $groupCls }}" role="radiogroup" aria-label="{{ __('التقييم') }}" data-filter="rating">
            <h3 class="mb-2 font-bold">{{ __('التقييم') }}</h3>
            <div class="space-y-1.5">
                @foreach ($facets['rating'] as $n => $count)
                    <label class="flex cursor-pointer items-center gap-2"><input type="radio" name="r" value="{{ $n }}" @checked($chosen['rating'] === $n)>@include('store.stars', ['v' => $n, 'size' => 'h-3.5 w-3.5'])<span class="min-w-0 flex-1">{{ $n === 5 ? __('5 نجوم') : __(':n فأكثر', ['n' => $n]) }}</span><span class="text-xs text-slate-500 tabular-nums">{{ $count }}</span></label>
                @endforeach
                @if ($chosen['rating'])<label class="flex cursor-pointer items-center gap-2 text-slate-500"><input type="radio" name="r" value="">{{ __('كل التقييمات') }}</label>@endif
            </div>
        </div>
    @endif
    @if ($facets['cats'])
        {{-- الأقسام (TAS-2841): أقسام النتائج بأعدادها، مع حقل بحث حين تكثر --}}
        <div class="{{ $groupCls }}" role="group" aria-label="{{ __('القسم') }}" data-filter="cats">
            <h3 class="mb-2 font-bold">{{ __('القسم') }}</h3>
            @if (count($facets['cats']) > 6)
                <input type="search" class="input mb-2 !py-1.5 text-sm" placeholder="{{ __('ابحث عن قسم') }}" aria-label="{{ __('ابحث عن قسم') }}" data-cat-filter-search autocomplete="off">
            @endif
            <div @class(['space-y-1.5', 'max-h-56 overflow-y-auto pe-1' => count($facets['cats']) > 8]) data-cat-filter-list>
                @foreach ($facets['cats'] as $id => $row)
                    <label class="flex cursor-pointer items-center gap-2" data-cat-name="{{ mb_strtolower($row['name']) }}"><input type="checkbox" name="k[]" value="{{ $id }}" @checked(in_array((string) $id, $chosen['cats'], true))><span class="min-w-0 flex-1 truncate">{{ $row['name'] }}</span><span class="text-xs text-slate-500 tabular-nums">{{ $row['n'] }}</span></label>
                @endforeach
                <p class="hidden text-xs text-slate-500" data-cat-filter-empty>{{ __('لا يوجد قسم بهذا الاسم') }}</p>
            </div>
        </div>
    @endif
    @if ($facets['stock'] !== null)
        <div class="{{ $groupCls }}" data-filter="stock">
            <label class="flex cursor-pointer items-center justify-between gap-2 font-bold"><span>{{ __('المتوفر فقط') }}</span><span class="flex items-center gap-2"><span class="text-xs font-normal text-slate-500 tabular-nums">{{ $facets['stock'] }}</span><input type="checkbox" name="stock" value="1" @checked($chosen['stock'])></span></label>
        </div>
    @endif
    @if ($facets['brands'])
        <div class="{{ $groupCls }}" role="group" aria-label="{{ __('الماركة') }}" data-filter="brand">
            <h3 class="mb-2 font-bold">{{ __('الماركة') }}</h3>
            <div @class(['space-y-1.5', 'max-h-56 overflow-y-auto pe-1' => count($facets['brands']) > 8])>
                @foreach ($facets['brands'] as $b => $n)
                    <label class="flex cursor-pointer items-center gap-2"><input type="checkbox" name="brand[]" value="{{ $b }}" @checked(in_array((string) $b, $chosen['brands'], true))><span class="min-w-0 flex-1 truncate">{{ $facets['brand_labels'][$b] ?? $b }}</span><span class="text-xs text-slate-500 tabular-nums">{{ $n }}</span></label>
                @endforeach
            </div>
        </div>
    @endif
    {{-- مواصفات السيارات (TAS-2931): مدى للأرقام (السنة، والممشى…) وقيم للاختيار والنص ونعم/لا --}}
    @foreach ($facets['specs'] as $k => $f)
        <div class="{{ $groupCls }}" role="group" aria-label="{{ $f['label'] }}" data-filter="spec">
            <h3 class="mb-2 font-bold">{{ $f['label'] }}@if ($f['type'] === 'number' && $f['unit']) <span class="text-xs font-normal text-slate-500">({{ $f['unit'] }})</span>@endif</h3>
            @if ($f['type'] === 'number')
                <div class="flex items-center gap-2">
                    <input type="number" name="sp[{{ $k }}][min]" inputmode="decimal" min="0" step="any" value="{{ $chosen['specs'][$k]['min'] ?? '' }}" placeholder="{{ +$f['min'] }}" class="input !py-1.5 tabular-nums" aria-label="{{ $f['label'] }} — {{ __('من') }}">
                    <span class="text-slate-400">–</span>
                    <input type="number" name="sp[{{ $k }}][max]" inputmode="decimal" min="0" step="any" value="{{ $chosen['specs'][$k]['max'] ?? '' }}" placeholder="{{ +$f['max'] }}" class="input !py-1.5 tabular-nums" aria-label="{{ $f['label'] }} — {{ __('إلى') }}">
                    @unless ($mobile)<button class="btn btn-ghost !px-3 !py-1.5">{{ __('تطبيق') }}</button>@endunless
                </div>
            @else
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($f['values'] as $v => [$label, $n])
                        <label class="store-filter-chip cursor-pointer"><input type="checkbox" name="sp[{{ $k }}][]" value="{{ $v }}" class="peer sr-only" @checked(in_array((string) $v, $chosen['specs'][$k] ?? [], true))><span class="inline-flex items-center gap-1 rounded-full border border-slate-200 px-3 py-1.5 peer-checked:border-slate-900 peer-checked:bg-slate-900 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500 dark:border-slate-700 dark:peer-checked:border-white dark:peer-checked:bg-white dark:peer-checked:text-slate-900">@if ($k === 'exterior_color' && isset(\App\Support\Vehicles::SWATCHES[$v]))<span class="h-3.5 w-3.5 shrink-0 rounded-full ring-1 ring-slate-300 dark:ring-slate-600" style="background: {{ \App\Support\Vehicles::SWATCHES[$v] }}" aria-hidden="true"></span>@endif{{ $label }}<span class="text-[11px] opacity-60 tabular-nums">{{ $n }}</span></span></label>
                    @endforeach
                </div>
            @endif
        </div>
    @endforeach
    @foreach ($facets['options'] as $name => $vals)
        <div class="{{ $groupCls }}" role="group" aria-label="{{ $name }}" data-filter="option">
            <h3 class="mb-2 font-bold">{{ $name }}</h3>
            <div class="flex flex-wrap gap-1.5">
                @foreach ($vals as $v => $n)
                    <label class="store-filter-chip cursor-pointer"><input type="checkbox" name="o[{{ $name }}][]" value="{{ $v }}" class="peer sr-only" @checked(in_array((string) $v, $chosen['options'][$name] ?? [], true))><span class="inline-flex items-center gap-1 rounded-full border border-slate-200 px-3 py-1.5 peer-checked:border-slate-900 peer-checked:bg-slate-900 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500 dark:border-slate-700 dark:peer-checked:border-white dark:peer-checked:bg-white dark:peer-checked:text-slate-900">{{ $v }}<span class="text-[11px] opacity-60 tabular-nums">{{ $n }}</span></span></label>
                @endforeach
            </div>
        </div>
    @endforeach
    @if ($mobile)
        <div class="sticky bottom-0 -mx-5 flex gap-2 border-t border-slate-200 bg-white px-5 py-3 dark:border-slate-800 dark:bg-slate-900">
            <a href="{{ \App\Support\StoreDomain::route('store.products', [$store->slug] + $keep) }}" class="btn btn-ghost">{{ __('مسح الكل') }}</a>
            <button class="btn btn-primary flex-1">{{ __('عرض النتائج') }}</button>
        </div>
    @endif
</form>
