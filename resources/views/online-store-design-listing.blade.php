{{-- تصميم المتجر ← صفحة الأقسام والبحث (TAS-2756): الترتيب الافتراضي، والأعمدة على الجوال والشاشات الواسعة، وعدد المنتجات في الصفحة،
     والفلاتر الظاهرة، وشريط الأقسام الفرعية. طريقة التنقل بين الأقسام في تبويب «صف الأقسام» --}}
@php
    $S = \App\Models\OnlineStore::class;
    $ls = $design['listing'];
@endphp
<div class="grid gap-5 lg:grid-cols-5" id="panel-listing" data-panel="listing">
    <input type="hidden" name="ls_form" value="1">
    <section class="card space-y-4 lg:col-span-2">
        <div>
            <h2 class="text-base font-bold">{{ __('صفحة الأقسام والبحث') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('صفحة كل قسم ونتائج البحث و«كل المنتجات». يغيّر الزائر الترتيب والفلاتر منها، وعلى الجوال تفتح الفلاتر في لوحة من أسفل الشاشة.') }}</p>
        </div>
        {{-- طريقة عرض الأقسام (TAS-3059) --}}
        <fieldset data-ls-cats-mode>
            <legend class="label">{{ __('طريقة عرض الأقسام') }}</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ($S::CATS_MODES as $k => $l)
                    <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white">
                        <input type="radio" name="ls[cats_mode]" value="{{ $k }}" class="mt-0.5" @checked($ls['cats_mode'] === $k)>
                        <span><span class="block font-bold">{{ __($l) }}</span><span class="mt-0.5 block text-xs text-slate-500">{{ $k === 'single' ? __('يفتح كل قسم في صفحة تعرض منتجاته فقط.') : __('تظهر الأقسام متتالية في صفحة واحدة، وفوقها شريط ينقل الزائر إلى القسم ويبرز القسم الذي يتصفحه.') }}</span></span>
                    </label>
                @endforeach
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ __('البحث والتصفية يعرضان النتائج في صفحة واحدة بأي طريقة.') }}</p>
        </fieldset>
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
        {{-- عدد البطاقات في الصف لكل جهاز (TAS-2935): من بطاقة واحدة، وللبطاقة الواحدة عرضها وتخطيطها --}}
        <fieldset>
            <legend class="label">{{ __('البطاقات في الصف على الشاشات الواسعة') }}</legend>
            <div class="flex flex-wrap gap-2">@foreach ($S::LIST_COLS as $n)<label class="chip min-w-10 justify-center"><input type="radio" name="ls[cols]" value="{{ $n }}" class="sr-only" @checked($ls['cols'] === $n) data-ls-cols>{{ $n }}</label>@endforeach</div>
            <p class="mt-1 text-xs text-slate-500">{{ __('تقل تلقائيًا على الشاشات المتوسطة حتى لا تضيق البطاقة.') }}</p>
        </fieldset>
        <fieldset>
            <legend class="label">{{ __('البطاقات في الصف على الجوال') }}</legend>
            <div class="flex flex-wrap gap-2">@foreach ($S::LIST_COLS_MOBILE as $n)<label class="chip"><input type="radio" name="ls[cols_mobile]" value="{{ $n }}" class="sr-only" @checked($ls['cols_mobile'] === $n) data-ls-mcols>{{ [1 => __('بطاقة واحدة'), 2 => __('بطاقتان'), 3 => __('3 بطاقات')][$n] }}</label>@endforeach</div>
        </fieldset>
        <fieldset class="rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-ls-one @if ($ls['cols'] !== 1 && $ls['cols_mobile'] !== 1) hidden @endif>
            <legend class="px-1 text-sm font-bold">{{ __('البطاقة الواحدة في الصف') }}</legend>
            <div class="label">{{ __('أقصى عرض للبطاقة') }}</div>
            <div class="flex flex-wrap gap-2">@foreach ($S::ONE_WIDTHS as $v => $l)<label class="chip"><input type="radio" name="ls[one_width]" value="{{ $v }}" class="sr-only" @checked($ls['one_width'] === $v) data-ls-onew>{{ __($l) }}@if ($px = $S::ONE_WIDTH_PX[$v]) <bdi class="text-[11px] text-slate-500 tabular-nums">{{ $px }}px</bdi>@endif</label>@endforeach</div>
            <div class="label mt-3">{{ __('التخطيط') }}</div>
            <div class="flex flex-wrap gap-2">@foreach ($S::ONE_LAYOUTS as $v => $l)<label class="chip"><input type="radio" name="ls[one_layout]" value="{{ $v }}" class="sr-only" @checked($ls['one_layout'] === $v) data-ls-onel>{{ __($l) }}</label>@endforeach</div>
            <p class="mt-2 text-xs text-slate-500">{{ __('تتوسط البطاقة الصفحة بهذا العرض، ويسري على صفحة المنتجات والأقسام والبحث والمفضلة وأقسام الرئيسية.') }}</p>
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

    {{-- مصمم بطاقة المنتج (TAS-2841): ما يظهر في البطاقة وشكلها، بمعاينة فورية. البطاقة نفسها في الرئيسية والأقسام والبحث والمفضلة --}}
    @php $cd = $ls['card']; @endphp
    <section class="card space-y-4 lg:col-span-2" data-card-designer>
        <div>
            <h2 class="text-base font-bold">{{ __('بطاقة المنتج') }}</h2>
            <p class="mt-1 text-xs text-slate-500">{{ __('شكل بطاقة المنتج في الرئيسية والأقسام والبحث والمفضلة. يظهر التقييم حين يكون للمنتج تقييم منشور، والشحن المجاني حين يبلغ السعر حدّه في كل مناطق التوصيل.') }}</p>
        </div>
        <fieldset>
            <legend class="label">{{ __('يظهر في البطاقة') }}</legend>
            <div class="grid gap-1.5 sm:grid-cols-2">
                @foreach ($S::CARD_SHOW as $k => $l)
                    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="ls[card][{{ $k }}]" value="0"><input type="checkbox" name="ls[card][{{ $k }}]" value="1" @checked($cd[$k]) data-cd="{{ $k }}"> {{ __($l) }}</label>
                @endforeach
            </div>
        </fieldset>
        <div>
            <label class="label" for="cd-sold-min">{{ __('يظهر عدد المبيعات من') }}</label>
            <select id="cd-sold-min" name="ls[card][sold_min]" class="input">@foreach ($S::CARD_SOLD_MIN as $n)<option value="{{ $n }}" @selected($cd['sold_min'] === $n)>{{ __(':n مرة فأكثر', ['n' => $n]) }}</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500">{{ __('من فواتير المتجر والفروع بعد المرتجعات، ولا يظهر للمنتج الأقل مبيعًا.') }}</p>
        </div>
        @foreach (['frame' => ['CARD_FRAMES', 'إطار البطاقة'], 'cart' => ['CARD_CART', 'زر السلة'], 'align' => ['CARD_ALIGN', 'المحاذاة'], 'radius' => ['CARD_RADIUS', 'الحواف'], 'shadow' => ['CARD_SHADOW', 'الظل'], 'ratio' => ['CARD_RATIOS', 'نسبة الصورة'], 'actions' => ['CARD_ACTIONS', 'زرا المفضلة والعرض السريع']] as $k => [$const, $label])
            <fieldset>
                <legend class="label">{{ __($label) }}</legend>
                <div class="flex flex-wrap gap-2">@foreach (constant($S.'::'.$const) as $v => $l)<label class="chip"><input type="radio" name="ls[card][{{ $k }}]" value="{{ $v }}" class="sr-only" @checked($cd[$k] === $v) data-cd-{{ $k }}>{{ __($l) }}</label>@endforeach</div>
            </fieldset>
        @endforeach
        {{-- الخيارات على البطاقة: الشكل والحجم والموضع والحد وطريقة التبديل، لكل جهاز (TAS-2936) --}}
        <fieldset class="space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-800" data-cd-sw>
            <legend class="px-1 text-sm font-bold">{{ __('الألوان والخيارات على البطاقة') }}</legend>
            @foreach (['sw_shape' => ['SW_SHAPES', 'الشكل'], 'sw_size' => ['SW_SIZES', 'الحجم'], 'sw_place' => ['SW_PLACES', 'الموضع'], 'sw_switch' => ['SW_SWITCH', 'تبديل الصورة']] as $k => [$const, $label])
                <div>
                    <div class="label">{{ __($label) }}</div>
                    <div class="flex flex-wrap gap-2">@foreach (constant($S.'::'.$const) as $v => $l)<label class="chip"><input type="radio" name="ls[card][{{ $k }}]" value="{{ $v }}" class="sr-only" @checked($cd[$k] === $v) data-cd-{{ $k }}>{{ __($l) }}</label>@endforeach</div>
                </div>
            @endforeach
            <div>
                <label class="label" for="cd-sw-max">{{ __('أقصى عدد ظاهر') }}</label>
                <select id="cd-sw-max" name="ls[card][sw_max]" class="input" data-cd-sw-max>@foreach ($S::SW_MAX as $n)<option value="{{ $n }}" @selected($cd['sw_max'] === $n)>{{ __(':n ثم «+الباقي»', ['n' => $n]) }}</option>@endforeach</select>
            </div>
            <p class="text-xs text-slate-500">{{ __('«صورة مصغرة» تعرض صورة كل لون إن كانت له صورة، وإلا دائرة اللون. والمقاسات أزرار نصية دائمًا. «بمرور المؤشر» يبدّل الصورة والسعر على الكمبيوتر، ويبقى الضغط على الجوال.') }}</p>
        </fieldset>
        {{-- أبعاد البطاقة وألوانها (TAS-2923) --}}
        @foreach (['pad' => [\App\Services\StoreLook::CARD_PADS, 'المسافة الداخلية'], 'fit' => [\App\Services\StoreLook::CARD_FITS, 'ملء الصورة']] as $k => [$list, $label])
            <fieldset>
                <legend class="label">{{ __($label) }}</legend>
                <div class="flex flex-wrap gap-2">@foreach ($list as $v => $l)<label class="chip"><input type="radio" name="ls[card][{{ $k }}]" value="{{ $v }}" class="sr-only" @checked($cd[$k] === $v) data-cd-{{ $k }}>{{ __($l) }}</label>@endforeach</div>
            </fieldset>
        @endforeach
        <fieldset>
            <legend class="label">{{ __('ألوان البطاقة') }}</legend>
            <div class="grid gap-x-6 gap-y-1 sm:grid-cols-2">
                @include('online-store-color-field', ['base' => 'ls[card]', 'key' => 'bg', 'value' => $cd['bg'], 'label' => __('الخلفية (فاتح)'), 'default' => '#ffffff'])
                @include('online-store-color-field', ['base' => 'ls[card]', 'key' => 'bg_dark', 'value' => $cd['bg_dark'], 'label' => __('الخلفية (داكن)'), 'default' => '#18181b'])
                @include('online-store-color-field', ['base' => 'ls[card]', 'key' => 'fg', 'value' => $cd['fg'], 'label' => __('النص (فاتح)'), 'default' => '#111111'])
                @include('online-store-color-field', ['base' => 'ls[card]', 'key' => 'border', 'value' => $cd['border'], 'label' => __('الإطار'), 'default' => '#e4e4e7'])
            </div>
        </fieldset>
        {{-- زر «أضف للسلة» (TAS-2976) --}}
        <fieldset>
            <legend class="label">{{ __('زر «أضف للسلة»') }}</legend>
            <div class="grid gap-x-6 gap-y-1 sm:grid-cols-2">
                @include('online-store-color-field', ['base' => 'ls[card]', 'key' => 'btn_bg', 'value' => $cd['btn_bg'], 'label' => __('اللون (فاتح)'), 'default' => '#111111'])
                @include('online-store-color-field', ['base' => 'ls[card]', 'key' => 'btn_bg_dark', 'value' => $cd['btn_bg_dark'], 'label' => __('اللون (داكن)'), 'default' => '#ffffff'])
            </div>
            @foreach (['btn' => \App\Services\StoreLook::CARD_BTN_STYLES, 'btn_shape' => \App\Services\StoreLook::CARD_BTN_SHAPES] as $k => $list)
                <div class="mt-2 flex flex-wrap gap-2">@foreach ($list as $v => $l)<label class="chip"><input type="radio" name="ls[card][{{ $k }}]" value="{{ $v }}" class="sr-only" @checked($cd[$k] === $v) data-cd-{{ $k }}>{{ __($l) }}</label>@endforeach</div>
            @endforeach
            <p class="mt-1 text-xs text-slate-500">{{ __('بلا لون يتبع لون الهوية. لون النص يُحسب تلقائيًا ليبقى مقروءًا.') }}</p>
        </fieldset>
        <p class="text-xs text-slate-500">{{ __('الخيارات على البطاقة يغيّر اختيارها الصورة والسعر. للمنتج بخيار واحد يضيف الزائر المتغير المختار إلى السلة من البطاقة.') }}</p>
    </section>
    <section class="card lg:col-span-3">
        <h2 class="text-base font-bold">{{ __('معاينة البطاقة') }}</h2>
        <div class="mt-3 grid grid-cols-2 gap-3 rounded-xl bg-slate-50 p-3 sm:grid-cols-3 dark:bg-slate-950" aria-hidden="true" data-cd-preview>
            @foreach ([['name' => __('قميص قطني'), 'price' => '89.00', 'was' => '119.00', 'colors' => ['#111111', '#ffffff', '#2563eb', '#dc2626'], 'sale' => true, 'new' => false, 'variants' => true], ['name' => __('حذاء رياضي'), 'price' => '249.00', 'was' => null, 'sizes' => ['40', '41', '42', '43', '44', '45', '46'], 'sale' => false, 'new' => true, 'variants' => true], ['name' => __('ساعة يد'), 'price' => '399.00', 'was' => null, 'sale' => false, 'new' => false, 'variants' => false]] as $i => $x)
                <div @class(['group relative flex flex-col overflow-hidden border border-slate-200 bg-white text-start dark:border-slate-800 dark:bg-slate-900', 'max-sm:hidden' => $i === 2]) data-pc>
                    <div class="relative bg-slate-100 dark:bg-slate-800" data-pc-media>
                        <span class="absolute inset-[18%] rounded-xl bg-slate-300 transition dark:bg-slate-600" data-pc-img></span>
                        <span class="absolute inset-[18%] rounded-xl bg-slate-400 opacity-0 transition group-hover:opacity-100 dark:bg-slate-500" data-pc-img2></span>
                        <div class="absolute start-1.5 top-1.5 flex flex-col items-start gap-1 text-[10px]">
                            @if ($x['sale'])<span class="rounded-full bg-rose-600 px-1.5 font-bold text-white" data-pc-sale>{{ __('خصم :n٪', ['n' => 25]) }}</span>@endif
                            @if ($x['new'])<span class="rounded-full bg-slate-900 px-1.5 text-white dark:bg-white dark:text-slate-900" data-pc-new>{{ __('جديد') }}</span>@endif
                        </div>
                        <div class="absolute end-1.5 top-1.5 flex flex-col gap-1" data-pc-acts="image"><span class="grid size-6 place-items-center rounded-full bg-white text-[11px] text-slate-500 ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-700" data-pc-fav>♡</span><span class="grid size-6 place-items-center rounded-full bg-white text-[11px] text-slate-500 ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-700" data-pc-quick>!</span></div>
                        <span class="absolute inset-x-1.5 bottom-1.5 rounded-lg bg-slate-900 py-1 text-center text-[11px] font-semibold text-white dark:bg-white dark:text-slate-900" data-pc-cart-image @unless ($x['variants']) data-pc-btn @endunless>{{ $x['variants'] ? __('اختر الخيارات') : __('أضف للسلة') }}</span>
                    </div>
                    <div class="flex flex-1 flex-col p-2 text-xs" data-pc-body>
                        <span class="flex items-start gap-1" data-pc-name><span class="min-w-0 flex-1 font-medium">{{ $x['name'] }}</span><span class="flex shrink-0 gap-0.5" data-pc-acts="name"><span class="grid size-6 place-items-center rounded-full bg-white text-[11px] text-slate-500 ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-700" data-pc-fav>♡</span><span class="grid size-6 place-items-center rounded-full bg-white text-[11px] text-slate-500 ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-700" data-pc-quick>!</span></span></span>
                        <span class="mt-0.5 flex items-center gap-1" data-pc-rating><span class="text-amber-400">★</span><b class="tabular-nums">4.7</b><span class="text-slate-500 tabular-nums" data-pc-rating-count>(128)</span></span>
                        @if (isset($x['colors']))<span class="mt-1 flex flex-wrap items-center gap-1" data-pc-swatches>@foreach ($x['colors'] as $col)<span class="size-3.5 rounded-full ring-1 ring-slate-300 dark:ring-slate-600" style="background: {{ $col }}" data-pc-sw="color"></span>@endforeach<bdi dir="ltr" class="text-[10px] text-slate-500" data-pc-more></bdi></span>@endif
                        @if (isset($x['sizes']))<span class="mt-1 flex flex-wrap items-center gap-1 text-[10px]" data-pc-swatches>@foreach ($x['sizes'] as $sz)<span class="rounded border border-slate-300 px-1 dark:border-slate-600" data-pc-sw="text">{{ $sz }}</span>@endforeach<bdi dir="ltr" class="text-slate-500" data-pc-more></bdi></span>@endif
                        <span class="mt-1 flex items-center gap-1 font-bold tabular-nums" data-pc-price-row><span class="flex-1">@if ($x['variants'])<span class="font-normal text-slate-500" data-pc-from>{{ __('يبدأ من') }} </span>@endif{{ $x['price'] }}@if ($x['was']) <s class="font-normal text-slate-400">{{ $x['was'] }}</s>@endif</span><span class="grid size-6 place-items-center rounded-full bg-slate-900 text-[10px] text-white dark:bg-white dark:text-slate-900" data-pc-cart-icon>+</span></span>
                        <span class="text-[10px] text-slate-500"><span data-pc-sold>{{ __('تم شراؤه :n مرة', ['n' => 320]) }}</span> <span class="text-emerald-700 dark:text-emerald-400" data-pc-free>{{ __('شحن مجاني') }}</span></span>
                        <span class="mt-2 rounded-lg py-1 text-center text-[11px] font-semibold {{ $x['variants'] ? 'border border-slate-300 dark:border-slate-600' : 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' }}" data-pc-cart-below @unless ($x['variants']) data-pc-btn @endunless>{{ $x['variants'] ? __('اختر الخيارات') : __('أضف للسلة') }}</span>
                    </div>
                </div>
            @endforeach
        </div>
        {{-- البطاقة في عرض القائمة: الصورة صغيرة، والزران على زاويتها أو بجوار الاسم (TAS-2925) --}}
        <div class="mt-3 rounded-xl bg-slate-50 p-3 dark:bg-slate-950" aria-hidden="true">
            <div class="mb-1.5 text-[11px] font-semibold text-slate-500">{{ __('عرض القائمة') }}</div>
            <div class="flex overflow-hidden border border-slate-200 bg-white text-xs dark:border-slate-800 dark:bg-slate-900" data-pc data-pc-row>
                <div class="relative w-24 shrink-0 bg-slate-100 dark:bg-slate-800" data-pc-media>
                    <span class="absolute inset-[18%] rounded-xl bg-slate-300 dark:bg-slate-600" data-pc-img></span>
                    <div class="absolute end-1 top-1 flex flex-col gap-1" data-pc-acts="image"><span class="grid size-6 place-items-center rounded-full bg-white text-[11px] text-slate-500 ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-700" data-pc-fav>♡</span><span class="grid size-6 place-items-center rounded-full bg-white text-[11px] text-slate-500 ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-700" data-pc-quick>!</span></div>
                </div>
                <div class="flex min-w-0 flex-1 flex-col p-2" data-pc-body>
                    <span class="flex items-start gap-1" data-pc-name><span class="min-w-0 flex-1 font-medium">{{ __('حقيبة تدريبية متكاملة') }}</span><span class="flex shrink-0 gap-0.5" data-pc-acts="name"><span class="grid size-6 place-items-center rounded-full bg-white text-[11px] text-slate-500 ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-700" data-pc-fav>♡</span><span class="grid size-6 place-items-center rounded-full bg-white text-[11px] text-slate-500 ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-700" data-pc-quick>!</span></span></span>
                    <span class="mt-1 font-bold tabular-nums">400.00</span>
                    <span class="mt-2 max-w-40 rounded-lg bg-slate-900 py-1 text-center text-[11px] font-semibold text-white dark:bg-white dark:text-slate-900">{{ __('أضف للسلة') }}</span>
                </div>
            </div>
        </div>
        <p class="mt-2 text-xs text-slate-500">{{ __('مرّر المؤشر على البطاقة لترى الصورة الثانية.') }}</p>
    </section>
</div>
<script>
    // معاينة بطاقة المنتج (TAS-2841)
    (() => {
        const box = document.querySelector('[data-cd-preview]').closest('section'); // البطاقات وصف عرض القائمة
        const on = (k) => document.querySelector(`[data-cd="${k}"]`).checked;
        const val = (k) => document.querySelector(`[data-cd-${k}]:checked`)?.value;
        const show = (sel, v) => box.querySelectorAll(sel).forEach((el) => { el.hidden = !v; });
        const draw = () => {
            const cart = val('cart'), center = val('align') === 'center';
            show('[data-pc-rating]', on('rating')); show('[data-pc-rating-count]', on('rating_count')); show('[data-pc-sold]', on('sold')); show('[data-pc-free]', on('free_ship'));
            show('[data-pc-from]', on('from')); show('[data-pc-new]', on('badge_new')); show('[data-pc-sale]', on('badge_sale')); show('[data-pc-fav]', on('fav'));
            show('[data-pc-img2]', on('hover')); show('[data-pc-swatches]', on('swatches')); show('[data-pc-quick]', document.querySelector('input[type=checkbox][name="ls[quick]"]').checked);
            show('[data-pc-acts="image"]', val('actions') === 'image'); show('[data-pc-acts="name"]', val('actions') === 'name');
            show('[data-pc-cart-below]', cart === 'below'); show('[data-pc-cart-image]', cart === 'image'); show('[data-pc-cart-icon]', cart === 'icon');
            box.querySelectorAll('[data-pc]').forEach((c) => {
                c.style.borderRadius = {none: '0', md: '.5rem', lg: '1rem'}[val('radius')];
                // الإطار (TAS-2935): بلا إطار = الصورة بحوافها والنص بلا خلفية، والظل الناعم بلا خط
                const frame = val('frame') || 'line', media = c.querySelector('[data-pc-media]');
                c.style.borderWidth = frame === 'line' ? '' : '0';
                c.style.overflow = frame === 'none' ? 'visible' : '';
                media.style.borderRadius = frame === 'none' ? c.style.borderRadius : ''; media.style.overflow = 'hidden';
                c.style.boxShadow = frame === 'shadow' ? '0 6px 24px -8px rgb(15 23 42 / .25)' : frame === 'line' && val('shadow') === 'always' ? '0 4px 12px rgb(0 0 0 / .12)' : '';
                if (!c.hasAttribute('data-pc-row')) c.querySelector('[data-pc-media]').style.aspectRatio = {square: '1 / 1', portrait: '3 / 4', landscape: '4 / 3'}[val('ratio')];
                const body = c.querySelector('[data-pc-body]');
                body.style.textAlign = center ? 'center' : ''; body.style.alignItems = center ? 'center' : '';
                body.querySelectorAll('[data-pc-swatches]').forEach((s) => { s.style.justifyContent = center ? 'center' : ''; });
                // الألوان والمسافة الداخلية (TAS-2923)؛ معاينة الوضع الحالي للوحة
                const dark = document.documentElement.classList.contains('dark'), bg = col(dark ? 'bg_dark' : 'bg');
                c.style.backgroundColor = frame === 'none' ? (bg || 'transparent') : (bg || ''); c.style.color = (!dark && col('fg')) || '';
                c.style.borderColor = col('border') || '';
                body.style.padding = {sm: '.5rem', md: '', lg: '1rem'}[val('pad')] || '';
                if (frame === 'none') body.style.paddingInline = '0';
                c.querySelector('[data-pc-img]').style.inset = val('fit') === 'cover' ? '0' : '';
                // زر «أضف للسلة» (TAS-2976)
                const bc = col(dark ? 'btn_bg_dark' : 'btn_bg') || (dark ? col('btn_bg') : null), outline = val('btn') === 'outline';
                c.querySelectorAll('[data-pc-btn]').forEach((b) => {
                    b.style.backgroundColor = outline ? 'transparent' : (bc || '');
                    b.style.border = outline ? `1.5px solid ${bc || 'currentColor'}` : '';
                    b.style.color = outline ? (bc || 'inherit') : (bc ? onColor(bc) : '');
                    b.style.borderRadius = {pill: '999px', rounded: '.5rem', square: '0'}[val('btn_shape')] || '';
                });
                // الخيارات على البطاقة (TAS-2936): الشكل والحجم والحد، وعلى الصورة أو تحت الاسم
                const sw = c.querySelector('[data-pc-swatches]');
                if (sw) {
                    const max = +document.querySelector('[data-cd-sw-max]').value, items = [...sw.querySelectorAll('[data-pc-sw]')];
                    const px = {sm: 12, md: 15, lg: 21}[val('sw_size')], thumb = val('sw_shape') === 'thumb';
                    items.forEach((it, i) => {
                        it.hidden = i >= max;
                        if (it.dataset.pcSw === 'color') { it.style.width = it.style.height = (thumb ? px + 5 : px) + 'px'; it.style.borderRadius = thumb ? '4px' : '999px'; }
                        else it.style.fontSize = {sm: '9px', md: '10px', lg: '12px'}[val('sw_size')];
                    });
                    const more = sw.querySelector('[data-pc-more]');
                    more.textContent = items.length > max ? '+' + (items.length - max) : '';
                    const onImg = val('sw_place') === 'image', media = c.querySelector('[data-pc-media]');
                    sw._home ??= sw.parentNode; sw._next ??= sw.nextSibling;
                    if (onImg && sw.parentNode !== media) media.append(sw); else if (!onImg && sw.parentNode === media) sw._home.insertBefore(sw, sw._next);
                    Object.assign(sw.style, onImg ? {position: 'absolute', insetInline: '15%', bottom: cart === 'image' ? '2.1rem' : '.4rem', justifyContent: 'center', background: 'rgb(255 255 255 / .9)', borderRadius: '999px', padding: '2px 4px', marginTop: '0', flexWrap: 'nowrap'} : {position: '', insetInline: '', bottom: '', background: '', borderRadius: '', padding: '', marginTop: '', flexWrap: ''});
                    if (!onImg) sw.style.justifyContent = center ? 'center' : '';
                }
            });
        };
        const onColor = (hex) => { const n = parseInt(hex.slice(1), 16), l = (0.299 * (n >> 16) + 0.587 * (n >> 8 & 255) + 0.114 * (n & 255)) / 255; return l > 0.6 ? '#111111' : '#ffffff'; };
        const col = (k) => document.querySelector(`[name="ls[card][${k}_on]"]`)?.checked ? document.querySelector(`[name="ls[card][${k}]"]`).value : null;
        document.getElementById('designForm').addEventListener('change', draw);
        document.getElementById('designForm').addEventListener('input', draw);
        draw();
    })();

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
            // البطاقة الواحدة في الصف (TAS-2935): عرضها الأقصى في الوسط، والصورة بجانب النص تجعلها أعرض من طولها
            const one = !list && cols === 1, mcols = +val('[data-ls-mcols]'), dcols = +val('[data-ls-cols]');
            document.querySelector('[data-ls-one]').hidden = mcols !== 1 && dcols !== 1;
            grid.style.maxWidth = one ? {sm: '45%', md: '65%', lg: '85%', full: ''}[val('[data-ls-onew]')] : '';
            grid.style.marginInline = one ? 'auto' : '';
            grid.querySelectorAll('span').forEach((c) => { c.style.aspectRatio = list ? '4 / 1' : one && val('[data-ls-onel]') === 'side' ? '5 / 2' : ''; });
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
