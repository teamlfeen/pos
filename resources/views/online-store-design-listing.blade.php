{{-- تصميم المتجر ← صفحة الأقسام والبحث (TAS-2756): الترتيب الافتراضي، والأعمدة على الجوال والشاشات الواسعة، وعدد المنتجات في الصفحة،
     والفلاتر الظاهرة، وشريط الأقسام الفرعية. طريقة التنقل بين الأقسام في تبويب «صف الأقسام» --}}
@php
    $S = \App\Models\OnlineStore::class;
    $ls = $design['listing'];
@endphp
<div class="grid gap-5 lg:grid-cols-5" role="tabpanel" id="panel-listing" aria-labelledby="tab-listing" data-panel="listing" @if ($tab !== 'listing') hidden @endif>
    <input type="hidden" name="ls_form" value="1">
    <section class="card space-y-4 lg:col-span-2">
        <div>
            <h2 class="text-base font-bold">{{ __('صفحة الأقسام والبحث') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('صفحة كل قسم ونتائج البحث و«كل المنتجات». يغيّر الزائر الترتيب والفلاتر منها، وعلى الجوال تفتح الفلاتر في لوحة من أسفل الشاشة.') }}</p>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <label class="label" for="ls-sort">{{ __('الترتيب الافتراضي') }}</label>
                <select id="ls-sort" name="ls[sort]" class="input">@foreach ($S::LIST_SORTS as $k => $l)<option value="{{ $k }}" @selected($ls['sort'] === $k)>{{ __($l) }}</option>@endforeach</select>
            </div>
            <div>
                <label class="label" for="ls-per">{{ __('المنتجات في الصفحة') }}</label>
                <select id="ls-per" name="ls[per_page]" class="input">@foreach ($S::LIST_PER_PAGE as $n)<option value="{{ $n }}" @selected($ls['per_page'] === $n)>{{ $n }}</option>@endforeach</select>
            </div>
        </div>
        <fieldset>
            <legend class="label">{{ __('الأعمدة على الشاشات الواسعة') }}</legend>
            <div class="flex flex-wrap gap-2">@foreach ($S::LIST_COLS as $n)<label class="chip"><input type="radio" name="ls[cols]" value="{{ $n }}" class="sr-only" @checked($ls['cols'] === $n) data-ls-cols>{{ $n }}</label>@endforeach</div>
        </fieldset>
        <fieldset>
            <legend class="label">{{ __('الأعمدة على الجوال') }}</legend>
            <div class="flex flex-wrap gap-2">
                <label class="chip"><input type="radio" name="ls[cols_mobile]" value="2" class="sr-only" @checked($ls['cols_mobile'] === 2) data-ls-mcols>{{ __('عمودان') }}</label>
                <label class="chip"><input type="radio" name="ls[cols_mobile]" value="1" class="sr-only" @checked($ls['cols_mobile'] === 1) data-ls-mcols>{{ __('عمود واحد بصور كبيرة') }}</label>
            </div>
        </fieldset>
        <fieldset class="border-t border-slate-200 pt-4 dark:border-slate-700">
            <legend class="text-sm font-bold">{{ __('الفلاتر') }}</legend>
            <p class="mb-2 text-xs text-slate-500">{{ __('يظهر الفلتر حين يفيد فقط: السعر حين تختلف الأسعار، والتوفر حين يوجد منتج نفد، وخيار المتغير حين يكون له قيمتان فأكثر.') }}</p>
            <div class="space-y-1.5">
                @foreach ($S::LIST_FILTERS as $k => $l)
                    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="ls[filters][{{ $k }}]" value="0"><input type="checkbox" name="ls[filters][{{ $k }}]" value="1" @checked($ls['filters'][$k]) data-ls-filter="{{ $k }}"> {{ __($l) }}</label>
                @endforeach
            </div>
        </fieldset>
        <label class="flex items-center gap-2 border-t border-slate-200 pt-4 text-sm dark:border-slate-700"><input type="hidden" name="ls[subcats]" value="0"><input type="checkbox" name="ls[subcats]" value="1" @checked($ls['subcats']) data-ls-subcats> {{ __('الأقسام الفرعية بصورها أعلى صفحة القسم') }}</label>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="ls[quick]" value="0"><input type="checkbox" name="ls[quick]" value="1" @checked($ls['quick'])> {{ __('زر «!» للعرض السريع في بطاقة المنتج') }}</label>
        <p class="-mt-2 text-xs text-slate-500">{{ __('يفتح بيانات المنتج وخياراته في نافذة ليضيفه الزائر إلى السلة دون مغادرة الصفحة، في الرئيسية والأقسام والبحث.') }}</p>
        <fieldset class="space-y-3 border-t border-slate-200 pt-4 dark:border-slate-700">
            <legend class="text-sm font-bold">{{ __('رأس الصفحة وشريط الأدوات') }}</legend>
            <p class="-mt-1 text-xs text-slate-500">{{ __('رأس كل قسم فيه زر رجوع واسم القسم وعدد منتجاته، وتحته شريط الترتيب والتصفية وطريقة العرض.') }}</p>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="ls[search]" value="0"><input type="checkbox" name="ls[search]" value="1" @checked($ls['search']) data-ls-search> {{ __('حقل بحث داخل القسم') }}</label>
            <div>
                <span class="label">{{ __('العرض الافتراضي') }}</span>
                <div class="flex flex-wrap gap-2">@foreach ($S::LIST_VIEWS as $k => $l)<label class="chip"><input type="radio" name="ls[view]" value="{{ $k }}" class="sr-only" @checked($ls['view'] === $k) data-ls-view>{{ __($l) }}</label>@endforeach</div>
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="ls[view_toggle]" value="0"><input type="checkbox" name="ls[view_toggle]" value="1" @checked($ls['view_toggle']) data-ls-toggle> {{ __('يبدّل الزائر بين الشبكة والقائمة') }}</label>
            <p class="-mt-2 text-xs text-slate-500">{{ __('يُحفظ اختيار الزائر في جهازه ويبقى في كل الأقسام.') }}</p>
            <div>
                <span class="label">{{ __('شكل شريط الأدوات') }}</span>
                <div class="flex flex-wrap gap-2">@foreach ($S::LIST_TOOLBARS as $k => $l)<label class="chip"><input type="radio" name="ls[toolbar]" value="{{ $k }}" class="sr-only" @checked($ls['toolbar'] === $k) data-ls-toolbar>{{ __($l) }}</label>@endforeach</div>
            </div>
        </fieldset>
        <p class="text-xs text-slate-500">{{ __('طريقة التنقل بين الأقسام (زر، أو شريط تحت الرأس، أو قائمة جانبية) في تبويب «صف الأقسام».') }}</p>
    </section>

    {{-- معاينة تخطيط الصفحة: العمود الجانبي حين توجد فلاتر أو قائمة جانبية، والأعمدة كما اختيرت --}}
    <section class="card lg:col-span-3">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-base font-bold">{{ __('معاينة') }}</h2>
            <div class="flex gap-1 text-xs" role="group" aria-label="{{ __('المقاس') }}">
                <button type="button" class="chip chip-on" aria-pressed="true" data-ls-screen="desktop">{{ __('شاشة واسعة') }}</button>
                <button type="button" class="chip" aria-pressed="false" data-ls-screen="mobile">{{ __('جوال') }}</button>
            </div>
        </div>
        <div class="mx-auto mt-3 overflow-hidden rounded-xl border border-slate-200 bg-slate-50 text-[10px] transition-all dark:border-slate-700 dark:bg-slate-900" data-ls-preview data-menu="{{ $design['catrow']['menu'] }}" aria-hidden="true">
            <div class="flex h-7 items-center gap-1.5 border-b border-slate-200 bg-white px-2 dark:border-slate-700 dark:bg-slate-800"><span class="h-2 w-8 rounded bg-slate-400"></span><span class="ms-auto h-2 w-2 rounded-full bg-slate-300"></span><span class="h-2 w-2 rounded-full bg-slate-300"></span></div>
            <div class="flex h-5 items-center gap-1 border-b border-slate-200 bg-white px-2 dark:border-slate-700 dark:bg-slate-800" data-pv-bar @if ($design['catrow']['menu'] !== 'bar') hidden @endif>@for ($i = 0; $i < 5; $i++)<span class="h-1.5 w-6 rounded bg-slate-300"></span>@endfor<span class="ms-auto font-semibold text-slate-500">{{ __('المزيد') }}</span></div>
            <div class="p-2">
                <div class="mb-1.5 flex items-center gap-1.5"><span class="text-xs leading-none text-slate-500">‹</span><span class="h-2.5 w-16 rounded bg-slate-500"></span></div>
                <div class="mb-1.5 flex h-4 items-center gap-1 rounded-full border border-slate-300 px-1.5 text-slate-400 dark:border-slate-600" data-pv-search>⌕<span class="h-1 w-12 rounded bg-slate-300"></span></div>
                <div class="mb-1.5 flex items-center gap-1 py-0.5" data-pv-toolbar><span class="px-1" data-pv-tool>{{ __('ترتيب حسب:') }} <b>⌄</b></span><span class="ms-auto px-1" data-pv-tool data-pv-filterbtn>{{ __('تصفية') }}</span><span class="flex gap-0.5 px-0.5" data-pv-tool data-pv-toggle><span class="size-2.5 rounded-sm bg-slate-500"></span><span class="size-2.5 rounded-sm bg-slate-300"></span></span></div>
                <div class="mb-1.5 flex gap-1" data-pv-subcats>@for ($i = 0; $i < 5; $i++)<span class="size-5 rounded-md bg-slate-200 dark:bg-slate-700"></span>@endfor</div>
                <div class="flex gap-2">
                    <div class="w-1/4 shrink-0 space-y-1" data-pv-aside>
                        <div class="space-y-0.5" data-pv-tree>@for ($i = 0; $i < 4; $i++)<span class="block h-1.5 rounded bg-slate-400" style="width: {{ 90 - $i * 12 }}%"></span>@endfor</div>
                        <div class="space-y-1 border-t border-slate-200 pt-1 dark:border-slate-700" data-pv-filters>@for ($i = 0; $i < 3; $i++)<span class="block h-3 rounded bg-slate-200 dark:bg-slate-700"></span>@endfor</div>
                    </div>
                    <div class="grid max-h-72 flex-1 content-start gap-1 overflow-hidden" data-pv-grid>@for ($i = 0; $i < 12; $i++)<span class="aspect-[3/4] rounded bg-white shadow-sm ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700"></span>@endfor</div>
                </div>
            </div>
        </div>
    </section>
</div>
<script>
    (() => {
        const pv = document.querySelector('[data-ls-preview]');
        let screen = 'desktop';
        const val = (sel) => document.querySelector(sel + ':checked')?.value;
        const draw = () => {
            const menu = val('[data-cr-menu]') || pv.dataset.menu, mobile = screen === 'mobile';
            const filters = [...document.querySelectorAll('[data-ls-filter]')].some((c) => c.checked);
            const tree = menu === 'sidebar', aside = !mobile && (tree || filters);
            pv.style.maxWidth = mobile ? '15rem' : '';
            pv.querySelector('[data-pv-bar]').hidden = mobile || menu !== 'bar';
            pv.querySelector('[data-pv-aside]').hidden = !aside;
            pv.querySelector('[data-pv-tree]').hidden = !tree;
            pv.querySelector('[data-pv-filters]').hidden = !filters;
            pv.querySelector('[data-pv-filterbtn]').hidden = !filters || aside;
            pv.querySelector('[data-pv-subcats]').hidden = !document.querySelector('[data-ls-subcats]').checked;
            const list = val('[data-ls-view]') === 'list', boxed = val('[data-ls-toolbar]') === 'boxed';
            const cols = list ? (mobile ? 1 : 2) : mobile ? +val('[data-ls-mcols]') : +val('[data-ls-cols]') - (aside ? 1 : 0);
            const grid = pv.querySelector('[data-pv-grid]');
            grid.style.gridTemplateColumns = `repeat(${cols}, minmax(0, 1fr))`;
            grid.querySelectorAll('span').forEach((c) => { c.style.aspectRatio = list ? '4 / 1' : ''; });
            pv.querySelector('[data-pv-search]').hidden = !document.querySelector('[data-ls-search]').checked;
            pv.querySelector('[data-pv-toggle]').hidden = !document.querySelector('[data-ls-toggle]').checked;
            pv.querySelector('[data-pv-toolbar]').classList.toggle('border-y', !boxed);
            pv.querySelectorAll('[data-pv-tool]').forEach((t) => ['rounded-full', 'border', 'border-slate-300'].forEach((c) => t.classList.toggle(c, boxed)));
        };
        document.querySelectorAll('[data-ls-screen]').forEach((b) => b.addEventListener('click', () => {
            screen = b.dataset.lsScreen;
            document.querySelectorAll('[data-ls-screen]').forEach((x) => { x.setAttribute("aria-pressed", x === b ? "true" : "false"); x.classList.toggle("chip-on", x === b); });
            draw();
        }));
        document.getElementById('designForm').addEventListener('change', draw);
        draw();
    })();
</script>
