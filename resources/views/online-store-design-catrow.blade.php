{{-- تصميم المتجر ← صف الأقسام (TAS-2785): الشكل والحجم والعدّاد، وصورة كل قسم وترتيبه وإظهاره --}}
@php
    $shapeClass = ['circle' => 'rounded-full', 'rounded' => 'rounded-2xl', 'square' => 'rounded-none', 'wide' => 'rounded-xl'];
    // مقاس الصورة المصغّرة لكل شكل (TAS-3764): المستطيل أفقي 3:2
    // المقاسات معزولة باتجاه اليسار لليمين حتى لا تنقلب أرقامها داخل النص العربي
    $cropSizes = ['square' => '<bdi dir="ltr">480×480</bdi>', 'wide' => '<bdi dir="ltr">720×480</bdi>'];
    $thumbSize = ['circle' => 'size-14', 'rounded' => 'size-14', 'square' => 'size-14', 'wide' => 'h-14 w-[5.25rem]'];
    $catsOn = collect($design['sections'])->firstWhere('key', 'categories')['on'] ?? true;
@endphp
<div class="grid gap-5 lg:grid-cols-5" id="panel-categories" data-panel="categories">
    <input type="hidden" name="catrow_form" value="1">
    <section class="card space-y-4 lg:col-span-2 lg:self-start">
        <div>
            <h2 class="text-base font-bold">{{ __('قسم «الأقسام» في الرئيسية') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('اختر القالب واللون والشكل، والضغط على القسم يفتح منتجاته وأقسامه الفرعية.') }}</p>
            @unless ($catsOn)<p class="mt-2 rounded-lg bg-slate-100 px-3 py-2 text-xs text-slate-700 dark:bg-slate-800 dark:text-slate-200" data-catrow-off>{{ __('قسم «تسوّق حسب التصنيف» مخفي في تبويب «الرئيسية»، فلن يظهر الصف حتى تفعّله.') }}</p>@endunless
        </div>
        <fieldset>
            <legend class="label">{{ __('القالب') }}</legend>
            <div class="grid grid-cols-2 gap-2">
                @foreach (\App\Models\OnlineStore::CAT_LAYOUTS as $k => $label)
                    <label class="flex cursor-pointer flex-col gap-2 rounded-xl border border-slate-200 p-2.5 text-xs has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white" data-cr-layout-opt="{{ $k }}">
                        <input type="radio" name="catrow_layout" value="{{ $k }}" class="sr-only" @checked($row['layout'] === $k)>
                        {{-- رسم مصغّر للقالب --}}
                        <span class="flex h-10 items-center gap-1" aria-hidden="true">
                            @switch($k)
                                @case('row')@for ($i = 0; $i < 4; $i++)<span class="size-7 shrink-0 rounded-full bg-slate-300 dark:bg-slate-600"></span>@endfor<span class="size-7 shrink-0 rounded-full bg-slate-200 dark:bg-slate-700"></span>@break
                                @case('grid')<span class="grid w-full grid-cols-4 gap-1">@for ($i = 0; $i < 8; $i++)<span class="h-4 rounded bg-slate-300 dark:bg-slate-600"></span>@endfor</span>@break
                                @case('overlay')<span class="grid w-full grid-cols-3 gap-1">@for ($i = 0; $i < 3; $i++)<span class="flex h-10 items-end rounded bg-slate-400 p-1 dark:bg-slate-600"><span class="h-1.5 w-2/3 rounded bg-white"></span></span>@endfor</span>@break
                                @case('chips')<span class="flex flex-wrap gap-1">@for ($i = 0; $i < 5; $i++)<span class="h-3.5 w-9 rounded-full bg-slate-300 dark:bg-slate-600"></span>@endfor</span>@break
                            @endswitch
                        </span>
                        <span class="font-medium">{{ __($label) }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
        <fieldset>
            <legend class="label">{{ __('لون البطاقة') }}</legend>
            <div class="flex flex-wrap items-center gap-2">
                @foreach (\App\Models\OnlineStore::CAT_TONES as $k => $label)
                    <label class="flex cursor-pointer items-center gap-2 rounded-full border border-slate-200 py-1 pe-3 ps-1 text-xs has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white">
                        <input type="radio" name="catrow_tone" value="{{ $k }}" class="sr-only" @checked($row['tone'] === $k) data-cr-tone>
                        <span @class(['size-6 rounded-full border border-slate-300 dark:border-slate-600', 'bg-white' => $k === 'plain', 'bg-slate-200 dark:bg-slate-700' => $k === 'soft', 'bg-brand-600' => $k === 'brand', 'border-dashed bg-transparent' => $k === 'none']) @if ($k === 'custom') style="background-color: {{ $row['color'] }}" data-cr-swatch @endif></span>{{ __($label) }}
                    </label>
                @endforeach
                <input type="color" name="catrow_color" value="{{ $row['color'] }}" class="h-8 w-12 cursor-pointer rounded border border-slate-300 bg-transparent dark:border-slate-600" aria-label="{{ __('لون أختاره') }}" data-cr-color @if ($row['tone'] !== 'custom') hidden @endif>
            </div>
        </fieldset>
        <fieldset>
            <legend class="label">{{ __('شكل الصورة') }}</legend>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-2 xl:grid-cols-4">
                @foreach (\App\Models\OnlineStore::CAT_SHAPES as $k => $label)
                    <label class="flex cursor-pointer flex-col items-center gap-2 rounded-xl border border-slate-200 p-3 text-xs has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white">
                        <input type="radio" name="catrow_shape" value="{{ $k }}" class="sr-only" @checked($row['shape'] === $k) data-cr-shape>
                        <span @class(['border-2 border-slate-400 bg-slate-100 dark:bg-slate-800', $shapeClass[$k], $k === 'wide' ? 'h-8 w-12' : 'size-10'])></span><span class="text-center leading-4">{{ __($label) }}</span>
                    </label>
                @endforeach
            </div>
            <p class="mt-1 text-xs text-slate-500">{!! __('إطار القص يتبع الشكل: :square للدائرة والمربع، و:wide للمستطيل.', $cropSizes) !!}</p>
            <p class="mt-1 hidden text-xs font-medium text-slate-700 dark:text-slate-200" data-cr-recrop-hint>{{ __('تغيّرت نسبة الشكل، فأعد قص الصور الحالية من زر «إعادة القص» بجانب كل قسم.') }}</p>
        </fieldset>
        <div>
            <label class="label" for="cr-size">{{ __('الحجم') }}</label>
            <select id="cr-size" name="catrow_size" class="input">@foreach (\App\Models\OnlineStore::CAT_SIZES as $k => $label)<option value="{{ $k }}" @selected($row['size'] === $k)>{{ __($label) }}</option>@endforeach</select>
        </div>
        <fieldset>
            <legend class="label">{{ __('المحاذاة') }}</legend>
            <div class="flex flex-wrap gap-2">@foreach (\App\Models\OnlineStore::CAT_ALIGN as $k => $label)<label class="chip"><input type="radio" name="catrow_align" value="{{ $k }}" class="sr-only" @checked($row['align'] === $k)>{{ __($label) }}</label>@endforeach</div>
            <p class="mt-1 text-xs text-slate-500">{{ __('«في الوسط» يوسّط العنوان والبطاقات حين لا تملأ عرض الصفحة.') }}</p>
        </fieldset>
        <div>
            <label class="label" for="cr-fit">{{ __('امتلاء الصورة') }}</label>
            <select id="cr-fit" name="catrow_fit" class="input">@foreach (\App\Models\OnlineStore::CAT_FITS as $k => $label)<option value="{{ $k }}" @selected($row['fit'] === $k)>{{ __($label) }}</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500">{{ __('«تملأ الشكل كله» للصور العادية، و«كاملة بهامش» لصور المنتجات المفرّغة على خلفية بيضاء.') }}</p>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="catrow_count" value="0"><input type="checkbox" name="catrow_count" value="1" @checked($row['count'])> {{ __('عدد المنتجات تحت اسم القسم') }}</label>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="catrow_arrows" value="0"><input type="checkbox" name="catrow_arrows" value="1" @checked($row['arrows'])> {{ __('العدّاد وأسهم التمرير (في الصف الأفقي)') }}</label>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="catrow_subs" value="0"><input type="checkbox" name="catrow_subs" value="1" @checked($row['subs'])> {{ __('الأقسام الفرعية أيضًا، لا الرئيسية فقط') }}</label>

        <div class="border-t border-slate-200 pt-4 dark:border-slate-700">
            <h2 class="text-base font-bold">{{ __('التنقل بين الأقسام') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('كيف يتنقل الزائر بين الأقسام على الشاشات الواسعة. على الجوال تبقى الأقسام في القائمة الجانبية.') }}</p>
        </div>
        <fieldset>
            <legend class="sr-only">{{ __('طريقة التنقل') }}</legend>
            <div class="grid gap-2 sm:grid-cols-3" data-cr-menus>
                @foreach (\App\Models\OnlineStore::CAT_MENUS as $k => $label)
                    <label class="cursor-pointer rounded-xl border border-slate-200 p-2 text-center text-xs has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white">
                        <input type="radio" name="catrow_menu" value="{{ $k }}" class="sr-only" @checked($row['menu'] === $k) data-cr-menu>
                        {{-- رسم مصغر لكل طريقة --}}
                        <span class="mb-1.5 block h-14 overflow-hidden rounded-lg border border-slate-200 bg-slate-50 p-1 dark:border-slate-700 dark:bg-slate-800" aria-hidden="true">
                            <span class="flex h-2.5 items-center gap-0.5 rounded bg-white px-1 dark:bg-slate-900"><span class="h-1 w-3 rounded bg-slate-400"></span>@if ($k === 'button')<span class="h-1.5 w-4 rounded bg-slate-800 dark:bg-slate-200"></span>@endif</span>
                            @if ($k === 'bar')<span class="mt-0.5 flex h-2 items-center gap-0.5 px-0.5">@for ($i = 0; $i < 4; $i++)<span class="h-1 w-2.5 rounded bg-slate-500"></span>@endfor<span class="ms-auto h-1 w-2 rounded bg-slate-800 dark:bg-slate-200"></span></span>@endif
                            <span class="mt-1 flex gap-1">
                                @if ($k === 'sidebar')<span class="w-1/4 space-y-0.5">@for ($i = 0; $i < 4; $i++)<span class="block h-1 rounded bg-slate-500"></span>@endfor</span>@endif
                                <span class="grid flex-1 grid-cols-3 gap-0.5">@for ($i = 0; $i < 6; $i++)<span class="h-3 rounded-sm bg-slate-300 dark:bg-slate-600"></span>@endfor</span>
                            </span>
                        </span>
                        {{ __($label) }}
                    </label>
                @endforeach
            </div>
        </fieldset>
        <p class="text-xs text-slate-500" data-cr-menu-hint="bar" @if ($row['menu'] !== 'bar') hidden @endif>{{ __('الأقسام الرئيسية بالترتيب في شريط تحت الرأس، وكل قسم يفتح فروعه وفروعها. ما لا يتسع له الشريط ينتقل إلى «المزيد».') }}</p>
        <p class="text-xs text-slate-500" data-cr-menu-hint="sidebar" @if ($row['menu'] !== 'sidebar') hidden @endif>{{ __('شجرة الأقسام بجانب المنتجات وفوق الفلاتر في صفحة الأقسام والبحث، والقسم المفتوح ومساره مفتوحان. وفي الصفحات الأخرى يبقى زر «الأقسام».') }}</p>
        <div class="space-y-4" data-cr-btn @if ($row['menu'] === 'bar') hidden @endif>
            <div>
                <label class="label" for="cr-nav">{{ __('مكان زر «الأقسام»') }}</label>
                <select id="cr-nav" name="catrow_nav" class="input">@foreach (\App\Models\OnlineStore::CAT_NAV as $k => $label)<option value="{{ $k }}" @selected($row['nav'] === $k)>{{ __($label) }}</option>@endforeach</select>
                <p class="mt-1 text-xs text-slate-500">{{ __('قائمة الأقسام تحت بعضها بصورها، والسهم يفتح الأقسام الفرعية، وفي أسفلها «بحث متقدم».') }}</p>
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="catrow_nav_top" value="0"><input type="checkbox" name="catrow_nav_top" value="1" @checked($row['nav_top'])> {{ __('أكثر الأقسام منتجات بجانب الزر (الشاشات الواسعة)') }}</label>
        </div>

        <details class="rounded-xl border border-slate-200 text-sm dark:border-slate-700" data-cr-css-help>
            <summary class="cursor-pointer px-3 py-2 font-semibold">{{ __('أسماء الأصناف للـ CSS المخصص') }}</summary>
            <div class="space-y-2 border-t border-slate-200 px-3 py-2 text-xs dark:border-slate-700">
                <p class="text-slate-500">{{ __('أسماء ثابتة لا تتغير، تستعملها في «تخصيص المظهر ← CSS متقدم». مثال:') }}</p>
                <pre dir="ltr" class="overflow-x-auto rounded-lg bg-slate-100 p-2 text-[11px] dark:bg-slate-800">.store-cats-btn { background: #fde68a; }
.store-cat-card .store-cat-name { font-weight: 800; }</pre>
                <dl dir="ltr" class="grid grid-cols-1 gap-x-3 sm:grid-cols-[auto_1fr] sm:gap-y-1">
                    @foreach (['store-cats' => 'زر «الأقسام» واختصاراته في الرأس', 'store-cats-btn' => 'زر «الأقسام» نفسه', 'store-cats-top' => 'اختصارات الأقسام بجانب الزر', 'store-cats-menu' => 'القائمة المنسدلة (وقائمة الجوال)', 'store-cat-panel' => 'مستوى واحد من الأقسام في القائمة', 'store-cat-item' => 'سطر قسم في القائمة', 'store-cat-img' => 'صورة القسم (في كل مكان)', 'store-cat-name' => 'اسم القسم', 'store-cat-count' => 'عدد المنتجات', 'store-cat-search-btn' => 'زر «بحث متقدم»', 'store-cat-search' => 'نافذة البحث المتقدم', 'store-cats-section[data-layout]' => 'قسم «الأقسام» في الرئيسية وقالبه (row وgrid وoverlay وchips)', 'store-cat-card' => 'بطاقة قسم في الرئيسية وصفحة القسم', 'store-subcats' => 'الأقسام الفرعية أعلى صفحة القسم', 'store-cats-bar' => 'شريط الأقسام تحت الرأس', 'store-bar-item' => 'قسم في الشريط (و«المزيد»)', 'store-bar-panel' => 'قائمة فروع القسم في الشريط', 'store-side-cats' => 'شجرة الأقسام في القائمة الجانبية', 'store-tree-item' => 'سطر قسم في الشجرة', 'store-filters' => 'الفلاتر (الجانب ولوحة الجوال)', 'store-filter-chip' => 'خيار متغير في الفلاتر'] as $cls => $what)
                        <dt><code>.{{ $cls }}</code></dt><dd dir="auto" class="text-slate-500">{{ __($what) }}</dd>
                    @endforeach
                </dl>
            </div>
        </details>
    </section>

    <section class="card lg:col-span-3">
        <h2 class="text-base font-bold">{{ __('الأقسام') }}</h2>
        <p class="mt-1 text-xs text-slate-500">{!! __('رتّبها بالأسهم، واختر صورة لكل قسم بمقاس شكلها (:square بكسل للدائرة والمربع، و:wide للمستطيل). بلا صورة تظهر صورة التصنيف، ثم شعار المنشأة. ولا يظهر القسم الذي ليس فيه منتجات.', $cropSizes) !!}</p>
        @if ($cats->isEmpty())
            <div class="mt-3 rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('لا توجد أقسام بعد. أضفها من «الأصناف ← التصنيفات».') }}</div>
        @else
            <ol id="catRow" class="mt-3 divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-700">
                @foreach ($cats as $c)
                    <li class="flex items-center gap-3 p-3" style="padding-inline-start: {{ 0.75 + min($c['depth'], 4) * 1.25 }}rem" data-cr-row>
                        <input type="hidden" data-n="cat" value="{{ $c['cat'] }}">
                        <label class="relative shrink-0 cursor-pointer" title="{{ __('تغيير الصورة') }}">
                            <span class="flex {{ $thumbSize[$row['shape']] }} items-center justify-center overflow-hidden border border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800 {{ $shapeClass[$row['shape']] }}" data-cr-thumb>
                                <img src="{{ $c['image'] ? $store->catImageUrl($c['image']) : ($c['own'] ?? '') }}" alt="" @class(['h-full w-full object-cover', 'hidden' => ! $c['image'] && ! $c['own']])>
                                <span @class(['text-lg font-bold text-slate-300', 'hidden' => $c['image'] || $c['own']])>{{ mb_substr($c['name'], 0, 1) }}</span>
                            </span>
                            <input type="file" data-n="file" accept="image/*" class="sr-only" data-crop="{{ \App\Models\OnlineStore::catCrop($row['shape'], $row['layout']) }}" data-crop-shape="{{ $row['shape'] }}" data-crop-clear data-crop-title="{{ __('صورة القسم') }}">
                        </label>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-medium">{{ $c['name'] }}@if ($c['depth'])<span class="ms-1.5 text-xs font-normal text-slate-400">{{ \Illuminate\Support\Str::beforeLast($c['path'], ' › ') }}</span>@endif</div>
                            <div class="text-xs text-slate-500">{{ app()->isLocale('en') ? $c['count'].' '.($c['count'] == 1 ? 'item' : 'items') : $c['count'].' منتج' }}@if (! $c['count']) · {{ __('لا يظهر') }}@endif</div>
                            @if ($c['image'])<span class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1"><button type="button" class="text-xs font-medium underline-offset-2 hover:underline" data-cr-recrop="{{ $store->catImageUrl($c['image']) }}">{{ __('إعادة القص') }}</button><label class="inline-flex items-center gap-1 text-xs text-slate-500"><input type="checkbox" data-n="remove_image" value="1"> {{ __('حذف الصورة') }}</label></span>@endif
                        </div>
                        <label class="flex items-center gap-1.5 text-xs"><input type="hidden" data-n="on" value="0"><input type="checkbox" data-n="on" value="1" @checked($c['on'])> {{ __('ظاهر') }}</label>
                        <span class="flex gap-1">
                            <button type="button" class="btn btn-ghost !px-2 !py-1" data-cr-move="-1" aria-label="{{ __('أعلى') }}">↑</button>
                            <button type="button" class="btn btn-ghost !px-2 !py-1" data-cr-move="1" aria-label="{{ __('أسفل') }}">↓</button>
                        </span>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>
</div>
<script>
    (() => {
        const list = document.getElementById('catRow');
        const shapes = @json($shapeClass), sizes = @json($thumbSize), crops = @json(\App\Models\OnlineStore::CAT_CROP), overlayCrop = @json(\App\Models\OnlineStore::CAT_CROP_OVERLAY), saved = @json(\App\Models\OnlineStore::catCrop($row['shape'], $row['layout']));
        const color = document.querySelector('[data-cr-color]'), swatch = document.querySelector('[data-cr-swatch]');
        document.querySelectorAll('[data-cr-menu]').forEach(r => r.addEventListener('change', () => {
            document.querySelector('[data-cr-btn]').hidden = r.value === 'bar';
            document.querySelectorAll('[data-cr-menu-hint]').forEach(h => { h.hidden = h.dataset.crMenuHint !== r.value; });
        }));
        document.querySelectorAll('[data-cr-tone]').forEach(r => r.addEventListener('change', () => { color.hidden = r.value !== 'custom'; }));
        color?.addEventListener('input', () => { swatch.style.backgroundColor = color.value; });
        // الشكل (TAS-3764): الصورة المصغّرة وإطار القص يتبعانه فورًا، وتغيّر النسبة يطلب إعادة قص الصور الحالية
        const cls = m => Object.values(m).join(' ').split(' ');
        // وتخطيط «بطاقات بالاسم فوق الصورة» (TAS-3771) بطاقة 4:3 كبيرة، فإطار القص 960×720 أيًّا كان الشكل
        const syncCrop = () => {
            const shape = document.querySelector('[data-cr-shape]:checked')?.value || 'circle', layout = document.querySelector('[name=catrow_layout]:checked')?.value;
            const crop = layout === 'overlay' ? overlayCrop : crops[shape];
            document.querySelectorAll('#catRow input[type=file]').forEach(f => { f.dataset.crop = crop; f.dataset.cropShape = shape; });
            document.querySelector('[data-cr-recrop-hint]')?.classList.toggle('hidden', crop === saved || !document.querySelector('[data-cr-recrop]'));
        };
        document.querySelectorAll('[data-cr-shape]').forEach(r => r.addEventListener('change', () => {
            document.querySelectorAll('[data-cr-thumb]').forEach(t => { t.classList.remove(...cls(shapes), ...cls(sizes)); t.classList.add(shapes[r.value], ...sizes[r.value].split(' ')); });
            syncCrop();
        }));
        document.querySelectorAll('[name=catrow_layout]').forEach(r => r.addEventListener('change', syncCrop));
        if (!list) return;
        list.addEventListener('click', e => {
            // إعادة القص: الصورة الحالية تُفتح في نافذة القص بإطار الشكل المختار، والناتج يُرفع كأنه صورة جديدة
            const rc = e.target.closest('[data-cr-recrop]');
            if (rc) {
                const input = rc.closest('li').querySelector('input[type=file]');
                fetch(rc.dataset.crRecrop).then(res => res.ok ? res.blob() : Promise.reject()).then(blob => {
                    const dt = new DataTransfer();
                    dt.items.add(new File([blob], 'category.' + (blob.type.split('/')[1] || 'webp'), { type: blob.type }));
                    input.files = dt.files;
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                }).catch(() => (window.toast || alert)(@json(__('تعذّرت قراءة الصورة.')), 'error'));
                return;
            }
            const b = e.target.closest('[data-cr-move]'); if (!b) return;
            const li = b.closest('li');
            +b.dataset.crMove < 0 ? li.previousElementSibling && list.insertBefore(li, li.previousElementSibling) : li.nextElementSibling && list.insertBefore(li.nextElementSibling, li);
        });
        list.addEventListener('change', e => {
            if (e.target.type !== 'file' || !e.target.files[0]) return;
            const t = e.target.closest('label').querySelector('[data-cr-thumb]');
            t.querySelector('img').src = URL.createObjectURL(e.target.files[0]); t.querySelector('img').classList.remove('hidden'); t.querySelector('span').classList.add('hidden');
        });
        document.getElementById('designForm').addEventListener('submit', () => {
            [...list.children].forEach((li, i) => li.querySelectorAll('[data-n]').forEach(el => el.name = `catrow[${i}][${el.dataset.n}]`));
        });
    })();
</script>
