{{-- مقارنة المنتجات و«شوهدت مؤخرًا» (TAS-2936): الأقسام التي تُقارن منتجاتها، والصفوف، وطريقة فتح الصفحة --}}
@php
    use App\Services\StoreCompare;
    $chosen = old('cats', $set['cats']);
    $vehRows = ['vehicle', 'features'];
@endphp
<x-layouts.app :title="__('مقارنة المنتجات').' — '.$store->name" :subtitle="__('يقارن العميل حتى :n منتجات من القسم نفسه في جدول واحد. فعّلها للأقسام التي يقارن فيها الناس عادةً، مثل السيارات والجوالات والأجهزة.', ['n' => StoreCompare::MAX])">
    <x-slot:actions>
        <a href="{{ route('online-stores.index') }}" class="btn btn-ghost">{{ __('المتاجر') }}</a>
        @if ($set['on'] && $set['cats'])<a href="{{ \App\Support\StoreDomain::route('store.compare', $store->slug) }}" target="_blank" class="btn btn-ghost" data-compare-preview>{{ __('صفحة المقارنة') }} ↗</a>@endif
    </x-slot:actions>

    <form method="POST" action="{{ route('online-stores.compare.update', $store) }}" class="grid gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]" data-compare-form>
        @csrf @method('PUT')
        <div class="space-y-4">
            <section class="card space-y-3">
                <label class="fd-check"><input type="checkbox" name="on" value="1" @checked(old('on', $set['on'])) data-cmp-on>
                    <span><span class="block font-medium">{{ __('تفعيل المقارنة') }}</span><span class="text-xs text-slate-500">{{ __('يظهر «قارن» في بطاقة المنتج وصفحته للأقسام المختارة فقط، ومعه شريط أسفل الشاشة وصفحة مقارنة برابط يُشارك.') }}</span></span></label>
            </section>

            <section class="card space-y-3" data-cmp-cats>
                <div class="flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold">{{ __('الأقسام التي تُقارن منتجاتها') }}</h2>
                        <p class="mt-1 text-xs text-slate-500">{{ __('القسم يشمل أقسامه الفرعية، ومنتجاته تُقارن معًا فقط. اختر «جوالات» لتقارن كل الجوالات، أو أقسامها الفرعية لتقارن كل نوع وحده.') }}</p>
                    </div>
                    <span class="text-xs text-slate-500" data-cmp-count></span>
                </div>
                @if ($cats->isEmpty())
                    <p class="rounded-xl bg-slate-50 p-4 text-sm text-slate-500 dark:bg-slate-800/60">{{ __('لا أقسام بعد. أضف أقسامًا للمنتجات أولًا.') }} <a href="{{ route('products') }}" class="font-semibold underline">{{ __('الأقسام') }}</a></p>
                @else
                    <input type="search" class="input" placeholder="{{ __('ابحث عن قسم…') }}" aria-label="{{ __('ابحث عن قسم') }}" data-cmp-search>
                    <ul class="max-h-[26rem] space-y-0.5 overflow-y-auto rounded-xl border border-slate-200 p-1.5 dark:border-slate-800" data-cmp-list>
                        @foreach ($cats as $c)
                            @php $depth = substr_count($c->path_label, ' › '); @endphp
                            <li data-cmp-cat data-path="{{ mb_strtolower($c->path_label) }}">
                                <label class="flex cursor-pointer items-center gap-2.5 rounded-lg px-2 py-1.5 text-sm hover:bg-slate-50 has-checked:bg-slate-100 dark:hover:bg-slate-800/60 dark:has-checked:bg-slate-800" style="padding-inline-start: {{ 0.5 + $depth * 1.25 }}rem">
                                    <input type="checkbox" name="cats[]" value="{{ $c->public_id }}" class="size-4 shrink-0 accent-slate-900 dark:accent-white" @checked(in_array($c->public_id, $chosen, true)) data-depth="{{ $depth }}" data-id="{{ $c->id }}" data-parent="{{ $c->parent_id }}">
                                    <span class="min-w-0 flex-1 truncate @if (! $depth) font-medium @endif">{{ $c->label() }}</span>
                                    <span class="shrink-0 text-xs tabular-nums text-slate-500">{{ trans_choice('{0} بلا منتجات|{1} منتج واحد|{2} منتجان|[3,10] :count منتجات|[11,*] :count منتجًا', $counts[$c->id] ?? 0) }}</span>
                                </label>
                            </li>
                        @endforeach
                    </ul>
                    <p class="text-xs text-slate-500" data-cmp-nested hidden>{{ __('قسم فرعي مختار مع قسمه الأب: منتجاته تُقارن مع منتجات القسم الأب كله.') }}</p>
                @endif
            </section>

            <section class="card space-y-3">
                <div>
                    <h2 class="text-base font-bold">{{ __('صفوف المقارنة') }}</h2>
                    <p class="mt-1 text-xs text-slate-500">{{ __('الصف الفارغ في كل المنتجات لا يظهر، والمختلف بينها يُظلَّل.') }}</p>
                </div>
                <div class="grid gap-1.5 sm:grid-cols-2">
                    @foreach (StoreCompare::FIELDS as $k => $l)
                        @continue(in_array($k, $vehRows, true) && ! $vehicles)
                        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="fields[{{ $k }}]" value="1" class="mt-0.5 size-4 shrink-0 accent-slate-900 dark:accent-white" @checked(old('fields.'.$k, $set['fields'][$k]))> {{ __($l) }}</label>
                    @endforeach
                </div>
                @if ($vehicles)
                    <p class="rounded-xl bg-slate-50 p-3 text-xs text-slate-600 dark:bg-slate-800/60 dark:text-slate-300">
                        {{ __('مواصفات السيارات المعلّمة للمقارنة الآن (:n):', ['n' => $vehFields->count()]) }} <span class="font-medium">{{ $vehFields->take(12)->join('، ') }}{{ $vehFields->count() > 12 ? '…' : '' }}</span>.
                        <a href="{{ route('vehicles.settings') }}" class="font-semibold underline">{{ __('عدّلها من قالب المواصفات') }}</a>
                    </p>
                @endif
                <p class="text-xs text-slate-500">{{ __('«المواصفات المكتوبة في المنتج» هي جدول المواصفات في صفحة المنتج (مثل الشاشة والذاكرة والبطارية)، ويظهر كل عنوان فيها صفًّا.') }}</p>
            </section>
        </div>

        <div class="space-y-4">
            <section class="card space-y-3">
                <h2 class="text-base font-bold">{{ __('صفحة المقارنة') }}</h2>
                <label class="fd-check"><input type="checkbox" name="diff" value="1" @checked(old('diff', $set['diff']))>
                    <span><span class="block font-medium">{{ __('تُفتح على «الفروق فقط»') }}</span><span class="text-xs text-slate-500">{{ __('يخفي الصفوف المتطابقة، ويستطيع العميل إظهارها.') }}</span></span></label>
                {{-- معاينة مبسطة لشريط المقارنة والجدول --}}
                <div class="rounded-xl bg-slate-50 p-3 text-[11px] dark:bg-slate-950" aria-hidden="true">
                    <div class="grid grid-cols-[4.5rem_repeat(3,minmax(0,1fr))] overflow-hidden rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                        <span class="border-b border-slate-200 p-1.5 dark:border-slate-800"></span>
                        @foreach ([__('منتج أ'), __('منتج ب'), __('منتج ج')] as $p)<span class="border-b border-s border-slate-200 p-1.5 dark:border-slate-800"><span class="mb-1 block aspect-square rounded bg-slate-200 dark:bg-slate-700"></span><b>{{ $p }}</b></span>@endforeach
                        @foreach ([[__('السعر'), ['3,499', '4,199', '2,899'], true], [__('الماركة'), [__('أبل'), __('سامسونج'), __('شاومي')], true], [__('الذاكرة'), ['256GB', '256GB', '128GB'], true], [__('الضمان'), [__('سنتان'), __('سنتان'), __('سنتان')], false]] as [$l, $v, $diff])
                            <span @class(['border-b border-slate-200 p-1.5 font-medium text-slate-500 dark:border-slate-800', 'bg-slate-100 dark:bg-slate-800' => $diff])>{{ $l }}</span>
                            @foreach ($v as $x)<span @class(['border-b border-s border-slate-200 p-1.5 dark:border-slate-800', 'bg-slate-100 dark:bg-slate-800' => $diff])>{{ $x }}</span>@endforeach
                        @endforeach
                    </div>
                    <div class="mt-2 flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white p-1.5 dark:border-slate-800 dark:bg-slate-900">
                        <span class="size-5 rounded-full bg-slate-200 dark:bg-slate-700"></span><span class="size-5 rounded-full bg-slate-200 dark:bg-slate-700"></span><span class="rounded-full border border-dashed border-slate-300 px-1.5 text-slate-500 dark:border-slate-700">{{ __('أضف المزيد') }}</span>
                        <span class="ms-auto rounded-md bg-slate-900 px-2 py-0.5 font-semibold text-white dark:bg-white dark:text-slate-900">{{ __('قارن الآن') }} (2)</span>
                    </div>
                </div>
            </section>

            <section class="card space-y-3">
                <h2 class="text-base font-bold">{{ __('شوهدت مؤخرًا') }}</h2>
                <label class="fd-check"><input type="checkbox" name="recent" value="1" @checked(old('recent', $set['recent']))>
                    <span><span class="block font-medium">{{ __('إظهار «شوهدت مؤخرًا»') }}</span><span class="text-xs text-slate-500">{{ __('صف بآخر المنتجات التي فتحها العميل، في صفحة المنتج وآخر الرئيسية. يُحفظ على جهازه فقط.') }}</span></span></label>
                <div>
                    <label class="label" for="cmp-recent-count">{{ __('عدد المنتجات') }}</label>
                    <select id="cmp-recent-count" name="recent_count" class="input">@foreach (StoreCompare::RECENT_COUNTS as $n)<option value="{{ $n }}" @selected((int) old('recent_count', $set['recent_count']) === $n)>{{ $n }}</option>@endforeach</select>
                </div>
            </section>

            <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        </div>
    </form>

    <script>
        (() => {
            const form = document.querySelector('[data-compare-form]'), list = form.querySelector('[data-cmp-list]');
            if (!list) return;
            const boxes = [...list.querySelectorAll('input[name="cats[]"]')], byId = Object.fromEntries(boxes.map(b => [b.dataset.id, b]));
            const count = () => {
                const on = boxes.filter(b => b.checked);
                form.querySelector('[data-cmp-count]').textContent = on.length ? __(':n مختار').replace(':n', on.length) : '';
                // فرع مختار مع أب مختار: تنبيه أن الأب يجمعهما
                const nested = on.some(b => { for (let p = byId[b.dataset.parent]; p; p = byId[p.dataset.parent]) if (p.checked) return true; return false; });
                form.querySelector('[data-cmp-nested]').hidden = !nested;
            };
            list.addEventListener('change', count); count();
            form.querySelector('[data-cmp-search]').addEventListener('input', e => {
                const q = e.target.value.trim().toLowerCase();
                list.querySelectorAll('[data-cmp-cat]').forEach(li => { li.hidden = q !== '' && !li.dataset.path.includes(q); });
            });
        })();
    </script>
</x-layouts.app>
