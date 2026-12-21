{{-- «الشحن والتوصيل» قسم مستقل للمنشأة (TAS-3723): شركات المنصة بسعر التاجر، ومناطق التوصيل وشركات كل منطقة --}}
@php
    use App\Shipping\Carriers;
    $f = fn ($v) => number_format((float) $v, 2);
    $kg = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $on = $catalog->filter(fn ($c) => ($mine[$c->code] ?? null)?->is_active);
@endphp
<x-layouts.app :title="__('الشحن والتوصيل')" :subtitle="__('شركات الشحن التي تتعامل معها وأسعارها لعملائك، ومناطق التوصيل وشركات كل منطقة.')">

    <nav class="mb-4 flex gap-1 border-b border-slate-200 dark:border-slate-800" data-shipping-tabs>
        @foreach (['carriers' => __('شركات الشحن'), 'zones' => __('مناطق التوصيل')] as $k => $label)
            <a href="{{ route($k === 'zones' ? 'shipping.zones' : 'shipping.index', $store ? ['store' => $store->public_id] : []) }}" @class(['-mb-px border-b-2 px-4 py-2 text-sm font-semibold', 'border-slate-900 dark:border-white' => $tab === $k, 'border-transparent text-slate-500 hover:text-slate-900 dark:hover:text-white' => $tab !== $k])>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($stores->isEmpty())
        <div class="card text-sm text-slate-600 dark:text-slate-300" data-no-store>{{ __('أنشئ متجرًا إلكترونيًا أولًا: شركات الشحن ومناطق التوصيل تظهر لعملائه في إتمام الطلب.') }} <a href="{{ route('online-stores.index') }}" class="underline">{{ __('المتاجر') }}</a></div>
    @elseif ($tab === 'carriers')
        @php
            $logoOf = fn ($c) => $logos[$c->code] ?? null;
            $isOn = fn ($c) => ($r = $mine[$c->code] ?? null) && $r->is_active && $r->inSettings();
            $contract = \App\Models\PlatformCarrier::contractCodes();
            $viaName = ['platform' => __('عبر لفين'), 'contract' => __('بعقدك مع الشركة'), 'manual' => __('يدوي')];
            $groups = collect(\App\Models\PlatformCarrier::SERVICES)->map(fn ($sv, $k) => $catalog->filter(fn ($c) => $c->serviceKey() === $k)->values())->filter->isNotEmpty();
        @endphp
        {{-- بطاقة الخدمة: الشركات المتاحة ومزاياها (TAS-3723، على نمط حسن 21/12) --}}
        <section class="card overflow-hidden p-0" data-ship-hero>
            <div class="flex flex-wrap items-center gap-4 p-5">
                <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800"><x-icon name="truck" class="size-6" /></span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-3">
                        <h2 class="text-lg font-bold">{{ __('شحن لفين') }}</h2>
                        @if ($catalog->isNotEmpty())
                            <span class="flex -space-x-2 rtl:space-x-reverse" data-hero-logos>
                                @foreach ($catalog->take(6) as $c)@include('shipping._logo', ['name' => $c->name(), 'logo' => $logoOf($c), 'class' => 'size-8 rounded-full ring-2 !ring-white dark:!ring-slate-900'])@endforeach
                            </span>
                        @endif
                    </div>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ __('شركات الشحن الفعلية بأسعار المنصة: فعّل ما تتعامل معه بضغطة، وحدد سعرك لعملائك.') }}</p>
                </div>
                <div class="text-end" data-hero-count>
                    <div class="text-2xl font-bold tabular-nums"><bdi>{{ $on->count() }} / {{ $catalog->count() }}</bdi></div>
                    <div class="text-xs text-slate-500">{{ __('شركات مفعّلة') }}</div>
                </div>
            </div>
            <ul class="flex flex-wrap gap-x-6 gap-y-2 border-t border-slate-200 bg-slate-50 px-5 py-3 text-xs text-slate-600 dark:border-slate-800 dark:bg-slate-900/60 dark:text-slate-300">
                @foreach ([__('تفعيل بضغطة، بلا عقود ولا رسوم'), __('أسعار منافسة من حساب المنصة'), __('البوليصة من صفحة الطلب'), __('تتبع الشحنة حتى التسليم'), __('التكلفة من محفظة المدفوعات، وتُرد عند الإلغاء')] as $feat)
                    <li class="flex items-center gap-1.5"><x-icon name="check" class="size-4" />{{ $feat }}</li>
                @endforeach
            </ul>
        </section>
        @unless ($ready)
            <div class="mt-3 rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200" data-not-ready>{{ __('الشحن عبر المنصة غير متاح الآن، فلا تظهر الشركات لعملائك حتى يعود.') }}</div>
        @endunless

        {{-- الشركات مجمّعة حسب نوع الخدمة: المفتاح يوقف النوع كله، والترس يفتح شركاته --}}
        @if ($groups->isEmpty())
            <div class="card mt-4 text-sm text-slate-500" data-catalog-empty>{{ __('لا توجد شركات شحن من المنصة الآن. تظهر هنا حين تتيحها المنصة.') }}</div>
        @else
            <div class="mt-4 grid gap-4 lg:grid-cols-2" data-catalog>
                @foreach ($groups as $k => $list)
                    @php $sv = \App\Models\PlatformCarrier::SERVICES[$k]; $n = $list->filter($isOn)->count(); @endphp
                    <article @class(['card flex flex-col gap-4', 'lg:col-span-2' => $loop->first && $groups->count() % 2 === 1]) data-service="{{ $k }}">
                        <div class="flex items-start gap-3">
                            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800"><x-icon :name="$sv[2]" class="size-5" /></span>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-baseline gap-x-2"><h3 class="font-bold">{{ __($sv[0]) }}</h3><span class="text-xs text-slate-500" data-service-count>{{ __('مفعّل :n من :total', ['n' => $n, 'total' => $list->count()]) }}</span></div>
                                <p class="mt-0.5 text-xs leading-5 text-slate-500">{{ __($sv[1]) }}</p>
                            </div>
                            <button type="button" role="switch" aria-checked="{{ $n ? 'true' : 'false' }}" aria-label="{{ __($sv[0]) }}" @class(['relative mt-1 h-6 w-11 shrink-0 rounded-full transition', 'bg-slate-900 dark:bg-white' => $n, 'bg-slate-300 dark:bg-slate-700' => ! $n])
                                onclick="{{ $n ? "confirm(".Js::from(__('إيقاف :name؟ لا تظهر شركاته لعملائك، والشحنات القائمة تكمل.', ['name' => __($sv[0])])).") && document.getElementById('svc-off-$k').submit()" : "document.getElementById('dlg-svc-$k').showModal()" }}">
                                <span @class(['absolute top-0.5 size-5 rounded-full bg-white shadow transition-all dark:bg-slate-900', 'start-[1.375rem]' => $n, 'start-0.5 dark:!bg-slate-400' => ! $n])></span>
                            </button>
                            <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full border border-slate-200 text-slate-500 hover:bg-slate-50 hover:text-slate-900 dark:border-slate-700 dark:hover:bg-slate-800 dark:hover:text-white" onclick="document.getElementById('dlg-svc-{{ $k }}').showModal()" aria-label="{{ __('إدارة :name', ['name' => __($sv[0])]) }}" data-service-open><x-icon name="wrench" class="size-4" /></button>
                        </div>
                        {{-- شركات النوع بأسمائها وحالتها وسعرها، والمفعّلة أولًا (طلب حسن #33) --}}
                        <ul class="-my-1 divide-y divide-slate-100 dark:divide-slate-800" data-service-carriers>
                            @foreach ($list->sortBy(fn ($c) => ! $isOn($c))->take(5) as $c)
                                @php $row = $mine[$c->code] ?? null; $on = $isOn($c); @endphp
                                <li class="flex items-center gap-3 py-2.5" data-service-carrier="{{ $c->code }}" @if ($on) data-on @endif>
                                    @include('shipping._logo', ['name' => $c->name(), 'logo' => $logoOf($c), 'class' => 'size-9 rounded-xl'])
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5"><span class="truncate text-sm font-semibold">{{ $c->name() }}</span>@if ($on)<span class="badge badge-good">{{ __('مفعّلة') }}</span>@endif</div>
                                        <div class="text-xs text-slate-500">@if ($on){{ __('سعرك للعميل') }}: <bdi class="font-semibold text-slate-700 dark:text-slate-200">{{ $f($row->base_fee) }}</bdi> <x-sar />@else{{ __('التكلفة عليك') }}: <bdi>{{ $f($c->cost) }}</bdi> <x-sar />@endif @if ($c->eta) · {{ \App\Shipping\BaseRates::etaHtml($c->eta) }}@endif</div>
                                    </div>
                                    <button type="button" class="btn btn-ghost shrink-0 !px-3 !py-1 text-xs" onclick="document.getElementById('dlg-svc-{{ $k }}').showModal()">{{ $on ? __('تعديل') : __('تفعيل') }}</button>
                                </li>
                            @endforeach
                        </ul>
                        @if ($list->count() > 5)<button type="button" class="self-start text-xs font-semibold underline" onclick="document.getElementById('dlg-svc-{{ $k }}').showModal()">{{ __('كل شركات :name (:n)', ['name' => __($sv[0]), 'n' => $list->count()]) }}</button>@endif
                        <form id="svc-off-{{ $k }}" method="POST" action="{{ route('shipping.services.destroy', $k) }}" class="hidden">@csrf @method('DELETE')</form>
                    </article>

                    {{-- شركات النوع: لكل شركة تكلفتها عليك، وسعرك وربحك إن كانت مفعّلة --}}
                    <dialog id="dlg-svc-{{ $k }}" class="m-auto w-full max-w-2xl overflow-clip rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100" data-service-dialog="{{ $k }}">
                        <div class="flex max-h-[90vh] flex-col">
                            <div class="flex items-start gap-3 border-b border-slate-200 px-6 py-4 dark:border-slate-800">
                                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800"><x-icon :name="$sv[2]" class="size-5" /></span>
                                <div class="min-w-0 flex-1"><h3 class="text-lg font-bold">{{ __($sv[0]) }}</h3><p class="text-xs text-slate-500">{{ __('مفعّل :n من :total', ['n' => $n, 'total' => $list->count()]) }} · {{ __('الأسعار للشحنة شاملة الضريبة') }}</p></div>
                                <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
                            </div>
                            <ul class="flex-1 divide-y divide-slate-100 overflow-y-auto px-6 dark:divide-slate-800">
                                @foreach ($list as $c)
                                    @php
                                        $row = $mine[$c->code] ?? null; $active = $isOn($c);
                                        $price = $active ? (float) $row->base_fee : (float) $c->price;
                                        $perKg = $active ? (float) $row->per_kg : (float) $c->price_per_kg;
                                        $eta = ($active ? $row->eta : null) ?: $c->eta;
                                        $via = $active ? $row->connection() : 'platform';
                                        $canContract = \App\Models\PlatformCarrier::contractAllowed($c->code);
                                        $vals = ['via' => $via, 'price' => $price, 'price_per_kg' => $perKg, 'free_over' => $active ? $row->free_over : null, 'eta' => $eta, 'cities' => $active ? ($row->settings['cities'] ?? []) : []];
                                        $info = ['name' => $c->name(), 'code' => $c->code, 'logo' => $logoOf($c), 'cost' => (float) $c->cost, 'cost_kg' => (float) $c->cost_per_kg, 'weight' => $kg($c->base_weight), 'eta' => $c->eta, 'flat' => $c->flat(), 'active' => $active,
                                            'contract' => $canContract || $via === 'contract', 'saved' => $via === 'contract' && $row->credentials];
                                        $open = 'carrierDialog('.Js::from($vals).", '".route('shipping.carriers.update', $c)."', ".Js::from($info).')';
                                    @endphp
                                    <li class="flex flex-wrap items-center gap-3 py-4" data-carrier-row="{{ $c->code }}">
                                        @include('shipping._logo', ['name' => $c->name(), 'logo' => $logoOf($c), 'class' => 'size-12 rounded-xl'])
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-2"><span class="font-semibold">{{ $c->name() }}</span>
                                                @if ($active)<span class="badge badge-good">{{ __('مفعّلة') }}</span><span class="badge" data-connection="{{ $via }}">{{ $viaName[$via] }}</span>@if ($row->platformStopped())<span class="badge badge-bad">{{ __('أوقفتها المنصة') }}</span>@endif @endif
                                                @if ($active && $via === 'contract')<form method="POST" action="{{ route('shipping.carriers.check', $c) }}" class="inline" data-contract-check>@csrf<button class="text-xs underline">{{ __('فحص الربط') }}</button></form>@if (! empty($row->settings['checked_at']))<span class="text-xs text-slate-500">{{ __('آخر فحص: :t', ['t' => \Illuminate\Support\Carbon::parse($row->settings['checked_at'])->timezone('Asia/Riyadh')->format('Y-m-d H:i')]) }}</span>@endif @endif</div>
                                            <div class="mt-1 text-xs text-slate-500">{{ __('التكلفة عليك') }}: <bdi class="font-semibold text-slate-700 dark:text-slate-200">{{ $f($c->cost) }}</bdi> <x-sar />@if ($c->flat()) {{ __('للشحنة') }}@else {{ __('لأول :w كجم', ['w' => $kg($c->base_weight)]) }} · + <bdi>{{ $f($c->cost_per_kg) }}</bdi> {{ __('لكل كجم إضافي') }}@endif @if ($c->eta) · {{ \App\Shipping\BaseRates::etaHtml($c->eta) }}@endif</div>
                                            @if ($c->free_packaging)<div class="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-slate-700 dark:text-slate-200"><svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>{{ __('مواد تغليف مجانية') }}</div>@endif
                                            @if ($active && $via !== 'platform')<div class="mt-0.5 text-xs text-slate-500">{{ __('سعرك للعميل') }}: <bdi class="font-semibold text-slate-700 dark:text-slate-200">{{ $f($price) }}</bdi> <x-sar /> · {{ $via === 'contract' ? __('التكلفة من عقدك مع الشركة') : __('تدفع للشركة مباشرة') }}</div>
                                            @elseif ($active)<div class="mt-0.5 text-xs text-slate-500">{{ __('سعرك للعميل') }}: <bdi class="font-semibold text-slate-700 dark:text-slate-200">{{ $f($price) }}</bdi> <x-sar /> · {{ __('ربحك') }} <bdi @class(['font-semibold', 'text-rose-600 dark:text-rose-400' => $price < (float) $c->cost])>{{ $f($price - (float) $c->cost) }}</bdi></div>
                                            @else<div class="mt-0.5 text-xs text-slate-500">{{ __('السعر المقترح للعميل') }}: <bdi>{{ $f($price) }}</bdi> <x-sar /></div>@endif
                                        </div>
                                        <button type="button" class="btn btn-ghost !px-3 !py-1.5 text-sm" onclick="{{ $open }}">{{ $active ? __('الربط والتسعير') : __('تفعيل') }}</button>
                                        <button type="button" role="switch" aria-checked="{{ $active ? 'true' : 'false' }}" aria-label="{{ $c->name() }}" @class(['relative h-6 w-11 shrink-0 rounded-full transition', 'bg-slate-900 dark:bg-white' => $active, 'bg-slate-300 dark:bg-slate-700' => ! $active])
                                            onclick="{{ $active ? 'confirm('.Js::from(__('إيقاف :name؟ لا تظهر لعملائك، والشحنات القائمة تكمل.', ['name' => $c->name()])).") && document.getElementById('off-{$c->code}').submit()" : $open }}">
                                            <span @class(['absolute top-0.5 size-5 rounded-full bg-white shadow transition-all dark:bg-slate-900', 'start-[1.375rem]' => $active, 'start-0.5 dark:!bg-slate-400' => ! $active])></span>
                                        </button>
                                        @if ($active)<form id="off-{{ $c->code }}" method="POST" action="{{ route('shipping.carriers.destroy', $c) }}" class="hidden">@csrf @method('DELETE')</form>@endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </dialog>
                @endforeach
            </div>
        @endif
        <p class="mt-3 text-xs leading-5 text-slate-500">{{ __('يرى العميل الشركات المفعّلة بسعرك عند إتمام الطلب. عبر لفين تُخصم تكلفة كل شحنة من محفظة مدفوعاتك وتُرد إذا أُلغيت، وبعقدك تُنشأ البوليصة على حسابك لدى الشركة، ويدويًا تكتب رقمها من موقع الشركة. التفعيل يشمل كل متاجرك، ولكل منطقة توصيل أن تختار شركاتها.') }}</p>

        {{-- شركات توصيل محلية تعمل على لفين (TAS-3370): مفتاح الربط من لوحة الشركة --}}
        <section class="card mt-5 flex flex-wrap items-center gap-4" data-lfeen-courier>
            <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800"><x-icon name="bag" class="size-6" /></span>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2"><h2 class="font-bold">{{ __('شركات توصيل محلية على لفين') }}</h2>
                    @if ($courier)<span @class(['badge', 'badge-good' => $courier->is_active])>{{ $courier->is_active ? __('مربوطة') : __('متوقفة') }}</span>@endif</div>
                <p class="mt-0.5 text-xs leading-5 text-slate-500">{{ __('شركة توصيل تعمل على نظام لفين تعطيك مفتاح ربط: تصلها شحناتك مباشرة بلا موقع خارجي، والسعر من اتفاقك معها، والحالة تصل الطلب فور تغيّرها.') }}</p>
            </div>
            <div class="flex w-full gap-2 sm:w-auto [&>*]:flex-1 sm:[&>*]:flex-none">
            <button type="button" class="btn btn-ghost" onclick="openForm('dlg-courier', {{ Js::from(['price' => $courier ? (float) $courier->base_fee : null]) }}, '{{ route('shipping.courier') }}')">{{ $courier ? __('تعديل الربط') : __('ربط بمفتاح') }}</button>
            @if ($courier)
                <form method="POST" action="{{ route('shipping.legacy', $courier) }}">@csrf @method('PUT')<input type="hidden" name="on" value="{{ $courier->is_active ? 0 : 1 }}"><button class="btn btn-ghost w-full">{{ $courier->is_active ? __('إيقاف') : __('تشغيل') }}</button></form>
            @endif
            </div>
        </section>
        <x-form-dialog id="dlg-courier" :label="__('شركة توصيل على لفين')" :action="route('shipping.courier')">
            <div class="sm:col-span-2"><label class="label" for="lc-key">{{ __('مفتاح الربط من شركة الشحن') }}</label><input id="lc-key" name="link_key" class="input font-mono" dir="ltr" maxlength="255" autocomplete="off" @unless ($courier) required @endunless placeholder="{{ $courier ? __('اتركه فارغًا لإبقاء المفتاح المحفوظ') : '' }}"></div>
            <div><label class="label" for="lc-price">{{ __('رسوم الشحن للعميل') }}</label><input id="lc-price" name="price" type="number" step="0.01" min="0" class="input" dir="ltr" required></div>
        </x-form-dialog>

        {{-- ربط سابق يبقى يعمل ولا يُضاف جديدًا --}}
        @if ($legacyRows->isNotEmpty())
            <section class="card mt-5" data-legacy-carriers>
                <h2 class="font-bold">{{ __('ربط سابق') }}</h2>
                <p class="mt-0.5 text-xs text-slate-500">{{ __('يبقى يعمل كما هو، ولا يُضاف جديدًا. الشركات أعلاه تغني عنه.') }}</p>
                <ul class="mt-2 divide-y divide-slate-100 text-sm dark:divide-slate-800">
                    @foreach ($legacyRows->unique('code') as $o)
                        <li class="flex flex-wrap items-center gap-2 py-2" data-legacy="{{ $o->code }}"><span class="font-medium">{{ $o->displayName() }}</span>
                            <span @class(['badge', 'badge-good' => $o->is_active && ! $o->platformStopped(), 'badge-bad' => $o->platformStopped()])>{{ $o->platformStopped() ? __('أوقفتها المنصة') : ($o->is_active ? __('متاحة') : __('متوقفة')) }}</span>
                            @if ($o->code === 'torod')<form method="POST" action="{{ route('online-stores.carriers.check', [$o->store, $o]) }}">@csrf<button class="underline">{{ __('فحص الربط') }}</button></form>@endif
                            <form method="POST" action="{{ route('shipping.legacy', $o) }}" class="ms-auto">@csrf @method('PUT')<input type="hidden" name="on" value="{{ $o->is_active ? 0 : 1 }}"><button class="underline">{{ $o->is_active ? __('إيقاف') : __('تشغيل') }}</button></form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{-- إدارة عمليات الشحن: كل ما يتصل بالشحن في مكان واحد --}}
        <section class="mt-6" data-ship-ops>
            <h2 class="font-bold">{{ __('إدارة عمليات الشحن') }}</h2>
            <p class="mt-0.5 text-xs text-slate-500">{{ __('مناطق التوصيل ومندوبوك، والاستلام من المتجر، ومحفظة تكاليف الشحن.') }}</p>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                @foreach (array_filter([
                    [route('shipping.zones', $store ? ['store' => $store->public_id] : []), 'pin', __('مناطق التوصيل'), __('المدن ورسومها، ومن يوصل لكل منطقة.')],
                    [route('online-stores.index'), 'bag', __('الاستلام والتوصيل في المتاجر'), __('تشغيل الاستلام من الفرع والتوصيل، ومدة التجهيز، من «تعديل المتجر».')],
                    [route('online-stores.wallet'), 'wallet', __('محفظة المدفوعات'), __('رصيدك، وتكلفة كل شحنة، والمردود منها.')],
                    [route('online-orders.index'), 'box', __('طلبات المتجر'), __('إصدار البوليصة وتتبع الشحنات.')],
                ]) as [$href, $icon, $title, $desc])
                    <a href="{{ $href }}" class="card group flex items-center gap-3 !p-4 hover:border-slate-400 dark:hover:border-slate-600">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800"><x-icon :name="$icon" class="size-5" /></span>
                        <span class="min-w-0 flex-1"><span class="block font-semibold">{{ $title }}</span><span class="block text-xs text-slate-500">{{ $desc }}</span></span>
                        <span class="text-slate-400 group-hover:text-slate-900 dark:group-hover:text-white rtl:rotate-180">›</span>
                    </a>
                @endforeach
            </div>
        </section>

        <x-form-dialog id="dlg-ship" :label="__('شركة شحن')" :action="'#'" :tabs="true" :wide="true">
            <div class="flex items-center gap-3 sm:col-span-2" data-ship-head>
                <span class="relative grid size-14 shrink-0 place-items-center overflow-hidden rounded-xl bg-white ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700"><span class="text-xs font-bold text-slate-500" data-ship-initials></span><img alt="" class="absolute inset-0 hidden size-full bg-white object-contain p-1" referrerpolicy="no-referrer" data-ship-logo onerror="this.classList.add('hidden')"></span>
                <div class="min-w-0"><div class="text-lg font-bold" data-ship-name></div><span class="badge" data-ship-state></span></div>
            </div>
            <fieldset class="sm:col-span-2" data-ship-via><legend class="label">{{ __('طريقة الربط') }}</legend>
                <div class="grid gap-2 sm:grid-cols-3">
                    @foreach (['platform' => [__('عبر لفين'), __('بسعر المنصة بلا عقد، وتُخصم التكلفة من محفظة مدفوعاتك.')], 'contract' => [__('عقدي مع الشركة'), __('بمفاتيح حسابك لديها: البوليصة آليًا على عقدك بلا خصم من المحفظة.')], 'manual' => [__('يدوي'), __('تنشئ البوليصة في موقع الشركة وتكتب رقمها في الطلب.')]] as $v => [$t, $d])
                        <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm has-[:checked]:border-slate-900 has-[:disabled]:opacity-50 dark:border-slate-700 dark:has-[:checked]:border-white" data-via-opt="{{ $v }}"><input type="radio" name="via" value="{{ $v }}" class="mt-0.5" onchange="shipVia(this.form)" @if ($v === 'platform') checked @endif><span><b class="block">{{ $t }}</b><span class="text-xs text-slate-500">{{ $d }}</span></span></label>
                    @endforeach
                </div>
                <p class="mt-1 hidden text-xs text-slate-500" data-contract-off>{{ __('ربط الحساب الخاص غير متاح لهذه الشركة الآن.') }}</p>
            </fieldset>
            @foreach ($contract ?? [] as $code)
                @foreach (Carriers::LIST[$code][2] as $k => $label)
                    <div data-ship-cred="{{ $code }}" hidden><label class="label" for="sc-{{ $code }}-{{ $k }}">{{ __($label) }}</label><input id="sc-{{ $code }}-{{ $k }}" name="credentials[{{ $k }}]" class="input" dir="ltr" maxlength="255" autocomplete="off" disabled @if (in_array($k, ['password', 'api_key', 'account_pin'], true)) type="password" @endif></div>
                @endforeach
            @endforeach
            <p class="hidden text-xs text-slate-500 sm:col-span-2" data-cred-note></p>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 sm:col-span-2 dark:border-slate-800 dark:bg-slate-800/60" data-cost-note data-platform-only>
                <div class="text-sm font-semibold">{{ __('التكلفة عليك كتاجر (شاملة الضريبة)') }}</div>
                <div class="mt-2 grid gap-2 text-sm sm:grid-cols-3">
                    <div><span class="text-slate-500" data-cost-first></span> <bdi class="font-bold" data-cost-base></bdi> <x-sar /></div>
                    <div data-cost-kg-row><span class="text-slate-500">{{ __('لكل كجم إضافي:') }}</span> <bdi class="font-bold" data-cost-kg></bdi> <x-sar /></div>
                    <div><span class="text-slate-500">{{ __('مدة التوصيل من الشركة:') }}</span> <span class="font-bold" data-cost-eta></span></div>
                </div>
            </div>
            <div class="fd-sec">{{ __('تسعير الشحن') }}</div>
            <div><label class="label" for="sh-price">{{ __('رسوم الشحن للعميل') }}</label><input id="sh-price" name="price" type="number" step="0.01" min="0" class="input" dir="ltr" required oninput="shipProfit(this.form)"><p class="mt-1 text-xs text-slate-500">{{ __('تظهر للعميل في صفحة إتمام الطلب.') }}</p></div>
            <div><label class="label" for="sh-kg">{{ __('لكل كجم زائد') }}</label><input id="sh-kg" name="price_per_kg" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0"></div>
            <div><label class="label" for="sh-free">{{ __('شحن مجاني فوق') }}</label><input id="sh-free" name="free_over" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('بلا') }}"></div>
            <div class="rounded-xl border border-slate-200 p-3 text-sm sm:col-span-2 dark:border-slate-800" data-price-summary data-platform-only>
                <div class="font-semibold">{{ __('ملخص التسعير') }}</div>
                <dl class="mt-2 grid grid-cols-3 gap-2 text-center">
                    <div><dt class="text-xs text-slate-500">{{ __('يدفع العميل') }}</dt><dd class="font-bold tabular-nums"><bdi data-sum-price>—</bdi></dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('تدفع للشحن') }}</dt><dd class="font-bold tabular-nums"><bdi data-sum-cost>—</bdi></dd></div>
                    <div><dt class="text-xs text-slate-500" data-sum-label>{{ __('ربحك في كل شحنة') }}</dt><dd class="font-bold tabular-nums"><bdi data-profit>—</bdi></dd></div>
                </dl>
            </div>
            <div class="fd-sec">{{ __('التغطية والتوصيل') }}</div>
            <div class="sm:col-span-2"><label class="label" for="sh-eta">{{ __('مدة التوصيل التي يراها العميل') }}</label><input id="sh-eta" name="eta" class="input" maxlength="40" placeholder="{{ __('مثل: 1–3 أيام') }}"></div>
            @include('partials.city-picker', ['id' => 'sh-cities', 'label' => __('مدن التغطية (اختياري)'), 'empty' => __('كل المدن التي تصلها الشركة.'), 'hint' => __('اتركها فارغة لتظهر الشركة لكل العناوين.')])
        </x-form-dialog>
        <script>
            function carrierDialog(vals, url, info) {
                const d = document.getElementById('dlg-ship'), q = (s) => d.querySelector(s);
                d.dataset.label = info.name; d.dataset.cost = info.cost;
                openForm('dlg-ship', vals, url);
                q('[data-title]').textContent = (info.active ? __(':label — الربط والتسعير') : __('تفعيل :label')).replace(':label', info.name);
                q('[data-ship-name]').textContent = info.name;
                q('[data-ship-initials]').textContent = info.name.slice(0, 2);
                const img = q('[data-ship-logo]');
                img.classList.toggle('hidden', !info.logo); if (info.logo) img.src = info.logo; else img.removeAttribute('src');
                const st = q('[data-ship-state]');
                st.textContent = info.active ? __('مفعّلة') : __('غير مفعّلة'); st.className = 'badge' + (info.active ? ' badge-good' : '');
                q('[data-cost-first]').textContent = info.flat ? __('سعر الشحن:') : __('لأول :w كجم:').replace(':w', info.weight);
                q('[data-cost-kg-row]').classList.toggle('hidden', !!info.flat);
                q('[data-cost-base]').textContent = Number(info.cost).toFixed(2);
                q('[data-cost-kg]').textContent = Number(info.cost_kg).toFixed(2);
                q('[data-cost-eta]').textContent = info.eta || '—';
                q('[data-sum-cost]').textContent = Number(info.cost).toFixed(2);
                d.dataset.code = info.code; d.dataset.contract = info.contract ? 1 : ''; d.dataset.saved = info.saved ? 1 : '';
                const c = q('[data-via-opt=contract] input'); c.disabled = !info.contract;
                q('[data-contract-off]').classList.toggle('hidden', !!info.contract || !@js($contract ?? []).includes(info.code));
                q('[data-via-opt=contract]').hidden = !@js($contract ?? []).includes(info.code);
                shipVia(q('form'));
                shipProfit(q('form'));
            }
            // طريقة الربط (TAS-3760): التكلفة والملخص لـ«عبر لفين»، والمفاتيح لـ«عقدي مع الشركة»
            function shipVia(form) {
                const d = form.closest('dialog'), via = form.querySelector('[name=via]:checked')?.value || 'platform';
                d.querySelectorAll('[data-platform-only]').forEach(e => e.hidden = via !== 'platform');
                d.querySelectorAll('[data-ship-cred]').forEach(e => { const on = via === 'contract' && e.dataset.shipCred === d.dataset.code, i = e.querySelector('input'); e.hidden = !on; i.disabled = !on; i.required = on && !d.dataset.saved; i.value = ''; });
                const note = d.querySelector('[data-cred-note]');
                note.classList.toggle('hidden', via === 'platform');
                note.textContent = via === 'contract' ? (d.dataset.saved ? __('المفاتيح محفوظة مشفّرة. اترك الحقل فارغًا لإبقاء القيمة المحفوظة.') : __('من لوحة حسابك لدى الشركة. تُحفظ مشفّرة، وبعد الحفظ اضغط «فحص الربط».')) : __('لا ربط آلي: أنشئ البوليصة في موقع الشركة، واكتب رقمها في صفحة الطلب، وحدّث حالتها يدويًا.');
            }
            function shipProfit(form) {
                const d = form.closest('dialog'), p = parseFloat(form.price.value), c = parseFloat(d.dataset.cost || 0), el = d.querySelector('[data-profit]');
                d.querySelector('[data-sum-price]').textContent = isNaN(p) ? '—' : p.toFixed(2);
                d.querySelector('[data-sum-label]').textContent = !isNaN(p) && p < c ? __('خسارتك في كل شحنة') : __('ربحك في كل شحنة');
                el.textContent = isNaN(p) ? '—' : Math.abs(p - c).toFixed(2);
                el.className = !isNaN(p) && p < c ? 'text-rose-600 dark:text-rose-400' : '';
            }
        </script>
    @else
        @if ($stores->count() > 1)
            <div class="mb-3 flex flex-wrap items-center gap-2 text-sm" data-store-pick><span class="text-slate-500">{{ __('المتجر') }}</span>
                @foreach ($stores as $st)<a href="{{ route('shipping.zones', ['store' => $st->public_id]) }}" @class(['rounded-full border px-3 py-1', 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => $store?->id === $st->id, 'border-slate-200 dark:border-slate-700' => $store?->id !== $st->id])>{{ $st->name }}</a>@endforeach
            </div>
        @endif
        @if ($store)
            @include('online-store-zones', ['store' => $store, 'zoneCarriers' => $storeCarriers, 'zoneTo' => 'shipping'])
        @endif
    @endif
</x-layouts.app>
