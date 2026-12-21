{{-- متجر إضافات المتجر الإلكتروني (TAS-2741): بطاقة لكل إضافة بسعرها وتفعيلها لهذا المتجر، وشركات الشحن تحت إضافتها --}}
@php
    use App\Shipping\Carriers;
    use App\Services\StorePayments;
    $f = fn ($v) => number_format((float) $v, 2);
    $shippingOn = in_array('store_shipping', $enabled, true);
    $payOn = array_values(array_filter(array_keys(StorePayments::METHODS), fn ($m) => in_array(StorePayments::METHODS[$m][1], $enabled, true)));
@endphp
@php
    // الصفحات الثلاث من قالب واحد (TAS-2954): الإضافات، والدفع الإلكتروني، والشحن والتوصيل
    $part ??= 'addons';
    $standalone ??= false;
    [$pTitle, $pSub] = $standalone ? [__('الدفع الإلكتروني'), __('LFEEN Pay، ومزودو التقسيط (تابي، وتمارا، وMISpay، وNEO)، لكل قنوات البيع: رابط الدفع في نقطة البيع، والعربون والحجوزات، والمتجر الإلكتروني إن وُجد.')] : [
        'addons' => [__('إضافات المتجر'), __('فعّل ما يحتاجه متجرك الإلكتروني من الإضافات. المدفوعة منها باشتراك المنشأة، وتُفعَّل لكل متجر على حدة.')],
        'payments' => [__('طرق الدفع'), __('طرق الدفع في متجرك: الدفع عند الاستلام، والدفع الإلكتروني بالبطاقات ومعها Apple Pay، وتابي وتمارا، بحساب المنصة أو بحسابك الخاص.')],
        'shipping' => [__('الشحن والتوصيل'), __('الاستلام من الفرع، ومناطق التوصيل برسومها، وشركات الشحن بأسعارها.')],
    ][$part];
    $needAddon = fn (string $msg) => '<div class="card flex flex-wrap items-center gap-3" data-need-addon><p class="min-w-0 flex-1 text-sm text-slate-600 dark:text-slate-300">'.e($msg).'</p><a href="'.route('online-stores.addons', $store).'" class="btn btn-ghost">'.e(__('إضافات المتجر')).'</a></div>';
@endphp
<x-layouts.app :title="$standalone ? $pTitle : $pTitle.' — '.$store->name" :subtitle="$pSub">
    <x-slot:actions>
        @if ($standalone)
            {{-- قسم مستقل في الإعدادات (TAS-3233): المحفظة وطرق الدفع الأخرى --}}
            <a href="{{ route('online-stores.wallet') }}" class="btn btn-ghost">{{ __('محفظة المدفوعات') }}</a>
            <a href="{{ route('accounts') }}" class="btn btn-ghost">{{ __('طرق الدفع') }}</a>
        @else
            <a href="{{ route('online-stores.overview', ['store' => $store->public_id]) }}" class="btn btn-ghost">{{ __('نظرة عامة') }}</a>
            <a href="{{ $store->url() }}" target="_blank" class="btn btn-ghost">{{ __('فتح المتجر') }} ↗</a>
        @endif
    </x-slot:actions>

    @if ($part === 'addons')
    {{-- الروابط القديمة (addons#payments و#lfeen-pay و#carriers) تنتقل إلى صفحاتها الجديدة --}}
    <script>
        { const to = {'#payments': @js(route('online-stores.payments', $store)), '#lfeen-pay': @js(route('online-stores.payments', $store).'#lfeen-pay'), '#carriers': @js(route('online-stores.shipping', $store))}[location.hash]; if (to) location.replace(to); }
    </script>
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" data-store-addons>
        @foreach (\App\Support\Addons::STORE as $key => [$name, $desc, $cat, $icon, $ready])
            @php
                $paid = \App\Support\Addons::isPaid($key);
                $asub = $paid ? \App\Support\Addons::subscription($est, $key) : null;
                $active = $asub?->isActive();
                $on = in_array($key, $enabled, true);
            @endphp
            @continue(! $on && ! \App\Support\AddonPolicy::offered($est, $key)) {{-- أوقفتها المنصة أو قصرتها على المنشآت الحالية (TAS-3074) --}}
            <div class="card flex flex-col gap-3 !p-4" data-addon="{{ $key }}" data-on="{{ $on ? 1 : 0 }}">
                <div class="flex items-start gap-3">
                    <span @class(['grid size-11 shrink-0 place-items-center rounded-xl', 'bg-brand-600 text-on-brand' => $on, 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400' => ! $on])>
                        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2"><h3 class="font-bold">{{ __($name) }}</h3>
                            @if ($on)<span class="badge badge-good">{{ __('مفعّلة') }}</span>@elseif (! $ready)<span class="badge">{{ __('قريبًا') }}</span>@endif
                        </div>
                        <div class="text-xs text-slate-500">{{ __($cat) }} · {{ $paid ? __('مدفوعة') : __('ضمن الاشتراك') }}</div>
                    </div>
                </div>
                <p class="flex-1 text-sm text-slate-600 dark:text-slate-300">{{ __($desc) }}</p>
                @if ($ready)
                    @include('partials.addon-billing')
                    @if (! $paid || $active)
                        <form method="POST" action="{{ route('online-stores.addons.update', [$store, $key]) }}" class="flex justify-end">
                            @csrf @method('PUT')
                            <input type="hidden" name="on" value="{{ $on ? 0 : 1 }}">
                            <button @class(['btn !py-1.5 text-sm', 'btn-ghost' => $on, 'btn-primary' => ! $on])>{{ $on ? __('إيقاف') : __('تفعيل') }}</button>
                        </form>
                    @endif
                @endif
            </div>
        @endforeach
    </div>
    @endif

    @if ($part === 'shipping')
        @include('online-store-zones')
        @unless ($shippingOn)<section class="mt-6"><h2 class="mb-3 text-lg font-bold">{{ __('شركات الشحن') }}</h2>{!! $needAddon(__('فعّل إضافة «شركات الشحن» لربط سمسا وأرامكس وسبل وغيرها، ويرى العميل سعر الشحن عند إتمام الطلب.')) !!}</section>@endunless
    @endif
    @if ($part === 'shipping' && $shippingOn)
        <section class="mt-6" id="carriers" data-carriers>
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <h2 class="text-lg font-bold">{{ __('شركات الشحن') }}</h2>
                <span class="text-sm text-slate-500">{{ __('يختار العميل الشركة عند إتمام الطلب، ويرى سعرها حسب وزن طلبه.') }}</span>
                <button type="button" class="btn btn-primary ms-auto" onclick="openForm('dlg-carrier', {is_active: 1, test_mode: 1, base_weight: 1, item_weight: 0.5, 'settings[via]': @js(Carriers::providers() ? 'platform' : 'own'), 'settings[pricing]': 'live'})">+ {{ __('شركة شحن') }}</button>
            </div>
            @php $sabeelOn = \App\Shipping\PlatformTorod::enabled(); // الربط السابق يعرض الشركات التي فعّلتها المنصة فقط، بشعارها ومدتها (طلب حسن 21/12)
                $logos = \App\Shipping\BaseRates::logos();
                $sabeelPartners = \App\Models\PlatformCarrier::catalog()->map(fn ($pc) => ['name' => $pc->name(), 'name_ar' => null, 'logo' => $logos[$pc->code] ?? null, 'eta' => $pc->eta, 'eta_ar' => null])->all(); $viaOn = Carriers::providers() !== []; @endphp
            @if ($viaOn && $carriers->isEmpty())
                <div class="card mb-3 flex flex-wrap items-center gap-4" data-platform-hint>
                    <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-slate-900 text-white dark:bg-white dark:text-slate-900">{!! '<svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="17.5" r="1.5"/><circle cx="17" cy="17.5" r="1.5"/></svg>' !!}</span>
                    <div class="min-w-0 flex-1">
                        <h3 class="font-bold">{{ __('اشحن دون عقد مع شركة الشحن') }}</h3>
                        <p class="text-sm text-slate-500">{{ __('أضف سمسا أو أرامكس أو برق أو غيرها واختر «عبر حساب المنصة»: يرى عميلك الشركة بسعرها الفعلي لمدينته، وتُخصم تكلفة كل شحنة من محفظة مدفوعاتك.') }}</p>
                    </div>
                    <button type="button" class="btn btn-primary" onclick="openForm('dlg-carrier', {is_active: 1, base_weight: 1, item_weight: 0.5, 'settings[via]': 'platform', 'settings[pricing]': 'live'})">{{ __('إضافة شركة شحن') }}</button>
                </div>
            @endif
            @unless ($store->delivery)
                <div class="mb-3 rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200">{{ __('التوصيل متوقف في هذا المتجر، فلا تظهر شركات الشحن للعميل. فعّل «توصيل» من إعداد المتجر.') }}</div>
            @endunless
            <div class="card overflow-x-auto p-0">
                <table class="table">
                    <thead><tr><th>{{ __('الشركة') }}</th><th>{{ __('السعر') }}</th><th>{{ __('مدة التوصيل') }}</th><th>{{ __('الربط') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($carriers as $c)
                            @php $auto = Carriers::driver($c)->automatic(); $fields = Carriers::LIST[$c->code][2] ?? []; $live = Carriers::live($c); @endphp
                            <tr>
                                <td class="whitespace-nowrap"><div class="font-semibold">{{ $c->displayName() }}</div>@if ($c->label)<div class="text-xs text-slate-500">{{ __(Carriers::name($c->code)) }}</div>@endif
                                    <div class="text-xs text-slate-500" data-carrier-cities>{{ ($cc = $c->settings['cities'] ?? []) ? (count($cc) > 3 ? __(':list +:n', ['list' => implode('، ', array_map([\App\Support\SaudiCities::class, 'label'], array_slice($cc, 0, 3))), 'n' => count($cc) - 3]) : implode('، ', array_map([\App\Support\SaudiCities::class, 'label'], $cc))) : __('كل المدن') }}</div></td>
                                <td class="whitespace-nowrap text-sm">@if ($live){{ __('سعر شركة الشحن') }}@if ((float) ($c->settings['margin'] ?? 0)) <span class="text-slate-500">{{ (float) $c->settings['margin'] > 0 ? '+' : '−' }}<bdi class="tabular-nums">{{ $f(abs((float) $c->settings['margin'])) }}</bdi> {{ __('هامشك') }}</span>@endif @if ($c->free_over !== null)<div class="text-xs text-slate-500">{{ __('مجاني فوق :v', ['v' => $f($c->free_over)]) }}</div>@endif @else<bdi class="tabular-nums">{{ $f($c->base_fee) }}</bdi> <x-sar /> {{ __('حتى :kg كجم', ['kg' => rtrim(rtrim((string) $c->base_weight, '0'), '.')]) }}@if ((float) $c->per_kg > 0)<span class="text-slate-500"> · +<bdi class="tabular-nums">{{ $f($c->per_kg) }}</bdi> {{ __('لكل كجم') }}</span>@endif @if ($c->free_over !== null)<div class="text-xs text-slate-500">{{ __('مجاني فوق :v', ['v' => $f($c->free_over)]) }}</div>@endif @endif</td>
                                <td class="whitespace-nowrap text-sm">{{ $live ? __('حسب الشركة') : ($c->eta ?: '—') }}</td>
                                <td class="whitespace-nowrap text-sm">
                                    @if ($c->viaPlatform())<span class="badge badge-good">{{ __('عبر حساب المنصة') }}</span>@unless ($viaOn) <span class="badge badge-bad">{{ __('غير متاح الآن') }}</span>@endunless
                                    @elseif ($live)<span class="badge badge-good">{{ __('حساب المنصة') }}</span>@unless ($sabeelOn) <span class="badge badge-bad">{{ __('غير متاح الآن') }}</span>@endunless
                                    @elseif (! $auto)<span class="text-slate-500" title="{{ __('رقم البوليصة من موقع الشركة') }}">{{ __('يدوي') }}</span>
                                    @elseif ($fields && count(array_filter($c->credentials ?? [])) < count($fields))<span class="badge badge-bad">{{ __('بيانات الاعتماد ناقصة') }}</span>
                                    @else<span class="badge badge-good">{{ __('آلي') }}</span>@if ($c->test_mode) <span class="badge badge-warn">{{ __('تجربة') }}</span>@endif
                                    @endif
                                </td>
                                <td>@if ($c->platformStopped())<span class="badge badge-bad" title="{{ __('لا تظهر لعملائك حتى تعيدها المنصة. الشحنات القائمة تكمل.') }}">{{ __('أوقفتها المنصة') }}</span>@else<span class="badge {{ $c->is_active ? 'badge-good' : '' }}">{{ $c->is_active ? __('متاحة') : __('متوقفة') }}</span>@endif</td>
                                <td class="whitespace-nowrap text-end text-sm">
                                    <button type="button" class="underline" onclick="openForm('dlg-carrier', {{ json_encode($c->only(['code', 'label', 'eta', 'sort']) + ['base_fee' => (float) $c->base_fee, 'base_weight' => (float) $c->base_weight, 'per_kg' => (float) $c->per_kg, 'item_weight' => (float) $c->item_weight, 'free_over' => $c->free_over, 'is_active' => $c->is_active, 'test_mode' => $c->test_mode, 'settings[courier]' => $c->settings['courier'] ?? 'cheapest', 'settings[type]' => $c->settings['type'] ?? 'normal', 'settings[margin]' => $c->settings['margin'] ?? 0, 'settings[via]' => $c->viaPlatform() ? 'platform' : 'own', 'settings[pricing]' => $c->settings['pricing'] ?? 'live', 'cities' => $c->settings['cities'] ?? [], 'webhook' => $c->code === 'torod' ? route('shipping.torod-webhook', $c) : '']) }}, '{{ route('online-stores.carriers.update', [$store, $c]) }}')">{{ __('تعديل') }}</button>
                                    @if ($c->code === 'torod')<form method="POST" action="{{ route('online-stores.carriers.check', [$store, $c]) }}" class="inline" data-carrier-check>@csrf<button class="ms-2 underline">{{ __('فحص الربط') }}</button></form>@endif
                                    <form method="POST" action="{{ route('online-stores.carriers.destroy', [$store, $c]) }}" class="inline" onsubmit="return confirm(@js(__('حذف :name؟', ['name' => $c->displayName()])))">@csrf @method('DELETE')<button class="ms-2 text-rose-600 underline">{{ __('حذف') }}</button></form>
                                </td>
                            </tr>
                        @empty
                            <x-empty-row cols="6" compact>{{ __('لا توجد شركة شحن بعد. أضف سمسا أو أرامكس أو غيرها بحسابك لديها أو عبر حساب المنصة، أو «شركة شحن تجريبية» لتجربة الدورة كاملة.') }}</x-empty-row>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @foreach ($carriers->whereIn('code', ['torod', \App\Shipping\PlatformTorod::CODE]) as $c)
                @php $sb = $c->code === \App\Shipping\PlatformTorod::CODE; $partners = $sb ? $sabeelPartners : ($c->settings['partners'] ?? []); $ar = app()->getLocale() === 'ar'; @endphp
                <div class="card mt-3" data-torod-partners>
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <h3 class="font-bold">{{ $sb ? __('شركات الشحن المتاحة لعملائك') : __('شركات الشحن المتاحة لـ«:name»', ['name' => $c->displayName()]) }}</h3>
                        @if ($partners)<span class="badge">{{ count($partners) }}</span>@endif
                        @if (! $sb && ! empty($c->settings['checked_at']))<span class="text-xs text-slate-500">{{ __('آخر فحص: :t', ['t' => \Illuminate\Support\Carbon::parse($c->settings['checked_at'])->timezone('Asia/Riyadh')->format('Y-m-d H:i')]) }}</span>@endif
                        @unless ($sb)<form method="POST" action="{{ route('online-stores.carriers.check', [$store, $c]) }}" class="ms-auto">@csrf<button class="btn btn-ghost">{{ $partners ? __('تحديث القائمة') : __('فحص الربط') }}</button></form>@endunless
                    </div>
                    @if ($partners)
                        <ul class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                            @foreach ($partners as $p)
                                <li class="flex items-center gap-3 rounded-xl border border-slate-200 p-2.5 dark:border-slate-800">
                                    <span class="relative flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-slate-100 ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700"><span class="text-xs font-bold uppercase text-slate-500" aria-hidden="true">{{ mb_substr($p['name'], 0, 2) }}</span>@if ($p['logo'])<img src="{{ $p['logo'] }}" alt="" class="absolute inset-0 size-full bg-white object-contain p-1" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">@endif</span>
                                    <span class="min-w-0"><span class="block truncate text-sm font-semibold">{{ ($ar ? $p['name_ar'] : null) ?: $p['name'] }}</span>
                                        @if (($ar ? $p['eta_ar'] : null) ?: $p['eta'])<span class="block truncate text-xs text-slate-500">{{ ($ar ? $p['eta_ar'] : null) ?: $p['eta'] }}</span>@endif</span>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-2 text-xs text-slate-500">{{ $sb ? __('يرى العميل في إتمام الطلب الشركات التي تصل مدينته بسعرها (سعر الشركة + هامشك)، وتُنشأ البوليصة بالشركة التي اختارها. تكلفة الشحنة تُخصم من محفظة مدفوعاتك، وتُرد إذا ألغيت الشحنة قبل استلامها.') : __('السعر الفعلي لكل شركة يظهر في صفحة الطلب عند «عرض الأسعار» حسب المدينة والوزن، وتفعيل الشركات أو إيقافها من لوحة حسابك.') }}</p>
                    @else
                        <p class="text-sm text-slate-500">{{ $sb ? __('لا توجد شركة شحن متاحة من المنصة الآن، فلن يرى عملاؤك خيار الشحن حتى تُتاح شركة.') : __('اضغط «فحص الربط» بعد إدخال المفاتيح لتظهر هنا شركات الشحن المتاحة لحسابك.') }}</p>
                    @endif
                </div>
            @endforeach
            <p class="mt-2 text-xs text-slate-500">{{ __('السعر للعميل: الأساسي يشمل الوزن المحدد، وكل كجم زائد بسعره. الوزن تقديري بعدد القطع × وزن القطعة. رسوم الشحن تدخل الفاتورة كخدمة «رسوم التوصيل»، والتحصيل عند الاستلام تحوّله الشركة إليك.') }}</p>
        </section>

        <x-form-dialog id="dlg-carrier" :label="__('شركة شحن')" :action="route('online-stores.carriers.store', $store)" wide :tabs="true">
            <div class="fd-sec">{{ __('الشركة') }}</div>
            <div><label class="label" for="cr-code">{{ __('الشركة') }}</label>
                <select id="cr-code" name="code" class="input" required data-on-open onchange="carrierUi(this.form)"><option value="" disabled selected hidden>{{ __('اختر شركة الشحن') }}</option>@foreach (Carriers::LIST as $code => [$cn])@continue(in_array($code, Carriers::LEGACY, true) && ! $carriers->contains('code', $code))<option value="{{ $code }}" @if (in_array($code, Carriers::LEGACY, true)) hidden disabled @endif>{{ __($cn) }}</option>@endforeach</select></div>
            <fieldset class="sm:col-span-2" data-via><legend class="label">{{ __('طريقة الربط') }}</legend>
                <div class="grid gap-2 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="settings[via]" value="platform" class="mt-0.5" onchange="carrierUi(this.form)" data-via-platform><span><b class="block">{{ __('عبر حساب المنصة') }}</b><span class="text-xs text-slate-500">{{ __('بلا عقد ولا مفاتيح: البوليصة تُنشأ آليًا، وتُخصم التكلفة من محفظة مدفوعاتك.') }}</span></span></label>
                    <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="settings[via]" value="own" class="mt-0.5" checked onchange="carrierUi(this.form)"><span><b class="block">{{ __('حسابي لدى الشركة') }}</b><span class="text-xs text-slate-500">{{ __('بعقدك ومفاتيح حسابك، أو بكتابة رقم البوليصة من موقع الشركة.') }}</span></span></label>
                </div>
                <p class="mt-1 hidden text-xs text-amber-700 dark:text-amber-300" data-via-off>{{ __('الشحن عبر حساب المنصة غير متاح لهذه الشركة الآن.') }}</p>
            </fieldset>
            <div><label class="label" for="cr-label">{{ __('الاسم الظاهر للعميل') }}</label><input id="cr-label" name="label" class="input" maxlength="80" placeholder="{{ __('اسم الشركة') }}"></div>
            <div><label class="label" for="cr-eta">{{ __('مدة التوصيل') }}</label><input id="cr-eta" name="eta" class="input" maxlength="40" placeholder="{{ __('مثال: 2–4 أيام عمل') }}"></div>
            <div><label class="label" for="cr-sort">{{ __('الترتيب') }}</label><input id="cr-sort" name="sort" type="number" min="0" max="999" class="input" dir="ltr" placeholder="0"></div>
            <div class="flex flex-wrap items-center gap-4 sm:col-span-2">
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('متاحة للعميل') }}</label>
                <label class="flex items-center gap-2 text-sm" data-auto-only><input type="hidden" name="test_mode" value="0"><input type="checkbox" name="test_mode" value="1" checked> {{ __('وضع التجربة (بيئة الشركة التجريبية)') }}</label>
            </div>
            <div class="fd-sec">{{ __('السعر') }}</div>
            <fieldset class="sm:col-span-2" data-pricing hidden><legend class="label">{{ __('سعر الشحن للعميل') }}</legend>
                <div class="flex flex-wrap gap-4 text-sm">
                    <label class="flex items-center gap-2"><input type="radio" name="settings[pricing]" value="live" checked onchange="carrierUi(this.form)"> {{ __('سعر الشركة الفعلي لمدينته ووزن طلبه') }}</label>
                    <label class="flex items-center gap-2"><input type="radio" name="settings[pricing]" value="fixed" onchange="carrierUi(this.form)"> {{ __('سعر ثابت أحدده') }}</label>
                </div></fieldset>
            <div data-sabeel hidden><label class="label" for="cr-margin">{{ __('هامشك على سعر الشركة') }}</label><input id="cr-margin" name="settings[margin]" type="number" step="0.01" min="-1000" max="1000" class="input" dir="ltr" placeholder="0">
                <p class="mt-1 text-xs text-slate-500">{{ __('يُضاف إلى سعر كل شركة للعميل. اكتبه سالبًا لتتحمل جزءًا من الشحن عنه.') }}</p></div>
            <div data-fixed-price><label class="label" for="cr-fee">{{ __('السعر الأساسي') }}</label><input id="cr-fee" name="base_fee" type="number" step="0.01" min="0" class="input" dir="ltr" required placeholder="0"></div>
            <div data-fixed-price><label class="label" for="cr-bw">{{ __('يشمل حتى (كجم)') }}</label><input id="cr-bw" name="base_weight" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="1"></div>
            <div data-fixed-price><label class="label" for="cr-kg">{{ __('لكل كجم زائد') }}</label><input id="cr-kg" name="per_kg" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0"></div>
            <div><label class="label" for="cr-iw">{{ __('وزن القطعة التقديري (كجم)') }}</label><input id="cr-iw" name="item_weight" type="number" step="0.001" min="0.001" class="input" dir="ltr" placeholder="0.5"></div>
            <div><label class="label" for="cr-free">{{ __('شحن مجاني فوق') }}</label><input id="cr-free" name="free_over" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('بدون') }}"></div>
            <div class="fd-sec">{{ __('التغطية') }}</div>
            @include('partials.city-picker', ['id' => 'cr-cities', 'label' => __('المدن التي تصلها الشركة'), 'empty' => __('كل المدن'), 'hint' => __('اتركها فارغة لكل المدن. لا تظهر الشركة لعميل مدينته خارج القائمة.')])
            <div class="fd-sec" data-creds-sec>{{ __('بيانات الاعتماد') }}</div>
            @foreach (Carriers::LIST as $code => [$cn, $cls, $fields])
                @foreach ($fields as $k => $label)
                    <div data-creds="{{ $code }}" hidden><label class="label" for="cr-{{ $code }}-{{ $k }}">{{ __($label) }}</label><input id="cr-{{ $code }}-{{ $k }}" name="credentials[{{ $k }}]" class="input" dir="ltr" maxlength="255" autocomplete="off" @if (in_array($k, ['password', 'api_key', 'account_pin', 'client_secret'], true)) type="password" @endif data-cred></div>
                @endforeach
            @endforeach
            <p class="text-xs text-slate-500 sm:col-span-2" data-creds-note></p>
            @if ($carriers->contains('code', 'torod'))
                <div data-torod hidden><label class="label" for="cr-courier">{{ __('اختيار شركة الشحن عبر طرود') }}</label>
                <select id="cr-courier" name="settings[courier]" class="input">@foreach (\App\Shipping\Torod::COURIER as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
            @endif
            <div data-torod-type hidden><label class="label" for="cr-type">{{ __('نوع الشحنة') }}</label>
                <select id="cr-type" name="settings[type]" class="input">@foreach (\App\Shipping\Torod::TYPES as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
            @if ($carriers->contains('code', 'torod'))
            <div data-torod hidden class="sm:col-span-2 text-xs text-slate-500">{{ __('عنوان الاستلام هو فرع الطلب: يُسجَّل لدى طرود تلقائيًا أول مرة يُشحن منه، فتأكد من عنوان الفرع أو موقعه على الخريطة. ومدينة العميل تُطابَق مع قائمة مدن طرود.') }}</div>
            <div data-torod-hook hidden class="sm:col-span-2"><label class="label" for="cr-webhook">{{ __('رابط تحديث الحالة (Webhook)') }}</label>
                <div class="flex gap-2"><input id="cr-webhook" name="webhook" class="input font-mono text-xs" dir="ltr" readonly disabled><button type="button" class="btn btn-ghost whitespace-nowrap" onclick="navigator.clipboard.writeText(this.form.webhook.value); toast(@js(__('نُسخ الرابط.')), 'success')">{{ __('نسخ') }}</button></div>
                <p class="mt-1 text-xs text-slate-500">{{ __('ضعه في لوحة طرود (الإعدادات ← Webhook) لتصلك حالة الشحنة فور تغيّرها، إضافة إلى التحديث كل ساعة.') }}</p></div>
            @endif
        </x-form-dialog>
        <script>
            function carrierUi(form) {
                const code = form.code.value, editing = form.elements._method.value === 'PUT', sb = code === @js(\App\Shipping\PlatformTorod::CODE), legacy = @js(Carriers::LEGACY).includes(code);
                form.code.disabled = editing;
                // عبر حساب المنصة: للشركات المعروفة لدى المزودين (ويبقى لصف محفوظ عليه)
                const capable = @js(array_keys(Carriers::MATCH)).includes(code), ready = capable && @js(Carriers::providers() !== []);
                const viaBox = form.querySelector('[data-via]'), viaP = form.querySelector('[data-via-platform]');
                viaBox.hidden = !capable; viaP.disabled = !ready && !(editing && viaP.checked);
                if (capable && viaP.disabled) form.querySelector('[name="settings[via]"][value=own]').checked = true;
                form.querySelector('[data-via-off]').classList.toggle('hidden', !capable || ready || viaP.checked);
                const via = capable && viaP.checked && !viaP.disabled, live = sb || (via && form.querySelector('[name="settings[pricing]"]:checked')?.value !== 'fixed');
                const credCode = via ? '' : code;
                form.querySelectorAll('[data-creds]').forEach(d => { const on = d.dataset.creds === credCode; d.hidden = !on; d.querySelector('input').disabled = !on; d.querySelector('input').required = on && !editing; });
                const fields = form.querySelectorAll(`[data-creds="${credCode}"]`).length, auto = via || @js(collect(Carriers::LIST)->reject(fn ($c) => $c[1] === \App\Shipping\Manual::class)->keys()).includes(code);
                form.querySelector('[data-creds-sec]').hidden = via;
                form.querySelector('[data-auto-only]').hidden = !auto || code === 'test' || sb || via;
                form.querySelectorAll('[data-torod]').forEach(d => { d.hidden = code !== 'torod'; d.querySelectorAll('select').forEach(x => x.disabled = code !== 'torod'); });
                form.querySelectorAll('[data-torod-type]').forEach(d => { d.hidden = code !== 'torod' && !sb && !via; d.querySelector('select').disabled = d.hidden; });
                form.querySelector('[data-pricing]').hidden = !via; form.querySelectorAll('[data-pricing] input').forEach(i => i.disabled = !via);
                form.querySelectorAll('[data-sabeel]').forEach(d => { d.hidden = !live; d.querySelector('input').disabled = !live; });
                form.querySelectorAll('[data-fixed-price]').forEach(d => { d.hidden = live; d.querySelector('input').disabled = live; });
                form.base_fee.required = !live;
                const hook = form.querySelector('[data-torod-hook]'); if (hook) hook.hidden = code !== 'torod' || !editing || !form.webhook.value;
                form.querySelector('[data-creds-note]').textContent = !code ? '' : via ? @js(__('بلا مفاتيح: البوليصة تُنشأ آليًا بأرخص سعر متاح لهذه الشركة، وعنوان الاستلام هو فرع الطلب.')) : sb ? @js(__('بلا مفاتيح: الشحن عبر حساب المنصة، وعنوان الاستلام هو فرع الطلب.')) : !auto ? @js(__('لا ربط آلي بحسابك بعد: أنشئ البوليصة في موقع الشركة واكتب رقمها في الطلب، وحدّث حالتها يدويًا.'))
                    : code === 'test' ? @js(__('بلا اتصال خارجي: بوليصة برقم تجريبي، والتتبع يتقدم مرحلة مع كل تحديث.'))
                    : editing ? @js(__('الحقول تُحفظ مشفّرة. اترك الحقل فارغًا لإبقاء القيمة المحفوظة.')) : @js(__('من لوحة حسابك لدى الشركة. تُحفظ مشفّرة.'));
            }
        </script>
    @endif
    @if ($part === 'payments' && ! $standalone)
        {{-- الدفع عند الاستلام (TAS-3007): تفعيله أو إيقافه لكل متجر، ويبقى ظاهرًا إن لم تكن في المتجر طريقة دفع غيره --}}
        @php
            $codOff = StorePayments::codSwitchedOff($store);
            $codShown = $payments->cod($store);
        @endphp
        <section class="card mb-6 flex flex-col gap-4 sm:flex-row sm:items-center" id="cod" data-cod-box="{{ $codOff ? ($codShown ? 'forced' : 'off') : 'on' }}">
            <div class="flex min-w-0 flex-1 items-start gap-3">
                <span @class(['grid size-11 shrink-0 place-items-center rounded-xl', 'bg-brand-600 text-on-brand' => ! $codOff, 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400' => $codOff])>
                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9.5v5M18 9.5v5"/></svg>
                </span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-bold">{{ __('الدفع عند الاستلام') }}</h2>
                        @if (! $codOff)<span class="badge badge-good">{{ __('تظهر للعميل') }}</span>
                        @elseif ($codShown)<span class="badge badge-warn">{{ __('متوقف، ويظهر مؤقتًا') }}</span>
                        @else<span class="badge">{{ __('متوقف') }}</span>
                        @endif
                    </div>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ __('يدفع العميل نقدًا أو بالشبكة عند استلام الطلب من الفرع أو عند التوصيل. أوقفه ليدفع عملاؤك إلكترونيًا فقط عند الطلب.') }}</p>
                    @if ($codOff && $codShown)<p class="mt-1 text-sm text-amber-700 dark:text-amber-400" data-cod-forced>{{ __('لا توجد في المتجر طريقة دفع إلكتروني ظاهرة للعميل الآن، فيبقى الدفع عند الاستلام ظاهرًا كي لا يتوقف استقبال الطلبات، ويختفي فور تفعيل طريقة أخرى.') }}</p>@endif
                </div>
            </div>
            <form method="POST" action="{{ route('online-stores.payments.cod', $store) }}" class="shrink-0">
                @csrf @method('PUT')
                <input type="hidden" name="on" value="{{ $codOff ? 1 : 0 }}">
                <button @class(['btn w-full sm:w-auto', 'btn-ghost' => ! $codOff, 'btn-primary' => $codOff]) data-cod-toggle>{{ $codOff ? __('تفعيل الدفع عند الاستلام') : __('إيقاف الدفع عند الاستلام') }}</button>
            </form>
        </section>
    @endif
    @if ($part === 'payments' && ! $standalone)
        {{-- قواعد طرق الدفع (TAS-3393): حد أدنى وأعلى لمبلغ الطلب لكل طريقة (مثل تابي من 200 ⃁)، والطريقة المختارة مسبقًا للعميل --}}
        @php
            $rules = StorePayments::rules($store);
            $live = [...$payments->methods($store), ...($payments->cod($store) ? ['cod'] : [])];
            $ruleNames = ['card' => __('البطاقات البنكية')] + array_map(fn ($n) => __($n), \App\Payments\Bnpl::NAMES) + ['cod' => __('الدفع عند الاستلام')];
            $ruleLogos = ['card' => collect($payments->cardBrands($store) ?: ['mada', 'card', 'applepay'])->flatMap(fn ($b) => ['mada' => ['mada'], 'card' => ['visa', 'mastercard'], 'applepay' => ['applepay']][$b] ?? [])->all()] + array_combine(\App\Payments\Bnpl::keys(), array_map(fn ($k) => [$k], \App\Payments\Bnpl::keys()));
        @endphp
        <section class="card mb-6 scroll-mt-20" id="pay-rules" data-pay-rules>
            <h2 class="text-lg font-bold">{{ __('قواعد طرق الدفع') }}</h2>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ __('حدد لكل طريقة مبلغ الطلب الذي تظهر عنده، مثل تابي للطلبات من 200 ⃁، والطريقة المختارة مسبقًا لعملائك. الطريقة خارج حدودها تظهر معطّلة مع السبب، ويرفضها الخادم.') }}</p>
            <form method="POST" action="{{ route('online-stores.payments.rules', $store) }}" class="mt-4">
                @csrf @method('PUT')
                <div class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
                    <div class="hidden grid-cols-[1fr_7rem_7rem_5.5rem] items-center gap-2 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-500 sm:grid dark:bg-slate-800/60">
                        <span>{{ __('الطريقة') }}</span><span>{{ __('من مبلغ') }}</span><span>{{ __('حتى مبلغ') }}</span><span class="text-center">{{ __('الافتراضية') }}</span>
                    </div>
                    @foreach (StorePayments::RULE_KEYS as $k)
                        @php $on = in_array($k, $live, true); $lim = old("limits.$k", $rules['limits'][$k] ?? []); @endphp
                        <div class="grid grid-cols-2 items-center gap-2 border-t border-slate-200 px-3 py-2.5 sm:grid-cols-[1fr_7rem_7rem_5.5rem] sm:[&:nth-child(2)]:border-t-0 dark:border-slate-700" data-rule-row="{{ $k }}">
                            <div class="col-span-2 flex min-w-0 items-center gap-2 text-sm sm:col-span-1">
                                <span class="min-w-0 truncate font-medium">{{ $ruleNames[$k] }}</span>
                                @if ($ruleLogos[$k] ?? null)<span class="shrink-0 max-sm:hidden">@include('store.pay-icons', ['only' => $ruleLogos[$k], 'wrap' => false])</span>@endif
                                @unless ($on)<span class="badge shrink-0">{{ __('لا تظهر الآن') }}</span>@endunless
                            </div>
                            <label class="flex items-center gap-1.5 sm:block"><span class="text-xs text-slate-500 sm:sr-only">{{ __('من مبلغ') }}</span><input type="number" step="0.01" min="0" max="{{ \App\Services\MenuPayments::MAX_LIMIT }}" name="limits[{{ $k }}][min]" value="{{ $lim['min'] ?? '' }}" class="input !py-1.5" dir="ltr" inputmode="decimal" placeholder="{{ __('بلا حد') }}"></label>
                            <label class="flex items-center gap-1.5 sm:block"><span class="text-xs text-slate-500 sm:sr-only">{{ __('حتى مبلغ') }}</span><input type="number" step="0.01" min="0" max="{{ \App\Services\MenuPayments::MAX_LIMIT }}" name="limits[{{ $k }}][max]" value="{{ $lim['max'] ?? '' }}" class="input !py-1.5" dir="ltr" inputmode="decimal" placeholder="{{ __('بلا حد') }}"></label>
                            <label class="col-span-2 flex items-center gap-1.5 text-xs text-slate-500 sm:col-span-1 sm:justify-center"><input type="radio" name="default" value="{{ $k }}" class="size-4" @checked(old('default', $rules['default']) === $k)><span class="sm:sr-only">{{ __('الافتراضية') }}</span></label>
                        </div>
                    @endforeach
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <button class="btn btn-primary">{{ __('حفظ القواعد') }}</button>
                    <label class="flex items-center gap-1.5 text-sm text-slate-600 dark:text-slate-300"><input type="radio" name="default" value="" class="size-4" @checked(! old('default', $rules['default']))>{{ __('بلا افتراضية (الترتيب المعتاد)') }}</label>
                </div>
            </form>
        </section>
    @endif
    @if ($part === 'payments' && ! $payOn && ! $standalone)
        {!! $needAddon(__('فعّل إضافة «مدى والبطاقات، Apple Pay» أو «تابي وتمارا» ليدفع عملاؤك إلكترونيًا.')) !!}
    @endif
    @if ($part === 'payments' && ($payOn || $standalone))
        <section class="scroll-mt-20" id="payments" data-store-payments>
            <div class="mb-3 flex flex-wrap items-center gap-2">
                @unless ($standalone)<h2 class="text-lg font-bold">{{ __('الدفع الإلكتروني') }}</h2>@endunless
                <span class="text-sm text-slate-500">{{ __('حساب المنصة: المبالغ في محفظة مدفوعاتك وتُحوَّل إلى بنكك أسبوعيًا. حسابك الخاص: تصلك المبالغ مباشرة من المزود.') }}</span>
                @unless ($standalone)<a href="{{ route('online-stores.wallet') }}" class="btn btn-ghost ms-auto">{{ __('محفظة المدفوعات') }}</a>@endunless
            </div>
            @php
                // الدفع بحساب المنصة يعمل فور اكتمال البيانات (TAS-3500): يظهر للتاجر ما ينقص فقط، والإيقاف بسببه
                // المنشأة التجريبية تدفع بالمحاكي (StorePayments::demo) فلا ينقصها شيء، وشريط «حساب تجربة» يقول ذلك
                $apNeed = StorePayments::demo($store) ? [] : \App\Services\StoreApproval::platformMethods($store);
                $apLive = $apNeed && \App\Services\StoreApproval::approved($store);
                $apSt = $store->payments_status;
                $apMissing = in_array($apSt, ['rejected', 'suspended', 'pending', 'approved'], true) ? [] : \App\Services\StoreApproval::missing($store);
                $apStopped = in_array($apSt, ['rejected', 'suspended'], true);
                // ما ينتظر المنصة أو لفين بعد بيانات التاجر (BUG-4211)، فلا يُقال «يعمل لعملائك» قبل تفعيل LFEEN Pay
                $apSteps = $apStopped || $apSt === 'pending' ? [] : \App\Services\StoreApproval::lfeenSteps($store);
                $apNext = collect([...$apMissing, ...$apSteps])->first(fn ($s) => $s[1]);
                // الصفحة المستقلة قائمة واحدة (طلب حسن 15/12): كل طريقة متاحة للمنشأة سطر يُشغَّل ويُوقف وحده، بلا بطاقات إضافات فوقه
                $canSwitch = $isOwner || auth()->user()->can('settings');
                $offered = fn ($key) => in_array($key, $enabled, true) || (\App\Support\Addons::STORE[$key][4] && \App\Support\AddonPolicy::offered($est, $key));
                $payRows = array_values(array_filter($standalone ? array_values(array_filter(array_keys(StorePayments::METHODS), fn ($m) => $offered(StorePayments::METHODS[$m][1]))) : $payOn, fn ($m) => StorePayments::listed($store, $m)));
                $payHints = ['card' => __('مدى، فيزا، ماستركارد، Apple Pay: في إتمام الطلب ورابط الدفع')] + array_fill_keys(\App\Payments\Bnpl::keys(), __('قسّمها على دفعات'));
                // البطاقات هي LFEEN Pay عند التاجر (طلب حسن 16/12): سطر واحد، وإعداد الرابط زر فيه
                $lfOn = in_array(\App\Services\LfeenPay::ADDON, $enabled, true);
                $lfSet = \App\Services\LfeenPay::settings($store);
            @endphp
            @if ($apNeed || $apStopped || $apSt === 'pending')
                <div @class(['card mb-3 flex flex-col gap-3 sm:flex-row sm:items-start', 'border-emerald-300 dark:border-emerald-800' => $apLive, 'border-amber-300 dark:border-amber-800' => ! $apLive && ! $apStopped, 'border-rose-300 dark:border-rose-800' => $apStopped]) data-approval-box="{{ $apLive ? 'live' : ($apSt && $apSt !== 'active' ? $apSt : 'missing') }}">
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold">
                            @if ($apStopped) {{ $apSt === 'suspended' ? __('أوقفت المنصة الدفع الإلكتروني بحسابها') : __('لم توافق المنصة على الدفع بحسابها') }}
                            @elseif ($apSt === 'pending') {{ __('طلب إعادة التشغيل لدى المنصة') }}
                            @elseif ($apLive) {{ __('الدفع بحساب المنصة يعمل لعملائك') }}
                            @elseif ($apMissing === [] && $apSteps !== []) {{ __('الدفع بحساب المنصة بانتظار التفعيل') }}
                            @else {{ __('أكمل ما ينقص ليعمل الدفع بحساب المنصة') }}
                            @endif
                        </p>
                        @if ($apStopped)
                            <p class="mt-1 text-sm text-slate-500"><span class="block text-slate-700 dark:text-slate-200">{{ __('السبب: :reason', ['reason' => $store->payments_reason]) }}</span>{{ __('عالج السبب ثم اطلب إعادة التشغيل. يبقى الدفع عند الاستلام والدفع بحسابك الخاص متاحين.') }}</p>
                        @elseif ($apSt === 'pending')
                            <p class="mt-1 text-sm text-slate-500">{{ __('أُرسل في :date، ويصلك تنبيه بالقرار.', ['date' => $store->payments_requested_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i')]) }}</p>
                        @elseif ($apLive)
                            <p class="mt-1 text-sm text-slate-500">{{ __('تظهر الطرق المفعّلة بحساب المنصة في إتمام الطلب ورابط الدفع، وتصل المبالغ إلى محفظة مدفوعاتك.') }}</p>
                        @else
                            <p class="mt-1 text-sm text-slate-500">{{ __('لا تظهر طرق الدفع بحساب المنصة لعملائك حتى تكتمل هذه الخطوات، ويصلك تنبيه حين يعمل.') }}</p>
                            <ul class="mt-2 space-y-1 text-sm" data-approval-missing>
                                @foreach ($apMissing as [$label, $url])
                                    <li class="flex items-center gap-2"><span class="h-1.5 w-1.5 shrink-0 rounded-full bg-amber-500"></span><a class="underline" href="{{ $url }}">{{ $label }}</a></li>
                                @endforeach
                                @foreach ($apSteps as [$label, $url])
                                    <li class="flex items-center gap-2" data-approval-step><span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $url ? 'bg-amber-500' : 'bg-slate-400' }}"></span>@if ($url)<a class="underline" href="{{ $url }}">{{ $label }}</a>@else{{ $label }}@endif</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    @if ($isOwner && ! $apLive && ! $apStopped && $apSt !== 'pending' && $apNext)
                        <a href="{{ $apNext[1] }}" class="btn btn-primary w-full sm:w-auto" data-approval-next>{{ __('أكمل التفعيل') }}</a>
                    @endif
                    @if ($isOwner && \App\Services\StoreApproval::canRequest($store))
                        <form method="POST" action="{{ route('online-stores.payments.approval', $store) }}">@csrf
                            <button class="btn btn-primary w-full sm:w-auto" data-approval-request>{{ __('طلب إعادة التشغيل') }}</button>
                        </form>
                    @endif
                </div>
            @endif
            <div class="card overflow-x-auto p-0 max-sm:overflow-visible">
                <table class="table pay-list">
                    <thead><tr><th>{{ __('الطريقة') }}</th><th>{{ __('الحساب') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($payRows as $m)
                            @php
                                $addonOn = in_array(StorePayments::METHODS[$m][1], $enabled, true);
                                $ps = StorePayments::setting($store, $m);
                                $ready = $payments->ready($store, $m);
                                $vals = ['on' => $ps['on'] ?? true, 'mode' => $ps['mode'] ?? 'platform', 'live' => $ps['live'] ?? true, 'merchant_code' => $ps['merchant_code'] ?? '', 'public_key' => $ps['public_key'] ?? '', 'entities[mada]' => $ps['entities']['mada'] ?? '', 'entities[card]' => $ps['entities']['card'] ?? '', 'entities[applepay]' => $ps['entities']['applepay'] ?? '', 'app_id' => $ps['app_id'] ?? '', 'pay_method' => $m];
                            @endphp
                            <tr data-pay-row="{{ $m }}">
                                <td class="whitespace-nowrap"><div class="flex flex-wrap items-center gap-2 font-semibold">@if ($standalone && $m === 'card')<bdi dir="ltr" class="whitespace-nowrap">LFEEN Pay</bdi>@else{{ __(StorePayments::METHODS[$m][0]) }}@endif @include('store.pay-icons', ['only' => $m === 'card' ? ['mada', 'visa', 'mastercard', 'applepay'] : [$m], 'wrap' => false])</div>@if ($standalone)<div class="text-xs text-slate-500">{{ $payHints[$m] }}</div>@endif</td>
                                <td class="whitespace-nowrap text-sm">{{ ($ps['mode'] ?? 'platform') === 'own' ? __('حسابي الخاص') : __('حساب المنصة') }}@if (($ps['mode'] ?? '') === 'own' && \App\Services\StorePayments::sandbox($store, $m)) <span class="badge badge-warn" data-sandbox>{{ __('بيئة التجربة') }}</span>@endif
                                    @if (($ps['mode'] ?? '') === 'own' && $m !== 'card')
                                        {{-- نتيجة «تحقق من المفاتيح» (TAS-3011) --}}
                                        @php $chk = $ps['checked'] ?? null; @endphp
                                        <span class="mt-1 block text-xs {{ $chk ? ($chk['ok'] ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400') : 'text-slate-500' }}" data-pay-check="{{ $chk ? ($chk['ok'] ? 'ok' : 'failed') : 'none' }}" @if ($chk && ! $chk['ok'] && $chk['message']) title="{{ $chk['message'] }}" @endif>
                                            {{ $chk ? ($chk['ok'] ? __('المفاتيح صحيحة · :date', ['date' => \Illuminate\Support\Carbon::parse($chk['at'])->timezone(config('app.display_timezone'))->format('Y-m-d H:i')]) : __('فشل التحقق من المفاتيح')) : __('لم يُتحقق من المفاتيح بعد') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap">
                                    @if (! $addonOn || ! ($ps['on'] ?? true))<span class="badge" data-pay-off>{{ __('متوقفة') }}</span>
                                    @elseif (StorePayments::platformBlocked($store, $m))<span class="badge badge-bad" data-pay-blocked>{{ __('متوقفة مؤقتًا لدى المنصة') }}</span>
                                    @elseif (! $payments->allowed($store, $m))<span class="badge badge-warn">{{ $apSt === 'pending' ? __('بانتظار قرار المنصة') : ($apStopped ? __('أوقفتها المنصة') : ($apMissing === [] && $apSteps !== [] ? __('بانتظار التفعيل') : __('تنقصها بيانات المنشأة'))) }}</span>
                                    @elseif ($ready)<span class="badge badge-good">{{ __('تظهر للعميل') }}</span>
                                    @elseif ($m !== 'card' && (StorePayments::keyCheck($store, $m)['ok'] ?? true) === false)
                                        {{-- رفض المزود المفاتيح (TAS-3067): الطريقة محجوبة عن العملاء حتى تُصحَّح --}}
                                        <span class="badge badge-bad" data-pay-blocked>{{ ($ps['mode'] ?? 'platform') === 'own' ? __('محجوبة: رفض المزود المفاتيح') : __('متوقفة مؤقتًا لدى المنصة') }}</span>
                                        @if (($ps['mode'] ?? 'platform') === 'own' && ($reason = StorePayments::checkReason(StorePayments::keyCheck($store, $m), $m)))<span class="mt-1 block max-w-xs whitespace-normal text-xs text-rose-600 dark:text-rose-400">{{ $reason }}</span>@endif
                                    @else<span class="badge badge-bad">{{ ($ps['mode'] ?? 'platform') === 'own' ? __('بيانات الحساب ناقصة') : __('لم تفعّلها المنصة بعد') }}</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-end text-sm"><div class="flex items-center justify-end gap-3">
                                    @if ($isOwner && $addonOn)
                                        @if (($ps['mode'] ?? '') === 'own' && $m !== 'card')
                                            <form method="POST" action="{{ route('online-stores.payments.check', [$store, $m]) }}">@csrf<button class="underline" data-pay-verify="{{ $m }}">{{ __('تحقق من المفاتيح') }}</button></form>
                                        @endif
                                        <button type="button" class="underline" onclick="openForm('dlg-pay', {{ json_encode($vals) }}, '{{ route('online-stores.payments.update', [$store, $m]) }}')">{{ __('إعداد') }}</button>
                                    @endif
                                    @if ($standalone && $m === 'card' && $lfOn)
                                        <button type="button" class="underline" data-lp-setup onclick="openForm('dlg-lfeen', {{ json_encode(['methods' => $lfSet['methods'], 'minutes' => $lfSet['minutes'], 'customer' => $lfSet['customer']]) }}, '{{ route('online-stores.lfeen-pay.update', $store) }}')">{{ __('رابط الطلب') }}</button>
                                    @endif
                                    @if ($standalone && $canSwitch)
                                        @include('partials.pay-switch', ['method' => $m, 'on' => $addonOn && ($ps['on'] ?? true)])
                                    @endif
                                </div></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-xs text-slate-500">{{ __('تظهر للعميل باسم «البطاقات البنكية» برموز الشبكات، و«قسّمها على دفعات» لمزودي التقسيط. الطلب لا يصلك حتى يتأكد الدفع، والفاتورة تُصدر بطريقة الدفع الإلكترونية.') }}</p>
        </section>

        <x-form-dialog id="dlg-pay" :label="__('طريقة الدفع')" :action="route('online-stores.payments.update', [$store, 'card'])">
            <input type="hidden" name="pay_method" data-on-open onchange="payUi(this.form)">
            <div class="flex flex-wrap items-center gap-4 sm:col-span-2">
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1" checked> {{ __('متاحة للعميل') }}</label>
            </div>
            <div class="sm:col-span-2"><span class="label">{{ __('الحساب الذي تدخل فيه المبالغ') }}</span>
                <div class="grid gap-2 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-300 p-3 text-sm dark:border-slate-700"><input type="radio" name="mode" value="platform" class="mt-1" required checked onchange="payUi(this.form)"><span><b>{{ __('حساب المنصة') }}</b><span class="block text-xs text-slate-500">{{ __('بلا تعاقد منك: المبالغ في محفظة مدفوعاتك وتُحوَّل إلى بنكك في دورة التسوية بعد خصم الرسوم.') }}</span></span></label>
                    <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-300 p-3 text-sm dark:border-slate-700"><input type="radio" name="mode" value="own" class="mt-1" required onchange="payUi(this.form)"><span><b>{{ __('حسابي الخاص') }}</b><span class="block text-xs text-slate-500">{{ __('اربط حسابك لدى المزود فتصلك المبالغ منه مباشرة.') }}</span></span></label>
                </div>
            </div>
            <div data-own class="contents">
                <div class="fd-sec">{{ __('بيانات الحساب') }}</div>
                <div data-for="card"><label class="label" for="pay-token">{{ __('رمز الوصول (Access Token)') }}</label><input id="pay-token" name="token" type="password" class="input" dir="ltr" maxlength="4096" autocomplete="off" data-secret></div>
                <div data-for="card"><label class="label" for="pay-wh">{{ __('مفتاح الإشعارات (Webhook Secret)') }}</label><input id="pay-wh" name="webhook_secret" type="password" class="input" dir="ltr" maxlength="4096" autocomplete="off" data-secret></div>
                <div data-for="card"><label class="label" for="pay-e-mada">{{ __('معرّف مدى (Entity ID)') }}</label><input id="pay-e-mada" name="entities[mada]" class="input" dir="ltr" maxlength="600"></div>
                <div data-for="card"><label class="label" for="pay-e-card">{{ __('معرّف فيزا وماستركارد') }}</label><input id="pay-e-card" name="entities[card]" class="input" dir="ltr" maxlength="600"></div>
                <div data-for="card"><label class="label" for="pay-e-ap">{{ __('معرّف Apple Pay') }}</label><input id="pay-e-ap" name="entities[applepay]" class="input" dir="ltr" maxlength="600"></div>
                <div data-for="tabby"><label class="label" for="pay-tb-sk">{{ __('المفتاح السري (Secret Key)') }}</label><input id="pay-tb-sk" name="secret_key" type="password" class="input" dir="ltr" maxlength="4096" autocomplete="off" data-secret></div>
                <div data-for="tabby"><label class="label" for="pay-tb-pk">{{ __('المفتاح العام (Public Key)') }}</label><input id="pay-tb-pk" name="public_key" class="input" dir="ltr" maxlength="600"></div>
                <div data-for="tabby"><label class="label" for="pay-tb-mc">{{ __('رمز التاجر (Merchant Code)') }}</label><input id="pay-tb-mc" name="merchant_code" class="input" dir="ltr" maxlength="600"></div>
                <div data-for="tamara"><label class="label" for="pay-tm-t">{{ __('رمز الواجهة (API Token)') }}</label><input id="pay-tm-t" name="token" type="password" class="input" dir="ltr" maxlength="4096" autocomplete="off" data-secret></div>
                <div data-for="tamara"><label class="label" for="pay-tm-n">{{ __('مفتاح الإشعارات (Notification Key)') }}</label><input id="pay-tm-n" name="notification_key" type="password" class="input" dir="ltr" maxlength="4096" autocomplete="off" data-secret></div>
                <div data-for="tamara"><label class="label" for="pay-tm-pk">{{ __('المفتاح العام (Public Key)') }} <span class="text-xs font-normal text-slate-400">({{ __('لودجت تمارا') }})</span></label><input id="pay-tm-pk" name="public_key" class="input" dir="ltr" maxlength="600"></div>
                <div data-for="mispay"><label class="label" for="pay-mp-id">{{ __('معرّف التطبيق (App ID)') }}</label><input id="pay-mp-id" name="app_id" class="input" dir="ltr" maxlength="600"></div>
                <div data-for="mispay"><label class="label" for="pay-mp-s">{{ __('سر التطبيق (App Secret)') }}</label><input id="pay-mp-s" name="app_secret" type="password" class="input" dir="ltr" maxlength="4096" autocomplete="off" data-secret></div>
                <div data-for="neo"><label class="label" for="pay-neo-pk">{{ __('المفتاح العام (Public Key)') }}</label><input id="pay-neo-pk" name="public_key" class="input" dir="ltr" maxlength="600"></div>
                <div data-for="neo"><label class="label" for="pay-neo-sk">{{ __('المفتاح الخاص (Private Key)') }}</label><input id="pay-neo-sk" name="private_key" type="password" class="input" dir="ltr" maxlength="4096" autocomplete="off" data-secret></div>
                {{-- البيئة يختارها التاجر فقط في حساب تجريبي أتاحت له المنصة البيئتين (PaymentEnv)، والحساب الحقيقي على الإنتاج دائمًا --}}
                @if (\App\Platform\PaymentEnv::choosable($store->establishment))
                    <label class="flex items-center gap-2 text-sm sm:col-span-2" data-env-choice><input type="hidden" name="live" value="0"><input type="checkbox" name="live" value="1"> {{ __('بيئة الإنتاج لدى المزود (أوقفه لبيئة التجربة)') }}</label>
                @endif
                <p class="text-xs text-slate-500 sm:col-span-2" data-for="card">{{ __('رابط الإشعارات في لوحة البوابة:') }} <bdi dir="ltr" class="break-all font-mono">{{ route('payments.store-webhook', $store) }}</bdi></p>
                {{-- رابط إشعارات خاص بالمتجر لكل مزود (TAS-3011) --}}
                <div class="sm:col-span-2" data-for="tabby"><span class="label">{{ __('رابط الإشعارات (Webhook)') }}</span>
                    <div class="flex gap-2"><input class="input font-mono text-xs" dir="ltr" readonly value="{{ \App\Services\StorePayments::webhookUrl($store, 'tabby') }}" data-webhook="tabby" onfocus="this.select()"><button type="button" class="btn btn-ghost shrink-0 border border-slate-300 dark:border-slate-700" onclick="navigator.clipboard.writeText(this.previousElementSibling.value).then(() => window.toast(@js(__('نُسخ الرابط.')), 'success'))">{{ __('نسخ') }}</button></div>
                    <p class="mt-1 text-xs text-slate-500">{{ __('يُسجَّل لدى تابي تلقائيًا عند «تحقق من المفاتيح» بسرّ خاص بمتجرك، ويُرفض كل إشعار لا يحمله.') }}</p></div>
                <div class="sm:col-span-2" data-for="tamara"><span class="label">{{ __('رابط الإشعارات (Webhook)') }}</span>
                    <div class="flex gap-2"><input class="input font-mono text-xs" dir="ltr" readonly value="{{ \App\Services\StorePayments::webhookUrl($store, 'tamara') }}" data-webhook="tamara" onfocus="this.select()"><button type="button" class="btn btn-ghost shrink-0 border border-slate-300 dark:border-slate-700" onclick="navigator.clipboard.writeText(this.previousElementSibling.value).then(() => window.toast(@js(__('نُسخ الرابط.')), 'success'))">{{ __('نسخ') }}</button></div>
                    <p class="mt-1 text-xs text-slate-500">{{ __('يُرسل إلى تمارا مع كل طلب، ويُتحقق من توقيع كل إشعار بمفتاح الإشعارات. يمكنك إضافته أيضًا في لوحة تمارا.') }}</p></div>
                @foreach (['mispay' => __('أرسله إلى فريق MISpay ليسجّله لحسابك مع عنوان خادم المنصة، ويُقبل كل إشعار من عناوين MISpay المعلنة بمعرّف تطبيقك فقط.'), 'neo' => __('أضفه في بوابة تجار NEO (الإعدادات ← التكامل). يحمل الرابط سرًّا خاصًا بمتجرك، ويُرفض كل إشعار لا يحمله.')] as $wp => $wnote)
                    <div class="sm:col-span-2" data-for="{{ $wp }}"><span class="label">{{ __('رابط الإشعارات (Webhook)') }}</span>
                        <div class="flex gap-2"><input class="input font-mono text-xs" dir="ltr" readonly value="{{ StorePayments::hookUrl($store, $wp) }}" data-webhook="{{ $wp }}" onfocus="this.select()"><button type="button" class="btn btn-ghost shrink-0 border border-slate-300 dark:border-slate-700" onclick="navigator.clipboard.writeText(this.previousElementSibling.value).then(() => window.toast(@js(__('نُسخ الرابط.')), 'success'))">{{ __('نسخ') }}</button></div>
                        <p class="mt-1 text-xs text-slate-500">{{ $wnote }}</p></div>
                @endforeach
                <p class="text-xs text-slate-500 sm:col-span-2" data-for="tabby tamara mispay neo">{{ __('الحقول السرية تُحفظ مشفّرة. اترك الحقل فارغًا لإبقاء القيمة المحفوظة. وبعد الحفظ اضغط «تحقق من المفاتيح».') }}</p>
            </div>
        </x-form-dialog>
        <script>
            function payUi(form) {
                const m = form.pay_method.value, own = form.querySelector('[name=mode]:checked')?.value === 'own';
                form.action = form.action.replace(/\/payments\/[a-z]+$/, '/payments/' + m);
                form.querySelector('[data-own]').hidden = !own;
                form.querySelector('[data-own]').style.display = own ? '' : 'none';
                form.querySelectorAll('[data-for]').forEach(d => { const on = d.dataset.for.split(' ').includes(m); d.hidden = !on; d.querySelectorAll('input').forEach(i => i.disabled = !on); });
            }
            document.querySelectorAll('#dlg-pay [name=mode]').forEach(r => r.addEventListener('change', () => payUi(r.form)));
        </script>
    @endif
    @if ($part === 'payments' && in_array(\App\Services\LfeenPay::ADDON, $enabled, true))
        {{-- LFEEN Pay (TAS-2824): الطرق المسموحة في الرابط وصلاحيته، ومن يرسله --}}
        @php
            $lp = \App\Services\LfeenPay::settings($store);
            $lpLive = app(\App\Services\LfeenPay::class)->methods($store);
            $lpNames = ['card' => __('البطاقات البنكية')];
        @endphp
        @unless ($standalone)
        <section class="mt-6 scroll-mt-20" id="lfeen-pay" data-lfeen-settings>
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <h2 class="text-lg font-bold" dir="ltr">LFEEN Pay</h2>
                <span class="text-sm text-slate-500">{{ __('رابط دفع جاهز للطلب يدفعه شخص آخر. يُنشأ من صفحة الطلب لديك، ومن صفحة طلب العميل إن سمحت.') }}</span>
                <button type="button" class="btn btn-primary ms-auto" onclick="openForm('dlg-lfeen', {{ json_encode(['methods' => $lp['methods'], 'minutes' => $lp['minutes'], 'customer' => $lp['customer']]) }}, '{{ route('online-stores.lfeen-pay.update', $store) }}')">{{ __('إعداد') }}</button>
            </div>
            <div class="card grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                <div><div class="text-xs text-slate-500">{{ __('طرق الدفع في الرابط') }}</div>
                    <div class="mt-1 flex flex-wrap gap-1.5">
                        @foreach ($lp['methods'] as $m)
                            <span @class(['badge', 'badge-good' => in_array($m, $lpLive, true)]) data-lp-method="{{ $m }}">{{ $lpNames[$m] }}@unless (in_array($m, $lpLive, true)) · {{ __('غير مفعّلة') }}@endunless</span>
                        @endforeach
                    </div>
                </div>
                <div><div class="text-xs text-slate-500">{{ __('صلاحية الرابط') }}</div><div class="mt-1 font-semibold">{{ \App\Services\LfeenPay::minutesLabel($lp['minutes']) }}</div></div>
                <div><div class="text-xs text-slate-500">{{ __('يرسله العميل من طلبه') }}</div><div class="mt-1 font-semibold">{{ $lp['customer'] ? __('نعم') : __('لا، من المتجر فقط') }}</div></div>
            </div>
            @unless ($lpLive)
                <p class="mt-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200" data-lp-off>{{ __('لا تظهر LFEEN Pay حتى تكون طريقة واحدة على الأقل منها مفعّلة وجاهزة في «الدفع الإلكتروني» أعلاه.') }}</p>
            @endunless
        </section>
        @endunless
        <x-form-dialog id="dlg-lfeen" label="LFEEN Pay" :action="route('online-stores.lfeen-pay.update', $store)">
            <div class="sm:col-span-2"><div class="label">{{ __('طرق الدفع في الرابط') }}</div>
                <input type="hidden" name="methods[]" value="card">
                <div class="flex items-start gap-2 rounded-xl border border-slate-300 p-3 text-sm dark:border-slate-700" data-lp-card>
                    <span class="min-w-0"><b>{{ __('البطاقات البنكية') }}</b><span class="block text-xs text-slate-500">{{ __('ادفع الآن') }}</span><span class="mt-1.5 flex flex-wrap gap-1">@include('store.pay-icons', ['only' => ['mada', 'visa', 'mastercard', 'applepay']])</span></span></div>
            </div>
            <div><label class="label" for="lp-hours">{{ __('صلاحية الرابط') }}</label>
                <select id="lp-hours" name="minutes" class="input" required>@foreach (\App\Services\LfeenPay::MINUTES as $m)<option value="{{ $m }}">{{ \App\Services\LfeenPay::minutesLabel($m) }}</option>@endforeach</select></div>
            <label class="flex items-center gap-2 self-end text-sm"><input type="hidden" name="customer" value="0"><input type="checkbox" name="customer" value="1"> {{ __('يرسله العميل من صفحة طلبه') }}</label>
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('يبقى الطلب بانتظار الدفع حتى تنتهي صلاحية الرابط، ولا يصلك قبل الدفع. ويظهر للدافع من الطرق المختارة ما هو مفعّل في متجرك فقط.') }}</p>
        </x-form-dialog>
    @endif
    @if ($part === 'payments' && $payOn)
        {{-- رابط الدفع في نقطة البيع (TAS-3008): إعداد مستقل عن إتمام طلب المتجر، والطرق من الجاهز في حسابك --}}
        @php
            $pl = \App\Services\PosPayLinks::settings($store);
            $plAll = app(\App\Services\PosPayLinks::class)->available($store);
            $plReady = array_column($plAll, 'key');
            $plNames = ['mada' => __('مدى'), 'card' => __('فيزا وماستركارد'), 'applepay' => 'Apple Pay', ] + array_map(fn ($n) => __($n), \App\Payments\Bnpl::NAMES);
            $plIcons = ['mada' => ['mada'], 'card' => ['visa', 'mastercard'], 'applepay' => ['applepay']] + array_combine(\App\Payments\Bnpl::keys(), array_map(fn ($k) => [$k], \App\Payments\Bnpl::keys()));
            $plLive = $pl['on'] ? array_values(array_intersect($pl['methods'], $plReady)) : [];
            $plLock = \App\Platform\PosControls::lock($store->establishment, 'pay_link');
            // البطاقات طريقة واحدة «البطاقات» ما لم تقسّمها المنصة (TAS-3098)
            $plGrouped = \App\Services\PosPayLinks::cardsGrouped($store->establishment);
            $plKeys = array_values(array_filter($plGrouped ? [\App\Services\PosPayLinks::CARDS, ...\App\Payments\Bnpl::keys()] : \App\Services\PosPayLinks::METHODS, fn ($k) => StorePayments::listed($store, $k)));
            $plNames['cards'] = __('البطاقات');
            $plIcons['cards'] = ['mada', 'visa', 'mastercard', 'applepay'];
            $plHas = fn (array $list, string $m) => $m === 'cards' ? (bool) array_intersect(\App\Services\PosPayLinks::CARD_BRANDS, $list) : in_array($m, $list, true);
            $plFormMethods = $plGrouped ? array_values(array_filter($plKeys, fn ($m) => $plHas($pl['methods'], $m))) : $pl['methods'];
        @endphp
        <section class="mt-6 scroll-mt-20" id="pos-link" data-pos-link="{{ $pl['on'] ? ($plLive ? 'on' : 'idle') : 'off' }}">
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <h2 class="text-lg font-bold">{{ __('رابط الدفع في نقطة البيع') }}</h2>
                <span @class(['badge', 'badge-good' => $plLive])>{{ $plLive ? __('مفعّل') : ($pl['on'] ? __('لا طريقة جاهزة') : __('متوقف')) }}</span>
                <span class="text-sm text-slate-500">{{ __('يرسل الكاشير رابطًا يدفع به العميل من جواله، وتصدر الفاتورة بعد نجاح الدفع.') }}</span>
                @if ($isOwner)<button type="button" class="btn btn-primary ms-auto" onclick="openForm('dlg-pos-link', {{ json_encode(['on' => $pl['on'] ? 1 : 0, 'methods' => $plFormMethods, 'minutes' => $pl['minutes'], 'send' => $pl['send'], 'after' => $pl['after']]) }}, '{{ route('online-stores.pos-link.update', $store) }}')">{{ __('إعداد') }}</button>@endif
            </div>
            <div class="card grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div class="sm:col-span-2 lg:col-span-4"><div class="text-xs text-slate-500">{{ __('طرق الدفع في الرابط') }}</div>
                    <div class="mt-1 flex flex-wrap gap-1.5">
                        @foreach ($plKeys as $m)
                            @php $chosen = $plHas($pl['methods'], $m); $ready = $plHas($plReady, $m); @endphp
                            <span @class(['badge', 'badge-good' => $pl['on'] && $chosen && $ready]) data-pl-method="{{ $m }}" data-state="{{ ! $ready ? 'unready' : ($chosen ? 'on' : 'off') }}">{{ $plNames[$m] }} · {{ ! $ready ? __('غير جاهزة في حسابك') : ($chosen ? __('مفعّلة') : __('موقوفة')) }}</span>
                        @endforeach
                    </div>
                </div>
                <div><div class="text-xs text-slate-500">{{ __('صلاحية الرابط') }}</div><div class="mt-1 font-semibold">{{ \App\Services\LfeenPay::minutesLabel($pl['minutes']) }}</div></div>
                <div class="lg:col-span-2" data-pl-send><div class="text-xs text-slate-500">{{ __('وسائل الإرسال') }}</div>
                    <div class="mt-1 flex flex-wrap gap-1.5">@foreach ($pl['send'] as $v)<span class="badge">{{ \App\Services\LfeenPay::sendLabels()[$v] }}</span>@endforeach</div></div>
                <div data-pl-after><div class="text-xs text-slate-500">{{ __('بعد نجاح الدفع') }}</div><div class="mt-1 font-semibold">{{ \App\Services\LfeenPay::afterLabels()[$pl['after']] }}</div></div>
            </div>
            <x-platform-lock :lock="$plLock" control="pay_link" class="mt-2" />
            <p class="mt-2 text-xs text-slate-500">{{ __('طرق الرابط مستقلة عن إتمام طلب المتجر: يمكنك مثلًا إتاحة تابي في نقطة البيع وإخفاءه من المتجر. والطريقة غير الجاهزة تحتاج تفعيل إضافتها وإعداد حسابها أعلاه.') }}</p>
        </section>
        <x-form-dialog id="dlg-pos-link" :label="__('رابط الدفع في نقطة البيع')" :action="route('online-stores.pos-link.update', $store)">
            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1" @disabled($plLock)> <b>{{ __('إتاحة رابط الدفع للكاشير في نافذة الدفع') }}</b></label>
            <x-platform-lock :lock="$plLock" control="pay_link" class="sm:col-span-2 -mt-2" />
            <fieldset class="sm:col-span-2"><legend class="label">{{ __('طرق الدفع المسموحة في الرابط') }}</legend>
                <div class="grid gap-2 sm:grid-cols-3" data-pl-keys="{{ implode(',', $plKeys) }}">
                    @foreach ($plKeys as $m)
                        @php $ready = $plHas($plReady, $m); @endphp
                        <label @class(['flex items-start gap-2 rounded-xl border border-slate-300 p-3 text-sm dark:border-slate-700', 'cursor-pointer' => $ready, 'opacity-60' => ! $ready])><input type="checkbox" name="methods[]" value="{{ $m }}" class="mt-1">
                            <span class="min-w-0"><b>{{ $plNames[$m] }}</b><span class="block text-xs text-slate-500">{{ $ready ? (\App\Payments\Bnpl::is($m) ? __('اشترِ الآن وادفع لاحقًا') : __('ادفع الآن')) : __('غير جاهزة في حسابك بعد') }}</span><span class="mt-1.5 flex flex-wrap gap-1">@include('store.pay-icons', ['only' => $plIcons[$m]])</span></span></label>
                    @endforeach
                </div>
            </fieldset>
            <div><label class="label" for="pl-hours">{{ __('صلاحية الرابط') }}</label>
                <select id="pl-hours" name="minutes" class="input" required>@foreach (\App\Services\LfeenPay::MINUTES as $m)<option value="{{ $m }}">{{ \App\Services\LfeenPay::minutesLabel($m) }}</option>@endforeach</select></div>
            <div><label class="label" for="pl-after">{{ __('بعد نجاح الدفع') }}</label>
                <select id="pl-after" name="after" class="input" required>@foreach (\App\Services\LfeenPay::afterLabels() as $v => $label)<option value="{{ $v }}">{{ $label }}</option>@endforeach</select></div>
            <fieldset class="sm:col-span-2"><legend class="label">{{ __('وسائل إرسال الرابط') }}</legend>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    @foreach (\App\Services\LfeenPay::sendLabels() as $v => $label)
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-300 p-3 text-sm dark:border-slate-700"><input type="checkbox" name="send[]" value="{{ $v }}"> {{ $label }}</label>
                    @endforeach
                </div>
                <p class="mt-1 text-xs text-slate-500">{{ \App\Support\Sms::driver() !== 'log' ? __('الرسالة النصية تُرسل تلقائيًا من المنصة باسم متجرك.') : __('الرسالة النصية تُفتح في تطبيق الرسائل على الجهاز حتى تفعّل المنصة مزوّد الرسائل.') }}</p>
            </fieldset>
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('يتابع الكاشير البيع أثناء الانتظار، ولا تظهر الطباعة ولا يُطبع شيء إلا بعد التحقق من نجاح الدفع.') }}</p>
        </x-form-dialog>
    @endif
</x-layouts.app>
