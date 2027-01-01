{{-- نموذج الدفع الواحد (TAS-3015) لصفحة دفع الطلب وLFEEN Pay ورابط فاتورة نقطة البيع:
     كل الطرق في نموذج واحد وزر «تأكيد ودفع الآن». «بطاقة بنكية» واحدة بشعارات مدى وفيزا وماستركارد، تُعرف علامتها من أول أرقامها في المتصفح،
     ولا يُطلب الـ checkout من البوابة إلا بعد التأكيد (cardUrl) بـ Entity العلامة، ثم تُرسل البطاقة من المتصفح إلى البوابة مباشرة (لا تمر بخادمنا) ثم 3DS.
     تابي وتمارا وApple Pay تُرسل إلى startUrl كما كانت. المتغيرات: tree (بعد StorePayments::unifyCards) وstartUrl وcardUrl وamount وcur وsimulator وlive.
     hosted (من unifyCards عند مرور البطاقات عبر بوابة دفع لفين، TAS-2851): لا حقول بطاقة هنا، والدافع يُحوَّل إلى صفحة لفين الآمنة ثم «جارٍ التأكيد».
     embedded=true: داخل نموذج قائم (دفع الاشتراك والإضافات) بزره، فيُرسل cardUrl حقول النموذج كلها مع العلامة --}}
@php
    $f ??= fn ($v) => number_format((float) $v, 2);
    $installments = \App\Payments\Bnpl::INSTALMENTS;
    $first = true;
    $embedded ??= false;
    $off ??= []; // طرق معطّلة لهذا العميل وسببها (فحص الأهلية، TAS-3070)
    $hosted = collect($tree)->flatMap(fn ($g) => $g['children'])->contains(fn ($c) => ! empty($c['bank']) && ! empty($c['hosted']));
    $uid = 'cc'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(5));
    $cfg = [
        'card' => $cardUrl, 'bins' => \App\Payments\HyperPay::madaBins(),
        // Apple Pay في الصفحة نفسها (BUG-3266): اسم التاجر في نافذة Apple Pay، ولغة الأداة
        'label' => isset($store) && $store instanceof \App\Models\OnlineStore ? $store->title() : config('app.name'), 'locale' => app()->getLocale(),
        't' => [
            'number' => __('أدخل رقم بطاقة صحيحًا.'), 'unsupported' => __('نقبل بطاقات مدى وفيزا وماستركارد فقط.'),
            'noMada' => __('بطاقات مدى غير متاحة هنا. استخدم بطاقة فيزا أو ماستركارد.'), 'noCard' => __('بطاقات فيزا وماستركارد غير متاحة هنا. استخدم بطاقة مدى.'),
            'expiry' => __('أدخل تاريخ انتهاء صحيحًا (شهر/سنة).'), 'expired' => __('انتهت صلاحية هذه البطاقة.'), 'cvv' => __('أدخل رمز التحقق (3 أرقام خلف البطاقة).'),
            'holder' => __('اكتب الاسم كما هو على البطاقة بالأحرف الإنجليزية.'), 'busy' => __('جارٍ الدفع…'), 'failed' => __('تعذّر بدء الدفع الآن. جرّب طريقة أخرى أو حاول بعد قليل.'),
            'pick' => __('اختر طريقة الدفع.'), 'apLoading' => __('جارٍ تجهيز Apple Pay…'), 'apTap' => __('اضغط زر Apple Pay لإتمام الدفع.'),
        ],
    ];
@endphp
@unless ($embedded)<form method="POST" action="{{ $startUrl }}" novalidate>@csrf @endunless
<div class="space-y-4" data-pay-options data-cfg="{{ json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}">
    <input type="hidden" name="method" value=""><input type="hidden" name="brand" value="">
    @foreach ($tree as $group)
        <fieldset data-pay-group="{{ $group['key'] }}">
            <legend class="mb-2 text-xs font-semibold text-slate-500">{{ $group['key'] === 'bank_card' ? __('ادفع الآن') : $group['label'] }}</legend>
            <div class="grid gap-2">
                @foreach ($group['children'] as $c)
                    @php
                        $value = ! empty($c['bank']) ? 'bank' : ($c['brand'] ?? $c['method']);
                        $n = $installments[$c['method']] ?? null;
                        $why = $off[$c['method']] ?? null;
                    @endphp
                    <div @if (($c['brand'] ?? null) === 'applepay' && empty($c['hosted'])) data-needs-applepay @endif class="pay-opt rounded-xl border border-slate-300 @if ($why) opacity-60 @endif has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white" data-pay="{{ $value }}">
                        <label class="flex items-center gap-3 p-3 text-sm {{ $why ? 'cursor-not-allowed' : 'cursor-pointer' }}">
                            <input type="radio" name="pick" value="{{ $value }}" data-method="{{ $c['method'] }}" data-brand="{{ $c['brand'] ?? '' }}" @if (! empty($c['hosted'])) data-hosted="1" @endif data-can-save="{{ ! empty($c['bank']) ? 1 : 0 }}" @if (! empty($c['bank'])) data-brands="{{ implode(' ', $c['brands']) }}" @endif class="size-4 shrink-0 accent-slate-900 dark:accent-white" @checked($first && ! $why) @disabled($why)>
                            @if (\App\Payments\Bnpl::is($c['method']))
                                <span class="min-w-0 flex-1"><b>{{ $c['method'] === 'tabby' || ! $n ? __('ادفع لاحقًا مع :provider', ['provider' => $c['label']]) : $c['label'].' — '.__('قسّمها على :n دفعات', ['n' => $n]) }}</b><span class="block text-xs text-slate-500">{{ __('بلا فوائد ولا رسوم إضافية.') }}@if ($amount > 0 && $n) <span class="whitespace-nowrap">{{ __('كل دفعة') }} <bdi class="tabular-nums">{{ $f($amount / $n) }}</bdi> {{ $cur }}</span>@endif</span></span>
                                @include('store.pay-icons', ['only' => [$c['method']]])
                            @elseif (! empty($c['bank']))
                                <b class="min-w-0 flex-1">{{ $c['label'] }}</b>
                                {{-- شعارات الشبكات فوق للبوابة المستضافة فقط؛ في الحقول تظهر داخل رقم البطاقة حين يبدأ إدخاله (طلب حسن 06/12) --}}
                                @if (! empty($c['hosted']))
                                    <span class="flex shrink-0 items-center gap-1.5" dir="ltr">@include('store.pay-icons', ['only' => array_merge(in_array('mada', $c['brands'], true) ? ['mada'] : [], in_array('card', $c['brands'], true) ? ['visa', 'mastercard'] : [])])</span>
                                @endif
                            @else
                                <b class="min-w-0 flex-1">{{ $c['label'] }}</b>
                                @include('store.pay-icons', ['only' => ['applepay']])
                            @endif
                        </label>
                        @if ($why)<p class="border-t border-slate-200 p-3 text-xs text-slate-600 dark:border-slate-800 dark:text-slate-300" data-off-note>{{ $why }}</p>@endif
                        @if (($c['brand'] ?? null) === 'applepay' && empty($c['hosted']) && ! $embedded && ! $why)
                            {{-- زر Apple Pay يظهر هنا عند اختياره (BUG-3266)، بلا صفحة ثانية --}}
                            <div class="border-t border-slate-200 p-3 dark:border-slate-800" data-applepay hidden>
                                <p class="text-center text-xs text-slate-500" data-applepay-status></p>
                                <div data-applepay-mount></div>
                            </div>
                        @endif
                        @if (! empty($c['bank']) && ! empty($c['hosted']))
                            <p class="border-t border-slate-200 p-3 text-xs text-slate-600 dark:border-slate-800 dark:text-slate-300" data-hosted-note>{{ __('تُدخل بيانات البطاقة في صفحة بوابة دفع لفين الآمنة بعد التأكيد، ثم تعود إلى هنا.') }}@if (\App\Payments\LfeenPayments\Settings::mode() === 'mock') {{ __('وضع المحاكاة: لا يُخصم أي مبلغ.') }}@endif</p>
                        @elseif (! empty($c['bank']))
                            {{-- حقول البطاقة بلا name: لا تُرسل مع النموذج إلى خادمنا أبدًا --}}
                            <div class="grid grid-cols-2 gap-3 border-t border-slate-200 p-3 dark:border-slate-800" data-card-fields @unless ($first) hidden @endunless>
                                <label class="col-span-2 block text-xs">
                                    <span class="mb-1 block text-slate-500">{{ __('رقم البطاقة') }}</span>
                                    <span class="relative block" dir="ltr">
                                        <input class="input w-full pr-16 text-left font-mono tabular-nums placeholder:text-left" dir="ltr" inputmode="numeric" autocomplete="cc-number" placeholder="0000 0000 0000 0000" maxlength="23" data-cc="number" aria-describedby="{{ $uid }}-number">
                                        {{-- شعار الشبكة من أول رقم: 4 فيزا، و5 أو 2 ماستركارد، ومدى من أول 6 أرقام --}}
                                        <span class="pointer-events-none absolute inset-y-0 right-2 flex items-center">
                                            @foreach (array_merge(in_array('mada', $c['brands'], true) ? ['mada'] : [], in_array('card', $c['brands'], true) ? ['visa', 'mastercard'] : []) as $net)
                                                <span data-net="{{ $net }}" hidden>@include('store.pay-icons', ['only' => [$net]])</span>
                                            @endforeach
                                        </span>
                                    </span>
                                    <span id="{{ $uid }}-number" class="mt-1 block text-rose-600 dark:text-rose-400" data-err="number" hidden></span>
                                </label>
                                <label class="block text-xs">
                                    <span class="mb-1 block text-slate-500">{{ __('تاريخ الانتهاء') }}</span>
                                    <input class="input w-full font-mono tabular-nums" dir="ltr" inputmode="numeric" autocomplete="cc-exp" placeholder="MM/YY" maxlength="5" data-cc="expiry" aria-describedby="{{ $uid }}-expiry">
                                    <span id="{{ $uid }}-expiry" class="mt-1 block text-rose-600 dark:text-rose-400" data-err="expiry" hidden></span>
                                </label>
                                <label class="block text-xs">
                                    <span class="mb-1 block text-slate-500">{{ __('رمز التحقق (CVV)') }}</span>
                                    <input class="input w-full font-mono tabular-nums" dir="ltr" inputmode="numeric" autocomplete="cc-csc" placeholder="123" maxlength="4" data-cc="cvv" type="password" aria-describedby="{{ $uid }}-cvv">
                                    <span id="{{ $uid }}-cvv" class="mt-1 block text-rose-600 dark:text-rose-400" data-err="cvv" hidden></span>
                                </label>
                                <label class="col-span-2 block text-xs">
                                    <span class="mb-1 block text-slate-500">{{ __('الاسم على البطاقة') }}</span>
                                    <input class="input w-full uppercase" dir="ltr" autocomplete="cc-name" placeholder="NAME SURNAME" maxlength="60" data-cc="holder" aria-describedby="{{ $uid }}-holder">
                                    <span id="{{ $uid }}-holder" class="mt-1 block text-rose-600 dark:text-rose-400" data-err="holder" hidden></span>
                                </label>
                                @if ($simulator)
                                    <p class="col-span-2 rounded-lg border border-dashed border-slate-300 p-2 text-xs text-slate-600 dark:border-slate-700 dark:text-slate-300" data-simulator>{{ __('وضع المحاكاة: لا يُخصم أي مبلغ.') }} <bdi dir="ltr" class="whitespace-nowrap font-mono">4464 0400 0000 0007</bdi> {{ __('مدى') }} · <bdi dir="ltr" class="whitespace-nowrap font-mono">4111 1111 1111 1111</bdi> {{ __('فيزا') }} · <bdi dir="ltr" class="whitespace-nowrap font-mono">4000 0000 0000 0002</bdi> {{ __('تُرفض') }}.</p>
                                @elseif (! $live)
                                    <p class="col-span-2 rounded-lg border border-dashed border-slate-300 p-2 text-xs text-slate-600 dark:border-slate-700 dark:text-slate-300">{{ __('بيئة اختبار: استخدم بطاقات الاختبار، ولا يُخصم أي مبلغ.') }}</p>
                                @endif
                            </div>
                        @endif
                    </div>
                    @php $first = $first && $why; @endphp
                @endforeach
            </div>
        </fieldset>
    @endforeach
    <p class="hidden rounded-xl bg-rose-50 p-3 text-center text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300" role="alert" data-form-error></p>
    @unless ($embedded)<button class="btn btn-primary w-full" data-pay-now>{{ __('تأكيد ودفع الآن') }} · <bdi class="tabular-nums">{{ $f($amount) }}</bdi> {{ $cur }}</button>@endunless
    <p class="flex items-start gap-1.5 text-xs text-slate-500" data-card-note><svg class="mt-0.5 size-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/></svg>{{ $hosted ? ($embedded ? __('يتم الدفع في صفحة بوابة دفع لفين الآمنة، ولا تُحفظ بيانات البطاقة لدينا. قد يطلب بنكك رمز تحقق.') : __('يتم الدفع في صفحة بوابة دفع لفين الآمنة، ولا تصل بيانات البطاقة إلى المتجر ولا تُحفظ. قد يطلب بنكك رمز تحقق.')) : __('تُرسل بيانات البطاقة مشفرة إلى بوابة الدفع مباشرة، ولا تصل إلى المتجر ولا تُحفظ. قد يطلب بنكك رمز تحقق.') }}</p>
    <noscript><p class="text-sm text-rose-600">{{ __('فعّل JavaScript في المتصفح لإتمام الدفع.') }}</p></noscript>
</div>
@unless ($embedded)</form>@endunless
@vite(['resources/js/card-pay.js'])
