{{-- شارات التاجر والعلامات التجارية في «تصميم المتجر ← التذييل» (TAS-2962). الإعداد العام داخل نموذج التصميم، والإضافة والتعديل والترتيب بطلبات مستقلة --}}
@php
    $mkBadges = \App\Support\StoreMarks::badges($store, true);
    $mkBrands = \App\Support\StoreMarks::brands($store, true);
    $mkB = $f['brands'];
    $mkBtn = 'btn btn-ghost !px-2 !py-1 text-xs';
@endphp
<section class="card" id="store-marks" data-store-marks>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-base font-bold">{{ __('شاراتك الخاصة') }}</h2>
        @if ($mkBadges->count() < \App\Models\StoreBadge::MAX)
            <button type="button" class="btn btn-ghost border border-slate-300 !py-1 text-xs dark:border-slate-700" onclick='openForm("dlg-store-badge", {is_visible: true, icon_mode: "auto"}, "{{ route('online-stores.badges.store', $store) }}", "POST")' data-badge-add>+ {{ __('شارة') }}</button>
        @endif
    </div>
    <p class="mt-1 text-xs text-slate-500">{{ __('شارات تضيفها بنفسك بجانب شارات التوثيق، مثل «معروف» و«شريك معتمد» وشهادات الجودة وشركات الشحن ونقطة الاستلام: أيقونة أو صورة، ونص، ورابط اختياري.') }}</p>
    <ol class="mt-3 space-y-2" data-badge-list>
        @forelse ($mkBadges as $i => $b)
            <li @class(['flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 p-2 dark:border-slate-700', 'opacity-60' => ! $b->is_visible]) data-badge-row="{{ $b->id }}">
                @php $bv = \App\Support\StoreMarks::visual($store, $b); $bMode = \App\Support\StoreMarks::iconMode($b); @endphp
                <span class="grid size-11 shrink-0 place-items-center overflow-hidden rounded-lg bg-slate-50 dark:bg-slate-800" data-badge-visual="{{ $bv['kind'] }}">
                    @if (in_array($bv['kind'], ['image', 'logo'], true))<img src="{{ $bv['src'] }}" alt="" class="max-h-10 max-w-10 rounded bg-white object-contain p-0.5">@elseif ($bv['kind'] === 'svg'){{ $bv['svg'] }}@else<span class="text-xs text-slate-400">—</span>@endif
                </span>
                <span class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold">{{ $b->title }}</span>
                    <span class="block truncate text-xs text-slate-500">{{ $b->subtitle ?: ($b->link ? parse_url($b->link, PHP_URL_HOST) : '—') }} · {{ __(\App\Support\StoreMarks::BADGE_ICONS[$bMode]) }}@unless ($b->is_visible) · {{ __('مخفية') }}@endunless</span></span>
                <span class="flex shrink-0 items-center gap-0.5">
                    <button type="button" class="{{ $mkBtn }}" data-mark-post="{{ route('online-stores.badges.action', [$store, $b->id]) }}" data-action="up" @disabled($i === 0) aria-label="{{ __('أعلى') }}">↑</button>
                    <button type="button" class="{{ $mkBtn }}" data-mark-post="{{ route('online-stores.badges.action', [$store, $b->id]) }}" data-action="down" @disabled($i === $mkBadges->count() - 1) aria-label="{{ __('أسفل') }}">↓</button>
                    <button type="button" class="{{ $mkBtn }}" data-mark-post="{{ route('online-stores.badges.action', [$store, $b->id]) }}" data-action="toggle">{{ $b->is_visible ? __('إخفاء') : __('إظهار') }}</button>
                    <button type="button" class="{{ $mkBtn }}" onclick='openForm("dlg-store-badge", {{ json_encode($b->only(['title', 'title_en', 'subtitle', 'subtitle_en', 'link', 'is_visible']) + ['icon_mode' => $bMode, 'icon_saved' => $bMode === 'icon' ? $b->icon : '', 'carrier' => $bMode === 'carrier' ? substr($b->icon, 8) : ''], JSON_HEX_APOS) }}, "{{ route('online-stores.badges.update', [$store, $b->id]) }}")'>{{ __('تعديل') }}</button>
                    <button type="button" class="{{ $mkBtn }} text-rose-600" data-mark-post="{{ route('online-stores.badges.action', [$store, $b->id]) }}" data-action="delete" data-confirm="{{ __('حذف شارة «:name»؟', ['name' => $b->title]) }}" aria-label="{{ __('حذف') }}">✕</button>
                </span>
            </li>
        @empty
            <li class="rounded-xl border border-dashed border-slate-300 p-3 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('لا شارات بعد.') }}</li>
        @endforelse
    </ol>
</section>

<section class="card" data-store-brands>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-base font-bold">{{ __('العلامات التجارية التي نبيعها') }}</h2>
        <button type="button" class="btn btn-ghost border border-slate-300 !py-1 text-xs dark:border-slate-700" onclick='openForm("dlg-store-brand", {in_store: true}, "{{ route('online-stores.brands.store', $store) }}", "POST")' data-brand-add>+ {{ __('علامة') }}</button>
    </div>
    <p class="mt-1 text-xs text-slate-500">{{ __('شعارات العلامات التي في أصنافك، وكل علامة تفتح منتجاتها في المتجر. تظهر العلامة التي لها أصناف ظاهرة في المتجر فقط.') }}</p>
    <label class="fd-check mt-3"><input type="hidden" name="footer[brands][on]" value="0"><input type="checkbox" name="footer[brands][on]" value="1" @checked($mkB['on'])><span class="font-medium">{{ __('عرض قسم العلامات التجارية') }}</span></label>
    <div class="mt-3 grid gap-3 sm:grid-cols-2">
        <div><label class="label" for="mk-title">{{ __('عنوان القسم') }}</label><input id="mk-title" name="footer[brands][title]" value="{{ $mkB['title'] }}" class="input" maxlength="60" placeholder="{{ __('العلامات التجارية التي نبيعها') }}"></div>
        <div><label class="label" for="mk-title-en">{{ __('العنوان بالإنجليزية') }}</label><input id="mk-title-en" name="footer[brands][title_en]" value="{{ $mkB['title_en'] }}" class="input" dir="ltr" maxlength="60" placeholder="Brands we carry"></div>
        <div><label class="label" for="mk-layout">{{ __('طريقة العرض') }}</label><select id="mk-layout" name="footer[brands][layout]" class="input">@foreach (\App\Support\StoreMarks::LAYOUTS as $k => $l)<option value="{{ $k }}" @selected($mkB['layout'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label" for="mk-place">{{ __('مكان القسم') }}</label><select id="mk-place" name="footer[brands][place]" class="input">@foreach (\App\Support\StoreMarks::PLACES as $k => $l)<option value="{{ $k }}" @selected($mkB['place'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
    </div>
    <ol class="mt-3 space-y-2" data-brand-list>
        @forelse ($mkBrands as $i => $br)
            <li @class(['flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 p-2 dark:border-slate-700', 'opacity-60' => ! $br->in_store || ! $br->has_products]) data-brand-row="{{ $br->id }}">
                <span class="grid h-11 w-16 shrink-0 place-items-center overflow-hidden rounded-lg bg-slate-50 dark:bg-slate-800">
                    @if ($br->logo)<img src="{{ \App\Support\StoreMarks::url($store, $br->logo) }}" alt="" class="max-h-9 max-w-14 object-contain">@else<span class="px-1 text-center text-[11px] font-bold leading-tight text-slate-500">{{ \Illuminate\Support\Str::limit($br->name, 10, '') }}</span>@endif
                </span>
                <span class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold">{{ $br->name }}@if ($br->name_en) <span class="font-normal text-slate-500" dir="ltr">· {{ $br->name_en }}</span>@endif</span>
                    <span class="block text-xs text-slate-500">{{ ! $br->in_store ? __('مخفية من المتجر') : ($br->has_products ? __('تظهر في المتجر') : __('لا أصناف ظاهرة لها في المتجر')) }}@unless ($br->logo) · {{ __('بلا شعار') }}@endunless</span></span>
                <span class="flex shrink-0 items-center gap-0.5">
                    <button type="button" class="{{ $mkBtn }}" data-mark-post="{{ route('online-stores.brands.move', [$store, $br->id]) }}" data-action="up" @disabled($i === 0) aria-label="{{ __('أعلى') }}">↑</button>
                    <button type="button" class="{{ $mkBtn }}" data-mark-post="{{ route('online-stores.brands.move', [$store, $br->id]) }}" data-action="down" @disabled($i === $mkBrands->count() - 1) aria-label="{{ __('أسفل') }}">↓</button>
                    <button type="button" class="{{ $mkBtn }}" onclick='openForm("dlg-store-brand", {{ json_encode(['name' => $br->name, 'name_en' => $br->name_en, 'description' => $br->description, 'description_en' => $br->description_en, 'in_store' => $br->in_store], JSON_HEX_APOS) }}, "{{ route('online-stores.brands.update', [$store, $br->id]) }}")'>{{ __('تعديل') }}</button>
                    @unless ($br->products_count)<button type="button" class="{{ $mkBtn }} text-rose-600" data-mark-post="{{ route('online-stores.brands.move', [$store, $br->id]) }}" data-action="delete" data-confirm="{{ __('حذف علامة «:name»؟', ['name' => $br->name]) }}" aria-label="{{ __('حذف') }}">✕</button>@endunless
                </span>
            </li>
        @empty
            <li class="rounded-xl border border-dashed border-slate-300 p-3 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('لا علامات بعد. أضفها من هنا أو من حقل «العلامة التجارية» في الصنف.') }}</li>
        @endforelse
    </ol>
</section>
