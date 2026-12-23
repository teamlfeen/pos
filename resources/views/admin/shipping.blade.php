@php
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone', 'Asia/Riyadh');
    $at = fn ($v) => \Illuminate\Support\Carbon::parse($v)->timezone($tz)->format('Y-m-d H:i');
    $base = $rates['rows'] ?? [];
    $otoKeys = filled($oto['refresh_token'] ?? null);
@endphp
<x-layouts.admin title="الشحن عبر المنصة" subtitle="شركات الشحن التي تقدمها المنصة للتجار بأسعارها: السعر الأساسي من حساب المنصة لدى المزودين، وسعرنا الذي يُخصم من محفظة التاجر عن كل شحنة. المزود الوسيط (طرود، OTO) يعمل خلف الكواليس، ولا يرى التاجر ولا العميل إلا الشركة.">
    @if (! empty($settings['wallet_empty_at']))
        <div class="card mb-5 flex flex-wrap items-center gap-3 border-amber-300 dark:border-amber-800" data-torod-wallet>
            <span class="badge badge-warn">{{ __('الرصيد نفد') }}</span>
            <p class="min-w-0 flex-1 text-sm">{{ __('منذ :time لا تظهر أسعار الشحن للعملاء. اشحن محفظة حساب المنصة في لوحة طرود، ويختفي التنبيه مع أول سعر ناجح.', ['time' => $at($settings['wallet_empty_at'])]) }}</p>
        </div>
    @endif

    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('شركات متاحة للتجار')" :value="$catalog->where('is_active', true)->count().' / '.$catalog->count()" icon="truck" />
        <x-stat :label="__('متاجر تشحن عبر المنصة')" :value="$stores->count()" icon="bag" />
        <x-stat :label="__('شحنات هذا الشهر')" :value="$month['count']" icon="box" :href="route('admin.shipments.index')" />
        <x-stat :label="__('تكلفتها على المتاجر')" :value="$f($month['cost'])" :money="true" />
    </div>

    {{-- قائمة واحدة لكل الشركات: الشعار، والسعر الأساسي من حساب المنصة، وسعرنا للتاجر (TAS-3723، طلب حسن 21/12) --}}
    <section class="card mt-5 overflow-hidden p-0" id="catalog" data-carrier-catalog>
        <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-200 p-4 dark:border-slate-800">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-bold">{{ __('شركات الشحن وأسعارها') }}</h2>
                    <span class="badge">{{ __(':n مفعّلة', ['n' => $catalog->where('is_active', true)->count()]) }}</span>
                </div>
                <p class="mt-1 max-w-3xl text-xs leading-5 text-slate-500">{{ __('السعر الأساسي هو سعر الشركة الفعلي في حساب المنصة (أرخص مزود)، وسعرنا يُخصم من محفظة التاجر عن كل شحنة، والفرق ربح المنصة. سعر البيع المقترح يظهر للتاجر افتراضيًا ويغيّره كما يشاء.') }}</p>
                <p class="mt-1 text-xs text-slate-500" data-base-rates-info>
                    @if (! empty($rates['checked_at']))
                        {{ __('آخر تحديث للأسعار: :t — شحنة :w كجم مدفوعة مسبقًا من :from إلى :to.', ['t' => $at($rates['checked_at']), 'w' => 1, 'from' => $rates['from'], 'to' => $rates['to']]) }}
                        {{ __('الشركة التي لا تخدم هذا المسار يُؤخذ سعرها من أول مسار رئيسي تخدمه، ويُكتب تحت سعرها.') }}
                    @else
                        {{ __('لم تُجلب الأسعار الأساسية بعد: اختر المدينتين واضغط «تحديث الأسعار».') }}
                    @endif
                </p>
            </div>
            <form method="POST" action="{{ route('admin.shipping.rates') }}" class="flex flex-wrap items-end gap-2" data-base-rates-form>
                @csrf
                <div><label class="label" for="br-from">{{ __('من مدينة') }}</label><input id="br-from" name="from" class="input w-32" required maxlength="60" value="{{ old('from', $rates['from'] ?? 'الرياض') }}"></div>
                <div><label class="label" for="br-to">{{ __('إلى مدينة') }}</label><input id="br-to" name="to" class="input w-32" required maxlength="60" value="{{ old('to', $rates['to'] ?? 'جدة') }}"></div>
                <button class="btn btn-primary">{{ __('تحديث الأسعار') }}</button>
            </form>
        </div>
        {{-- تبويب لكل نوع خدمة بترتيب الأنواع (طلب حسن #31)، وداخله بطاقة لكل شركة: المفعّلة ثم الأرخص (TAS-3867) --}}
        @php $byService = collect(\App\Models\PlatformCarrier::SERVICES)->map(fn ($sv, $k) => $catalog->filter(fn ($c) => $c->serviceKey() === $k))->filter->isNotEmpty(); @endphp
        <div class="p-4" data-tabs="carriers" data-remember>
            <div class="tabs mb-4" role="tablist" aria-label="{{ __('أنواع الشحن') }}">
                @foreach ($byService as $k => $list)
                    <button type="button" role="tab" class="tab" data-tab="{{ $k }}"><x-icon :name="\App\Models\PlatformCarrier::SERVICES[$k][2]" class="size-4" /> {{ __(\App\Models\PlatformCarrier::SERVICES[$k][0]) }} <span class="tab-count">{{ $list->where('is_active', true)->count() }}/{{ $list->count() }}</span></button>
                @endforeach
            </div>
            @foreach ($byService as $k => $list)
                @php $sv = \App\Models\PlatformCarrier::SERVICES[$k]; @endphp
                <section data-panel="{{ $k }}" data-service-group="{{ $k }}" role="tabpanel" hidden>
                    <p class="mb-3 flex flex-wrap items-center gap-2 text-sm text-slate-500"><span class="badge">{{ __('مفعّل :n من :total', ['n' => $list->where('is_active', true)->count(), 'total' => $list->count()]) }}</span> {{ __($sv[1]) }}</p>
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($list as $c)
                            @php $b = $base[$c->code] ?? null; $logo = $logos[$c->code] ?? null; @endphp
                            <article @class(['flex flex-col gap-3 rounded-2xl border border-slate-200 p-4 dark:border-slate-800', 'bg-slate-50/60 dark:bg-slate-900/40' => ! $c->is_active]) data-catalog-row="{{ $c->code }}">
                                <div class="flex items-start gap-3">
                                    <span @class(['group relative flex h-10 w-24 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-slate-100 has-[img]:bg-transparent dark:bg-slate-800 dark:has-[img]:bg-transparent', 'opacity-60' => ! $c->is_active]) data-carrier-logo><span class="text-xs font-bold uppercase text-slate-500 group-has-[img]:invisible" aria-hidden="true">{{ mb_substr($c->name(), 0, 2) }}</span>@if ($logo)<img src="{{ $logo }}" alt="" class="absolute inset-0 size-full object-contain" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">@endif</span>
                                    <span class="min-w-0 flex-1"><span class="block truncate font-semibold">{{ $c->name() }}</span>@if ($eta = \App\Shipping\BaseRates::etaHtml($c->eta ?: ($b['eta'] ?? null)))<span class="block text-xs text-slate-500" data-carrier-eta>{{ $eta }}</span>@endif
                                        {{-- طريقة الاستلام من طرود (pickup_status): يأتي المندوب إلى الفرع، أو يسلّم التاجر في فرع الشركة --}}
                                        @isset($pickups[$c->code])<span class="mt-0.5 block text-xs {{ $pickups[$c->code] ? 'text-slate-700 dark:text-slate-200' : 'text-slate-500' }}" data-carrier-pickup="{{ $pickups[$c->code] ? 'branch' : 'dropoff' }}">{{ $pickups[$c->code] ? __('يستلم من الفرع') : __('تسليم في فرع الشركة') }}</span>@endisset</span>
                                    <span class="badge shrink-0 {{ $c->is_active ? 'badge-good' : '' }}">{{ $c->is_active ? __('متاحة للتجار') : __('موقوفة') }}</span>
                                </div>
                                <dl class="grid grid-cols-2 gap-x-4 gap-y-3 border-t border-slate-100 pt-3 text-sm dark:border-slate-800">
                                    <div><dt class="text-xs text-slate-500">{{ __('السعر الأساسي') }}</dt><dd class="tabular-nums" data-base-rate>@if ($b)<bdi>{{ $f($b['cost']) }}</bdi>@if ((float) $b['per_kg'])<span class="block text-xs text-slate-500">+ <bdi>{{ $f($b['per_kg']) }}</bdi> / {{ __('كجم') }}</span>@endif @if (! empty($b['route']))<span class="block text-xs text-slate-500" data-base-route>{{ __('من :from إلى :to', ['from' => $b['route'][0], 'to' => $b['route'][1]]) }}</span>@endif @else<span class="text-slate-400" title="{{ __('لا تصل الشركة لهذا المسار، أو لم تُجلب الأسعار بعد') }}">—</span>@endif</dd></div>
                                    <div><dt class="text-xs text-slate-500">{{ __('سعرنا للتاجر') }}</dt><dd class="font-semibold tabular-nums">@if ($c->exists)<bdi>{{ $f($c->cost) }}</bdi>@if ((float) $c->cost_per_kg)<span class="block text-xs font-normal text-slate-500">+ <bdi>{{ $f($c->cost_per_kg) }}</bdi> / {{ __('كجم') }}</span>@endif @else<span class="text-slate-400">—</span>@endif</dd></div>
                                    <div><dt class="text-xs text-slate-500">{{ __('ربح المنصة') }}</dt><dd class="tabular-nums" data-platform-margin>@if ($c->exists && $b)<bdi @class(['text-rose-600 dark:text-rose-400' => (float) $c->cost < $b['cost']])>{{ $f((float) $c->cost - $b['cost']) }}</bdi>@else<span class="text-slate-400">—</span>@endif</dd></div>
                                    <div><dt class="text-xs text-slate-500">{{ __('سعر البيع المقترح') }}</dt><dd class="tabular-nums">@if ($c->exists)<bdi>{{ $f($c->price) }}</bdi>@if ((float) $c->price_per_kg)<span class="block text-xs text-slate-500">+ <bdi>{{ $f($c->price_per_kg) }}</bdi> / {{ __('كجم') }}</span>@endif @else<span class="text-slate-400">—</span>@endif</dd></div>
                                    <div><dt class="text-xs text-slate-500">{{ __('المتاجر') }}</dt><dd class="tabular-nums">{{ $usage[$c->code] ?? 0 }}</dd></div>
                                    <div><dt class="text-xs text-slate-500">{{ __('حسابات التجار') }}</dt><dd data-contracts="{{ $c->code }}">@if (in_array($c->code, \App\Models\PlatformCarrier::contractCodes(), true))<span class="tabular-nums">{{ $contracts[$c->code] ?? 0 }}</span>@if ($c->exists && ! $c->own_allowed) <span class="badge badge-bad">{{ __('الربط الخاص موقوف') }}</span>@endif @else<span class="text-slate-400" title="{{ __('لا ربط آلي بحساب التاجر لهذه الشركة') }}">—</span>@endif</dd></div>
                                </dl>
                                <button type="button" class="btn btn-ghost mt-auto w-full border border-slate-200 dark:border-slate-700 !py-1.5 text-sm" onclick="document.getElementById('dlg-catalog').dataset.label = {{ Js::from($c->name()) }}; openForm('dlg-catalog', {{ Js::from(['base_info' => $b ? $f($b['cost']).((float) $b['per_kg'] ? ' + '.$f($b['per_kg']).' / '.__('كجم') : '') : '—', 'cost' => $c->exists ? (float) $c->cost : ($b['cost'] ?? null), 'cost_per_kg' => $c->exists ? (float) $c->cost_per_kg : ($b['per_kg'] ?? 0), 'price' => $c->exists ? (float) $c->price : null, 'price_per_kg' => (float) $c->price_per_kg, 'base_weight' => (float) ($c->base_weight ?? 1), 'eta' => $c->eta, 'sort' => $c->sort, 'service' => $c->serviceKey(), 'free_packaging' => (bool) $c->free_packaging, 'own_allowed' => ! $c->exists || $c->own_allowed, 'is_active' => $c->exists ? $c->is_active : true]) }}, '{{ route('admin.shipping.catalog', $c->code) }}')">{{ $c->exists ? __('تعديل') : __('تسعير') }}</button>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
        @if ($unknown)
            <p class="border-t border-slate-200 p-4 text-xs leading-5 text-slate-500 dark:border-slate-800" data-unknown-partners>{{ __('شركات في حساب المنصة لم تُضف إلى القائمة بعد: :names.', ['names' => implode(__('، '), $unknown)]) }}</p>
        @endif
    </section>
    <x-form-dialog id="dlg-catalog" :label="__('شركة شحن')" :action="'#'">
        <div class="sm:col-span-2"><label class="label" for="pc-base">{{ __('السعر الأساسي في حساب المنصة') }}</label><input id="pc-base" name="base_info" class="input bg-slate-50 dark:bg-slate-900" readonly tabindex="-1"></div>
        <div><label class="label" for="pc-cost">{{ __('سعرنا للتاجر للشحنة') }}</label><input id="pc-cost" name="cost" type="number" step="0.01" min="0" class="input" dir="ltr" required></div>
        <div><label class="label" for="pc-cost-kg">{{ __('سعرنا لكل كجم زائد') }}</label><input id="pc-cost-kg" name="cost_per_kg" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0"></div>
        <div><label class="label" for="pc-price">{{ __('سعر البيع المقترح') }}</label><input id="pc-price" name="price" type="number" step="0.01" min="0" class="input" dir="ltr" required></div>
        <div><label class="label" for="pc-price-kg">{{ __('سعر البيع لكل كجم زائد') }}</label><input id="pc-price-kg" name="price_per_kg" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0"></div>
        <div><label class="label" for="pc-weight">{{ __('الوزن الأساسي (كجم)') }}</label><input id="pc-weight" name="base_weight" type="number" step="0.1" min="0.1" class="input" dir="ltr" required></div>
        <div><label class="label" for="pc-eta">{{ __('مدة التوصيل') }}</label><input id="pc-eta" name="eta" class="input" maxlength="40" placeholder="{{ __('مثل: 1–3 أيام') }}"></div>
        <div><label class="label" for="pc-service">{{ __('نوع الخدمة') }}</label><select id="pc-service" name="service" class="input">@foreach (\App\Models\PlatformCarrier::SERVICES as $k => $sv)<option value="{{ $k }}">{{ __($sv[0]) }}</option>@endforeach</select></div>
        <div><label class="label" for="pc-sort">{{ __('الترتيب') }}</label><input id="pc-sort" name="sort" type="number" min="0" max="999" class="input" dir="ltr" placeholder="{{ __('تلقائي') }}"></div>
        <label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="hidden" name="free_packaging" value="0"><input type="checkbox" name="free_packaging" value="1"> {{ __('مواد تغليف مجانية') }}</label>
        <label class="flex items-center gap-2 self-end pb-2 text-sm" title="{{ __('للشركات التي تربط آليًا بمفاتيح حساب التاجر (سمسا، أرامكس)') }}"><input type="hidden" name="own_allowed" value="0"><input type="checkbox" name="own_allowed" value="1" checked> {{ __('السماح بربط حساب التاجر الخاص') }}</label>
        <label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('متاحة للتجار') }}</label>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('سعرنا يُخصم من محفظة التاجر عن كل شحنة، ويُملأ أول مرة بالسعر الأساسي. إيقاف الشركة يخفيها عن عملاء كل التجار الذين فعّلوها، والشحنات القائمة تكمل.') }}</p>
    </x-form-dialog>

    {{-- حسابات المنصة لدى المزودين الوسطاء: تعمل خلف الكواليس --}}
    <h2 class="mt-8 mb-3 text-sm font-bold text-slate-500">{{ __('حسابات المنصة لدى المزودين') }}</h2>
    <div class="grid gap-5 lg:grid-cols-2">
        <form method="POST" action="{{ route('admin.shipping.update') }}" class="card flex flex-col gap-4" data-torod-account>
            @csrf @method('PUT')
            <div class="flex flex-wrap items-center gap-2">
                <h3 class="font-bold">{{ __('حساب طرود للمنصة') }}</h3>
                <span class="badge {{ $enabled ? 'badge-good' : 'badge-warn' }}">{{ $enabled ? __('متاح للمتاجر') : ($hasKeys ? __('موقوف') : __('بلا مفاتيح')) }}</span>
                @if ($enabled && ($settings['test_mode'] ?? true))<span class="badge badge-warn">{{ __('تجربة') }}</span>@endif
                @if (! empty($settings['checked_at']))<span class="text-xs text-slate-500">{{ __('آخر فحص: :t', ['t' => $at($settings['checked_at'])]) }}@if (! empty($settings['partners'])) · {{ __(':n شركة', ['n' => count($settings['partners'])]) }}@endif</span>@endif
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="t-id">{{ __('معرّف العميل (Client ID)') }}</label>
                    <input id="t-id" name="client_id" class="input font-mono" dir="ltr" autocomplete="off" @required(! $hasKeys) placeholder="{{ $hasKeys ? __('•••••••• محفوظ') : '' }}">
                    @error('client_id')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="t-secret">{{ __('المفتاح السري (Client Secret)') }}</label>
                    <input id="t-secret" name="client_secret" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" @required(! $hasKeys) placeholder="{{ $hasKeys ? __('•••••••• محفوظ') : '' }}">
                    @error('client_secret')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="flex flex-wrap gap-5 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" name="test_mode" value="1" @checked($settings['test_mode'] ?? true)> {{ __('بيئة التجربة (demo.stage.torod.co)') }}</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="active" value="1" @checked($settings['active'] ?? true)> {{ __('متاح للمتاجر') }}</label>
            </div>
            <p class="text-xs leading-5 text-slate-500">{{ __('من لوحة طرود: الإعدادات ← API. المفاتيح تُحفظ مشفّرة ولا تُعرض بعد الحفظ، والحقل الفارغ يُبقي المحفوظ.') }}</p>
            <div class="mt-auto flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                @if ($hasKeys)<button form="t-check" class="btn btn-ghost">{{ ! empty($settings['partners']) ? __('تحديث قائمة الشركات') : __('فحص الربط') }}</button>@endif
                <button class="btn btn-primary">{{ __('حفظ') }}</button>
            </div>
        </form>
        <form id="t-check" method="POST" action="{{ route('admin.shipping.check') }}" class="hidden">@csrf</form>

        <form method="POST" action="{{ route('admin.shipping.oto') }}" class="card flex flex-col gap-4" data-oto-account>
            @csrf @method('PUT')
            <div class="flex flex-wrap items-center gap-2">
                <h3 class="font-bold">{{ __('حساب OTO للمنصة') }}</h3>
                <span class="badge {{ $otoOn ? 'badge-good' : 'badge-warn' }}">{{ $otoOn ? __('متاح للمتاجر') : ($otoKeys ? __('موقوف') : __('بلا مفاتيح')) }}</span>
                @if ($otoOn && ($oto['test_mode'] ?? true))<span class="badge badge-warn">{{ __('تجربة') }}</span>@endif
                @if (! empty($oto['checked_at']))<span class="text-xs text-slate-500">{{ __('آخر فحص: :t', ['t' => $at($oto['checked_at'])]) }}@if (! empty($oto['cities'])) · {{ __(':n مدينة', ['n' => $oto['cities']]) }}@endif</span>@endif
            </div>
            <div>
                <label class="label" for="o-token">{{ __('مفتاح التحديث (Refresh Token)') }}</label>
                <input id="o-token" name="refresh_token" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" @required(! $otoKeys) placeholder="{{ $otoKeys ? __('•••••••• محفوظ') : '' }}">
                @error('refresh_token')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
            </div>
            <div class="flex flex-wrap gap-5 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" name="test_mode" value="1" @checked($oto['test_mode'] ?? true)> {{ __('بيئة التجربة (staging-api.tryoto.com)') }}</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="active" value="1" @checked($oto['active'] ?? true)> {{ __('متاح للمتاجر') }}</label>
            </div>
            <p class="text-xs leading-5 text-slate-500">{{ __('من لوحة OTO: الإعدادات ← تكاملات API ← ربط. ومع طرود يُقارن سعر الشركة لدى المزودين لكل طلب ويُشحن بالأرخص.') }}</p>
            <div class="mt-auto flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                @if ($otoKeys)<button form="o-check" class="btn btn-ghost">{{ __('فحص الربط') }}</button>@endif
                <button class="btn btn-primary">{{ __('حفظ') }}</button>
            </div>
        </form>
        <form id="o-check" method="POST" action="{{ route('admin.shipping.oto-check') }}" class="hidden">@csrf</form>

        <form method="POST" action="{{ route('admin.shipping.own') }}" class="card flex flex-col gap-3" data-own-torod>
            @csrf @method('PUT')
            <div class="flex items-center justify-between gap-3"><h3 class="font-bold">{{ __('تكامل طرود بحساب المتجر') }}</h3><span class="badge {{ $own ? 'badge-good' : 'badge-bad' }}">{{ $own ? __('متاح للمتاجر') : __('موقوف') }}</span></div>
            <p class="text-sm leading-6 text-slate-500">{{ __('المتجر الذي له حساب في طرود يربطه بمفاتيحه من إعداد شركات الشحن. أوقفه هنا لكل المتاجر، أو لمتجر بعينه من الجدول أدناه.') }}</p>
            <input type="hidden" name="own" value="{{ $own ? 0 : 1 }}">
            <div class="mt-auto flex justify-end"><button class="btn {{ $own ? 'btn-ghost text-rose-600 dark:text-rose-400' : 'btn-primary' }}" @if ($own) onclick="return confirm(@js(__('إيقاف ربط طرود بحسابات المتاجر كلها؟')))" @endif>{{ $own ? __('إيقاف للجميع') : __('إتاحته للمتاجر') }}</button></div>
        </form>
        <div class="card flex flex-col gap-2">
            <h3 class="font-bold">{{ __('رابط تحديث الحالة (Webhook)') }}</h3>
            <input class="input font-mono text-xs" dir="ltr" readonly value="{{ $webhook }}" onclick="this.select()">
            <p class="text-xs leading-5 text-slate-500">{{ __('ضعه في لوحة حساب المنصة لدى طرود لتصل حالة الشحنات فورًا، إضافة إلى التحديث كل ساعة.') }}</p>
        </div>
    </div>

    <section class="card mt-5 overflow-x-auto p-0" data-platform-stores>
        <div class="flex flex-wrap items-center justify-between gap-2 p-4 pb-2">
            <h2 class="font-bold">{{ __('المتاجر التي تشحن عبر حساب المنصة') }}</h2>
            <a href="{{ route('admin.shipments.index') }}" class="text-sm underline">{{ __('سجل الشحنات') }}</a>
        </div>
        <p class="px-4 pb-3 text-xs text-slate-500">{{ __('الإيقاف يخفي الطريقة عن عملاء المتجر فورًا، ولا يستطيع المتجر إعادتها بنفسه. والشحنات القائمة تكمل تتبعها.') }}</p>
        <table class="table">
            <thead><tr><th>{{ __('المتجر') }}</th><th>{{ __('الطريقة') }}</th><th>{{ __('هامش المتجر') }}</th><th>{{ __('مجاني فوق') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($stores as $c)
                @php $sb = $c->code !== 'torod'; $stopped = $c->settings['platform_stopped'] ?? false; @endphp
                <tr class="whitespace-nowrap" data-store-carrier="{{ $c->public_id }}">
                    <td class="font-semibold">{{ $c->store?->name ?? '—' }}</td>
                    <td>{{ $c->viaPlatform() ? __(':name عبر حساب المنصة', ['name' => $c->displayName()]) : ($sb ? __('شحن لفين (حساب المنصة)') : __('تكامل طرود (حساب المتجر)')) }}</td>
                    <td class="tabular-nums">{{ $sb ? $f($c->settings['margin'] ?? 0) : '—' }}</td>
                    <td class="tabular-nums">{{ $c->free_over !== null ? $f($c->free_over) : '—' }}</td>
                    <td>
                        @if ($stopped)<span class="badge badge-bad">{{ __('أوقفته المنصة') }}</span>
                        @elseif (! $c->is_active)<span class="badge">{{ __('أوقفه المتجر') }}</span>
                        @elseif ($c->platformStopped())<span class="badge badge-warn">{{ $sb ? __('شحن لفين موقوف') : __('ربط المتاجر موقوف') }}</span>
                        @else<span class="badge badge-good">{{ __('يعمل') }}</span>@endif
                    </td>
                    <td class="text-end"><form method="POST" action="{{ route('admin.shipping.toggle', $c) }}" @unless ($stopped) onsubmit="return confirm(@js(__('إيقاف :what في :store؟ لن يظهر لعملائه.', ['what' => $sb ? __('شحن لفين') : __('تكامل طرود'), 'store' => (string) $c->store?->name])))" @endunless>@csrf<button class="btn {{ $stopped ? 'btn-primary' : 'btn-ghost text-rose-600 dark:text-rose-400' }} !py-1.5 text-sm">{{ $stopped ? __('إعادة التشغيل') : __('إيقاف') }}</button></form></td>
                </tr>
            @empty
                <x-empty-row cols="6" compact>{{ __('لا يشحن أي متجر عبر حساب المنصة بعد.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </section>
</x-layouts.admin>
