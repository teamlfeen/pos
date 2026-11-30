{{-- تصميم المتجر ← صف الأقسام (TAS-2785): الشكل والحجم والعدّاد، وصورة كل قسم وترتيبه وإظهاره --}}
@php
    $shapeClass = ['circle' => 'rounded-full', 'rounded' => 'rounded-2xl', 'square' => 'rounded-none'];
    $catsOn = collect($design['sections'])->firstWhere('key', 'categories')['on'] ?? true;
@endphp
<div class="grid gap-5 lg:grid-cols-5" role="tabpanel" id="panel-categories" aria-labelledby="tab-categories" data-panel="categories" @if ($tab !== 'categories') hidden @endif>
    <input type="hidden" name="catrow_form" value="1">
    <section class="card space-y-4 lg:col-span-2 lg:self-start">
        <div>
            <h2 class="text-base font-bold">{{ __('شكل الصف') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('صف يمرّ أفقيًا في رئيسية المتجر، بعدّاد مثل «1–7 من 15» وأسهم، والضغط على القسم يفتح منتجاته.') }}</p>
            @unless ($catsOn)<p class="mt-2 rounded-lg bg-slate-100 px-3 py-2 text-xs text-slate-700 dark:bg-slate-800 dark:text-slate-200" data-catrow-off>{{ __('قسم «تسوّق حسب التصنيف» مخفي في تبويب «الرئيسية»، فلن يظهر الصف حتى تفعّله.') }}</p>@endunless
        </div>
        <fieldset>
            <legend class="label">{{ __('شكل الصورة') }}</legend>
            <div class="grid grid-cols-3 gap-2">
                @foreach (\App\Models\OnlineStore::CAT_SHAPES as $k => $label)
                    <label class="flex cursor-pointer flex-col items-center gap-2 rounded-xl border border-slate-200 p-3 text-xs has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white">
                        <input type="radio" name="catrow_shape" value="{{ $k }}" class="sr-only" @checked($row['shape'] === $k) data-cr-shape>
                        <span class="size-10 border-2 border-slate-400 bg-slate-100 dark:bg-slate-800 {{ $shapeClass[$k] }}"></span>{{ __($label) }}
                    </label>
                @endforeach
            </div>
        </fieldset>
        <div>
            <label class="label" for="cr-size">{{ __('الحجم') }}</label>
            <select id="cr-size" name="catrow_size" class="input">@foreach (\App\Models\OnlineStore::CAT_SIZES as $k => $label)<option value="{{ $k }}" @selected($row['size'] === $k)>{{ __($label) }}</option>@endforeach</select>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="catrow_count" value="0"><input type="checkbox" name="catrow_count" value="1" @checked($row['count'])> {{ __('عدد المنتجات تحت اسم القسم') }}</label>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="catrow_arrows" value="0"><input type="checkbox" name="catrow_arrows" value="1" @checked($row['arrows'])> {{ __('العدّاد وأسهم التمرير') }}</label>
    </section>

    <section class="card lg:col-span-3">
        <h2 class="text-base font-bold">{{ __('الأقسام') }}</h2>
        <p class="mt-1 text-xs text-slate-500">{{ __('رتّبها بالأسهم، واختر صورة لكل قسم (مربعة، 480×480 بكسل أو أكبر). بلا صورة تظهر صورة أول منتج فيه. ولا يظهر القسم الذي ليس فيه منتجات.') }}</p>
        @if ($cats->isEmpty())
            <div class="mt-3 rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('لا توجد أقسام بعد. أضفها من «الأصناف ← التصنيفات».') }}</div>
        @else
            <ol id="catRow" class="mt-3 divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-slate-800 dark:border-slate-700">
                @foreach ($cats as $c)
                    <li class="flex items-center gap-3 p-3" data-cr-row>
                        <input type="hidden" data-n="cat" value="{{ $c['cat'] }}">
                        <label class="relative shrink-0 cursor-pointer" title="{{ __('تغيير الصورة') }}">
                            <span class="flex size-14 items-center justify-center overflow-hidden border border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800 {{ $shapeClass[$row['shape']] }}" data-cr-thumb>
                                <img src="{{ $c['image'] ? $store->catImageUrl($c['image']) : '' }}" alt="" @class(['h-full w-full object-cover', 'hidden' => ! $c['image']])>
                                <span @class(['text-lg font-bold text-slate-300', 'hidden' => $c['image']])>{{ mb_substr($c['name'], 0, 1) }}</span>
                            </span>
                            <input type="file" data-n="file" accept="image/*" class="sr-only">
                        </label>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-medium">{{ $c['name'] }}</div>
                            <div class="text-xs text-slate-500">{{ app()->isLocale('en') ? $c['count'].' '.($c['count'] == 1 ? 'item' : 'items') : $c['count'].' منتج' }}@if (! $c['count']) · {{ __('لا يظهر') }}@endif</div>
                            @if ($c['image'])<label class="mt-1 inline-flex items-center gap-1 text-xs text-slate-500"><input type="checkbox" data-n="remove_image" value="1"> {{ __('حذف الصورة') }}</label>@endif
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
        const shapes = @json($shapeClass);
        document.querySelectorAll('[data-cr-shape]').forEach(r => r.addEventListener('change', () => document.querySelectorAll('[data-cr-thumb]').forEach(t => { Object.values(shapes).forEach(c => t.classList.remove(c)); t.classList.add(shapes[r.value]); })));
        if (!list) return;
        list.addEventListener('click', e => {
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
