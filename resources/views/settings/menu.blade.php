@php
    $icons = [
        'dine_in' => 'M4 10h16M6 10v10M18 10v10M8 6h8',
        'pickup' => 'M5 8h14l-1 12H6zM9 8V6a3 3 0 016 0v2',
        'curbside' => 'M5 16h14v-4l-2-5H7l-2 5zM5 16v2M19 16v2M8 13h.01M16 13h.01',
        'delivery' => 'M3 6h11v10H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z',
    ];
    $hints = [
        'dine_in' => 'الزبون داخل المطعم يطلب من جواله ويختار طاولته، أو يطلب بلا طاولة. وطلب الطاولة برمزها يبقى كما هو في صفحة الطاولات.',
        'pickup' => 'يطلب الزبون ويأتي ليستلم من الكاونتر، ويختار «في أقرب وقت» أو وقتًا محددًا اليوم.',
        'pickup_point' => 'يطلب الزبون ويأتي ليستلم من نقطة الاستلام التي تحددها أدناه، ويختار «في أقرب وقت» أو وقتًا محددًا اليوم.',
        'curbside' => 'يكتب الزبون نوع سيارته ولونها ولوحتها وموقع الوقوف، فيوصل الموظف الطلب إليه.',
        'delivery' => 'يكتب الزبون عنوانه ويرسل موقعه من الجوال، ورسوم التوصيل تُضاف إلى طلبه.',
        'retail_pickup' => 'يطلب الزبون ويأتي ليستلم طلبه من المحل.',
        'retail_delivery' => 'يوصَل الطلب إلى عنوان الزبون برسوم مناطق المتجر الإلكتروني للفرع وحدّها الأدنى.',
    ];
@endphp
<x-layouts.app :title="__('المنيو الإلكتروني')">
    @php $retail = $branch && ! \App\Services\RestaurantOrders::branchOn($branch); @endphp
    <x-slot:subtitle>{{ $retail ? __('منيو إلكتروني للفرع برابط ورمز QR، يتصفحه الزبون من جواله ويطلب منه استلامًا من المحل أو توصيلًا.') : __('قائمة طعام لكل فرع برابط ورمز QR، يتصفحها الزبون من جواله ويطلب منها بالطريقة التي توفرها: محلي، أو استلام، أو من السيارة، أو توصيل.') }}</x-slot:subtitle>
    <x-slot:actions>
        @if ($branches->count() > 1)
            <form method="GET" class="flex items-center gap-2">
                <label class="sr-only" for="mBranch">{{ __('الفرع') }}</label>
                <select id="mBranch" name="branch" class="input !py-1.5" onchange="this.form.submit()">
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($b->id === $branch?->id)>{{ $b->name }}</option>@endforeach
                </select>
            </form>
        @endif
        @if ($branch && $addon)<a href="{{ route('menu-settings.layout', ['branch' => $branch->id]) }}" class="btn btn-ghost border border-slate-300 dark:border-slate-700" data-menu-layout-link>{{ __('أقسام المنيو ومنتجاته') }}</a>@endif
        @if ($branch && $addon)<a href="{{ route('menu-settings.design') }}" class="btn btn-ghost border border-slate-300 dark:border-slate-700" data-menu-design-link>{{ __('تصميم المنيو') }}</a>@endif
        @if ($branch && $addon)<a href="{{ $branch->menuUrl() }}" target="_blank" rel="noopener" class="btn btn-primary">{{ __('فتح المنيو') }} ↗</a>@endif
    </x-slot:actions>

    @if (! $addon || ! $branch)
        {{-- بلا نشاط مطعم: خطوات التفعيل بدل أن تختفي الصفحة --}}
        <section class="card mx-auto max-w-2xl">
            <h2 class="text-lg font-bold">{{ __('فعّل المنيو الإلكتروني في خطوتين') }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ __('المنيو الإلكتروني جزء من وضع المطعم والمقهى، ويعمل في الفروع التي نشاطها «مطاعم».') }}</p>
            <ol class="mt-4 space-y-3">
                <li class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                    <span @class(['grid size-7 shrink-0 place-items-center rounded-full text-sm font-bold', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $addon, 'bg-slate-100 dark:bg-slate-800' => ! $addon])>{{ $addon ? '✓' : '1' }}</span>
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold">{{ __('فعّل إضافة «المطعم والمقهى»') }}</div>
                        <p class="text-sm text-slate-500">{{ __('فيها الطاولات وشاشة المطبخ والمنيو الإلكتروني.') }}</p>
                    </div>
                    @unless ($addon)<a href="{{ route('addons.index') }}" class="btn btn-ghost shrink-0">{{ __('الإضافات') }}</a>@endunless
                </li>
                <li class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                    <span @class(['grid size-7 shrink-0 place-items-center rounded-full text-sm font-bold', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => (bool) $branch, 'bg-slate-100 dark:bg-slate-800' => ! $branch])>{{ $branch ? '✓' : '2' }}</span>
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold">{{ __('اجعل نشاط الفرع «مطاعم»') }}</div>
                        <p class="text-sm text-slate-500">{{ __('من صفحة الفروع، اختر للفرع نشاطًا من فئة المطاعم والمقاهي.') }}</p>
                        {{-- قناة المنيو مطفأة على الفرع (TAS-3866) --}}
                        @if ($noMenu->isNotEmpty())<p class="mt-1 text-sm text-slate-500" data-no-menu-channel>{{ __('وفعّل قناة «منيو إلكتروني» في نافذة الفرع: :names.', ['names' => $noMenu->implode('، ')]) }}</p>@endif
                    </div>
                    @unless ($branch)<a href="{{ route('branches.index') }}" class="btn btn-ghost shrink-0">{{ __('الفروع') }}</a>@endunless
                </li>
            </ol>
        </section>
    @else
        @if ($noMenu->isNotEmpty())<p class="mb-3 text-sm text-slate-500" data-no-menu-channel>{{ __('فروع بلا قناة «منيو إلكتروني» فلا منيو لها: :names. فعّلها من نافذة الفرع.', ['names' => $noMenu->implode('، ')]) }}</p>@endif
        @php $on = collect($settings)->filter(fn ($m) => $m['on'])->keys(); @endphp
        <div class="grid gap-6 xl:grid-cols-[1fr_22rem]">
            <form method="POST" action="{{ route('menu-settings.update', $branch) }}" class="min-w-0 space-y-4" id="menuForm" enctype="multipart/form-data">
                @csrf @method('PUT')
                <section class="card">
                    <div class="mb-1 flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-bold">{{ __('طرق الطلب') }}</h2>
                        <span @class(['badge', 'badge-success' => $on->isNotEmpty()])>{{ $on->isNotEmpty() ? __('الطلب متاح') : __('للعرض فقط') }}</span>
                    </div>
                    <p class="mb-4 text-sm text-slate-500">{{ $retail ? \App\Platform\PosControls::words(__('فعّل ما يوفره الفرع. يصير طلب الزبون طلبًا إلكترونيًا على متجر الفرع بأسعاره ومخزونه، ويصل إلى «الطلبات الإلكترونية» ونقطة البيع. والاستلام والتوصيل ومناطقه وطرق الدفع من إعدادات المتجر الإلكتروني.'), __('فعّل ما يوفره الفرع. يصير طلب الزبون طلبًا إلكترونيًا على متجر الفرع بأسعاره ومخزونه، ويصل إلى «الطلبات الإلكترونية». والاستلام والتوصيل ومناطقه وطرق الدفع من إعدادات المتجر الإلكتروني.')) : \App\Platform\PosControls::words(__('فعّل ما يوفره الفرع. يختار الزبون الطريقة أولًا ثم الأصناف، ويصل طلبه إلى نقطة البيع («الطاولات» ← طلبات الضيوف) لتأكيده، ثم إلى المطبخ بنوعه.'), __('فعّل ما يوفره الفرع. يختار الزبون الطريقة أولًا ثم الأصناف، ويصل طلبه إليك لتأكيده، ثم إلى المطبخ بنوعه.')) }}</p>
                    <p class="mb-4 text-sm text-slate-500" data-pay-hint>{{ $payReady ? __('الدفع الإلكتروني من حساب الدفع للمنشأة: يدفع الزبون عند الطلب، ويصل الطلب مدفوعًا وتصدر فاتورته عند تسليمه، والإلغاء قبل التسليم أو المرتجع يُرد إلى الوسيلة نفسها.') : __('لإتاحة الدفع في المنيو بالبطاقة، Apple Pay، تابي، تمارا، فعّلها من «الإعدادات ← الدفع الإلكتروني».') }}
                        <a href="{{ route('online-payments.index') }}" class="font-semibold underline">{{ __('الدفع الإلكتروني') }}</a></p>
                    <div class="grid gap-3 md:grid-cols-2">
                        @foreach (\App\Services\MenuOrdering::methods($branch) as $m => $label)
                            @php $s = $settings[$m]; @endphp
                            <fieldset class="rounded-xl border border-slate-200 p-4 has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white" data-method="{{ $m }}">
                                <legend class="sr-only">{{ __($label) }}</legend>
                                <label class="flex cursor-pointer items-start gap-3">
                                    <svg class="mt-0.5 size-6 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icons[$m] }}"/></svg>
                                    <span class="min-w-0 flex-1"><span class="block font-semibold">{{ __($label) }}</span><span class="block text-xs text-slate-500">{{ __($hints[$retail ? 'retail_'.$m : ($m === 'pickup' && $branch->isCloud() ? 'pickup_point' : $m)]) }}</span></span>
                                    <input type="hidden" name="ordering[{{ $m }}][on]" value="0">
                                    <input type="checkbox" name="ordering[{{ $m }}][on]" value="1" class="mt-1 size-5 shrink-0" @checked(old("ordering.$m.on", $s['on'])) data-toggle>
                                </label>
                                @unless ($retail)
                                <div class="mt-3 grid grid-cols-2 gap-3 border-t border-slate-100 pt-3 dark:border-slate-800" data-conds>
                                    <div>
                                        <label class="label" for="min-{{ $m }}">{{ $m === 'delivery' ? __('مدة التوصيل (دقيقة)') : __('مدة التحضير (دقيقة)') }}</label>
                                        <input id="min-{{ $m }}" type="number" name="ordering[{{ $m }}][minutes]" min="0" max="240" class="input" dir="ltr" inputmode="numeric" value="{{ old("ordering.$m.minutes", $s['minutes']) }}">
                                    </div>
                                    <div>
                                        <label class="label" for="tm-{{ $m }}">{{ __('توقيت الطلب') }}</label>
                                        <select id="tm-{{ $m }}" name="ordering[{{ $m }}][timing]" class="input">
                                            @foreach (['now' => 'فوري فقط', 'scheduled' => 'مجدول فقط', 'both' => 'فوري أو مجدول'] as $k => $t)<option value="{{ $k }}" @selected(old("ordering.$m.timing", $s['timing']) === $k)>{{ __($t) }}</option>@endforeach
                                        </select>
                                    </div>
                                    @if ($m === 'dine_in')
                                        <div class="col-span-2 grid gap-3 sm:grid-cols-2">
                                            <fieldset>
                                                <legend class="label">{{ __('نوع الجلوس') }}</legend>
                                                <div class="flex flex-wrap gap-3 text-sm">
                                                    @foreach (\App\Services\MenuOrdering::SEATING as $k => $t)<label class="flex items-center gap-1.5"><input type="checkbox" name="ordering[dine_in][seating][]" value="{{ $k }}" @checked(in_array($k, old('ordering.dine_in.seating', $s['seating']), true))> {{ __($t) }}</label>@endforeach
                                                </div>
                                            </fieldset>
                                            <fieldset>
                                                <legend class="label">{{ __('الجلسة') }}</legend>
                                                <div class="flex flex-wrap gap-3 text-sm">
                                                    @foreach (\App\Services\MenuOrdering::SESSIONS as $k => $t)<label class="flex items-center gap-1.5"><input type="checkbox" name="ordering[dine_in][sessions][]" value="{{ $k }}" @checked(in_array($k, old('ordering.dine_in.sessions', $s['sessions']), true))> {{ __($t) }}</label>@endforeach
                                                </div>
                                            </fieldset>
                                            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="ordering[dine_in][guests]" value="0"><input type="checkbox" name="ordering[dine_in][guests]" value="1" @checked(old('ordering.dine_in.guests', $s['guests']))> {{ __('يحدد الزبون عدد الأشخاص') }}</label>
                                            <div>
                                                <label class="label" for="maxG">{{ __('أقصى عدد للأشخاص') }}</label>
                                                <input id="maxG" type="number" min="1" max="50" name="ordering[dine_in][max_guests]" class="input" dir="ltr" inputmode="numeric" value="{{ old('ordering.dine_in.max_guests', $s['max_guests']) }}">
                                            </div>
                                            <p class="col-span-full text-xs text-slate-500">{{ __('لا تختر شيئًا في نوع الجلوس أو الجلسة إن لم يكن في المحل تقسيم، فلا يُسأل الزبون عنه.') }} · {{ $tables ? __(':n طاولة يختار منها الزبون', ['n' => $tables]) : __('لا طاولات في الفرع: يطلب الزبون بلا طاولة.') }} <a href="{{ route('restaurant.tables.index', ['branch' => $branch->id]) }}" class="underline">{{ __('الطاولات') }}</a></p>
                                        </div>
                                    @elseif ($m === 'curbside')
                                        <div class="col-span-2">
                                            <p class="label">{{ __('بيانات السيارة التي يكتبها الزبون') }}</p>
                                            <div class="grid gap-2 sm:grid-cols-2">
                                                @foreach (\App\Services\MenuOrdering::CAR_LABELS as $f => $t)
                                                    <label class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-1.5 text-sm dark:bg-slate-800/60">
                                                        <span>{{ __($t) }}</span>
                                                        <select name="ordering[curbside][fields][{{ $f }}]" class="input !w-auto !py-1 text-xs" aria-label="{{ __($t) }}">
                                                            @foreach (['required' => 'مطلوب', 'optional' => 'اختياري', 'off' => 'لا يظهر'] as $k => $o)<option value="{{ $k }}" @selected(old("ordering.curbside.fields.$f", $s['fields'][$f]) === $k)>{{ __($o) }}</option>@endforeach
                                                        </select>
                                                    </label>
                                                @endforeach
                                            </div>
                                            <p class="mt-1 text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('تظهر للكاشير في الطلب وعلى تذكرة المطبخ.'), __('تظهر للموظف في الطلب وعلى تذكرة المطبخ.')) }}</p>
                                        </div>
                                    @elseif ($m === 'delivery')
                                        <div>
                                            <label class="label" for="dFee">{{ __('رسوم التوصيل') }}</label>
                                            <input id="dFee" type="number" step="0.01" min="0" max="500" name="ordering[delivery][fee]" class="input" dir="ltr" inputmode="decimal" value="{{ old('ordering.delivery.fee', $s['fee'] ?: '') }}" placeholder="0.00">
                                        </div>
                                        <div>
                                            <label class="label" for="dMin">{{ __('الحد الأدنى للطلب') }}</label>
                                            <input id="dMin" type="number" step="0.01" min="0" max="10000" name="ordering[delivery][min]" class="input" dir="ltr" inputmode="decimal" value="{{ old('ordering.delivery.min', $s['min'] ?: '') }}" placeholder="0.00">
                                        </div>
                                        <div class="col-span-2">
                                            <label class="label" for="dArea">{{ __('وصف منطقة التوصيل') }}</label>
                                            <input id="dArea" name="ordering[delivery][area]" maxlength="200" class="input" value="{{ old('ordering.delivery.area', $s['area']) }}" placeholder="{{ __('مثل: أحياء شمال الرياض') }}">
                                        </div>
                                    @endif
                                    {{-- طرق الدفع (TAS-3389، TAS-3393): الإلكترونية من حساب الدفع للمنشأة وغير الجاهز معطّل، وبترتيب التاجر (الأسهم)
                                         والدفع عند الاستلام آخرًا، وحد أدنى وأعلى للمبلغ لكل وسيلة، والوسيلة المختارة مسبقًا للزبون --}}
                                    @php
                                        $chosen = \App\Services\MenuPayments::ordered(old("ordering.$m.pay", $s['pay']));
                                        $rows = \App\Services\MenuPayments::ordered([...$chosen, ...\App\Services\MenuPayments::KEYS]);
                                        $def = old("ordering.$m.pay_default", $s['pay_default']);
                                        $logos = ['cards' => collect($payReady['cards'] ?? ['mada', 'card', 'applepay'])->flatMap(fn ($b) => ['mada' => ['mada'], 'card' => ['visa', 'mastercard'], 'applepay' => ['applepay']][$b] ?? [])->all(), 'tabby' => ['tabby'], 'tamara' => ['tamara'], 'mispay' => ['mispay'], 'neo' => ['neo']];
                                    @endphp
                                    <fieldset class="col-span-2" data-pay-keys>
                                        <legend class="label">{{ __('طرق الدفع') }}</legend>
                                        <input type="hidden" name="ordering[{{ $m }}][pay_sent]" value="1">
                                        <div class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700" data-pay-rows>
                                            @foreach ($rows as $k)
                                                @php $ok = $k === 'venue' || ! empty($payReady[$k]); $lim = old("ordering.$m.limits.$k", $s['limits'][$k] ?? []); @endphp
                                                <div class="grid grid-cols-2 items-center gap-2 border-t border-slate-200 px-3 py-2.5 first:border-t-0 dark:border-slate-700" data-pay-row="{{ $k }}">
                                                    <label @class(['col-span-2 flex min-w-0 flex-wrap items-center gap-2 text-sm', 'text-slate-400' => ! $ok])>
                                                        <input type="checkbox" name="ordering[{{ $m }}][pay][]" value="{{ $k }}" class="size-4 shrink-0" @checked(in_array($k, $chosen, true)) @disabled(! $ok) data-pay-on>@if (! $ok && in_array($k, $s['pay'], true))<input type="hidden" name="ordering[{{ $m }}][pay][]" value="{{ $k }}">@endif
                                                        <span class="min-w-0 truncate font-medium">{{ $k === 'venue' ? \App\Services\MenuPayments::venueLabel($m) : $payNames[$k] }}</span>
                                                        @if ($logos[$k] ?? null)<span class="shrink-0">@include('store.pay-icons', ['only' => $logos[$k], 'wrap' => false])</span>@endif
                                                        @if (! $ok)<span class="shrink-0 text-xs">{{ __('غير مفعّلة') }}</span>@endif
                                                    </label>
                                                    <label class="flex items-center gap-1.5"><span class="shrink-0 whitespace-nowrap text-xs text-slate-500">{{ __('من مبلغ') }}</span><input type="number" step="0.01" min="0" max="{{ \App\Services\MenuPayments::MAX_LIMIT }}" name="ordering[{{ $m }}][limits][{{ $k }}][min]" value="{{ $lim['min'] ?? '' }}" class="input !py-1.5" dir="ltr" inputmode="decimal" placeholder="{{ __('بلا حد') }}" @disabled(! $ok)></label>
                                                    <label class="flex items-center gap-1.5"><span class="shrink-0 whitespace-nowrap text-xs text-slate-500">{{ __('حتى مبلغ') }}</span><input type="number" step="0.01" min="0" max="{{ \App\Services\MenuPayments::MAX_LIMIT }}" name="ordering[{{ $m }}][limits][{{ $k }}][max]" value="{{ $lim['max'] ?? '' }}" class="input !py-1.5" dir="ltr" inputmode="decimal" placeholder="{{ __('بلا حد') }}" @disabled(! $ok)></label>
                                                    <label class="flex items-center gap-1.5 text-xs text-slate-500"><input type="radio" name="ordering[{{ $m }}][pay_default]" value="{{ $k }}" class="size-4" @checked($def === $k) @disabled(! $ok) data-pay-default><span>{{ __('الافتراضية') }}</span></label>
                                                    <div class="flex justify-end gap-1">
                                                        @if ($k !== 'venue')
                                                            <button type="button" class="grid size-8 place-items-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800" data-pay-move="-1" aria-label="{{ __('أعلى') }}">↑</button>
                                                            <button type="button" class="grid size-8 place-items-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800" data-pay-move="1" aria-label="{{ __('أسفل') }}">↓</button>
                                                        @else
                                                            <span class="text-xs text-slate-400">{{ __('آخرًا') }}</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                        <p class="mt-1.5 text-xs text-slate-500">{{ __('ألغِ الدفع عند الاستلام ليكون الدفع إلكترونيًا فقط. الحدود بمبلغ الطلب كاملًا مع التوصيل، مثل تابي للطلبات من 200 ⃁، وتختفي الوسيلة للزبون خارجها. والافتراضية تُختار له مسبقًا.') }}</p>
                                    </fieldset>
                                </div>
                                @endunless
                            </fieldset>
                        @endforeach
                    </div>
                    {{-- قبول الطلبات (TAS-3935): تلقائي يصل قسم التجهيز مباشرة، أو يدوي من صفحة الطلبات (ورمز الطاولة له إعداده table_qr) --}}
                    @php $am = old('ordering.accept', \App\Services\MenuOrdering::acceptMode($branch)); @endphp
                    <div class="mt-4 border-t border-slate-200 pt-4 dark:border-slate-700"><fieldset data-accept-mode>
                        <legend class="font-semibold">{{ __('قبول الطلبات') }}</legend>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            @foreach (\App\Services\MenuOrdering::ACCEPT_MODES as $k => $t)
                                <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="ordering[accept]" value="{{ $k }}" class="size-4" @checked($am === $k)>{{ __($t) }}</label>
                            @endforeach
                        </div>
                        <p class="mt-2 text-xs text-slate-500">{{ __('تلقائيًا: يصل الطلب إلى المطبخ مباشرة (المدفوع إلكترونيًا بعد تأكد الدفع، والمجدول قبل موعده بمدة التحضير). يدويًا: ينتظر في «بانتظار القبول» بصفحة الطلبات حتى يقبله موظف. ويشمل الاستلام والتوصيل والطلب المحلي من رابط المنيو، أما طلب رمز الطاولة فيتبع إعداد «رمز الطاولة».') }}</p>
                    </fieldset></div>
                    {{-- من يطلب (TAS-3157): عميل سريع، أو دخول بالجوال تُحفظ به طلباته ونقاطه، أو يختار العميل --}}
                    @php $cm = old('ordering.customer', \App\Services\MenuOrdering::customerMode($branch, false)); $smsOn = \App\Services\StoreCustomers::enabled(); @endphp
                    <div class="mt-4 border-t border-slate-200 pt-4 dark:border-slate-700"><fieldset data-customer-mode>
                        <legend class="font-semibold">{{ __('بيانات العميل عند الطلب') }}</legend>
                        <div class="mt-2 grid gap-2 sm:grid-cols-3">
                            @foreach (\App\Services\MenuOrdering::CUSTOMER_MODES as $k => $t)
                                <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="ordering[customer]" value="{{ $k }}" class="size-4" @checked($cm === $k)>{{ __($t) }}</label>
                            @endforeach
                        </div>
                        <p class="mt-2 text-xs text-slate-500">{{ __('بالدخول يُرسل للعميل رمز تحقق على جواله، فتُحفظ طلباته ليعيدها بضغطة، وتظهر نقاطه إن كان برنامج الولاء مفعّلًا.') }}</p>
                        @if (! $smsOn && $cm !== 'guest')<p class="mt-1 text-xs font-semibold text-amber-700 dark:text-amber-400">{{ __('مزوّد الرسائل غير متاح الآن، فيطلب العملاء كعملاء سريعين حتى يعود.') }}</p>@endif
                    </fieldset></div>
                </section>

                {{-- نقطة الاستلام بعد طرق الطلب مباشرة (TAS-3047): يحددها التاجر على الخريطة، ويراها الزبون مع رابط الاتجاهات. وهي نفسها في نافذة الفرع --}}
                @unless ($retail)
                @php $pt = (array) (($branch->menu_ordering ?? [])['point'] ?? []); $ptOn = (bool) old('ordering.point.on', $pt['on'] ?? false); @endphp
                <section class="card" data-for-methods="pickup curbside">
                    <label class="flex cursor-pointer items-start gap-3">
                        <svg class="mt-0.5 size-6 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                        <span class="min-w-0 flex-1">
                            <span class="block text-lg font-bold">{{ __('مكان الاستلام') }}</span>
                            <span class="block text-sm text-slate-500">{{ $branch->isCloud() ? __('الفرع سحابي بلا محل: حدد نقطة الاستلام التي يأتي إليها الزبون في الاستلام ومن السيارة.') : __('يستلم الزبون من المحل. فعّل نقطة استلام إذا كان التسليم في مكان آخر، مثل بوابة مجمع المطابخ.') }}</span>
                            @if ($branch->isCloud() && ! \App\Services\MenuOrdering::point($branch))<span class="mt-1 block text-sm font-semibold text-rose-600">{{ __('لا يظهر الاستلام للزبون حتى تفعّل نقطة الاستلام وتكتب اسمها، ليعرف مكانها قبل أن يطلب.') }}</span>@endif
                        </span>
                        <span class="flex shrink-0 items-center gap-2 text-sm font-semibold">
                            {{ __('نقطة استلام') }}
                            <input type="hidden" name="ordering[point][on]" value="0"><input type="checkbox" name="ordering[point][on]" value="1" class="size-5" @checked($ptOn) data-point-toggle>
                        </span>
                    </label>
                    {{-- أكثر من نقطة استلام (TAS-3234): بطاقة لكل نقطة بخريطتها، والزبون يراها كلها على الخريطة ويختار قبل الطلب --}}
                    @php
                        $ptList = old('ordering.points') !== null ? array_values((array) old('ordering.points')) : \App\Services\MenuOrdering::rawPoints($branch);
                        $ptCenter = $branch->lat !== null ? [(float) $branch->lat, (float) $branch->lng] : null; $ptMax = \App\Services\MenuOrdering::MAX_POINTS;
                    @endphp
                    <div class="mt-3 space-y-3 border-t border-slate-100 pt-3 dark:border-slate-800" data-point-fields data-max="{{ $ptMax }}">
                        <input type="hidden" name="ordering[points_sent]" value="1">
                        @error('ordering.points')<p class="text-sm font-semibold text-rose-600">{{ $message }}</p>@enderror
                        <div class="space-y-2" data-points>
                            @foreach ($ptList as $i => $p)
                                @include('settings.partials.pickup-point', ['i' => $i, 'p' => (array) $p, 'center' => $ptCenter, 'open' => count($ptList) === 1])
                            @endforeach
                        </div>
                        <p @class(['rounded-xl border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500 dark:border-slate-700', 'hidden' => $ptList]) data-points-empty>{{ __('لا توجد نقاط استلام بعد. أضف أول نقطة وحدد مكانها على الخريطة.') }}</p>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" data-point-add>+ {{ __('إضافة نقطة استلام') }}</button>
                            <span class="text-xs text-slate-500" data-points-count data-label="{{ __('النقاط: :n من :max') }}"></span>
                        </div>
                        <p class="text-xs text-slate-500">{{ __('يرى الزبون كل النقاط الظاهرة على الخريطة مع صورها وأوقاتها، ويختار أقربها قبل أن يطلب. والأولى هي المختارة افتراضيًا.') }}</p>
                        <template data-point-tpl>@include('settings.partials.pickup-point', ['i' => '__i__', 'p' => [], 'center' => $ptCenter, 'open' => true])</template>
                    </div>
                </section>
                @endunless

                @unless ($retail) {{-- التجزئة: مناطق التوصيل من المتجر الإلكتروني، ولا جدولة --}}
                {{-- مناطق التوصيل على الخريطة: دائرة حول المحل أو مضلع، ولكل منطقة رسومها وحدها الأدنى --}}
                @php $origin = \App\Services\MenuOrdering::origin($branch); @endphp
                <section class="card" data-for-methods="delivery" data-zone-editor data-shop='@json($origin)'>
                    <h2 class="text-lg font-bold">{{ __('مناطق التوصيل') }}</h2>
                    <p class="mb-3 text-sm text-slate-500">{{ __('حدد موقع المحل، ثم أضف المناطق التي توصل إليها. الزبون يحدد موقعه على الخريطة، ويُرفض الطلب خارجها، والرسوم من منطقته (الأقل عند التداخل). بلا مناطق تُطبق الرسوم العامة على أي عنوان.') }}</p>
                    <input type="hidden" name="ordering[lat]" value="{{ old('ordering.lat', $origin['lat'] ?? null) }}" data-shop-lat>
                    <input type="hidden" name="ordering[lng]" value="{{ old('ordering.lng', $origin['lng'] ?? null) }}" data-shop-lng>
                    <input type="hidden" name="ordering[delivery][zones]" value="{{ old('ordering.delivery.zones', json_encode($settings['delivery']['zones'], JSON_UNESCAPED_UNICODE)) }}" data-zones>
                    <div class="mb-2">@include('partials.map-search')</div>
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" data-zone-act="shop">{{ __('حدد موقع المحل') }}</button>
                        <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" data-zone-act="circle">{{ __('+ دائرة حول المحل') }}</button>
                        <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" data-zone-act="polygon">{{ __('+ رسم منطقة') }}</button>
                        <button type="button" class="btn btn-ghost text-sm" data-zone-act="fit">{{ __('عرض كل المناطق') }}</button>
                        <span class="text-xs text-slate-500" data-zone-hint></span>
                    </div>
                    <div class="isolate h-80 overflow-hidden rounded-xl border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-800" data-zone-map></div>
                    <div class="mt-3 space-y-2" data-zone-list></div>
                    <p class="mt-2 hidden text-sm text-slate-500" data-zone-empty>{{ __('لا مناطق: التوصيل لأي عنوان بالرسوم العامة.') }}</p>
                </section>

                {{-- الطلب المجدول: يُطبق على كل طريقة توقيتها «مجدول» أو «فوري أو مجدول» --}}
                @php $sch = \App\Services\MenuOrdering::schedule($branch); @endphp
                <section class="card">
                    <h2 class="text-lg font-bold">{{ __('الطلب المجدول') }}</h2>
                    <p class="mb-3 text-sm text-slate-500">{{ \App\Platform\PosControls::words(__('يختار الزبون موعدًا من النوافذ المتاحة، ويظهر الطلب للكاشير بموعده، ويصل المطبخ قبل الموعد بمدة التحضير. والطلب الفوري يتوقف خارج ساعات العمل ويُقترح على الزبون أقرب موعد.'), __('يختار الزبون موعدًا من النوافذ المتاحة، ويظهر الطلب للموظف بموعده، ويصل المطبخ قبل الموعد بمدة التحضير. والطلب الفوري يتوقف خارج ساعات العمل ويُقترح على الزبون أقرب موعد.')) }}</p>
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label class="label" for="sSlot">{{ __('طول النافذة') }}</label>
                            <select id="sSlot" name="ordering[schedule][slot]" class="input">
                                @foreach (\App\Services\MenuOrdering::SLOTS as $v)<option value="{{ $v }}" @selected((int) old('ordering.schedule.slot', $sch['slot']) === $v)>{{ __(':n دقيقة', ['n' => $v]) }}</option>@endforeach
                            </select>
                        </div>
                        <div>
                            <label class="label" for="sAhead">{{ __('أقصى مدة للطلب المسبق') }}</label>
                            {{-- عدد بوحدة: أيام أو أشهر أو سنة (TAS-3637)؛ 0 أيام = اليوم فقط --}}
                            <div class="flex gap-2">
                                <input id="sAhead" type="number" min="0" max="{{ \App\Services\MenuOrdering::AHEAD_UNITS[$sch['unit']] }}" name="ordering[schedule][ahead]" class="input w-20 shrink-0" dir="ltr" inputmode="numeric" value="{{ old('ordering.schedule.ahead', $sch['ahead']) }}">
                                <select id="sUnit" name="ordering[schedule][unit]" class="input min-w-0 flex-1" aria-label="{{ __('الوحدة') }}">
                                    @foreach (['day' => __('أيام'), 'month' => __('أشهر'), 'year' => __('سنة')] as $u => $t)<option value="{{ $u }}" data-max="{{ \App\Services\MenuOrdering::AHEAD_UNITS[$u] }}" @selected(old('ordering.schedule.unit', $sch['unit']) === $u)>{{ $t }}</option>@endforeach
                                </select>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">{{ __('يختار العميل التاريخ من التقويم حتى نهاية هذه المدة.') }}</p>
                        </div>
                        <div>
                            <label class="label" for="sLead">{{ __('مهلة التجهيز الدنيا (دقيقة)') }}</label>
                            <input id="sLead" type="number" min="0" max="1440" name="ordering[schedule][lead]" class="input" dir="ltr" inputmode="numeric" value="{{ old('ordering.schedule.lead', $sch['lead']) }}">
                        </div>
                        <div>
                            <label class="label" for="sCap">{{ __('سعة النافذة (طلبات)') }}</label>
                            <input id="sCap" type="number" min="0" max="500" name="ordering[schedule][capacity]" class="input" dir="ltr" inputmode="numeric" value="{{ old('ordering.schedule.capacity', $sch['capacity'] ?: '') }}" placeholder="{{ __('بلا حد') }}">
                        </div>
                    </div>

                    {{-- مواعيد محددة بإقفال لكل موعد (TAS-3639): الطلب بعد الإقفال يذهب إلى أقرب موعد متاح ولو في الغد --}}
                    @php
                        $smode = old('ordering.schedule.mode', $sch['mode']);
                        $stimes = array_values((array) old('ordering.schedule.times', $sch['times']));
                        $smethods = \App\Services\MenuOrdering::methods($branch);
                    @endphp
                    <div class="mt-4 border-t border-slate-200 pt-3 dark:border-slate-800" data-fixed-times>
                        <span class="label">{{ __('طريقة المواعيد') }}</span>
                        <div class="flex flex-wrap gap-x-5 gap-y-1 text-sm">
                            <label class="flex items-center gap-2"><input type="radio" name="ordering[schedule][mode]" value="slots" @checked($smode !== 'fixed')> {{ __('نوافذ متتالية بطول النافذة') }}</label>
                            <label class="flex items-center gap-2"><input type="radio" name="ordering[schedule][mode]" value="fixed" @checked($smode === 'fixed')> {{ __('مواعيد محددة، ولكل موعد وقت إقفال') }}</label>
                        </div>
                        <input type="hidden" name="ordering[schedule][times_sent]" value="1">
                        <div @class(['mt-3', 'hidden' => $smode !== 'fixed']) data-times-box>
                            <p class="mb-2 text-xs text-slate-500">{{ __('مثال: موعد «المغرب» 18:00 يُقفل 15:00؛ فمن يطلب بعد الثالثة يُعرض عليه أقرب موعد متاح، ولو كان غدًا. وبلا إقفال يُعرض الموعد حتى مهلة التجهيز الدنيا قبله.') }}</p>
                            @error('ordering.schedule.times*')<p class="mb-2 text-sm text-red-600">{{ $message }}</p>@enderror
                            <div class="space-y-3" data-times-list>
                                @foreach ($stimes as $i => $t)
                                    @include('settings.partials.menu-fixed-time', ['i' => $i, 't' => (array) $t, 'methods' => $smethods])
                                @endforeach
                            </div>
                            <template data-time-tpl>@include('settings.partials.menu-fixed-time', ['i' => '__I__', 't' => [], 'methods' => $smethods])</template>
                            <button type="button" class="btn btn-ghost mt-3 border border-slate-300 dark:border-slate-700" data-time-add>{{ __('+ إضافة موعد') }}</button>
                        </div>
                    </div>
                    <script>
                        (() => {
                            const box = document.querySelector('[data-fixed-times]'), list = box.querySelector('[data-times-list]'), tpl = box.querySelector('[data-time-tpl]');
                            let n = Date.now();
                            box.addEventListener('change', (e) => { if (e.target.name === 'ordering[schedule][mode]') box.querySelector('[data-times-box]').classList.toggle('hidden', e.target.value !== 'fixed'); });
                            box.querySelector('[data-time-add]').addEventListener('click', () => {
                                if (list.children.length >= {{ \App\Services\MenuOrdering::MAX_TIMES }}) return window.toast(@js(__('وصلت إلى أقصى عدد للمواعيد.')), 'warning');
                                list.insertAdjacentHTML('beforeend', tpl.innerHTML.replaceAll('__I__', 'n' + (n++)));
                                list.lastElementChild.querySelector('input[type=time]').focus();
                            });
                            list.addEventListener('click', (e) => { const b = e.target.closest('[data-time-del]'); if (b) b.closest('[data-time-row]').remove(); });
                        })();
                    </script>
                    <label class="mt-3 flex items-center gap-2 text-sm"><input type="hidden" name="ordering[schedule][hours]" value="0"><input type="checkbox" name="ordering[schedule][hours]" value="1" @checked(old('ordering.schedule.hours', $sch['hours']))> {{ __('المواعيد داخل ساعات عمل الفرع فقط') }} <a href="{{ route('menu-settings.layout', ['branch' => $branch->id]) }}" class="text-xs underline">{{ __('ساعات الطلب') }}</a></label>
                    {{-- تعديل الطلب المجدول (TAS-3403): المطعم يقترح دائمًا، والعميل يطلب تعديلًا إن سُمح له وقبل المهلة --}}
                    @php $chg = \App\Services\MenuOrderChanges::settings($branch); @endphp
                    <div class="mt-4 border-t border-slate-200 pt-3 dark:border-slate-800" data-changes>
                        <label class="flex items-center gap-2 text-sm font-semibold"><input type="hidden" name="ordering[changes][customer]" value="0"><input type="checkbox" name="ordering[changes][customer]" value="1" @checked(old('ordering.changes.customer', $chg['customer']))> {{ __('يطلب العميل تعديل طلبه المجدول من إيصاله') }}</label>
                        <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                            <label for="sChgUntil">{{ __('حتى') }}</label>
                            <input id="sChgUntil" type="number" min="0" max="1440" name="ordering[changes][until]" class="input !w-24" dir="ltr" inputmode="numeric" value="{{ old('ordering.changes.until', $chg['until']) }}">
                            <span>{{ __('دقيقة قبل الموعد، ويصل الطلب إليك لتقبله أو ترفضه.') }}</span>
                        </div>
                        {{-- اقتراح التعديل من «الطاولات» في نقطة البيع: لا يُذكر لمن لا يبيع منها (TAS-3922) --}}
                        @if (\App\Platform\PosControls::sellsPos(auth()->user()->establishment))<p class="mt-1 text-xs text-slate-500">{{ __('ولك دائمًا أن تقترح تعديلًا من «الطاولات» في نقطة البيع، فيقبله العميل أو يرفضه، والرفض يلغي الطلب ويرد المبلغ.') }}</p>@endif
                    </div>
                </section>
                @endunless

                @if ($errors->any())<p class="text-sm text-red-600">{{ $errors->first() }}</p>@endif
                <p class="text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('طلبات المنيو تنتظر تأكيد الكاشير لأنها غير مدفوعة.'), __('طلبات المنيو تنتظر تأكيد الموظف لأنها غير مدفوعة.')) }}</p>
                {{-- شريط الحفظ: سطر واحد بعرض الجوال، فوق مسافة الجهاز الآمنة، ولا يغطي الحقول (BUG-3296) --}}
                <div class="sticky bottom-0 z-10 -mx-1 border-t border-slate-200 bg-slate-50 px-1 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] dark:border-slate-800 dark:bg-slate-950">
                    <button class="btn btn-primary max-sm:w-full">{{ __('حفظ طرق الطلب') }}</button>
                </div>
            </form>

            <aside class="space-y-4">
                {{-- رابط القائمة: امتداد يختاره التاجر (TAS-3044)، ونسخه ورمزه، والنطاق الخاص --}}
                @php
                    $url = $branch->menuUrl();
                    $base = \Illuminate\Support\Str::beforeLast($url, '/'.$branch->menuKey()).'/';
                    $suggest = $branch->menu_slug ? null : \App\Services\MenuSlug::suggest($branch);
                    [$dText, $dTone] = $menuDomain?->state() ?? [__('غير مربوط'), null];
                @endphp
                <section class="card space-y-3" data-menu-link>
                    <h2 class="font-bold">{{ __('رابط منيو «:b»', ['b' => $branch->name]) }}</h2>
                    <div class="flex items-center gap-2">
                        <label class="sr-only" for="mUrl">{{ __('رابط المنيو') }}</label>
                        <input id="mUrl" class="input min-w-0 flex-1 !py-1.5 text-sm" dir="ltr" readonly value="{{ $url }}" onfocus="this.select()">
                        <button type="button" class="btn btn-ghost shrink-0 !py-1.5" onclick="navigator.clipboard.writeText(document.getElementById('mUrl').value).then(() => toast(@js(__('نُسخ الرابط')), 'success'))">{{ __('نسخ') }}</button>
                    </div>
                    <div class="flex items-center gap-3">
                        <img src="{{ \App\Support\Barcode::qrBranded($url, 160, $branch->establishment) }}" alt="{{ __('رمز QR للمنيو') }}" class="size-20 shrink-0 rounded-lg border border-slate-200 bg-white p-1 dark:border-slate-700" data-menu-qr>
                        <div class="flex min-w-0 flex-col items-start gap-2">
                            <a href="{{ $url }}" target="_blank" rel="noopener" class="btn btn-ghost !py-1.5">{{ __('فتح المنيو') }}</a>
                            <a href="{{ route('restaurant.tables.qr', ['branch' => $branch->id, 'menu' => 1]) }}" target="_blank" class="btn btn-ghost !py-1.5">{{ __('طباعة رمز QR') }}</a>
                        </div>
                    </div>

                    {{-- شعار المتجر في وسط رموز QR (TAS-3806): لكل الرموز التي يراها العملاء --}}
                    @php $ql = \App\Support\QrLogo::settings($branch->establishment); @endphp
                    <form method="POST" action="{{ route('menu-settings.qr-logo') }}" enctype="multipart/form-data" class="space-y-2 border-t border-slate-100 pt-3 dark:border-slate-800" data-qr-logo-form>
                        @csrf @method('PUT')
                        <label class="flex items-center gap-2 text-sm font-semibold"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1" @checked($ql['on'])> {{ __('شعار المتجر في وسط رموز QR') }}</label>
                        <p class="text-xs text-slate-500">{{ __('يظهر في رمز المنيو والطاولات، ورمز الانضمام لبطاقة الولاء، والرمز الترويجي في الإيصال، ورمز المتجر. ويبقى الرمز مقروءًا لأنه بتصحيح خطأ عالٍ.') }}</p>
                        <div class="flex flex-wrap gap-2">@foreach (\App\Support\QrLogo::SHAPES as $k => $l)<label class="chip cursor-pointer"><input type="radio" name="shape" value="{{ $k }}" class="sr-only" required @checked($ql['shape'] === $k)> {{ __($l) }}</label>@endforeach</div>
                        <label class="label" for="qrLogoFile">{{ __('شعار خاص بالرمز (اختياري)') }}</label>
                        <input id="qrLogoFile" type="file" name="image" accept="image/png,image/jpeg,image/webp" class="input" data-crop="512x512" data-crop-shape="{{ $ql['shape'] === 'circle' ? 'circle' : 'rounded' }}" data-crop-clear data-crop-contain data-crop-title="{{ __('قص شعار الرمز') }}">
                        <p class="text-xs text-slate-500">{{ $ql['image'] ? __('يُستعمل الشعار المقصوص الذي رفعته.') : __('بلا شعار خاص يُستعمل شعار المنشأة. قصّه هنا ليظهر واضحًا بلا فراغ.') }}</p>
                        @if ($ql['image'])<label class="flex items-center gap-2 text-xs"><input type="checkbox" name="remove_image" value="1"> {{ __('حذف الشعار الخاص والعودة إلى شعار المنشأة') }}</label>@endif
                        @error('image')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                        <button class="btn btn-primary !py-1.5">{{ __('حفظ شعار الرمز') }}</button>
                    </form>

                    <form method="POST" action="{{ route('menu-settings.link', $branch) }}" class="space-y-2 border-t border-slate-100 pt-3 dark:border-slate-800" data-menu-slug-form>
                        @csrf @method('PUT')
                        <label class="label" for="mSlug">{{ __('امتداد الرابط') }}</label>
                        <div @class(['flex min-w-0 items-stretch overflow-hidden rounded-lg border focus-within:border-slate-900 dark:focus-within:border-white', 'border-red-500' => $errors->has('menu_slug'), 'border-slate-300 dark:border-slate-700' => ! $errors->has('menu_slug')]) dir="ltr">
                            <span class="flex shrink items-center truncate bg-slate-50 px-2 text-xs text-slate-500 dark:bg-slate-800/60" title="{{ $base }}">{{ preg_replace('~^https?://~', '', $base) }}</span>
                            <input id="mSlug" name="menu_slug" class="min-w-0 flex-1 bg-transparent px-2 py-1.5 text-sm outline-none" maxlength="{{ \App\Services\MenuSlug::MAX }}" autocomplete="off" spellcheck="false"
                                value="{{ old('menu_slug', $branch->menu_slug) }}" placeholder="{{ $suggest ?? 'cookieme' }}" pattern="[a-zA-Z0-9][a-zA-Z0-9 _\-]*" data-base="{{ $base }}" data-saved="{{ $branch->menu_slug }}">
                        </div>
                        @error('menu_slug')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                        <p class="text-xs text-slate-500">{{ __('أحرف إنجليزية صغيرة وأرقام وشرطة، من :min إلى :max حرفًا. الرابط القديم ورمز QR المطبوع يحوّلان إلى الجديد تلقائيًا.', ['min' => \App\Services\MenuSlug::MIN, 'max' => \App\Services\MenuSlug::MAX]) }}</p>
                        <p class="hidden truncate text-xs font-medium" data-slug-preview></p>
                        <div class="flex flex-wrap items-center gap-2">
                            <button class="btn btn-primary !py-1.5">{{ __('حفظ الامتداد') }}</button>
                            @if ($suggest)<button type="button" class="btn btn-ghost !py-1.5" onclick="const i = document.getElementById('mSlug'); i.value = @js($suggest); i.dispatchEvent(new Event('input'))" data-slug-suggest>{{ __('اقتراح: :s', ['s' => $suggest]) }}</button>@endif
                            @if ($branch->menu_slug)<button class="btn btn-ghost !py-1.5 text-slate-500" name="menu_slug" value="" onclick="return confirm(@js(__('إزالة الامتداد؟ يعود الرابط بالرمز، ويتوقف رابط الامتداد.')))">{{ __('إزالة الامتداد') }}</button>@endif
                        </div>
                    </form>

                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3 dark:border-slate-800" data-menu-domain>
                        <div class="min-w-0">
                            <div class="text-sm font-semibold">{{ __('نطاق خاص للمنيو') }}</div>
                            <div class="truncate text-xs text-slate-500" dir="ltr" style="text-align:start">{{ $menuDomain?->domain ?? 'menu.yourbrand.sa' }}</div>
                        </div>
                        <div class="flex items-center gap-2">
                            <span @class(['badge', 'badge-'.$dTone => $dTone])>{{ $dText }}</span>
                            <a href="{{ route('domains.index') }}#domain-menu" class="btn btn-ghost !py-1.5">{{ $menuDomain ? __('إدارة النطاق') : __('ربط نطاق') }}</a>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('restaurant.tables.menu-qr.renew', ['branch' => $branch->id]) }}" onsubmit="return confirm(@js($branch->menu_slug ? __('تجديد رمز القائمة؟ يتوقف رابط الرمز القديم ورمز QR المطبوع به، ويبقى رابط الامتداد يعمل.') : __('تجديد رابط القائمة؟ يتوقف الرابط المنشور والرمز المطبوع الحاليان.')))">@csrf<button class="text-xs text-slate-500 underline-offset-4 hover:underline">{{ $branch->menu_slug ? __('تجديد الرمز') : __('تجديد الرابط') }}</button></form>
                </section>
                {{-- طلبات اليوم من المنيو --}}
                <section class="card">
                    <h2 class="mb-2 font-bold">{{ __('طلبات المنيو اليوم') }}</h2>
                    <dl class="grid grid-cols-2 gap-2 text-sm">
                        @foreach (\App\Services\MenuOrdering::methods($branch) as $m => $label)
                            <div class="rounded-lg bg-slate-50 px-3 py-2 dark:bg-slate-800/60"><dt class="text-xs text-slate-500">{{ __($label) }}</dt><dd class="text-lg font-bold tabular-nums">{{ $today[$m] ?? 0 }}</dd></div>
                        @endforeach
                    </dl>
                </section>
                <section class="card space-y-2 text-sm">
                    <h2 class="font-bold">{{ __('روابط مرتبطة') }}</h2>
                    <a href="{{ route('menu-settings.layout', ['branch' => $branch->id]) }}" class="block hover:underline">{{ __('أقسام المنيو ومنتجاته وساعات الطلب') }}</a>
                    @unless ($retail)
                    <a href="{{ route('restaurant.tables.index', ['branch' => $branch->id]) }}" class="block hover:underline">{{ __('الطاولات ورموزها ووقت الدفع') }}</a>
                    <a href="{{ route('restaurant.stations.index') }}" class="block hover:underline">{{ __('أقسام المطبخ') }}</a>
                    @endunless
                    <a href="{{ route('domains.index') }}#domain-menu" class="block hover:underline">{{ __('نطاق خاص للمنيو') }}</a>
                    <a href="{{ route('menu-settings.design') }}" class="block hover:underline">{{ __('تصميم المنيو: القالب والغلاف والألوان والخطوط') }}</a>
                    <a href="{{ route('appearance.index') }}" class="block hover:underline">{{ __('ألوان المنيو وشكله') }}</a>
                </section>
            </aside>
        </div>
        <script>
            // طرق الدفع (TAS-3393): الأسهم ترتب الوسائل الإلكترونية (والدفع عند الاستلام آخرًا)، والافتراضية لا تكون وسيلة غير مفعّلة
            document.querySelectorAll('#menuForm [data-pay-rows]').forEach(box => {
                const sync = () => box.querySelectorAll('[data-pay-row]').forEach(r => {
                    const on = r.querySelector('[data-pay-on]'), d = r.querySelector('[data-pay-default]');
                    if (!on.checked && d.checked) d.checked = false;
                    d.disabled = on.disabled || !on.checked;
                    r.classList.toggle('opacity-60', !on.checked);
                });
                box.addEventListener('click', e => {
                    const b = e.target.closest('[data-pay-move]'); if (!b) return;
                    const row = b.closest('[data-pay-row]'), up = b.dataset.payMove === '-1';
                    const sib = up ? row.previousElementSibling : row.nextElementSibling;
                    if (!sib?.matches('[data-pay-row]') || sib.dataset.payRow === 'venue') return;
                    up ? sib.before(row) : sib.after(row);
                    b.focus();
                });
                box.addEventListener('change', sync);
                sync();
            });
        </script>
        <script>
            // معاينة رابط الامتداد أثناء الكتابة بالصيغة التي يحفظها الخادم
            (() => {
                const i = document.getElementById('mSlug'), out = document.querySelector('[data-slug-preview]');
                if (!i || !out) return;
                const show = () => {
                    const v = i.value.trim().toLowerCase().replace(/[\s_]+/g, '-').replace(/-+/g, '-').replace(/^-|-$/g, '');
                    out.textContent = v ? @js(__('الرابط الجديد:')) + ' ' + i.dataset.base + v : '';
                    out.classList.toggle('hidden', !v || v === i.dataset.saved);
                };
                i.addEventListener('input', show);
                show();
            })();
        </script>
        <script>
            // أقصى مدة للطلب المسبق: حد العدد يتبع الوحدة (366 يومًا، 12 شهرًا، سنة)
            ((n, u) => { if (!n || !u) return; const sync = () => { const o = u.selectedOptions[0]; n.max = o.dataset.max; n.min = u.value === 'day' ? 0 : 1; if (+n.value > +n.max) n.value = n.max; if (+n.value < +n.min) n.value = n.min; }; u.addEventListener('change', sync); sync(); })(document.getElementById('sAhead'), document.getElementById('sUnit'));
        </script>
        <script>
            // نقطة الاستلام: حقولها تظهر وهي مفعّلة
            (t => { const f = document.querySelector('#menuForm [data-point-fields]'); if (!t || !f) return; const sync = () => f.classList.toggle('hidden', !t.checked); t.addEventListener('change', sync); sync(); })(document.querySelector('#menuForm [data-point-toggle]'));
            // بطاقات نقاط الاستلام (TAS-3234): إضافة من القالب (تفتح البطاقة وخريطتها)، وحذف، وعنوان البطاقة يتبع الاسم
            (box => {
                if (!box) return;
                const list = box.querySelector('[data-points]'), tpl = box.querySelector('[data-point-tpl]'), add = box.querySelector('[data-point-add]'), max = +box.dataset.max;
                const count = () => {
                    const n = list.querySelectorAll('[data-point]').length, c = box.querySelector('[data-points-count]');
                    c.textContent = c.dataset.label.replace(':n', n).replace(':max', max); add.disabled = n >= max;
                    box.querySelector('[data-points-empty]').classList.toggle('hidden', n > 0);
                };
                const wire = (card) => {
                    const name = card.querySelector('[data-pt-name]'), title = card.querySelector('[data-pt-title]');
                    name.addEventListener('input', () => { title.textContent = name.value.trim() || title.dataset.empty; });
                    card.querySelector('[data-pt-addr]').addEventListener('input', (e) => { card.querySelector('[data-pt-sub]').textContent = e.target.value; });
                    card.querySelector('[data-pt-on]').addEventListener('change', (e) => card.querySelector('[data-pt-off]').classList.toggle('hidden', e.target.checked));
                    card.querySelector('[data-pt-file]').addEventListener('change', (e) => { const f = e.target.files?.[0], img = card.querySelector('[data-pt-photo]'); if (f) { img.src = URL.createObjectURL(f); img.classList.remove('hidden'); } });
                    card.querySelector('[data-pt-remove]').addEventListener('click', () => { if (confirm(__('حذف نقطة الاستلام «:n»؟').replace(':n', name.value.trim() || title.dataset.empty))) { card.remove(); count(); } });
                };
                list.querySelectorAll('[data-point]').forEach(wire);
                add.addEventListener('click', () => {
                    const i = 'n' + Date.now().toString(36);
                    list.insertAdjacentHTML('beforeend', tpl.innerHTML.replaceAll('__i__', i));
                    const card = list.lastElementChild; Object.assign(card.querySelector('[data-pt-name]'), {required: true, disabled: false}); // حقل القالب معطّل حتى يُنسخ wire(card); count();
                    window.placePickers?.(card); card.scrollIntoView({ behavior: 'smooth', block: 'start' }); card.querySelector('[data-pt-name]').focus({ preventScroll: true });
                });
                count();
            })(document.querySelector('#menuForm [data-point-fields]'));
            // شروط الطريقة تظهر فقط وهي مفعّلة
            document.querySelectorAll('#menuForm [data-method]').forEach(f => {
                const t = f.querySelector('[data-toggle]'), c = f.querySelector('[data-conds]');
                if (!c) return; // منيو التجزئة: تفعيل فقط
                const sync = () => c.classList.toggle('hidden', !t.checked);
                t.addEventListener('change', sync); sync();
            });
            // قسم مكان الاستلام يظهر مع الاستلام أو من السيارة، ومناطق التوصيل مع التوصيل
            (() => {
                const on = (m) => document.querySelector(`#menuForm [data-method="${m}"] [data-toggle]`)?.checked;
                const sync = () => document.querySelectorAll('#menuForm [data-for-methods]').forEach(s => { s.hidden = !s.dataset.forMethods.split(' ').some(on); });
                document.getElementById('menuForm').addEventListener('change', (e) => e.target.matches('[data-toggle]') && sync());
                sync();
            })();
        </script>
    @endif
</x-layouts.app>
