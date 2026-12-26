@php
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone', 'Asia/Riyadh');
    $at = fn ($v) => \Illuminate\Support\Carbon::parse($v)->timezone($tz)->format('Y-m-d H:i');
    $pname = __(\App\Shipping\ShipmentSource::providerName($provider));
    $stages = \App\Http\Controllers\Admin\ShipmentsController::STAGES;
    $tones = ['awaiting' => 'badge-warn', 'transit' => '', 'delivered' => 'badge-good', 'problem' => 'badge-bad'];
    $logo = function ($code, $name) use ($logos) {
        $src = $logos[$code] ?? null;

        return '<span class="relative flex h-8 w-14 shrink-0 items-center justify-center overflow-hidden rounded-md bg-slate-100 ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700"><span class="text-[10px] font-bold uppercase text-slate-500" aria-hidden="true">'.e(mb_substr($name, 0, 2)).'</span>'
            .($src ? '<img src="'.e($src).'" alt="" class="absolute inset-0 size-full bg-white object-contain p-1" loading="lazy" onerror="this.remove()">' : '').'</span>';
    };
@endphp
<x-layouts.admin :title="$pname" :subtitle="__('حساب المنصة لدى :provider: الربط والإعداد، وشحناته هذا الشهر وتكلفتها وربحها، والشركات المتاحة عبره بأسعارها. يعمل خلف الكواليس، ولا يرى التاجر ولا العميل إلا شركة الشحن.', ['provider' => $pname])">
    @if ($torod && ! empty($settings['wallet_empty_at']))
        <div class="card mb-5 flex flex-wrap items-center gap-3 border-amber-300 dark:border-amber-800" data-torod-wallet>
            <span class="badge badge-warn">{{ __('الرصيد نفد') }}</span>
            <p class="min-w-0 flex-1 text-sm">{{ __('منذ :time لا تظهر أسعار الشحن للعملاء. اشحن محفظة حساب المنصة في لوحة طرود، ويختفي التنبيه مع أول سعر ناجح.', ['time' => $at($settings['wallet_empty_at'])]) }}</p>
        </div>
    @endif

    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5" data-provider-stats>
        <x-stat :label="__('شحنات هذا الشهر')" :value="$stats['month']" icon="truck" :hint="__('الإجمالي :n', ['n' => $stats['total']])" :href="route('admin.shipments.index', ['via' => $provider])" />
        <x-stat :label="__('بانتظار الاستلام')" :value="$stats['awaiting']" icon="clock" tone="warn" :hint="__('في الطريق :n', ['n' => $stats['transit']])" :href="route('admin.shipments.index', ['via' => $provider, 'stage' => 'awaiting'])" />
        <x-stat :label="__('تكلفتها لدى المزود')" :value="$f($stats['cost'])" :money="true" icon="box" />
        <x-stat :label="__('خُصم من المتاجر')" :value="$f($stats['charged'])" :money="true" icon="wallet" />
        <x-stat :label="__('ربح المنصة')" :value="$f($stats['profit'])" :money="true" icon="check" :tone="$stats['profit'] < 0 ? 'bad' : 'good'" :hint="__('على الشحنات المعروفة تكلفتها')" />
    </div>

    <div class="mt-5 grid gap-5 lg:grid-cols-3">
        @if ($torod)
            <form method="POST" action="{{ route('admin.shipping.update') }}" class="card flex flex-col gap-4 lg:col-span-2 lg:self-start" data-torod-account>
                @csrf @method('PUT')
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-bold">{{ __('حساب المنصة لدى طرود') }}</h2>
                    <span class="badge {{ $enabled ? 'badge-good' : 'badge-warn' }}">{{ $enabled ? __('متاح للمتاجر') : ($hasKeys ? __('موقوف') : __('بلا مفاتيح')) }}</span>
                    @if ($enabled && ($settings['test_mode'] ?? true))<span class="badge badge-warn">{{ __('تجربة') }}</span>@endif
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
        @else
            <form method="POST" action="{{ route('admin.shipping.oto') }}" class="card flex flex-col gap-4 lg:col-span-2 lg:self-start" data-oto-account>
                @csrf @method('PUT')
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-bold">{{ __('حساب المنصة لدى OTO') }}</h2>
                    <span class="badge {{ $enabled ? 'badge-good' : 'badge-warn' }}">{{ $enabled ? __('متاح للمتاجر') : ($hasKeys ? __('موقوف') : __('بلا مفاتيح')) }}</span>
                    @if ($enabled && ($settings['test_mode'] ?? true))<span class="badge badge-warn">{{ __('تجربة') }}</span>@endif
                </div>
                <div>
                    <label class="label" for="o-token">{{ __('مفتاح التحديث (Refresh Token)') }}</label>
                    <input id="o-token" name="refresh_token" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" @required(! $hasKeys) placeholder="{{ $hasKeys ? __('•••••••• محفوظ') : '' }}">
                    @error('refresh_token')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                </div>
                <div class="flex flex-wrap gap-5 text-sm">
                    <label class="flex items-center gap-2"><input type="checkbox" name="test_mode" value="1" @checked($settings['test_mode'] ?? true)> {{ __('بيئة التجربة (staging-api.tryoto.com)') }}</label>
                    <label class="flex items-center gap-2"><input type="checkbox" name="active" value="1" @checked($settings['active'] ?? true)> {{ __('متاح للمتاجر') }}</label>
                </div>
                <p class="text-xs leading-5 text-slate-500">{{ __('من لوحة OTO: الإعدادات ← تكاملات API ← ربط. ومع طرود يُقارن سعر الشركة لدى المزودين لكل طلب ويُشحن بالأرخص.') }}</p>
                <div class="mt-auto flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    @if ($hasKeys)<button form="o-check" class="btn btn-ghost">{{ __('فحص الربط') }}</button>@endif
                    <button class="btn btn-primary">{{ __('حفظ') }}</button>
                </div>
            </form>
            <form id="o-check" method="POST" action="{{ route('admin.shipping.oto-check') }}" class="hidden">@csrf</form>
        @endif

        <div class="flex flex-col gap-5">
            <dl class="card grid grid-cols-2 gap-x-4 gap-y-3 text-sm" data-provider-status>
                <dt class="text-slate-500">{{ __('الحالة') }}</dt><dd class="text-end font-semibold">{{ $enabled ? __('متاح للمتاجر') : ($hasKeys ? __('موقوف') : __('بلا مفاتيح')) }}</dd>
                <dt class="text-slate-500">{{ __('البيئة') }}</dt><dd class="text-end">{{ ($settings['test_mode'] ?? true) ? __('تجربة') : __('إنتاج') }}</dd>
                <dt class="text-slate-500">{{ __('آخر فحص') }}</dt><dd class="text-end"><bdi dir="ltr">{{ ! empty($settings['checked_at']) ? $at($settings['checked_at']) : '—' }}</bdi></dd>
                @if ($torod)
                    <dt class="text-slate-500">{{ __('الشركات في الحساب') }}</dt><dd class="text-end tabular-nums">{{ count($settings['partners'] ?? []) ?: '—' }}</dd>
                    <dt class="text-slate-500">{{ __('رصيد المحفظة') }}</dt><dd class="text-end">@if (! empty($settings['wallet_empty_at']))<span class="badge badge-warn">{{ __('نفد') }}</span>@else{{ __('يكفي للتسعير') }}@endif</dd>
                @else
                    <dt class="text-slate-500">{{ __('المدن المتاحة') }}</dt><dd class="text-end tabular-nums">{{ $settings['cities'] ?? '—' }}</dd>
                @endif
            </dl>
            @if ($torod)
                <form method="POST" action="{{ route('admin.shipping.own') }}" class="card flex flex-col gap-3" data-own-torod>
                    @csrf @method('PUT')
                    <div class="flex items-center justify-between gap-3"><h3 class="font-bold">{{ __('تكامل طرود بحساب المتجر') }}</h3><span class="badge {{ $own ? 'badge-good' : 'badge-bad' }}">{{ $own ? __('متاح للمتاجر') : __('موقوف') }}</span></div>
                    <p class="text-sm leading-6 text-slate-500">{{ __('المتجر الذي له حساب في طرود يربطه بمفاتيحه من إعداد شركات الشحن. أوقفه هنا لكل المتاجر، أو لمتجر بعينه من صفحة «الشحن عبر المنصة».') }}</p>
                    <input type="hidden" name="own" value="{{ $own ? 0 : 1 }}">
                    <div class="flex justify-end"><button class="btn {{ $own ? 'btn-ghost text-rose-600 dark:text-rose-400' : 'btn-primary' }}" @if ($own) onclick="return confirm(@js(__('إيقاف ربط طرود بحسابات المتاجر كلها؟')))" @endif>{{ $own ? __('إيقاف للجميع') : __('إتاحته للمتاجر') }}</button></div>
                </form>
                <div class="card flex flex-col gap-2">
                    <h3 class="font-bold">{{ __('رابط تحديث الحالة (Webhook)') }}</h3>
                    <input class="input font-mono text-xs" dir="ltr" readonly value="{{ $webhook }}" onclick="this.select()">
                    <p class="text-xs leading-5 text-slate-500">{{ __('ضعه في لوحة حساب المنصة لدى طرود لتصل حالة الشحنات فورًا، إضافة إلى التحديث كل ساعة.') }}</p>
                </div>
            @endif
        </div>
    </div>

    {{-- الشركات عبر المزود: جدول واحد بالشعار، وتكلفة المزود وسعرنا والربح (طلب حسن 21/12: لا تُكرر البيانات في بطاقات) --}}
    <section class="card mt-5 overflow-x-auto p-0" data-provider-companies>
        <div class="flex flex-wrap items-center justify-between gap-2 p-4 pb-2">
            <h2 class="font-bold">{{ __('شركات الشحن عبر :provider', ['provider' => $pname]) }}</h2>
            <a href="{{ route('admin.shipping.edit') }}#catalog" class="text-sm underline">{{ __('تعديل أسعارنا') }}</a>
        </div>
        <p class="px-4 pb-3 text-xs text-slate-500">
            @if (! empty($rates['checked_at'])){{ __('التكلفة لشحنة 1 كجم من :from إلى :to، آخر تحديث :t. ولكل طلب يُشحن بالأرخص بين المزودين.', ['from' => $rates['from'] ?? '—', 'to' => $rates['to'] ?? '—', 't' => $at($rates['checked_at'])]) }}
            @else{{ __('لم تُجلب الأسعار بعد: حدّثها من صفحة «الشحن عبر المنصة».') }}@endif
        </p>
        <table class="table">
            <thead><tr><th>{{ __('الشركة') }}</th><th class="text-end">{{ __('تكلفة المزود') }}</th><th class="text-end">{{ __('سعرنا') }}</th><th class="text-end">{{ __('الربح') }}</th><th>{{ __('الأرخص') }}</th><th>{{ __('للتجار') }}</th><th class="text-end">{{ __('شحنات الشهر') }}</th></tr></thead>
            <tbody>
            @forelse ($companies as $c)
                <tr class="whitespace-nowrap" data-provider-company="{{ $c->code }}">
                    <td><div class="flex items-center gap-2.5">{!! $logo($c->code, $c->name) !!}<span><span class="block font-semibold">{{ $c->name }}</span>@if ($eta = \App\Shipping\BaseRates::eta($c->eta))<span class="block text-xs text-slate-500">{{ $eta }}</span>@endif</span></div></td>
                    <td class="text-end tabular-nums">@if ($c->cost !== null)<bdi dir="ltr">{{ $f($c->cost) }}</bdi>@if ($c->per_kg)<span class="block text-xs text-slate-500">{{ __('+:v لكل كجم', ['v' => $f($c->per_kg)]) }}</span>@endif @else<span class="text-slate-400">—</span>@endif</td>
                    <td class="text-end tabular-nums">@if ($c->price !== null)<bdi dir="ltr">{{ $f($c->price) }}</bdi>@else<span class="text-slate-400">—</span>@endif</td>
                    <td @class(['text-end font-semibold tabular-nums', 'text-rose-600 dark:text-rose-400' => $c->profit !== null && $c->profit < 0])>@if ($c->profit !== null)<bdi dir="ltr">{{ $f($c->profit) }}</bdi>@else<span class="font-normal text-slate-400">—</span>@endif</td>
                    <td>@if ($c->cost === null)<span class="text-xs text-slate-400">—</span>@elseif ($c->cheapest)<span class="badge badge-good">{{ __('هنا') }}</span>@else<span class="text-xs text-slate-500">{{ __('لدى مزود آخر') }}</span>@endif</td>
                    <td>@if ($c->active)<span class="badge badge-good">{{ __('متاحة') }}</span>@else<span class="badge">{{ __('موقوفة') }}</span>@endif</td>
                    <td class="text-end tabular-nums">@if ($c->shipments)<a class="underline" href="{{ route('admin.shipments.index', ['via' => $provider, 'carrier' => $c->code]) }}">{{ $c->shipments }}</a>@else<span class="text-slate-400">0</span>@endif</td>
                </tr>
            @empty
                <x-empty-row cols="7" compact>{{ __('لا شركات معروفة عبر هذا المزود بعد: افحص الربط ثم حدّث الأسعار.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </section>

    <section class="card mt-5 overflow-x-auto p-0" data-provider-shipments>
        <div class="flex flex-wrap items-center justify-between gap-2 p-4 pb-2">
            <h2 class="font-bold">{{ __('آخر الشحنات') }}</h2>
            <a href="{{ route('admin.shipments.index', ['via' => $provider]) }}" class="text-sm underline">{{ __('كل شحنات :provider', ['provider' => $pname]) }}</a>
        </div>
        <table class="table">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('المتجر') }}</th><th>{{ __('الطلب') }}</th><th>{{ __('الشركة') }}</th><th>{{ __('رقم البوليصة') }}</th><th>{{ __('الحالة') }}</th><th class="text-end">{{ __('تكلفة المزود') }}</th></tr></thead>
            <tbody>
            @forelse ($recent as $o)
                @php $stage = \App\Http\Controllers\Admin\ShipmentsController::stageOf($o); $name = \App\Shipping\ShipmentSource::name($o); @endphp
                <tr class="whitespace-nowrap" data-shipment="{{ $o->public_id }}">
                    <td><bdi dir="ltr">{{ ($o->shipped_at ?? $o->created_at)->timezone($tz)->format('Y-m-d H:i') }}</bdi></td>
                    <td class="font-semibold">{{ $o->store?->name ?? '—' }}</td>
                    <td><bdi dir="ltr">{{ $o->number }}</bdi></td>
                    <td><div class="flex items-center gap-2.5">{!! $logo((string) $o->shipping_company, $name) !!}<span>{{ $name }}</span></div></td>
                    <td><bdi dir="ltr" class="font-mono text-xs">{{ $o->awb }}</bdi></td>
                    <td><span class="badge {{ $tones[$stage] }}">{{ $stage === 'problem' ? __(\App\Shipping\Carrier::STATUSES[$o->shipment_status] ?? $stages[$stage]) : __($stages[$stage]) }}</span></td>
                    <td class="text-end tabular-nums">@if ($o->provider_cost !== null)<bdi dir="ltr">{{ $f($o->provider_cost) }}</bdi>@else<span class="text-slate-400">—</span>@endif</td>
                </tr>
            @empty
                <x-empty-row cols="7" compact>{{ __('لا شحنات عبر هذا المزود بعد.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </section>
</x-layouts.admin>
