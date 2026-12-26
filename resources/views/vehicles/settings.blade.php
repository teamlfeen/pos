@php
    use App\Support\Vehicles;
    $fin = $settings['finance'];
    $dep = $settings['deposit'];
    $optText = fn ($f) => collect($f['options'] ?? [])->map(fn ($o) => $o['en'] !== '' ? $o['v'].' | '.$o['en'] : $o['v'])->join("\n");
@endphp
<x-layouts.app :title="__('مواصفات السيارات والتمويل')">
    <x-slot:subtitle>{{ __('قالب المواصفات الذي تُكتب به كل سيارة، ومكتبة المزايا، والتمويل والعربون وتجربة القيادة في المتجر.') }}</x-slot:subtitle>
    <x-slot:actions>
        <a href="{{ route('vehicles.index') }}" class="btn btn-ghost">{{ __('سيارات المعرض') }}</a>
    </x-slot:actions>

    <div class="card min-w-0 !pt-2" data-tabs="veh-settings">
        <div class="tabs mb-4" role="tablist" aria-label="{{ __('إعدادات السيارات') }}">
            <button type="button" role="tab" class="tab" data-tab="specs">{{ __('المواصفات') }} <span class="tab-count">{{ count($settings['groups']) }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="features">{{ __('المزايا') }} <span class="tab-count">{{ collect($library)->sum(fn ($g) => count($g['items'])) }}</span></button>
            <button type="button" role="tab" class="tab" data-tab="sales">{{ __('التمويل والعربون') }}</button>
            <button type="button" role="tab" class="tab" data-tab="sheet">{{ __('ورقة السعر') }}</button>
        </div>

        {{-- المجموعات والحقول: الترتيب بالأسهم، والإخفاء، ونوع كل حقل وأيقونته ومكانه --}}
        <section data-panel="specs" role="tabpanel" hidden>
            <p class="mb-4 text-sm text-slate-500">{{ __('كل مجموعة تظهر قسمًا قابلًا للطي في صفحة السيارة. «أهم المواصفات» تظهر بأيقوناتها أعلى الصفحة، و«حسب الفئة» تُكتب لكل فئة على حدة، و«فلتر» يظهر في البحث، و«مقارنة» في جدول المقارنة. والقيم المحفوظة لا تضيع بتغيير القالب.') }}</p>
            <form method="POST" action="{{ route('vehicles.settings.groups') }}" id="groupsForm">
                @csrf @method('PUT')
                <div class="space-y-4" id="groups">
                    @foreach ($settings['groups'] as $gi => $g)
                        @include('vehicles._group', ['gi' => $gi, 'g' => $g])
                    @endforeach
                </div>
                <div class="mt-4 flex flex-wrap items-center justify-between gap-2">
                    <button type="button" class="btn btn-ghost" data-add-group>+ {{ __('إضافة مجموعة') }}</button>
                    <div class="flex gap-2">
                        <button class="btn btn-ghost" name="reset" value="1" onclick="return confirm(@js(__('تعود المجموعات والحقول إلى القالب الافتراضي. متابعة؟')))">{{ __('استعادة الافتراضي') }}</button>
                        <button class="btn btn-primary">{{ __('حفظ المواصفات') }}</button>
                    </div>
                </div>
            </form>
            <template id="tplGroup">@include('vehicles._group', ['gi' => '__G__', 'g' => ['key' => '', 'label' => '', 'label_en' => '', 'for' => 'all', 'hidden' => false, 'fields' => []]])</template>
            <template id="tplField">@include('vehicles._field', ['gi' => '__G__', 'fi' => '__F__', 'f' => ['key' => '', 'label' => '', 'label_en' => '', 'type' => 'text', 'unit' => '', 'unit_en' => '', 'icon' => 'check', 'options' => [], 'top' => false, 'filter' => false, 'compare' => true, 'trim' => false, 'hidden' => false]])</template>
        </section>

        {{-- المزايا: المكتبة الجاهزة للعرض، وما يضيفه التاجر --}}
        <section data-panel="features" role="tabpanel" hidden>
            <p class="mb-4 text-sm text-slate-500">{{ __('يختار التاجر من هذه المكتبة مزايا كل سيارة وكل فئة. أضف ما ليس فيها، وتظهر في المتجر بعلامة ✓ والمفقود في فئة مشطوبًا.') }}</p>
            <div class="grid gap-4 lg:grid-cols-2">
                @foreach ($library as $gk => $g)
                    <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                        <h3 class="mb-2 flex items-center gap-2 font-bold">@include('vehicles._icon', ['i' => $g['icon']]) {{ __($g['label']) }} <span class="text-xs font-normal text-slate-500 tabular-nums">{{ count($g['items']) }}</span></h3>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($g['items'] as $k => [$ar, $en])
                                <span class="rounded-full border border-slate-200 px-2.5 py-1 text-xs dark:border-slate-700 {{ str_starts_with($k, 'x') ? 'border-slate-900 dark:border-slate-100' : '' }}">{{ app()->getLocale() === 'en' && $en ? $en : $ar }}</span>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            <form method="POST" action="{{ route('vehicles.settings.features') }}" class="mt-5">
                @csrf @method('PUT')
                <h3 class="font-bold">{{ __('مزايا تضيفها') }}</h3>
                <div class="mt-2 space-y-2" id="customFeatures">
                    @foreach ([...$settings['features'], ['key' => '', 'group' => 'comfort', 'label' => '', 'label_en' => '']] as $i => $c)
                        <div class="grid gap-2 sm:grid-cols-[10rem_1fr_1fr_auto]" data-cf-row>
                            <input type="hidden" name="features[{{ $i }}][key]" value="{{ $c['key'] }}">
                            <select name="features[{{ $i }}][group]" class="input" required aria-label="{{ __('المجموعة') }}">
                                @foreach (Vehicles::FEATURES as $gk => $g)<option value="{{ $gk }}" @selected($c['group'] === $gk)>{{ __($g[0]) }}</option>@endforeach
                            </select>
                            <input name="features[{{ $i }}][label]" class="input" maxlength="60" value="{{ $c['label'] }}" placeholder="{{ __('الميزة بالعربية') }}" aria-label="{{ __('الميزة بالعربية') }}">
                            <input name="features[{{ $i }}][label_en]" class="input" maxlength="60" dir="ltr" value="{{ $c['label_en'] ?? '' }}" placeholder="Feature in English" aria-label="{{ __('الميزة بالإنجليزية') }}">
                            <button type="button" class="btn btn-ghost !px-2 text-rose-600" onclick="this.closest('[data-cf-row]').remove()" aria-label="{{ __('حذف') }}">✕</button>
                        </div>
                    @endforeach
                </div>
                <div class="mt-3 flex justify-between gap-2">
                    <button type="button" class="btn btn-ghost" data-add-feature>+ {{ __('ميزة أخرى') }}</button>
                    <button class="btn btn-primary">{{ __('حفظ المزايا') }}</button>
                </div>
            </form>
        </section>

        {{-- التمويل والعربون وتجربة القيادة --}}
        <section data-panel="sales" role="tabpanel" hidden>
            <form method="POST" action="{{ route('vehicles.settings.sales') }}" class="space-y-6">
                @csrf @method('PUT')
                @php $sale = $settings['sale']; @endphp
                {{-- البيع في المتجر (TAS-3952): «طلب شراء» بدل السلة، وملاحظة السعر، وحجز موعد الصيانة --}}
                <fieldset data-sale-settings>
                    <legend class="font-bold">{{ __('البيع في المتجر') }}</legend>
                    <div class="mt-2 grid gap-2 sm:grid-cols-2">
                        @foreach (Vehicles::SALE_MODES as $k => $l)
                            <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100">
                                <input type="radio" name="sale_mode" value="{{ $k }}" class="mt-0.5" @checked($sale['mode'] === $k)>
                                <span><span class="block font-semibold">{{ __($l) }}</span><span class="text-slate-500">{{ $k === 'request' ? __('صفحة السيارة تعرض «طلب شراء» (نقدًا أو تمويل، لفرد أو شركة) والحجز بالعربون، بلا سلة ولا كمية.') : __('السيارة تُضاف إلى السلة وتُدفع كأي منتج.') }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <div><label class="label" for="v-pn">{{ __('ملاحظة السعر') }}</label><textarea id="v-pn" name="price_note" rows="2" maxlength="300" class="input" placeholder="{{ __('مثال: الأسعار شاملة الضريبة ولا تشمل اللوحات والتأمين.') }}">{{ old('price_note', $sale['note']) }}</textarea></div>
                        <div><label class="label" for="v-pne">{{ __('ملاحظة السعر بالإنجليزية') }}</label><textarea id="v-pne" name="price_note_en" rows="2" maxlength="300" class="input" dir="ltr">{{ old('price_note_en', $sale['note_en']) }}</textarea></div>
                    </div>
                    <label class="mt-3 flex items-center gap-2"><input type="hidden" name="service_on" value="0"><input type="checkbox" name="service_on" value="1" class="rounded" @checked($sale['service'])> {{ __('«حجز موعد صيانة» في المتجر لسيارات العملاء') }}</label>
                </fieldset>

                <div class="border-t border-slate-200 pt-5 dark:border-slate-800">
                    <label class="flex items-center gap-2 font-bold"><input type="hidden" name="finance_on" value="0"><input type="checkbox" name="finance_on" value="1" class="rounded" @checked($fin['on'])> {{ __('حاسبة التمويل في صفحة السيارة') }}</label>
                    <p class="mt-1 text-sm text-slate-500">{{ __('القسط تقديري بالنسبة الثابتة السنوية (المرابحة): (السعر − الدفعة الأولى) × (1 + النسبة × السنوات) ÷ الأشهر. والقرار النهائي لجهة التمويل.') }}</p>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="label" for="v-down">{{ __('الدفعة الأولى المقترحة (%)') }}</label>
                            <input id="v-down" name="down" type="number" min="0" max="90" step="1" class="input" value="{{ old('down', $fin['down']) }}" required>
                        </div>
                        <div>
                            <span class="label">{{ __('مدد التمويل (بالأشهر)') }}</span>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ([12, 24, 36, 48, 60, 72, 84] as $t)
                                    <label class="flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100"><input type="checkbox" name="terms[]" value="{{ $t }}" class="rounded" @checked(in_array($t, $fin['terms']))> {{ $t }}</label>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="label" for="v-dbr">{{ __('أقصى نسبة استقطاع من الراتب (%)') }}</label>
                            <input id="v-dbr" name="dbr" type="number" min="10" max="70" step="0.5" class="input" value="{{ old('dbr', $fin['dbr']) }}" required>
                            <p class="mt-1 text-xs text-slate-500">{{ __('تنبّه الحاسبةُ العميلَ حين يتجاوز القسط مع التزاماته هذه النسبة، وتقترح أقصى سعر يناسبه.') }}</p>
                        </div>
                        <div>
                            <label class="label" for="v-bl">{{ __('أقصى دفعة أخيرة (%)') }}</label>
                            <input id="v-bl" name="balloon" type="number" min="0" max="50" step="1" class="input" value="{{ old('balloon', $fin['balloon']) }}" required>
                            <p class="mt-1 text-xs text-slate-500">{{ __('0 يخفي الدفعة الأخيرة من الحاسبة.') }}</p>
                        </div>
                    </div>
                    <h3 class="mt-4 text-sm font-semibold">{{ __('جهات التمويل') }}</h3>
                    <p class="mt-0.5 text-xs text-slate-500">{{ __('كل جهة عرض تمويل يظهر للعميل في صفحة حاسبة التمويل بنسبتها ومزاياها.') }}</p>
                    <div class="mt-2 space-y-4" id="providers">
                        @foreach ([...$fin['providers'], ['name' => '', 'rate' => '', 'min_down' => '', 'max_term' => 60]] as $i => $p)
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-[1fr_8rem_8rem_8rem_auto]" data-pv-row>
                                <input name="providers[{{ $i }}][name]" class="input col-span-2 sm:col-span-1" maxlength="60" value="{{ $p['name'] }}" placeholder="{{ __('اسم الجهة') }}" aria-label="{{ __('اسم الجهة') }}">
                                <label class="relative"><span class="sr-only">{{ __('النسبة السنوية') }}</span><input name="providers[{{ $i }}][rate]" type="number" min="0" max="30" step="0.01" class="input pe-14" value="{{ $p['rate'] }}"><span class="pointer-events-none absolute inset-y-0 end-3 grid place-items-center text-xs text-slate-500">{{ __('% سنويًا') }}</span></label>
                                <label class="relative"><span class="sr-only">{{ __('أقل دفعة أولى') }}</span><input name="providers[{{ $i }}][min_down]" type="number" min="0" max="90" step="1" class="input pe-14" value="{{ $p['min_down'] }}"><span class="pointer-events-none absolute inset-y-0 end-3 grid place-items-center text-xs text-slate-500">{{ __('% دفعة') }}</span></label>
                                <label class="relative"><span class="sr-only">{{ __('أطول مدة') }}</span><input name="providers[{{ $i }}][max_term]" type="number" min="6" max="120" step="1" class="input pe-12" value="{{ $p['max_term'] }}"><span class="pointer-events-none absolute inset-y-0 end-3 grid place-items-center text-xs text-slate-500">{{ __('شهرًا') }}</span></label>
                                <button type="button" class="btn btn-ghost !px-2 text-rose-600" onclick="this.closest('[data-pv-row]').remove()" aria-label="{{ __('حذف') }}">✕</button>
                                <div class="col-span-2 grid gap-2 sm:col-span-5 sm:grid-cols-[14rem_1fr_1fr]">
                                    <input name="providers[{{ $i }}][name_en]" class="input self-start" dir="ltr" maxlength="60" value="{{ $p['name_en'] ?? '' }}" placeholder="{{ __('الاسم بالإنجليزية') }}" aria-label="{{ __('الاسم بالإنجليزية') }}">
                                    <textarea name="providers[{{ $i }}][perks]" rows="3" class="input text-sm" maxlength="500" placeholder="{{ __('مزايا العرض، سطر لكل ميزة (حتى 5): بلا دفعة أولى، أول قسط بعد 3 أشهر…') }}" aria-label="{{ __('مزايا العرض') }}">{{ implode("\n", $p['perks'] ?? []) }}</textarea>
                                    <textarea name="providers[{{ $i }}][perks_en]" rows="3" class="input text-sm" dir="ltr" maxlength="500" placeholder="{{ __('المزايا بالإنجليزية') }}" aria-label="{{ __('المزايا بالإنجليزية') }}">{{ implode("\n", $p['perks_en'] ?? []) }}</textarea>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-ghost mt-2" data-add-provider>+ {{ __('جهة أخرى') }}</button>
                </div>

                <div class="border-t border-slate-200 pt-5 dark:border-slate-800">
                    <label class="flex items-center gap-2 font-bold"><input type="hidden" name="deposit_on" value="0"><input type="checkbox" name="deposit_on" value="1" class="rounded" @checked($dep['on'])> {{ __('«احجزها بعربون» في صفحة السيارة') }}</label>
                    <div class="mt-3 grid gap-3 sm:grid-cols-3">
                        <div>
                            <label class="label" for="v-dt">{{ __('العربون') }}</label>
                            <div class="flex gap-2">
                                <input id="v-dv" name="deposit_value" type="number" min="0" step="0.01" class="input" value="{{ old('deposit_value', $dep['value']) }}" required aria-label="{{ __('قيمة العربون') }}">
                                <select id="v-dt" name="deposit_type" class="input !w-32" required>
                                    <option value="amount" @selected($dep['type'] === 'amount')>{{ __('مبلغ') }}</option>
                                    <option value="percent" @selected($dep['type'] === 'percent')>{{ __('نسبة %') }}</option>
                                </select>
                            </div>
                            @error('deposit_value')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="label" for="v-hd">{{ __('مدة الحجز (أيام)') }}</label>
                            <input id="v-hd" name="hold_days" type="number" min="1" max="60" class="input" value="{{ old('hold_days', $dep['hold_days']) }}" required>
                        </div>
                        <div>
                            <label class="label" for="v-rf">{{ __('الاسترداد') }}</label>
                            <select id="v-rf" name="refund" class="input" required>
                                @foreach (Vehicles::REFUND as $k => $l)<option value="{{ $k }}" @selected($dep['refund'] === $k)>{{ __($l) }}</option>@endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-3">
                            <label class="label" for="v-pl">{{ __('سياسة العربون كما يراها العميل') }}</label>
                            <textarea id="v-pl" name="policy" rows="2" maxlength="500" class="input">{{ old('policy', $dep['policy']) }}</textarea>
                        </div>
                    </div>
                </div>

                <div class="border-t border-slate-200 pt-5 dark:border-slate-800">
                    <label class="flex items-center gap-2 font-bold"><input type="hidden" name="test_drive" value="0"><input type="checkbox" name="test_drive" value="1" class="rounded" @checked($settings['test_drive'])> {{ __('«احجز تجربة قيادة» في صفحة السيارة') }}</label>
                    <p class="mt-1 text-sm text-slate-500">{{ __('يختار العميل اليوم والوقت، ويصل الطلب إلى «طلبات السيارات».') }}</p>
                </div>
                @php $stk = $settings['stock']; @endphp
                <fieldset class="border-t border-slate-200 pt-5 dark:border-slate-800" data-stock-settings>
                    <legend class="font-bold">{{ __('التوفر في الفروع') }}</legend>
                    <p class="mb-3 text-sm text-slate-500">{{ __('يختار العميل فرعه في صفحة السيارة، فيرى حال اللون والفئة فيه وفي باقي الفروع حسب أرقام الهيكل في المخزون.') }}</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label" for="st-transfer">{{ __('مدة النقل بين الفروع') }}</label><input id="st-transfer" name="stock_transfer" class="input" maxlength="30" value="{{ $stk['transfer'] }}"></div>
                        <div><label class="label" for="st-order">{{ __('مدة الطلب من الوكيل') }}</label><input id="st-order" name="stock_order" class="input" maxlength="30" value="{{ $stk['order'] }}"></div>
                    </div>
                    <label class="mt-3 flex items-center gap-2"><input type="hidden" name="stock_transfer_on" value="0"><input type="checkbox" name="stock_transfer_on" value="1" class="rounded" @checked($stk['transfer_on'])> {{ __('«انقلها إلى فرعك» حين تكون السيارة في فرع آخر') }}</label>
                    <label class="mt-2 flex items-center gap-2"><input type="hidden" name="stock_counts" value="0"><input type="checkbox" name="stock_counts" value="1" class="rounded" @checked($stk['counts'])> {{ __('إظهار عدد السيارات المتوفرة للعميل') }}</label>
                </fieldset>
                <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
            </form>
        </section>

        {{-- ورقة السعر (TAS-2942): شريط «مباعة/محجوزة» على ورقة السيارة المحجوزة بعربون أو المباعة --}}
        @php $sh = $settings['sheet']; @endphp
        <section data-panel="sheet" role="tabpanel" hidden>
            <form method="POST" action="{{ route('vehicles.settings.sheet') }}" class="space-y-5">
                @csrf @method('PUT')
                <p class="text-sm text-slate-500">{{ __('السيارة المحجوزة بعربون أو المباعة تُطبع ورقتها وعليها شريط بخط كبير يُقرأ من بعيد. والحالة تؤخذ من المخزون تلقائيًا، ويمكن فرضها من نافذة الورقة في صفحة السيارة.') }}</p>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach (['sold' => 'نص «مباعة»', 'sold_en' => 'نص «مباعة» بالإنجليزية', 'reserved' => 'نص «محجوزة»', 'reserved_en' => 'نص «محجوزة» بالإنجليزية'] as $k => $l)
                        <div>
                            <label class="label" for="sh-{{ $k }}">{{ __($l) }}</label>
                            <input id="sh-{{ $k }}" name="{{ $k }}" class="input" maxlength="20" value="{{ old($k, $sh[$k]) }}" placeholder="{{ \App\Support\Vehicles::SHEET[$k] }}" dir="{{ str_ends_with($k, '_en') ? 'ltr' : 'rtl' }}">
                        </div>
                    @endforeach
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <span class="label">{{ __('موضع الشريط') }}</span>
                        <div class="flex flex-wrap gap-2">
                            @foreach (\App\Support\Vehicles::SHEET_PLACES as $k => $l)
                                <label class="flex flex-1 cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100"><input type="radio" name="place" value="{{ $k }}" @checked($sh['place'] === $k) required> {{ __($l) }}</label>
                            @endforeach
                        </div>
                    </div>
                    <div>
                        <span class="label">{{ __('حجم الخط') }}</span>
                        <div class="flex flex-wrap gap-2">
                            @foreach (\App\Support\Vehicles::SHEET_SIZES as $k => $l)
                                <label class="flex flex-1 cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100"><input type="radio" name="size" value="{{ $k }}" @checked($sh['size'] === $k) required> {{ __($l) }}</label>
                            @endforeach
                        </div>
                    </div>
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="price" value="0"><input type="checkbox" name="price" value="1" class="rounded" @checked($sh['price'])> {{ __('إظهار السعر على ورقة السيارة المحجوزة أو المباعة') }}</label>
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="off" value="0"><input type="checkbox" name="off" value="1" class="rounded" @checked($sh['off'])> {{ __('إظهار المزايا غير المتاحة في الفئة (الافتراضي عند الطباعة)') }}</label>
                <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
            </form>
        </section>
    </div>

    <script>
    (() => {
        const groups = document.getElementById('groups');
        const fromTpl = (id, map) => { let h = document.getElementById(id).innerHTML; for (const [k, v] of Object.entries(map)) h = h.split(k).join(v); const d = document.createElement('div'); d.innerHTML = h.trim(); return d.firstElementChild; };
        let n = 1000;
        document.querySelector('[data-add-group]').addEventListener('click', () => { const g = fromTpl('tplGroup', {__G__: ++n}); groups.append(g); g.querySelector('input[name$="[label]"]').focus(); });
        groups.addEventListener('click', e => {
            const b = e.target.closest('[data-act]'); if (!b) return;
            const box = b.closest(b.dataset.scope);
            if (b.dataset.act === 'up' && box.previousElementSibling) box.previousElementSibling.before(box);
            if (b.dataset.act === 'down' && box.nextElementSibling) box.nextElementSibling.after(box);
            if (b.dataset.act === 'del' && confirm(@js(__('حذف هذا البند؟')))) box.remove();
            if (b.dataset.act === 'add-field') { const g = b.closest('[data-group]'); const f = fromTpl('tplField', {__G__: g.dataset.gi, __F__: ++n}); g.querySelector('details').open = true; g.querySelector('[data-fields]').append(f); f.querySelector('input[name$="[label]"]').focus(); }
        });
        // الخيارات تظهر لنوع «اختيار من قائمة» فقط
        groups.addEventListener('change', e => { if (e.target.matches('[data-type]')) e.target.closest('[data-field]').querySelector('[data-options]').classList.toggle('hidden', e.target.value !== 'select'); });
        const addRow = (box, sel) => { const last = document.querySelector(box + ' ' + sel + ':last-child'); const c = last.cloneNode(true); n++; c.querySelectorAll('[name]').forEach(el => { el.name = el.name.replace(/\[\d+\]/, `[${n}]`); if (el.type !== 'hidden' && el.tagName !== 'SELECT') el.value = ''; if (el.type === 'hidden') el.value = ''; }); document.querySelector(box).append(c); c.querySelector('input:not([type=hidden])').focus(); };
        document.querySelector('[data-add-feature]').addEventListener('click', () => addRow('#customFeatures', '[data-cf-row]'));
        document.querySelector('[data-add-provider]').addEventListener('click', () => addRow('#providers', '[data-pv-row]'));
    })();
    </script>
</x-layouts.app>
