{{-- البنرات الإعلانية للمتجر (TAS-2838): مكان كل بنر ووجهته وصورتاه ومدته، والظهور والنقر --}}
@php
    use App\Models\StoreBanner;
    $states = ['active' => [__('ظاهر الآن'), 'badge-good'], 'scheduled' => [__('مجدول'), 'badge-warn'], 'ended' => [__('انتهت مدته'), ''], 'off' => [__('موقوف'), 'badge-bad']];
    $names = collect($options)->map(fn ($list) => collect($list)->pluck('name', 'id'));
    $local = fn ($v) => $v ? str_replace(' ', 'T', $v) : null;
    $impr = $banners->sum('impressions'); $clicks = $banners->sum('clicks');
    $new = ['placement' => 'category_top', 'target_type' => 'category', 'after_row' => 2, 'sort' => 0, 'is_active' => 1];
@endphp
<x-layouts.app :title="__('البنرات الإعلانية').' — '.$store->name" :subtitle="__('روّج لمنتج أو قسم أو عرض في أي مكان بالمتجر: الرئيسية، أو أعلى قسم، أو بين المنتجات، أو صفحة المنتج، أو السلة.')">
    <x-slot:actions>
        <a href="{{ route('online-stores.index') }}" class="btn btn-ghost">{{ __('المتاجر') }}</a>
        <a href="{{ route('online-stores.design', $store) }}" class="btn btn-ghost">{{ __('تصميم المتجر') }}</a>
        <a href="{{ $store->url() }}" target="_blank" class="btn btn-ghost">{{ __('فتح المتجر') }} ↗</a>
        <button type="button" class="btn btn-primary" onclick="pbOpen(@js($new))" data-new-banner>+ {{ __('بنر جديد') }}</button>
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="__('البنرات الظاهرة الآن')" :value="$banners->filter(fn ($b) => $b->state() === 'active')->count()" icon="check" :hint="__('من :n بنر', ['n' => $banners->count()])" />
        <x-stat :label="__('مرات الظهور')" :value="number_format($impr)" icon="eye" :hint="__('مرة لكل زائر في الجلسة عند ظهور البنر على الشاشة')" />
        <x-stat :label="__('النقرات')" :value="number_format($clicks)" icon="trend" />
        <x-stat :label="__('نسبة النقر')" :value="$impr ? number_format($clicks * 100 / $impr, 1).'%' : '—'" icon="percent" :hint="__('النقرات ÷ مرات الظهور')" />
    </div>

    <div class="card overflow-x-auto !p-0">
        <table class="table" data-banners>
            <thead><tr>
                <th>{{ __('البنر') }}</th><th>{{ __('المكان') }}</th><th>{{ __('الوجهة') }}</th><th>{{ __('المدة') }}</th>
                <th class="text-end">{{ __('الظهور') }}</th><th class="text-end">{{ __('النقرات') }}</th><th class="text-end">{{ __('نسبة النقر') }}</th><th></th>
            </tr></thead>
            <tbody>
                @forelse ($banners as $b)
                    @php
                        [$stLabel, $stClass] = $states[$b->state()];
                        $values = $b->only(['name', 'placement', 'category_id', 'after_row', 'target_type', 'target_id', 'target_url', 'title', 'title_en', 'subtitle', 'subtitle_en', 'button', 'button_en', 'sort'])
                            + ['is_active' => $b->is_active ? 1 : 0, 'starts_at' => $local($b->starts_at), 'ends_at' => $local($b->ends_at),
                               'img' => $b->imageUrl($store), 'img_m' => $b->image_mobile ? $b->imageUrl($store, true) : null];
                        $target = match ($b->target_type) {
                            'url' => $b->target_url,
                            'none' => __('بلا رابط'),
                            default => __(StoreBanner::TARGETS[$b->target_type]).': '.($names[$b->target_type][$b->target_id] ?? __('محذوف')),
                        };
                    @endphp
                    <tr @class(['opacity-60' => in_array($b->state(), ['off', 'ended'], true)]) data-banner="{{ $b->public_id }}">
                        <td><div class="flex items-center gap-3">
                            <img src="{{ $b->imageUrl($store) }}" alt="" class="h-12 w-20 shrink-0 rounded-lg bg-slate-100 object-cover dark:bg-slate-800" loading="lazy">
                            <div class="min-w-0"><div class="font-semibold">{{ $b->name }}</div><span @class(['badge', $stClass])>{{ $stLabel }}</span>@if ($b->image_mobile) <span class="text-xs text-slate-500">· {{ __('صورة للجوال') }}</span>@endif</div>
                        </div></td>
                        <td class="text-sm">{{ __(StoreBanner::PLACEMENTS[$b->placement]) }}
                            <div class="text-xs text-slate-500">@if (in_array($b->placement, StoreBanner::CATEGORY_PLACEMENTS, true)){{ $b->category ? $b->category->label() : ($b->placement === 'product' ? __('كل المنتجات') : __('كل الأقسام')) }}@endif @if ($b->placement === 'category_grid') · {{ __('بعد الصف :n', ['n' => $b->after_row]) }}@endif</div></td>
                        <td class="max-w-56 truncate text-sm" @if ($b->target_type === 'url') dir="ltr" @endif title="{{ $target }}">{{ $target }}</td>
                        <td class="whitespace-nowrap text-xs text-slate-500" dir="ltr">@if ($b->starts_at || $b->ends_at){{ $b->starts_at ?? '…' }} → {{ $b->ends_at ?? '…' }}@else<span dir="rtl">{{ __('دائم') }}</span>@endif</td>
                        <td class="text-end tabular-nums">{{ number_format($b->impressions) }}</td>
                        <td class="text-end tabular-nums">{{ number_format($b->clicks) }}</td>
                        <td class="text-end tabular-nums">{{ $b->ctr() !== null ? $b->ctr().'%' : '—' }}</td>
                        <td class="whitespace-nowrap text-end text-sm">
                            <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick="pbOpen(@js($values), @js(route('online-stores.banners.update', [$store, $b])))">{{ __('تعديل') }}</button>
                            <form method="POST" action="{{ route('online-stores.banners.toggle', [$store, $b]) }}" class="inline">@csrf<button class="btn btn-ghost !px-3 !py-1 text-xs">{{ $b->is_active ? __('إيقاف') : __('تشغيل') }}</button></form>
                            @if ($b->impressions || $b->clicks)
                                <form method="POST" action="{{ route('online-stores.banners.reset', [$store, $b]) }}" class="inline" onsubmit="return confirm(@js(__('تصفير ظهور ونقرات «:name»؟', ['name' => $b->name])))">@csrf<button class="ms-1 text-xs text-slate-500 underline">{{ __('تصفير') }}</button></form>
                            @endif
                            <form method="POST" action="{{ route('online-stores.banners.destroy', [$store, $b]) }}" class="inline" onsubmit="return confirm(@js(__('حذف :name؟', ['name' => $b->name])))">@csrf @method('DELETE')<button class="ms-2 text-xs text-rose-600 underline">{{ __('حذف') }}</button></form>
                        </td>
                    </tr>
                @empty
                    <x-empty-row :cols="8">{{ __('لا توجد بنرات إعلانية بعد.') }}
                        <x-slot:action><button type="button" class="btn btn-primary" onclick="pbOpen(@js($new))">+ {{ __('بنر جديد') }}</button></x-slot:action>
                    </x-empty-row>
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="mt-3 text-xs text-slate-500">{{ __('بنرات الرئيسية تظهر في قسم «البنرات الإعلانية» من تصميم المتجر، ويمكن تغيير ترتيبه هناك. المدة بتوقيت الرياض.') }}</p>

    <x-form-dialog id="dlg-pb" :label="__('بنر إعلاني')" :action="route('online-stores.banners.store', $store)" wide :tabs="true" multipart>
        <div class="fd-sec">{{ __('المكان') }}</div>
        <div class="sm:col-span-2"><label class="label">{{ __('اسم البنر (لك فقط)') }}</label><input name="name" class="input" required maxlength="80" placeholder="{{ __('مثال: عرض العودة للمدارس') }}"></div>
        <div><label class="label">{{ __('أين يظهر؟') }}</label><select name="placement" class="input" required onchange="pbPlace(this.value)">@foreach (StoreBanner::PLACEMENTS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div data-pb="cat"><label class="label">{{ __('القسم') }}</label><select name="category_id" class="input"><option value="" data-all>{{ __('كل الأقسام') }}</option>@foreach ($options['category'] as $c)<option value="{{ $c['id'] }}">{{ $c['name'] }}</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500">{{ __('يظهر في القسم وأقسامه الفرعية.') }}</p></div>
        <div data-pb="row"><label class="label">{{ __('بعد الصف رقم') }}</label><input name="after_row" type="number" min="1" max="20" class="input" dir="ltr">
            <p class="mt-1 text-xs text-slate-500">{{ __('يُحسب الصف حسب عدد المنتجات في السطر على كل شاشة.') }}</p></div>
        <div><label class="label">{{ __('الترتيب') }}</label><input name="sort" type="number" min="0" max="999" class="input" dir="ltr"><p class="mt-1 text-xs text-slate-500">{{ __('الأصغر أولًا عند وجود أكثر من بنر في المكان نفسه.') }}</p></div>
        <label class="sm:col-span-2 flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1"> {{ __('مفعّل') }}</label>

        <div class="fd-sec">{{ __('الوجهة') }}</div>
        <div><label class="label">{{ __('عند النقر يفتح') }}</label><select name="target_type" class="input" required onchange="pbTarget(this.value)">@foreach (StoreBanner::TARGETS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div data-pb="pick"><label class="label" data-pick-label>{{ __('اختر') }}</label>
            <input type="search" class="input mb-2 !py-1.5 text-sm" placeholder="{{ __('بحث…') }}" oninput="pbFilter(this.value)" data-pick-search>
            <select name="target_id" class="input" size="1" data-pick></select>
            <p class="mt-1 hidden text-xs text-slate-500" data-pick-empty></p></div>
        <div data-pb="url" class="sm:col-span-2"><label class="label">{{ __('الرابط') }}</label><input name="target_url" class="input" dir="ltr" maxlength="300" placeholder="https://… {{ __('أو') }} /s/…"></div>

        <div class="fd-sec">{{ __('الصور') }}</div>
        <div class="sm:col-span-2"><label class="label">{{ __('صورة سطح المكتب') }}</label><input type="file" name="image_file" required accept="image/jpeg,image/png,image/webp" class="input" onchange="pbPreview(this, 'img')">
            <p class="mt-1 text-xs text-slate-500">{{ __('عرض مقترح 1600 بكسل، مثل 1600×500 لبنر عريض. تُحفظ بصيغة WebP.') }}</p>
            <img alt="" class="mt-2 hidden max-h-32 rounded-lg" data-prev="img"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('صورة الجوال (اختياري)') }}</label><input type="file" name="mobile_file" accept="image/jpeg,image/png,image/webp" class="input" onchange="pbPreview(this, 'img_m')">
            <p class="mt-1 text-xs text-slate-500">{{ __('مقترح 800×800 أو 1080×1350. بلا صورة جوال تظهر صورة سطح المكتب.') }}</p>
            <div class="mt-2 hidden items-end gap-3" data-prev-wrap="img_m"><img alt="" class="max-h-32 rounded-lg" data-prev="img_m"><label class="flex items-center gap-1.5 text-xs"><input type="checkbox" name="remove_mobile" value="1"> {{ __('حذف صورة الجوال') }}</label></div></div>

        <div class="fd-sec">{{ __('النص والزر') }}</div>
        <p class="sm:col-span-2 text-xs text-slate-500">{{ __('اختياري: يُكتب فوق الصورة. اتركه فارغًا إن كان النص داخل الصورة.') }}</p>
        <div><label class="label">{{ __('العنوان') }}</label><input name="title" class="input" maxlength="80"></div>
        <div><label class="label">{{ __('العنوان بالإنجليزية') }}</label><input name="title_en" class="input" dir="ltr" maxlength="80"></div>
        <div><label class="label">{{ __('النص') }}</label><input name="subtitle" class="input" maxlength="140"></div>
        <div><label class="label">{{ __('النص بالإنجليزية') }}</label><input name="subtitle_en" class="input" dir="ltr" maxlength="140"></div>
        <div><label class="label">{{ __('نص الزر') }}</label><input name="button" class="input" maxlength="30" placeholder="{{ __('تسوّق الآن') }}"></div>
        <div><label class="label">{{ __('نص الزر بالإنجليزية') }}</label><input name="button_en" class="input" dir="ltr" maxlength="30" placeholder="Shop now"></div>

        <div class="fd-sec">{{ __('المدة') }}</div>
        <div><label class="label">{{ __('يبدأ (فارغ = الآن)') }}</label><input type="datetime-local" name="starts_at" class="input" dir="ltr"></div>
        <div><label class="label">{{ __('ينتهي (فارغ = دائم)') }}</label><input type="datetime-local" name="ends_at" class="input" dir="ltr"></div>
        <p class="sm:col-span-2 text-xs text-slate-500">{{ __('بتوقيت الرياض.') }}</p>
    </x-form-dialog>

    <script>
        const PB_OPTIONS = @js($options);
        const PB_EMPTY = @js(['product' => __('لا توجد منتجات في المتجر.'), 'category' => __('لا توجد أقسام.'), 'promotion' => __('لا توجد عروض مفعّلة. أنشئها من «العروض الترويجية».'), 'page' => __('لا توجد صفحات. أنشئها من تصميم المتجر.')]);
        const PB_LABELS = @js(collect(StoreBanner::TARGETS)->map(fn ($l) => __($l)));
        const PB_ALL = @js(['product' => __('كل المنتجات'), 'cat' => __('كل الأقسام')]);
        const pbForm = () => document.querySelector('#dlg-pb form');
        const pbShow = (key, on) => document.querySelectorAll(`#dlg-pb [data-pb="${key}"]`).forEach((el) => el.classList.toggle('hidden', !on));
        function pbPlace(p) {
            pbShow('cat', ['category_top', 'category_grid', 'product'].includes(p));
            pbShow('row', p === 'category_grid');
            pbForm().querySelector('[data-all]').textContent = p === 'product' ? PB_ALL.product : PB_ALL.cat;
        }
        function pbTarget(type, id = null) {
            const f = pbForm(), sel = f.target_id, list = PB_OPTIONS[type] || [];
            pbShow('pick', !['none', 'url'].includes(type));
            pbShow('url', type === 'url');
            f.target_url.required = type === 'url';
            sel.required = !['none', 'url'].includes(type);
            f.querySelector('[data-pick-label]').textContent = PB_LABELS[type] || '';
            sel.replaceChildren(...list.map((o) => new Option(o.name, o.id, false, String(o.id) === String(id))));
            const empty = f.querySelector('[data-pick-empty]');
            empty.textContent = PB_EMPTY[type] || ''; empty.classList.toggle('hidden', list.length > 0);
            f.querySelector('[data-pick-search]').value = '';
            f.querySelector('[data-pick-search]').classList.toggle('hidden', list.length < 10);
        }
        function pbFilter(q) {
            q = q.trim().toLowerCase();
            const sel = pbForm().target_id;
            [...sel.options].forEach((o) => o.hidden = q !== '' && !o.text.toLowerCase().includes(q));
            const first = [...sel.options].find((o) => !o.hidden);
            if (first && sel.selectedOptions[0]?.hidden) sel.value = first.value;
        }
        function pbPreview(input, key) {
            const img = document.querySelector(`#dlg-pb [data-prev="${key}"]`), file = input.files[0];
            if (!file) return;
            img.src = URL.createObjectURL(file); img.classList.remove('hidden');
            document.querySelector(`#dlg-pb [data-prev-wrap="${key}"]`)?.classList.replace('hidden', 'flex');
        }
        function pbOpen(values, action = null) {
            openForm('dlg-pb', values, action);
            const f = pbForm();
            f.image_file.required = !action;
            pbPlace(values.placement);
            pbTarget(values.target_type, values.target_id);
            for (const key of ['img', 'img_m']) {
                const img = f.querySelector(`[data-prev="${key}"]`), wrap = f.querySelector(`[data-prev-wrap="${key}"]`);
                img.src = values[key] || ''; img.classList.toggle('hidden', !values[key] || !!wrap);
                wrap?.classList.toggle('hidden', !values[key]); wrap?.classList.toggle('flex', !!values[key]);
            }
        }
    </script>
</x-layouts.app>
