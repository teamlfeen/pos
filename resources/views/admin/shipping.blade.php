@php
    $f = fn ($v) => number_format((float) $v, 2);
    $partners = $settings['partners'] ?? [];
    $tz = config('app.display_timezone', 'Asia/Riyadh');
@endphp
<x-layouts.admin title="الشحن عبر المنصة" subtitle="حسابات المنصة لدى المزودين الوسطاء (طرود، OTO): يضيف المتجر الشركة الفعلية «عبر حساب المنصة» دون عقد، ويُختار أرخص مزود لكل شحنة خلف الكواليس، ولا يرى التاجر ولا العميل إلا الشركة. تكلفة كل شحنة تُخصم من محفظة مدفوعات المتجر.">
    <div class="grid gap-5 lg:grid-cols-3">
        <form method="POST" action="{{ route('admin.shipping.update') }}" class="card space-y-4 lg:col-span-2" data-torod-account>
            @csrf @method('PUT')
            <h2 class="font-bold">{{ __('حساب طرود للمنصة') }}</h2>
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
            <ul class="list-disc space-y-1 ps-5 text-xs leading-5 text-slate-500">
                <li>{{ __('من لوحة طرود: الإعدادات ← API. المفاتيح تُحفظ مشفّرة ولا تُعرض بعد الحفظ، والحقل الفارغ يُبقي المحفوظ.') }}</li>
                <li>{{ __('عنوان استلام كل فرع يُسجَّل في حساب المنصة لدى طرود تلقائيًا أول مرة، وشركات الشحن المفعّلة في حساب المنصة هي التي تظهر للعملاء.') }}</li>
                <li>{{ __('ربط كل التجار بحساب المنصة رسميًا يحتاج اتفاقًا تجاريًا مع طرود (حساب منصة)، ويمكن التجربة الآن بحساب التجربة.') }}</li>
            </ul>
            <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                @if ($hasKeys)<button form="t-check" class="btn btn-ghost">{{ $partners ? __('تحديث قائمة الشركات') : __('فحص الربط') }}</button>@endif
                <button class="btn btn-primary">{{ __('حفظ') }}</button>
            </div>
        </form>
        <form id="t-check" method="POST" action="{{ route('admin.shipping.check') }}" class="hidden">@csrf</form>

        <div class="space-y-5">
            <div class="card">
                <h2 class="font-bold">{{ __('الحالة') }}</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('شحن لفين') }}</dt><dd><span class="badge {{ $enabled ? 'badge-good' : 'badge-warn' }}">{{ $enabled ? __('متاح للمتاجر') : ($hasKeys ? __('موقوف') : __('بلا مفاتيح')) }}</span>@if ($enabled && ($settings['test_mode'] ?? true)) <span class="badge badge-warn">{{ __('تجربة') }}</span>@endif</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('متاجر فعّلته') }}</dt><dd class="font-bold tabular-nums">{{ $stores->count() }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('شحنات هذا الشهر') }}</dt><dd class="font-bold tabular-nums">{{ $month['count'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('تكلفتها على المتاجر') }}</dt><dd class="font-bold tabular-nums"><bdi>{{ $f($month['cost']) }}</bdi> <x-sar /></dd></div>
                    @if (! empty($settings['checked_at']))<div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('آخر فحص') }}</dt><dd><bdi dir="ltr">{{ \Illuminate\Support\Carbon::parse($settings['checked_at'])->timezone($tz)->format('Y-m-d H:i') }}</bdi></dd></div>@endif
                    @if (! empty($settings['wallet_empty_at']))
                        <div class="flex justify-between gap-3" data-torod-wallet><dt class="shrink-0 text-slate-500">{{ __('محفظة طرود') }}</dt><dd class="text-end"><span class="badge badge-warn">{{ __('الرصيد نفد') }}</span>
                            <p class="mt-1 text-xs text-slate-500">{{ __('منذ :time لا تظهر أسعار الشحن للعملاء. اشحن محفظة حساب المنصة في لوحة طرود، ويختفي التنبيه مع أول سعر ناجح.', ['time' => \Illuminate\Support\Carbon::parse($settings['wallet_empty_at'])->timezone($tz)->format('Y-m-d H:i')]) }}</p></dd></div>
                    @endif
                </dl>
            </div>
            <form method="POST" action="{{ route('admin.shipping.own') }}" class="card space-y-3" data-own-torod>
                @csrf @method('PUT')
                <h2 class="font-bold">{{ __('تكامل طرود بحساب المتجر') }}</h2>
                <p class="text-sm leading-6 text-slate-500">{{ __('المتجر الذي له حساب في طرود يربطه بمفاتيحه من إعداد شركات الشحن. أوقفه هنا لكل المتاجر، أو لمتجر بعينه من الجدول أدناه.') }}</p>
                <input type="hidden" name="own" value="{{ $own ? 0 : 1 }}">
                <div class="flex items-center justify-between gap-3"><span class="badge {{ $own ? 'badge-good' : 'badge-bad' }}">{{ $own ? __('متاح للمتاجر') : __('موقوف') }}</span>
                    <button class="btn {{ $own ? 'btn-ghost text-rose-600 dark:text-rose-400' : 'btn-primary' }}" @if ($own) onclick="return confirm(@js(__('إيقاف ربط طرود بحسابات المتاجر كلها؟')))" @endif>{{ $own ? __('إيقاف للجميع') : __('إتاحته للمتاجر') }}</button></div>
            </form>
            <div class="card">
                <h2 class="font-bold">{{ __('رابط تحديث الحالة (Webhook)') }}</h2>
                <input class="input mt-2 font-mono text-xs" dir="ltr" readonly value="{{ $webhook }}" onclick="this.select()">
                <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('ضعه في لوحة حساب المنصة لدى طرود لتصل حالة الشحنات فورًا، إضافة إلى التحديث كل ساعة.') }}</p>
            </div>
        </div>
    </div>

    @php $otoKeys = filled($oto['refresh_token'] ?? null); @endphp
    <form method="POST" action="{{ route('admin.shipping.oto') }}" class="card mt-5 space-y-4" data-oto-account>
        @csrf @method('PUT')
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="font-bold">{{ __('حساب OTO للمنصة') }}</h2>
            <span class="badge {{ $otoOn ? 'badge-good' : 'badge-warn' }}">{{ $otoOn ? __('متاح للمتاجر') : ($otoKeys ? __('موقوف') : __('بلا مفاتيح')) }}</span>
            @if ($otoOn && ($oto['test_mode'] ?? true))<span class="badge badge-warn">{{ __('تجربة') }}</span>@endif
            @if (! empty($oto['checked_at']))<span class="text-xs text-slate-500">{{ __('آخر فحص: :t', ['t' => \Illuminate\Support\Carbon::parse($oto['checked_at'])->timezone($tz)->format('Y-m-d H:i')]) }}@if (! empty($oto['cities'])) · {{ __(':n مدينة', ['n' => $oto['cities']]) }}@endif</span>@endif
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
        <ul class="list-disc space-y-1 ps-5 text-xs leading-5 text-slate-500">
            <li>{{ __('من لوحة OTO: الإعدادات ← تكاملات API ← ربط. يُحفظ مشفّرًا ولا يُعرض بعد الحفظ، والحقل الفارغ يُبقي المحفوظ.') }}</li>
            <li>{{ __('مع طرود يُقارن سعر الشركة لدى المزودين لكل طلب ويُشحن بالأرخص. وعنوان استلام كل فرع يُسجَّل في حساب OTO تلقائيًا أول مرة.') }}</li>
        </ul>
        <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
            @if ($otoKeys)<button form="o-check" class="btn btn-ghost">{{ __('فحص الربط') }}</button>@endif
            <button class="btn btn-primary">{{ __('حفظ') }}</button>
        </div>
    </form>
    <form id="o-check" method="POST" action="{{ route('admin.shipping.oto-check') }}" class="hidden">@csrf</form>

    {{-- شركات الشحن للتجار وأسعارها (TAS-3723): التاجر يرى المفعّل هنا فقط ويختار سعر بيعه --}}
    <section class="card mt-5 overflow-x-auto p-0" id="catalog" data-carrier-catalog>
        <div class="flex flex-wrap items-center gap-2 p-4 pb-2">
            <h2 class="font-bold">{{ __('شركات الشحن للتجار') }}</h2>
            <span class="badge">{{ __(':n مفعّلة', ['n' => $catalog->where('is_active', true)->count()]) }}</span>
            <p class="w-full text-xs leading-5 text-slate-500">{{ __('سعر المنصة يُخصم من محفظة التاجر عن كل شحنة، وسعر البيع المقترح هو ما يظهر للتاجر افتراضيًا ويغيّره كما يشاء. الأساسي يشمل الوزن الأساسي، وكل كجم زائد بسعره. والمزود الوسيط يُختار خلف الكواليس.') }}</p>
        </div>
        <table class="table">
            <thead><tr><th>{{ __('الشركة') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('سعر المنصة') }}</th><th>{{ __('سعر البيع المقترح') }}</th><th>{{ __('هامش التاجر') }}</th><th>{{ __('الوزن الأساسي') }}</th><th>{{ __('مدة التوصيل') }}</th><th>{{ __('منشآت فعّلتها') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($catalog as $c)
                    <tr @class(['opacity-60' => ! $c->is_active]) data-catalog-row="{{ $c->code }}">
                        <td class="whitespace-nowrap font-semibold">{{ $c->name() }}</td>
                        <td><span class="badge {{ $c->is_active ? 'badge-good' : '' }}">{{ $c->is_active ? __('متاحة للتجار') : __('موقوفة') }}</span></td>
                        <td class="whitespace-nowrap tabular-nums">@if ($c->exists)<bdi>{{ $f($c->cost) }}</bdi>@if ((float) $c->cost_per_kg)<span class="text-xs text-slate-500"> + <bdi>{{ $f($c->cost_per_kg) }}</bdi>/{{ __('كجم') }}</span>@endif @else — @endif</td>
                        <td class="whitespace-nowrap tabular-nums">@if ($c->exists)<bdi>{{ $f($c->price) }}</bdi>@if ((float) $c->price_per_kg)<span class="text-xs text-slate-500"> + <bdi>{{ $f($c->price_per_kg) }}</bdi>/{{ __('كجم') }}</span>@endif @else — @endif</td>
                        <td class="whitespace-nowrap tabular-nums">@if ($c->exists)<bdi @class(['text-rose-600 dark:text-rose-400' => (float) $c->price < (float) $c->cost])>{{ $f((float) $c->price - (float) $c->cost) }}</bdi>@else — @endif</td>
                        <td class="whitespace-nowrap tabular-nums">{{ __(':w كجم', ['w' => rtrim(rtrim(number_format((float) ($c->base_weight ?? 1), 2), '0'), '.')]) }}</td>
                        <td class="whitespace-nowrap text-sm">{{ $c->eta ?: '—' }}</td>
                        <td class="tabular-nums">{{ $usage[$c->code] ?? 0 }}</td>
                        <td class="text-end"><button type="button" class="underline" onclick="document.getElementById('dlg-catalog').dataset.label = {{ Js::from($c->name()) }}; openForm('dlg-catalog', {{ Js::from(['cost' => $c->exists ? (float) $c->cost : null, 'cost_per_kg' => (float) $c->cost_per_kg, 'price' => $c->exists ? (float) $c->price : null, 'price_per_kg' => (float) $c->price_per_kg, 'base_weight' => (float) ($c->base_weight ?? 1), 'eta' => $c->eta, 'sort' => $c->sort, 'is_active' => $c->exists ? $c->is_active : true]) }}, '{{ route('admin.shipping.catalog', $c->code) }}')">{{ __('تعديل') }}</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
    <x-form-dialog id="dlg-catalog" :label="__('شركة شحن')" :action="'#'">
        <div><label class="label" for="pc-cost">{{ __('سعر المنصة للشحنة') }}</label><input id="pc-cost" name="cost" type="number" step="0.01" min="0" class="input" dir="ltr" required></div>
        <div><label class="label" for="pc-cost-kg">{{ __('سعر المنصة لكل كجم زائد') }}</label><input id="pc-cost-kg" name="cost_per_kg" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0"></div>
        <div><label class="label" for="pc-price">{{ __('سعر البيع المقترح') }}</label><input id="pc-price" name="price" type="number" step="0.01" min="0" class="input" dir="ltr" required></div>
        <div><label class="label" for="pc-price-kg">{{ __('سعر البيع لكل كجم زائد') }}</label><input id="pc-price-kg" name="price_per_kg" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0"></div>
        <div><label class="label" for="pc-weight">{{ __('الوزن الأساسي (كجم)') }}</label><input id="pc-weight" name="base_weight" type="number" step="0.1" min="0.1" class="input" dir="ltr" required></div>
        <div><label class="label" for="pc-eta">{{ __('مدة التوصيل') }}</label><input id="pc-eta" name="eta" class="input" maxlength="40" placeholder="{{ __('مثل: 1–3 أيام') }}"></div>
        <div><label class="label" for="pc-sort">{{ __('الترتيب') }}</label><input id="pc-sort" name="sort" type="number" min="0" max="999" class="input" dir="ltr" placeholder="{{ __('تلقائي') }}"></div>
        <label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('متاحة للتجار') }}</label>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('إيقاف الشركة يخفيها عن عملاء كل التجار الذين فعّلوها، والشحنات القائمة تكمل.') }}</p>
    </x-form-dialog>

    <section class="card mt-5" data-platform-partners>
        <div class="mb-3 flex items-center gap-2"><h2 class="font-bold">{{ __('شركات الشحن في حساب المنصة') }}</h2>@if ($partners)<span class="badge">{{ count($partners) }}</span>@endif</div>
        @if ($partners)
            <ul class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($partners as $p)
                    <li class="flex items-center gap-3 rounded-xl border border-slate-200 p-2.5 dark:border-slate-800">
                        <span class="relative flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-slate-100 ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700"><span class="text-xs font-bold uppercase text-slate-500" aria-hidden="true">{{ mb_substr($p['name'], 0, 2) }}</span>@if ($p['logo'])<img src="{{ $p['logo'] }}" alt="" class="absolute inset-0 size-full bg-white object-contain p-1" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">@endif</span>
                        <span class="min-w-0"><span class="block truncate text-sm font-semibold">{{ $p['name_ar'] ?: $p['name'] }}</span>@if ($p['eta_ar'] ?: $p['eta'])<span class="block truncate text-xs text-slate-500">{{ $p['eta_ar'] ?: $p['eta'] }}</span>@endif</span>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="text-sm text-slate-500">{{ __('احفظ مفاتيح حساب المنصة ثم اضغط «فحص الربط» لتظهر هنا شركات الشحن المتاحة.') }}</p>
        @endif
    </section>

    <section class="card mt-5 overflow-x-auto p-0" data-platform-shipments>
        <h2 class="p-4 pb-2 font-bold">{{ __('آخر الشحنات على حساب المنصة') }}</h2>
        <table class="table">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('المتجر') }}</th><th>{{ __('الطلب') }}</th><th>{{ __('البيان') }}</th><th class="text-end">{{ __('المبلغ على المتجر') }}</th></tr></thead>
            <tbody>
            @forelse ($entries as $e)
                <tr class="whitespace-nowrap">
                    <td><bdi dir="ltr">{{ $e->created_at->timezone($tz)->format('Y-m-d H:i') }}</bdi></td>
                    <td>{{ $e->order?->store?->name ?? '—' }}</td>
                    <td><bdi dir="ltr">{{ $e->order?->number ?? '—' }}</bdi>@if ($e->order?->carrier_name)<div class="text-xs text-slate-500">{{ $e->order->carrier_name }}</div>@endif</td>
                    <td class="text-sm">{{ isset(\App\Models\StoreWalletEntry::KINDS[$e->kind]) ? __(\App\Models\StoreWalletEntry::KINDS[$e->kind]) : $e->kind }}<div class="text-xs text-slate-500">{{ $e->description }}</div></td>
                    <td class="text-end font-semibold tabular-nums"><bdi dir="ltr">{{ $f(-$e->amount) }}</bdi></td>
                </tr>
            @empty
                <x-empty-row cols="5" compact>{{ __('لا توجد شحنات بعد.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </section>

    <section class="card mt-5 overflow-x-auto p-0" data-platform-stores>
        <h2 class="p-4 pb-2 font-bold">{{ __('المتاجر التي تشحن عبر حساب المنصة') }}</h2>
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
