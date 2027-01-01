{{-- LFEEN Pay (TAS-2824): صفحة الدافع العامة. الطلب بصوره وإجماليه، وطرق الدفع التي يسمح بها التاجر، بلا تسجيل دخول، ويُدفع مرة واحدة --}}
@php
    use App\Support\StoreDomain;
    $f = fn ($v) => number_format((float) $v, 2);
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $state = $req->state();
    $delivery = (float) $order->total - (float) $order->subtotal;
    $tz = config('app.display_timezone');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('طلب دفع') }} — {{ $store->title() }}</title>
    @include('store.theme-init', ['mode' => isset($store) ? $store->designed()['style']['mode'] : 'toggle'])
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
    @include('partials.surface-theme', ['surface' => 'store'])
</head>
<body class="min-h-screen bg-slate-100 p-4 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    @include('partials.brand-loader', ['est' => $store->establishment, 'logo' => \App\Support\BranchBrand::logoUrl($store->branch) ?? $store->establishment->logoUrl(), 'name' => $store->title()])
    <main class="mx-auto max-w-lg space-y-4 py-4" data-lfeen-pay="{{ $state }}">
        <header class="flex items-center justify-between gap-3">
            <a href="{{ $store->url() }}" class="min-w-0 truncate text-sm font-semibold hover:underline">{{ $store->title() }}</a>
            <span class="flex shrink-0 items-center gap-1.5 text-xs font-bold tracking-wide" dir="ltr"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/></svg>LFEEN Pay</span>
        </header>
        @include('store.partials.demo-pay')

        @if (session('status'))<div class="rounded-xl bg-emerald-50 p-3 text-center text-sm text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200" role="status">{{ session('status') }}</div>@endif
        @if (session('error'))<div class="rounded-xl bg-rose-50 p-3 text-center text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300" role="alert" data-pay-error>{{ session('error') }}</div>@endif

        <section class="card">
            <p class="text-sm text-slate-500" data-sender>{!! $req->source === 'merchant' ? __('وصلك طلب دفع من :name', ['name' => '<bdi class="font-semibold text-slate-800 dark:text-slate-100">'.e($req->sender_name).'</bdi>']) : __('وصلك طلب دفع من :name لطلب من :store', ['name' => '<bdi class="font-semibold text-slate-800 dark:text-slate-100">'.e($req->sender_name).'</bdi>', 'store' => '<bdi>'.e($store->title()).'</bdi>']) !!}</p>
            @if ($req->message)<blockquote class="mt-2 rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800/60" data-message>{{ $req->message }}</blockquote>@endif
            <div class="mt-3 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <div class="text-xs text-slate-500">{{ __('المبلغ المطلوب') }}</div>
                    <div class="text-3xl font-extrabold tabular-nums" data-total>{{ $f($order->payNow()) }} <span class="text-sm font-normal text-slate-500">{{ $cur }}</span></div>
                </div>
                <div class="text-end">
                    <span class="{{ $req->tone() }}" data-state>{{ $req->stateLabel() }}</span>
                    @if ($state === 'open')<div class="mt-1 text-xs text-slate-500">{{ __('صالح حتى :time', ['time' => '']) }}<bdi dir="ltr" class="tabular-nums">{{ $req->expires_at->timezone($tz)->format('Y-m-d H:i') }}</bdi></div>@endif
                </div>
            </div>
        </section>

        @if ($needsAddress)
            {{-- مسودة توصيل (TAS-4033): العميل يحدد عنوانه، ثم طريقة التوصيل بسعرها الحقيقي، ثم تظهر طرق الدفع بالإجمالي الجديد --}}
            @php
                $pickOld = old('pick');
                // مدة الشحن بلغة الصفحة («3-5 أيام» المكتوبة في إعداد الشركة كـ«3-5 days» من المزود)
                $eta = fn ($v) => \App\Shipping\BaseRates::eta(preg_replace('/\s*(أيام|ايام|يوم|days?)\s*$/iu', ' days', (string) $v));
                $opts = [];
                if ($ship) {
                    if ($ship['own']) {
                        $opts[] = ['key' => 'own', 'name' => __('مندوب المتجر'), 'sub' => $zones->isNotEmpty() ? __('حسب منطقة التوصيل') : __('توصيل مباشر من المتجر'), 'fee' => $zones->isNotEmpty() ? null : $store->deliveryFeeFor((float) $order->subtotal), 'off' => false];
                    }
                    foreach ($ship['carriers'] as $c) {
                        if ($c['live']) {
                            $q = $ship['couriers'][$c['id']] ?? null;
                            foreach ($q['options'] ?? [] as $o) {
                                $opts[] = ['key' => $c['id'].'|'.$o['id'], 'name' => $o['name'], 'logo' => $o['logo'] ?? null, 'sub' => ! empty($o['eta']) ? __('التوصيل خلال :eta', ['eta' => $eta($o['eta'])]) : __('شحن إلى العنوان'), 'fee' => (float) $o['fee'], 'off' => false];
                            }
                        } else {
                            $opts[] = ['key' => (string) $c['id'], 'name' => $c['name'], 'logo' => $c['logo'], 'sub' => ! $c['covers'] ? __('لا تصل إلى «:city»', ['city' => $ship['city']]) : ($c['eta'] ? __('التوصيل خلال :eta', ['eta' => $eta($c['eta'])]) : __('شحن إلى العنوان')), 'fee' => (float) $c['fee'], 'off' => ! $c['covers']];
                        }
                    }
                }
                // منطقة مندوب المتجر التي تشمل مدينة العنوان تُختار مسبقًا
                $zoneAuto = $addr && ! empty($addr['city']) ? $zones->first(fn ($z) => $z->serves($addr['city']))?->id : null;
                $firstOn = collect($opts)->firstWhere('off', false)['key'] ?? null;
                $pickOn = collect($opts)->contains(fn ($o) => $o['key'] === $pickOld && ! $o['off']) ? $pickOld : $firstOn;
            @endphp
            <section class="card space-y-4" id="lpAddress" data-lp-address>
                <div>
                    <h1 class="font-bold">{{ __('عنوان التوصيل') }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ __('حدّد عنوانك وطريقة التوصيل، ثم ادفع. رسوم التوصيل تُضاف إلى المبلغ حسب عنوانك.') }}</p>
                </div>
                @if ($errors->any())<div class="rounded-xl bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300" role="alert" data-address-error>{{ $errors->first() }}</div>@endif
                <form method="POST" action="{{ StoreDomain::route('store.lfeen.address', $req->token) }}" id="lpAddrForm">@csrf<div id="lpAddrFields"></div></form>
                @if ($addr)
                    <div class="flex items-start gap-3 rounded-xl border border-slate-900 p-3 text-sm ring-1 ring-slate-900 dark:border-white dark:ring-white" data-address-line>
                        <svg class="mt-0.5 size-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.2 7 13 7 13s7-7.8 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/></svg>
                        <span class="min-w-0 flex-1"><b class="block">{{ $addr['label'] ?? __('المنزل') }}</b><span class="block text-xs text-slate-500">{{ (new \App\Models\PartyAddress($addr))->line() ?: __('الموقع المحدد على الخريطة') }}</span></span>
                        <button type="button" class="shrink-0 text-xs font-semibold hover:underline" data-addr-change>{{ __('تغيير') }}</button>
                    </div>
                    <form method="POST" action="{{ StoreDomain::route('store.lfeen.address', $req->token) }}" class="space-y-3" data-ship-form>
                        @csrf
                        <input type="hidden" name="confirm" value="1">
                        <h2 class="text-sm font-bold">{{ __('طريقة التوصيل') }}</h2>
                        @if (! $opts)
                            <p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950/40 dark:text-amber-300">{{ collect($ship['couriers'])->pluck('error')->filter()->first() ?? __('لا توجد طريقة توصيل إلى هذا العنوان. غيّر العنوان أو تواصل مع المتجر.') }}</p>
                        @else
                            <div class="grid gap-2" role="radiogroup" aria-label="{{ __('طريقة التوصيل') }}">
                                @foreach ($opts as $o)
                                    <label class="flex items-center gap-3 rounded-xl border p-3 text-sm has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white {{ $o['off'] ? 'cursor-not-allowed opacity-50' : 'cursor-pointer border-slate-200 hover:border-slate-400 dark:border-slate-700' }}" data-ship-opt="{{ $o['key'] }}">
                                        <input type="radio" name="pick" value="{{ $o['key'] }}" class="sr-only" @checked($o['key'] === $pickOn) @disabled($o['off'])>
                                        <span class="relative grid h-9 w-[5.4rem] shrink-0 place-items-center overflow-hidden rounded-lg bg-slate-100 px-1 text-center text-[11px] font-extrabold dark:bg-slate-800">
                                            @if (! empty($o['logo']))<img src="{{ $o['logo'] }}" alt="" class="absolute inset-0 h-full w-full bg-white object-contain" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">@endif
                                            @if ($o['key'] === 'own')<svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="6" cy="17" r="2"/><circle cx="18" cy="17" r="2"/><path stroke-linecap="round" stroke-linejoin="round" d="M8 17h8M4 17V7h9v10M13 10h4l3 4v3"/></svg>@else{{ mb_substr($o['name'], 0, 2) }}@endif
                                        </span>
                                        <span class="min-w-0 flex-1"><b class="block">{{ $o['name'] }}</b><span class="text-xs text-slate-500">{{ $o['sub'] }}</span></span>
                                        @if ($o['fee'] !== null)<span class="shrink-0 font-semibold tabular-nums">{!! $o['fee'] > 0 ? e($f($o['fee'])).' <span class="text-xs font-normal text-slate-500">'.e($cur).'</span>' : '<span class="rounded-md bg-emerald-600 px-2 py-0.5 text-xs text-white">'.e(__('مجاني')).'</span>' !!}</span>@endif
                                    </label>
                                @endforeach
                            </div>
                            @if ($ship['own'] && $zones->isNotEmpty())
                                <div data-zone-box>
                                    <label class="label" for="lpZone">{{ __('منطقة التوصيل') }}</label>
                                    <select id="lpZone" name="zone_id" class="input">
                                        <option value="">{{ __('اختر المنطقة') }}</option>
                                        @foreach ($zones as $z)
                                            <option value="{{ $z->id }}" @selected(old('zone_id') ? (string) old('zone_id') === (string) $z->id : $z->id === $zoneAuto)>{{ $z->name }} — {{ ($zf = $store->deliveryFeeFor((float) $order->subtotal, $z)) > 0 ? $f($zf).' '.$cur : __('مجاني') }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            <button class="btn btn-primary w-full" data-ship-confirm>{{ __('تأكيد التوصيل والمتابعة للدفع') }}</button>
                        @endif
                    </form>
                @else
                    <button type="button" class="w-full rounded-xl border-2 border-dashed border-slate-300 p-4 text-sm font-medium text-slate-600 hover:border-slate-500 dark:border-slate-700 dark:text-slate-300" data-addr-change>{{ __('أضف عنوان التوصيل') }}<span class="mt-0.5 block text-xs font-normal text-slate-500">{{ __('حدّد موقعك على الخريطة أو اكتب عنوانك الوطني') }}</span></button>
                @endif
            </section>
        @elseif ($state === 'open')
            <section class="card" data-pay-methods>
                <h1 class="mb-3 font-bold">{{ __('اختر طريقة الدفع') }}</h1>
                @if (! $tree)<p class="text-sm text-slate-500">{{ __('الدفع الإلكتروني غير متاح الآن في هذا المتجر.') }}</p>@endif
                @if ($tree)@include('store.pay-options', ['tree' => \App\Services\StorePayments::unifyCards($tree), 'startUrl' => StoreDomain::route('store.lfeen.start', $req->token), 'cardUrl' => StoreDomain::route('store.lfeen.card-start', $req->token), 'amount' => $order->payNow()])@endif
            </section>
        @else
            <section class="card text-center" data-closed>
                <p class="font-semibold">{{ $closed }}</p>
                @if ($state === 'paid' && $req->paid_at)<p class="mt-1 text-xs text-slate-500">{{ __('دُفع في :time', ['time' => $req->paid_at->timezone($tz)->format('Y-m-d H:i')]) }}</p>@endif
            </section>
        @endif

        <section class="card p-0" data-lfeen-items>
            <h2 class="px-5 pt-4 font-bold">{{ __('الطلب :number', ['number' => '']) }}<bdi dir="ltr" class="tabular-nums">{{ $order->number }}</bdi> <span class="text-sm font-normal text-slate-500">({{ $order->items->count() }})</span></h2>
            <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                @foreach ($order->items as $i)
                    @php
                        $p = $i->product;
                        $thumb = $p?->thumbUrl() ?? $p?->parent?->thumbUrl();
                    @endphp
                    <li class="flex items-center gap-3 px-5 py-3">
                        <span class="grid size-14 shrink-0 place-items-center overflow-hidden rounded-xl bg-slate-100 dark:bg-slate-800">
                            @if ($thumb)<img src="{{ $thumb }}" alt="" class="h-full w-full object-cover" loading="lazy">
                            @else<span class="text-xl font-bold text-slate-300 dark:text-slate-600">{{ mb_substr(trim($i->name), 0, 1) }}</span>@endif
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-semibold">{{ $i->name }}</div>
                            @if ($i->modifiers)<div class="truncate text-xs text-slate-500">+ {{ $i->modifiersText() }}</div>@endif
                            <div class="text-xs text-slate-500">× <span class="tabular-nums">{{ $q($i->quantity) }}</span></div>
                        </div>
                        <div class="shrink-0 text-sm font-semibold tabular-nums">{{ $f($i->line_total) }}</div>
                    </li>
                @endforeach
            </ul>
            <dl class="space-y-1.5 border-t border-slate-100 px-5 py-4 text-sm dark:border-slate-800">
                <div class="flex justify-between"><dt class="text-slate-500">{{ $store->establishment->chargesVat() ? __('المنتجات (شامل الضريبة)') : __('المنتجات') }}</dt><dd class="tabular-nums">{{ $f($order->subtotal) }}</dd></div>
                @if ($order->fulfilment === 'delivery')<div class="flex justify-between" data-shipping><dt class="text-slate-500">{{ $order->carrier_name ? __('الشحن — :carrier', ['carrier' => $order->carrier_name]) : __('التوصيل') }}</dt><dd class="tabular-nums">{{ $order->awaitsAddress() ? __('يُحسب بعد العنوان') : ($delivery > 0 ? $f($delivery) : __('مجاني')) }}</dd></div>@endif
                <div class="flex justify-between text-base font-bold"><dt>{{ __('الإجمالي') }}</dt><dd class="tabular-nums">{{ $f($order->total) }} {{ $cur }}</dd></div>
            </dl>
            <p class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500 dark:border-slate-800">{{ $order->fulfilment === 'delivery' ? __('يُوصَّل الطلب إلى عنوان صاحبه.') : ($order->fulfilment === 'pickup' ? __('يستلم صاحب الطلب طلبه من الفرع.') : __('منتجات رقمية تصل إلى صاحب الطلب.')) }}</p>
        </section>
    </main>
    <x-made-with-lfeen :est="$est" class="text-slate-500" />
    @if ($needsAddress)
        {{-- نافذة عنوان المتجر نفسها (الخريطة والعنوان الوطني) بوضع الضيف: العنوان يعود إلى هذه الصفحة ويُرسل إلى الخادم --}}
        <script>window.I18N = {{ Js::from(\App\Support\JsLang::current()) }}; window.__ ??= (s) => (window.I18N && window.I18N[s]) || s; window.LANG = @json(app()->getLocale());</script>
        @include('store.address-dialog', ['customer' => null])
        @stack('scripts')
        <script>
            (() => {
                const box = document.getElementById('lpAddrFields'), form = document.getElementById('lpAddrForm');
                const cur = @json($addr);
                document.querySelectorAll('[data-addr-change]').forEach((b) => b.addEventListener('click', () => AddrDlg.open(cur, (a) => {
                    box.innerHTML = '';
                    Object.entries(a).filter(([k, v]) => !['id', 'line', 'is_default'].includes(k) && v !== null && v !== '').forEach(([k, v]) => {
                        const i = document.createElement('input'); i.type = 'hidden'; i.name = `address[${k}]`; i.value = v; box.appendChild(i);
                    });
                    form.submit();
                })));
                // الاختيار المعطّل لا يُختار، والمنطقة تظهر مع مندوب المتجر فقط
                const zone = document.querySelector('[data-zone-box]');
                const sync = () => { if (zone) zone.hidden = document.querySelector('[name=pick]:checked')?.value !== 'own'; };
                document.querySelectorAll('[name=pick]').forEach((r) => r.addEventListener('change', sync)); sync();
            })();
        </script>
    @endif
</body>
</html>
