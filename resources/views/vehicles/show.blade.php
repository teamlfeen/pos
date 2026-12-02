@php
    use App\Support\Vehicles;
    $en = app()->getLocale() === 'en';
    $lbl = fn ($x) => $en && ! empty($x['label_en']) ? $x['label_en'] : $x['label'];
    $groups = collect($settings['groups'])->reject(fn ($g) => $g['hidden']);
    $trimFields = $groups->flatMap(fn ($g) => collect($g['fields'])->reject(fn ($f) => $f['hidden'])->where('trim', true));
    $catCounts = collect($photos)->countBy('cat');
@endphp
<x-layouts.app :title="$car->name">
    <x-slot:subtitle>{{ $car->brand?->name ? $car->brand->name.' · ' : '' }}{{ __(Vehicles::CONDITIONS[$data['condition']]) }}@if ($car->variants->isNotEmpty()) · {{ __(':n فئة', ['n' => $trims->count()]) }} · {{ __(':n متغير', ['n' => $car->variants->count()]) }}@endif</x-slot:subtitle>
    <x-slot:actions>
        <button type="button" class="btn btn-ghost" onclick="openForm('dlg-sheet')" data-open-sheet>{{ __('ورقة السعر') }}</button>
        <a href="{{ route('vehicles.leads') }}" class="btn btn-ghost">{{ __('طلبات العملاء') }}</a>
        <a href="{{ route('products.show', $car) }}" class="btn btn-ghost">{{ __('بطاقة الصنف') }}</a>
        <x-menu :label="__('المزيد')">
            <form method="POST" action="{{ route('vehicles.destroy', $car) }}" onsubmit="return confirm(@js(__('يخرج الصنف من قسم السيارات وتُحذف مواصفاته ومزاياه وتصنيف صوره، ويبقى صنفًا عاديًا. متابعة؟')))">
                @csrf @method('DELETE')
                <button class="menu-item w-full text-rose-600">{{ __('إخراج من قسم السيارات') }}</button>
            </form>
        </x-menu>
    </x-slot:actions>

    <div class="card min-w-0 !pt-2" data-tabs="vehicle">
        <div class="tabs mb-4" role="tablist" aria-label="{{ __('بيانات السيارة') }}">
            <button type="button" role="tab" class="tab" data-tab="specs">{{ __('المواصفات') }} <span class="tab-count">{{ count($data['values']) }}</span></button>
            @if ($trims->isNotEmpty())<button type="button" role="tab" class="tab" data-tab="trims">{{ __('فئات السيارة') }} <span class="tab-count">{{ $trims->count() }}</span></button>@endif
            <button type="button" role="tab" class="tab" data-tab="photos">{{ __('الصور') }} <span class="tab-count">{{ count($photos) }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="features">{{ __('المزايا') }} <span class="tab-count">{{ count($data['features']) }}</span></button>
            @if ($data['condition'] === 'used')<button type="button" role="tab" class="tab" data-tab="inspection">{{ __('تقرير الفحص') }}@if ($score !== null) <span class="tab-count">{{ $score }}%</span>@endif</button>@endif
            <button type="button" role="tab" class="tab" data-tab="stock">{{ __('المخزون والفروع') }} <span class="tab-count">{{ count($units) }}</span></button>
        </div>

        {{-- المواصفات العامة: تنطبق على كل الفئات، وما يختلف بين الفئات يُكتب في تبويب «فئات السيارة» --}}
        <section data-panel="specs" role="tabpanel" hidden>
            <form method="POST" action="{{ route('vehicles.update', $car) }}">
                @csrf @method('PUT')
                <input type="hidden" name="section" value="specs">
                <div class="mb-4 flex flex-wrap items-center gap-2">
                    <span class="text-sm font-semibold">{{ __('الحالة') }}</span>
                    @foreach (Vehicles::CONDITIONS as $k => $l)
                        <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-1.5 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100"><input type="radio" name="condition" value="{{ $k }}" @checked($data['condition'] === $k) data-cond required> {{ __($l) }}</label>
                    @endforeach
                    @can('settings')<a href="{{ route('vehicles.settings') }}" class="ms-auto text-sm underline">{{ __('تعديل الحقول والمجموعات') }}</a>@endcan
                </div>
                <div class="space-y-5">
                    @foreach ($groups as $g)
                        <fieldset data-for="{{ $g['for'] }}" @class(['hidden' => $g['for'] !== 'all' && $g['for'] !== $data['condition']])>
                            <legend class="mb-2 font-bold">{{ $lbl($g) }}@if ($g['for'] !== 'all') <span class="text-xs font-normal text-slate-500">({{ __(Vehicles::FOR[$g['for']]) }})</span>@endif</legend>
                            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                @foreach ($g['fields'] as $f)
                                    @continue($f['hidden'])
                                    @include('vehicles._input', ['f' => $f, 'value' => $data['values'][$f['key']] ?? null, 'prefix' => 'v', 'placeholder' => $f['trim'] && $trims->isNotEmpty() ? __('يُكتب لكل فئة') : null])
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
                <div class="mt-4 flex items-center justify-between gap-2">
                    <p class="text-xs text-slate-500">★ {{ __('من أهم المواصفات: تظهر بأيقوناتها أعلى صفحة السيارة.') }}</p>
                    <button class="btn btn-primary">{{ __('حفظ المواصفات') }}</button>
                </div>
            </form>
        </section>

        {{-- الفئات: قيم الحقول «حسب الفئة» ومزايا كل فئة، وتسري على كل ألوانها --}}
        @if ($trims->isNotEmpty())
            <section data-panel="trims" role="tabpanel" hidden>
                <p class="mb-4 text-sm text-slate-500">{{ __('الفئة هي المتغيرات التي تتشابه في كل شيء ما عدا اللون. ما تكتبه هنا يحل محل المواصفات العامة لهذه الفئة فقط، وما تتركه فارغًا يأخذ القيمة العامة.') }}</p>
                <div class="space-y-4">
                    @foreach ($trims as $tk => $t)
                        <details class="rounded-xl border border-slate-200 p-3 dark:border-slate-700" @if ($loop->first) open @endif data-trim="{{ $tk }}">
                            <summary class="flex cursor-pointer list-none flex-wrap items-center justify-between gap-2">
                                <span class="font-bold">{{ $t['label'] }}</span>
                                <span class="flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                    @if ($t['colors'])<span>{{ implode('، ', $t['colors']) }}</span>@endif
                                    <span class="font-semibold tabular-nums text-slate-800 dark:text-slate-100">{{ number_format($t['price'], 2) }} <x-sar /></span>
                                </span>
                            </summary>
                            <form method="POST" action="{{ route('vehicles.trim', $car) }}" class="mt-3">
                                @csrf @method('PUT')
                                <input type="hidden" name="trim" value="{{ $tk }}">
                                @if ($trimFields->isNotEmpty())
                                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                        @foreach ($trimFields as $f)
                                            @php $gen = $data['values'][$f['key']] ?? null; @endphp
                                            @include('vehicles._input', ['f' => $f, 'value' => $t['values'][$f['key']] ?? null, 'prefix' => 't'.$loop->parent->index, 'placeholder' => $gen === null ? null : ($f['type'] === 'number' ? (string) $gen : __('العام: :v', ['v' => Vehicles::display($f, $gen)]))])
                                        @endforeach
                                    </div>
                                @else
                                    <p class="text-sm text-slate-500">{{ __('لا حقول «حسب الفئة» في القالب.') }}</p>
                                @endif
                                <label class="mt-4 flex items-center gap-2 text-sm font-semibold"><input type="checkbox" name="own_features" value="1" class="rounded" @checked($t['features'] !== null) data-own> {{ __('مزايا خاصة بهذه الفئة') }}</label>
                                <div class="mt-2 grid gap-3 lg:grid-cols-2 {{ $t['features'] === null ? 'hidden' : '' }}" data-own-box>
                                    @foreach ($library as $gk => $g)
                                        <div>
                                            <div class="mb-1 flex items-center gap-1.5 text-xs font-semibold text-slate-500">@include('vehicles._icon', ['i' => $g['icon'], 'class' => 'h-3.5 w-3.5']) {{ $en && $g['label_en'] ? $g['label_en'] : $g['label'] }}</div>
                                            <div class="flex flex-wrap gap-1.5">
                                                @foreach ($g['items'] as $k => [$ar, $enL])
                                                    <label class="flex cursor-pointer items-center gap-1.5 rounded-full border border-slate-200 px-2.5 py-1 text-xs has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-slate-100 dark:has-[:checked]:bg-slate-100 dark:has-[:checked]:text-slate-900"><input type="checkbox" name="features[]" value="{{ $k }}" class="sr-only" @checked(in_array($k, $t['features'] ?? $data['features'], true))>{{ $en && $enL ? $enL : $ar }}</label>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                                <div class="mt-3 flex justify-end"><button class="btn btn-primary">{{ __('حفظ الفئة') }}</button></div>
                            </form>
                        </details>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- تصنيف الصور: كل صورة في تبويب من تبويبات المعرض، وصور الألوان تتبدل مع اللون --}}
        <section data-panel="photos" role="tabpanel" hidden>
            <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
                @foreach (Vehicles::PHOTO_CATS as $k => $l)<span class="rounded-full border border-slate-200 px-2.5 py-1 dark:border-slate-700">{{ __($l) }} <b class="tabular-nums">{{ $catCounts[$k] ?? 0 }}</b></span>@endforeach
                <a href="{{ route('products.show', $car) }}" class="ms-auto underline">{{ __('رفع الصور وصور الألوان من بطاقة الصنف') }}</a>
            </div>
            @if (! $photos)
                <x-empty :hint="__('ارفع صور السيارة من بطاقة الصنف (والصور حسب اللون من صفحة المتغيرات)، ثم صنّفها هنا.')">{{ __('لا صور بعد') }}</x-empty>
            @else
                <form method="POST" action="{{ route('vehicles.photos', $car) }}">
                    @csrf @method('PUT')
                    @foreach (collect($photos)->groupBy(fn ($p) => $p['colour'] ?? '') as $colour => $list)
                        <h3 class="mb-2 mt-4 text-sm font-semibold first:mt-0">{{ $colour !== '' ? __('صور اللون «:c»', ['c' => $colour]) : __('صور لكل الألوان') }}</h3>
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                            @foreach ($list as $p)
                                <div class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700" data-photo="{{ $p['file'] }}">
                                    <img src="{{ $p['url'] }}" alt="" class="aspect-[4/3] w-full bg-slate-100 object-cover dark:bg-slate-800" loading="lazy">
                                    <select name="photos[{{ $p['file'] }}]" class="input !rounded-none !border-0 !border-t text-sm" aria-label="{{ __('تصنيف الصورة') }}">
                                        @foreach (Vehicles::PHOTO_CATS as $k => $l)<option value="{{ $k }}" @selected($p['cat'] === $k)>{{ __($l) }}</option>@endforeach
                                    </select>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                    <div class="mt-4 flex justify-end"><button class="btn btn-primary">{{ __('حفظ التصنيف') }}</button></div>
                </form>
            @endif
        </section>

        {{-- المزايا المشتركة: تنطبق على كل الفئات التي ليست لها مزايا خاصة --}}
        <section data-panel="features" role="tabpanel" hidden>
            <form method="POST" action="{{ route('vehicles.update', $car) }}">
                @csrf @method('PUT')
                <input type="hidden" name="section" value="features">
                <input type="hidden" name="condition" value="{{ $data['condition'] }}">
                <p class="mb-4 text-sm text-slate-500">{{ __('اختر مزايا السيارة من المكتبة. وللفئة مزايا خاصة من تبويب «فئات السيارة»، فتظهر في المتجر المزايا غير المتوفرة فيها مشطوبة.') }}</p>
                <div class="grid gap-4 lg:grid-cols-2">
                    @foreach ($library as $gk => $g)
                        <fieldset class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                            <legend class="flex items-center gap-1.5 px-1 font-bold">@include('vehicles._icon', ['i' => $g['icon']]) {{ $en && $g['label_en'] ? $g['label_en'] : $g['label'] }}</legend>
                            <div class="grid gap-1 sm:grid-cols-2">
                                @foreach ($g['items'] as $k => [$ar, $enL])
                                    <label class="flex items-center gap-2 rounded-lg px-1.5 py-1 text-sm hover:bg-slate-50 dark:hover:bg-slate-800"><input type="checkbox" name="features[]" value="{{ $k }}" class="rounded" @checked(in_array($k, $data['features'], true))> {{ $en && $enL ? $enL : $ar }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
                <div class="mt-4 flex justify-end"><button class="btn btn-primary">{{ __('حفظ المزايا') }}</button></div>
            </form>
        </section>
        {{-- تقرير الفحص للمستعملة: بنود (سليم أو ملاحظة أو عطل)، ورسم هيكل يُضغط عليه لحالة كل جزء وصورة عيبه --}}
        @if ($data['condition'] === 'used')
            <section data-panel="inspection" role="tabpanel" hidden>
                @include('vehicles._inspection')
            </section>
        @endif
        {{-- المخزون والفروع (#89): كل سيارة برقم هيكلها في موقع فرعها، وجدول اللون × الفرع لكل فئة --}}
        <section data-panel="stock" role="tabpanel" hidden>
            @include('vehicles._stock')
        </section>
    </div>

    {{-- ورقة السعر (TAS-2942): خياراتها، وحالة السيارة عليها تُحفظ للسيارة --}}
    @php
        $sheetSet = $settings['sheet'];
        $sheetStatus = (string) ($car->vehicle['sheet_status'] ?? 'auto');
        $autoStatus = Vehicles::sheetStatus($car, null, false);
    @endphp
    <x-form-dialog id="dlg-sheet" :label="__('ورقة السعر')" :title="__('ورقة السعر')" :submit="__('فتح الورقة')" target="_blank" :action="route('vehicles.price-sheet.open', $car)"
        :hint="__('صفحة A4 بالأبيض والأسود للعرض في المعرض: الصورة والسعر قبل الضريبة وبعدها، ورمز لصفحة السيارة، والمواصفات والمزايا.')">
        @if ($car->variants->isNotEmpty())
            <div class="sm:col-span-2">
                <label class="label" for="sh-v">{{ __('اللون والفئة') }}</label>
                <select id="sh-v" name="v" class="input">
                    @foreach ($car->variants->sortBy('price') as $v)
                        <option value="{{ $v->public_id }}">{{ Vehicles::variantLabel($car, $v) ?: $v->name }} — {{ number_format((float) $v->price, 2) }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div>
            <span class="label">{{ __('لغة الورقة') }}</span>
            <div class="flex gap-2">
                @foreach (['ar' => 'العربية', 'en' => 'English'] as $k => $l)
                    <label class="flex flex-1 cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100"><input type="radio" name="lang" value="{{ $k }}" @checked($k === app()->getLocale()) required> {{ $l }}</label>
                @endforeach
            </div>
        </div>
        <div>
            <label class="label" for="sh-st">{{ __('الحالة على الورقة') }}</label>
            <select id="sh-st" name="status" class="input" required>
                @foreach (Vehicles::SHEET_STATUSES as $k => $l)
                    <option value="{{ $k }}" @selected($k === $sheetStatus)>{{ __($l) }}@if ($k === 'auto') ({{ __($autoStatus ? Vehicles::SHEET_STATUSES[$autoStatus] : 'معروضة للبيع') }})@endif</option>
                @endforeach
            </select>
        </div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="off" value="0"><input type="checkbox" name="off" value="1" class="rounded" @checked($sheetSet['off'])> {{ __('إظهار المزايا غير المتاحة في هذه الفئة') }}</label>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('«تلقائي» يأخذ الحالة من المخزون: محجوزة إن حُجزت كل قطعها بعربون، ومباعة إن بيعت ولم يبق منها شيء. والحالة المختارة تُحفظ للسيارة وتسري على طباعة القائمة.') }}
            @can('settings')<a href="{{ route('vehicles.settings') }}#tab-sheet" class="underline">{{ __('تخصيص الشريط') }}</a>@endcan</p>
    </x-form-dialog>

    <script>
    (() => {
        // المجموعات الخاصة بالجديدة أو المستعملة تظهر حسب الحالة المختارة
        document.querySelectorAll('[data-cond]').forEach(r => r.addEventListener('change', () => document.querySelectorAll('fieldset[data-for]').forEach(f => f.classList.toggle('hidden', f.dataset.for !== 'all' && f.dataset.for !== r.value))));
        document.querySelectorAll('[data-own]').forEach(c => c.addEventListener('change', () => c.closest('form').querySelector('[data-own-box]').classList.toggle('hidden', !c.checked)));
    })();
    </script>
</x-layouts.app>
