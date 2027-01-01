<x-layouts.admin title="الخدمات الأساسية وأسعارها" subtitle="يختار التاجر الخدمات التي يحتاجها، وسعره من السعر الأساسي أو من خدماته، ومن فروعه. كل سعر هنا يُطبّق على الدفع والتجديد التاليين.">
    @php
        $fmtN = fn ($v) => number_format((float) $v, fmod((float) $v, 1) ? 2 : 0);
        $u = $settings['unified']['on'] ? $settings['unified'] : null;
        $uv = $settings['unified'];
    @endphp
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3" data-core-services>
        @foreach ($services as $svc)
            <div class="card flex flex-col" data-service="{{ $svc->key }}">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h2 class="font-bold">{{ $svc->label() }}</h2>
                        <p class="mt-1 text-sm text-slate-500">{{ $svc->label('description') }}</p>
                    </div>
                    <span class="badge shrink-0 {{ $svc->is_active ? 'badge-good' : 'badge-bad' }}">{{ $svc->is_active ? __('مفعلة') : __('مخفية') }}</span>
                </div>
                @if ($u)
                    <p class="mt-4 rounded-lg bg-slate-100 p-2 text-sm dark:bg-slate-800" data-in-base>{{ __('ضمن السعر الأساسي الموحد') }}</p>
                @else
                <div class="mt-4 grid grid-cols-2 gap-2 text-sm">
                    <div class="rounded-lg bg-slate-100 p-2 dark:bg-slate-800">{{ __('شهري') }}<div class="font-bold"><bdi>{{ $fmtN($svc->price_monthly) }}</bdi> <x-sar /></div></div>
                    <div class="rounded-lg bg-slate-100 p-2 dark:bg-slate-800">{{ __('سنوي') }}<div class="font-bold"><bdi>{{ $fmtN($svc->price_yearly) }}</bdi> <x-sar /></div></div>
                </div>
                @endif
                <dl class="mt-3 grid flex-1 content-start gap-1 text-sm">
                    @unless ($u)
                    <div class="flex justify-between gap-2"><dt class="text-slate-500">{{ __('الفرع الإضافي') }}</dt>
                        <dd>@if ($svc->perBranch())<bdi>{{ $fmtN($svc->branch_yearly) }}</bdi> {{ __('/ سنويًا') }}@if ($svc->branch_discount) · {{ __('عليه خصم الفروع') }}@endif @else{{ __('لا تُسعّر بالفروع') }}@endif</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-slate-500">{{ __('تشمل') }}</dt>
                        <dd>{{ $svc->includesText() }}</dd></div>
                    @endunless
                    @if ($svc->products_included)<div class="flex justify-between gap-2"><dt class="text-slate-500">{{ __('المنتجات') }}</dt><dd><bdi>{{ number_format($svc->products_included) }}</bdi></dd></div>@endif
                    @if ($svc->addons)<div class="flex justify-between gap-2"><dt class="text-slate-500">{{ __('تفتح') }}</dt><dd class="text-end">{{ collect($svc->addons)->map(fn ($k) => __(\App\Support\Addons::ALL[$k][0] ?? $k))->implode('، ') }}</dd></div>@endif
                </dl>
                <div class="mt-4 flex items-center justify-between border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
                    <span class="text-slate-500">{{ __('المشتركون: :n', ['n' => $counts[$svc->key] ?? 0]) }}</span>
                    <button type="button" class="btn btn-ghost" onclick="openForm('dlg-service', {{ Js::from([...$svc->only('name', 'name_en', 'description', 'description_en', 'price_monthly', 'price_yearly', 'branch_monthly', 'branch_yearly', 'branch_discount', 'registers_included', 'users_included', 'products_included', 'is_active', 'sort'), 'addons' => $svc->addons ?? []]) }}, '{{ route('admin.plans.services.update', $svc) }}')">{{ __('تعديل') }}</button>
                </div>
            </div>
        @endforeach
    </div>

    <form method="POST" action="{{ route('admin.plans.services.settings') }}" class="card mt-6 grid gap-6" data-service-settings>
        @csrf @method('PUT')
        {{-- السعر الأساسي الموحد (TAS-3635): سعر واحد لكل الأنشطة، والفرق في الفروع والصناديق والمستخدمين والإضافات --}}
        <fieldset class="min-w-0" data-unified>
            <legend class="font-bold">{{ __('السعر الأساسي الموحد') }}</legend>
            <label class="mt-2 flex items-center gap-2 text-sm"><input type="hidden" name="unified[on]" value="0"><input type="checkbox" name="unified[on]" value="1" @checked(old('unified.on', $uv['on']))> {{ __('سعر واحد لكل الأنشطة يشمل كل الخدمات لفرع واحد (عند إيقافه تُسعّر كل خدمة بسعرها)') }}</label>
            <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach (['monthly' => __('شهريًا'), 'yearly' => __('السنة الأولى'), 'renewal' => __('التجديد السنوي'), 'branch_monthly' => __('فرع إضافي شهريًا'), 'branch_yearly' => __('فرع إضافي سنويًا')] as $k => $label)
                    <div><label class="label" for="u-{{ $k }}">{{ $label }}</label><input id="u-{{ $k }}" name="unified[{{ $k }}]" type="number" step="0.01" min="0" class="input" value="{{ old('unified.'.$k, $uv[$k]) }}" required></div>
                @endforeach
                <div><label class="label" for="u-channel_pct">{{ __('خصم كل قناة إضافية') }}</label><div class="flex items-center gap-1"><input id="u-channel_pct" name="unified[channel_pct]" type="number" step="0.01" min="0" max="100" class="input" value="{{ old('unified.channel_pct', $uv['channel_pct']) }}" required><span>%</span></div></div>
                <div><label class="label" for="u-registers">{{ __('صناديق لكل فرع') }}</label><input id="u-registers" name="unified[registers]" type="number" min="0" class="input" value="{{ old('unified.registers', $uv['registers']) }}" required></div>
                <div><label class="label" for="u-users">{{ __('مستخدمون لكل فرع') }}</label><input id="u-users" name="unified[users]" type="number" min="0" class="input" value="{{ old('unified.users', $uv['users']) }}" required></div>
            </div>
            <p class="mt-2 text-xs text-slate-500">{{ __('سعر الشهر في السنة الأولى :first ريال، وفي التجديد :renewal ريال. والإضافات المدفوعة (الولاء، وشاشة المطبخ، والتسويق، والربط…) بأسعارها في صفحة الإضافات.', ['first' => $fmtN($uv['yearly'] / 12), 'renewal' => $fmtN($uv['renewal'] / 12)]) }}</p>
        </fieldset>
        <div class="grid gap-6 lg:grid-cols-3">
            <fieldset class="min-w-0">
                <legend class="font-bold">{{ __('خصم الجمع') }}</legend>
                <p class="mt-1 text-xs text-slate-500">{{ $u ? __('لا يُطبّق مع السعر الموحد، فكل الخدمات ضمن سعر واحد.') : __('على مجموع الخدمات حسب عددها.') }}</p>
                <div class="mt-3 grid grid-cols-2 gap-3">
                    <div><label class="label" for="bundle-2">{{ __('خدمتان') }}</label><div class="flex items-center gap-1"><input id="bundle-2" name="bundle[2]" type="number" step="0.1" min="0" max="90" class="input" value="{{ old('bundle.2', $settings['bundle']['2'] ?? 0) }}" required>%</div></div>
                    <div><label class="label" for="bundle-3">{{ __('ثلاث خدمات') }}</label><div class="flex items-center gap-1"><input id="bundle-3" name="bundle[3]" type="number" step="0.1" min="0" max="90" class="input" value="{{ old('bundle.3', $settings['bundle']['3'] ?? 0) }}" required>%</div></div>
                </div>
            </fieldset>
            <fieldset class="min-w-0">
                <legend class="font-bold">{{ __('خصم الفروع') }}</legend>
                <p class="mt-1 text-xs text-slate-500">{{ __('على سعر الفرع في الخدمات التي عليها خصم الفروع. الفارغ = محذوف.') }}</p>
                <div class="mt-3 grid gap-2">
                    @foreach (range(0, 2) as $i)
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="label" for="tier-from-{{ $i }}">{{ __('من الفرع رقم') }}</label><input id="tier-from-{{ $i }}" name="branch_tiers[{{ $i }}][from]" type="number" min="2" class="input" value="{{ old("branch_tiers.$i.from", $settings['branch_tiers'][$i]['from'] ?? '') }}"></div>
                            <div><label class="label" for="tier-pct-{{ $i }}">{{ __('نسبة الخصم') }}</label><div class="flex items-center gap-1"><input id="tier-pct-{{ $i }}" name="branch_tiers[{{ $i }}][pct]" type="number" step="0.1" min="0" max="90" class="input" value="{{ old("branch_tiers.$i.pct", $settings['branch_tiers'][$i]['pct'] ?? '') }}">%</div></div>
                        </div>
                    @endforeach
                </div>
            </fieldset>
            <fieldset class="min-w-0">
                <legend class="font-bold">{{ __('الزيادة على المشمول') }}</legend>
                <p class="mt-1 text-xs text-slate-500">{{ __('تُضاف تلقائيًا، وأثناء الفترة المدفوعة يُضاف فرقها بنسبة المدة المتبقية إلى الفاتورة القادمة.') }}</p>
                <div class="mt-3 grid grid-cols-2 gap-3">
                    <div><label class="label" for="reg-m">{{ __('صندوق إضافي شهريًا') }}</label><input id="reg-m" name="register[monthly]" type="number" step="0.01" min="0" class="input" value="{{ old('register.monthly', $settings['register']['monthly']) }}" required></div>
                    <div><label class="label" for="reg-y">{{ __('صندوق إضافي سنويًا') }}</label><input id="reg-y" name="register[yearly]" type="number" step="0.01" min="0" class="input" value="{{ old('register.yearly', $settings['register']['yearly']) }}" required></div>
                    <div class="col-span-2"><label class="label" for="users-pack">{{ __('حزمة المستخدمين (عدد)') }}</label><input id="users-pack" name="users[pack]" type="number" min="1" class="input" value="{{ old('users.pack', $settings['users']['pack']) }}" required></div>
                    <div><label class="label" for="users-m">{{ __('الحزمة شهريًا') }}</label><input id="users-m" name="users[monthly]" type="number" step="0.01" min="0" class="input" value="{{ old('users.monthly', $settings['users']['monthly']) }}" required></div>
                    <div><label class="label" for="users-y">{{ __('الحزمة سنويًا') }}</label><input id="users-y" name="users[yearly]" type="number" step="0.01" min="0" class="input" value="{{ old('users.yearly', $settings['users']['yearly']) }}" required></div>
                </div>
            </fieldset>
        </div>

        <fieldset class="min-w-0" data-suggest-table>
            <legend class="font-bold">{{ __('الخدمات المقترحة في التسجيل') }}</legend>
            <p class="mt-1 text-xs text-slate-500">{{ __('تُختار مسبقًا حسب فئة النشاط وإجابة «أين تبيع؟»، ويعدّلها التاجر قبل الإكمال.') }}</p>
            @error('suggest.*')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            <div class="mt-3 overflow-x-auto">
                <table class="table text-sm">
                    <thead><tr><th>{{ __('فئة النشاط') }}</th>@foreach (\App\Platform\ServicePricing::SELLS as $label)<th>{{ __($label) }}</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach ($modes as $mode => $modeLabel)
                        <tr>
                            <td class="whitespace-nowrap font-semibold">{{ __($modeLabel) }}</td>
                            @foreach (array_keys(\App\Platform\ServicePricing::SELLS) as $sells)
                                <td><div class="flex flex-wrap gap-x-3 gap-y-1">
                                    @foreach ($services as $svc)
                                        <label class="flex items-center gap-1.5 whitespace-nowrap"><input type="checkbox" name="suggest[{{ $mode }}][{{ $sells }}][]" value="{{ $svc->key }}" @checked(in_array($svc->key, $settings['suggest'][$mode][$sells] ?? [], true))> {{ $svc->label() }}</label>
                                    @endforeach
                                </div></td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </fieldset>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-4 dark:border-slate-800">
            {{-- مثال حي بالأسعار الحالية ليرى المشرف أثر الخصومات --}}
            <p class="text-sm text-slate-500" data-price-example>{{ $u ? __('مثال للسنة الأولى: الكاشير والمنيو لفرعين، و5 صناديق، و12 مستخدمًا = :total ريال (منه الفرع الثاني :branch، والزيادة :extra).', ['total' => $fmtN($example['total']), 'branch' => $fmtN($example['lines'][0]['branches_amount'] ?? 0), 'extra' => $fmtN($example['registers_amount'] + $example['users_amount'])]) : __('مثال سنوي: الكاشير والمنيو لفرعين، و5 صناديق، و12 مستخدمًا = :total ريال (منه خصم الجمع :bundle، والزيادة :extra).', ['total' => $fmtN($example['total']), 'bundle' => $fmtN($example['bundle']), 'extra' => $fmtN($example['registers_amount'] + $example['users_amount'])]) }}</p>
            <button class="btn btn-primary">{{ __('حفظ') }}</button>
        </div>
    </form>

    <x-form-dialog id="dlg-service" :label="__('خدمة')" :action="route('admin.plans.services')" wide :tabs="true">
        <div class="fd-sec">{{ __('البيانات') }}</div>
        <div><label class="label">{{ __('الاسم') }}</label><input name="name" class="input" required maxlength="60"></div>
        <div><label class="label">{{ __('الاسم بالإنجليزية') }}</label><input name="name_en" class="input" dir="ltr" maxlength="60"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('الوصف') }}</label><input name="description" class="input" maxlength="300"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('الوصف بالإنجليزية') }}</label><input name="description_en" class="input" dir="ltr" maxlength="300"></div>
        <div><label class="label">{{ __('الترتيب') }}</label><input name="sort" type="number" min="0" class="input"></div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1"> {{ __('مفعلة (تظهر في التسجيل وصفحة الاشتراك)') }}</label>
        <div class="fd-sec">{{ __('الأسعار') }}</div>
        <div><label class="label">{{ __('السعر الشهري') }}</label><input name="price_monthly" type="number" step="0.01" min="0" class="input" required></div>
        <div><label class="label">{{ __('السعر السنوي') }}</label><input name="price_yearly" type="number" step="0.01" min="0" class="input" required></div>
        <p class="text-sm text-slate-500 sm:col-span-2">{{ __('سعر الفرع الإضافي: الفارغ = الخدمة لا تُسعّر بالفروع (تُدفع مرة للمنشأة).') }}</p>
        <div><label class="label">{{ __('الفرع الإضافي شهريًا') }}</label><input name="branch_monthly" type="number" step="0.01" min="0" class="input"></div>
        <div><label class="label">{{ __('الفرع الإضافي سنويًا') }}</label><input name="branch_yearly" type="number" step="0.01" min="0" class="input"></div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="branch_discount" value="1"> {{ __('يُطبّق عليها خصم الفروع') }}</label>
        <div class="fd-sec">{{ __('ما تشمله') }}</div>
        <div><label class="label">{{ __('الصناديق المشمولة') }}</label><input name="registers_included" type="number" min="0" class="input" required></div>
        <div><label class="label">{{ __('المستخدمون المشمولون') }}</label><input name="users_included" type="number" min="0" class="input" required></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('لكل فرع إن كانت الخدمة تُسعّر بالفروع. ويُحسب للمنشأة الأعلى بين خدماتها.') }}</p>
        <div><label class="label">{{ __('المنتجات المشمولة') }}</label><input name="products_included" type="number" min="0" class="input" placeholder="{{ __('بلا حد') }}"></div>
        <div class="sm:col-span-2"><span class="label">{{ __('الإضافات التي تفتحها') }}</span>
            <div class="grid gap-1 text-sm sm:grid-cols-2">
                @foreach (['online_store', 'digital_menu', 'restaurant', 'messages'] as $key)
                    <label class="flex items-center gap-2"><input type="checkbox" name="addons[]" value="{{ $key }}"> {{ __(\App\Support\Addons::ALL[$key][0]) }}</label>
                @endforeach
            </div>
        </div>
    </x-form-dialog>
</x-layouts.admin>
