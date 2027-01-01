@php
    $ai = $req->setup_method === 'ai';
    // بوابة لفين الطبي (BUG-4572): المنشأة الطبية تعمل من مقرها بالتجزئة، و«مجمع طبي» مختار مسبقًا، فلا يُسأل عن القناة والفئة
    $med = \App\Support\Brand::onMed();
    $mode = old('business_mode', $suggestion['mode'] ?? $req->business_mode ?? ($med ? 'retail' : null));
    $kind = old('business_kind', $suggestion['kind'] ?? ($med ? 'medical_center' : null));
    $sells = old('sells_at', $suggestion['sells'] ?? (($suggestion['site'] ?? null) === 'cloud' ? 'online' : 'shop'));
    // «أين تبيع؟» باختيار متعدد (TAS-3921)، والمقترح من المساعد أو من مكان البيع القديم
    $chosen = $med ? ['shop'] : (array) old('channels', \App\Platform\ServicePricing::channelsFromSells($sells, $mode));
@endphp
<x-signup-shell step="setup" :req="$req" :heading="$med ? __('إعداد المنشأة') : __('إعداد المتجر')" :subheading="$med ? __('اختر نوع منشأتك الطبية، ثم أكمل لتجهيز العيادات والاستقبال والمختبر.') : ($ai ? __('صف نشاطك ونقترح الإعداد المناسب، ثم راجعه وأكمل.') : __('اختر نوع نشاطك وطريقة عملك، ثم أكمل لتجهيز متجرك.'))">
    <form method="POST" action="{{ route('signup.complete') }}" class="grid gap-x-4 gap-y-6 sm:grid-cols-2" novalidate data-signup-setup>
        @csrf
        @if ($errors->any())
            <div class="rounded-xl border border-red-300 bg-red-50 p-3 text-sm text-red-700 sm:col-span-2 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300" role="alert">{{ $errors->first() }}</div>
        @endif

        @if ($ai && ! $med)
            {{-- الإعداد بالذكاء الاصطناعي: الوصف يقترح الفئة والنشاط ونوع الفرع، والمالك يراجع قبل الإكمال --}}
            <div class="rounded-2xl border border-slate-200 p-4 sm:col-span-2 dark:border-slate-700" data-ai-box>
                <label class="label" for="description">{{ __('صف نشاطك بجملة أو جملتين') }}</label>
                <textarea id="description" name="description" rows="3" maxlength="500" class="input" placeholder="{{ __('مثال: محل خياطة ثياب رجالية في الرياض، وأبيع أقمشة أيضًا') }}">{{ old('description', $req->description) }}</textarea>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <button type="button" class="btn btn-primary" data-ai-suggest data-url="{{ route('signup.suggest') }}">{{ __('اقترح الإعداد') }}</button>
                    <p class="text-sm text-slate-500" data-ai-status aria-live="polite"></p>
                </div>
                <div class="mt-4 border-t border-slate-200 pt-4 empty:hidden dark:border-slate-700" data-ai-result aria-live="polite">@if ($suggestion)@include('platform.signup.advice', ['s' => $suggestion])@endif</div>
            </div>
        @endif

        {{-- «أين تبيع؟» أول سؤال (TAS-3921، القرار أ في TAS-3919): قناة أو أكثر، ومنها الفروع والقائمة ولوحة التحكم والخدمات --}}
        <fieldset class="sm:col-span-2" data-channels @if ($med) hidden @endif>
            <legend class="label">{{ __('أين تبيع؟') }}</legend>
            <p class="-mt-1 mb-2 text-xs text-slate-500">{{ __('اختر كل ما ينطبق عليك، ونجهّز لك النظام بحسبه. تُضاف قناة أخرى لاحقًا من الفروع.') }}</p>
            <div class="grid gap-2 sm:grid-cols-3">
                @foreach ([
                    'shop' => ['محل (نقطة بيع)', 'محل أو معرض أو مطعم يزوره العملاء، تبيع فيه من الكاشير.', 'M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6'],
                    'store' => ['متجر إلكتروني', 'متجر برابطك الخاص، بالشحن والتوصيل والدفع الإلكتروني.', 'M3 9l1.5-5h15L21 9M3 9h18M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0M5 12v8h14v-8M10 20v-5h4v5'],
                    'menu' => ['منيو إلكتروني', 'منيو برابط ورمز QR يطلب منه زبائنك: محليًا أو استلامًا أو توصيلًا.', 'M4 5h16M4 12h16M4 19h10'],
                ] as $value => [$name, $desc, $icon])
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white">
                        <input type="checkbox" name="channels[]" value="{{ $value }}" class="mt-1" @checked(in_array($value, $chosen, true))>
                        <svg class="mt-0.5 size-6 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                        <span class="min-w-0"><span class="block font-bold">{{ __($name) }}</span><span class="mt-0.5 block text-xs text-slate-500">{{ __($desc) }}</span></span>
                    </label>
                @endforeach
            </div>
            @error('site_type')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            @error('channels')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </fieldset>

        <fieldset class="sm:col-span-2" data-business-mode>
            <legend class="label" @if ($med) hidden @endif>{{ __('فئة النشاط') }}</legend>
            <div class="grid gap-2 sm:grid-cols-3" @if ($med) hidden @endif>
                @foreach ([
                    'retail' => ['التجزئة', 'بقالة، سوبر ماركت، قطع غيار، إلكترونيات، ملابس…', 'M3 9l1.5-5h15L21 9M3 9h18M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0M5 12v8h14v-8M10 20v-5h4v5'],
                    'restaurant' => ['المطاعم والمقاهي', 'مطعم، مقهى، مخبز… بالطاولات والمطبخ والسفري والتوصيل.', 'M7 3v8a2 2 0 002 2v8M5 3v5a2 2 0 002 2M9 3v5a2 2 0 01-2 2M17 21V3c-2 0-4 2-4 6v5h4'],
                    'courier' => ['الشحن والتوصيل', 'شركة شحن، أو بريد سريع، أو توصيل… بالفروع ونقاط الاستلام والخزائن الذكية.', 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z'],
                ] as $m => [$name, $desc, $icon])
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white">
                        <input type="radio" name="business_mode" value="{{ $m }}" class="mt-1" @checked($mode === $m)>
                        <svg class="mt-0.5 size-6 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                        <span class="min-w-0"><span class="block font-bold">{{ __($name) }}</span><span class="mt-0.5 block text-xs text-slate-500">{{ __($desc) }}</span></span>
                    </label>
                @endforeach
            </div>
            @error('business_mode')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            <div @class(['mt-3' => ! $med])><label class="label">{{ $med ? __('نوع المنشأة') : __('النشاط') }}</label>
                @include('partials.business-kind', ['mode' => $mode, 'kind' => $kind])
                @error('business_kind')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
        </fieldset>


        @if ($coreServices->isNotEmpty() && $plan)
            {{-- الخدمات (TAS-3498): تُختار مسبقًا حسب الفئة ومكان البيع، ويعدّلها المالك ويرى السعر يتحدث --}}
            <input type="hidden" name="plan" value="{{ $plan->code }}">
            @php
                $fmtN = fn ($v) => number_format($v, fmod((float) $v, 1) ? 2 : 0);
                $picked = old('services', \App\Platform\ServicePricing::forChannels($mode, $chosen));
                $svcCycle = in_array(old('cycle', $cycle), \App\Platform\ServicePricing::CYCLES, true) ? old('cycle', $cycle) : 'yearly';
                $calc = ['services' => $coreServices->mapWithKeys(fn ($s) => [$s->key => ['monthly' => $s->price('monthly'), 'yearly' => $s->price('yearly')]]), 'bundle' => $servicePricing['bundle'], 'suggest' => $servicePricing['suggest'], 'channelServices' => \App\Platform\ServicePricing::CHANNEL_SERVICES,
                    // السعر الموحد (TAS-3635): سعر واحد مهما كانت الخدمات
                    'unified' => $servicePricing['unified']['on'] ? ['monthly' => $servicePricing['unified']['monthly'], 'yearly' => $servicePricing['unified']['yearly'], 'channel_pct' => $servicePricing['unified']['channel_pct']] : null];
                $u = $servicePricing['unified']['on'] ? $servicePricing['unified'] : null;
            @endphp
            <fieldset class="sm:col-span-2" data-services data-calc="{{ json_encode($calc) }}">
                <legend class="label">{{ __('الخدمات التي تحتاجها') }}</legend>
                <p class="-mt-1 mb-2 text-xs text-slate-500">{{ __('اخترنا لك ما يناسب نشاطك، وغيّره كما تشاء. تُضاف خدمة أو فرع لاحقًا من صفحة الاشتراك.') }}</p>
                <div @class(['grid gap-2', 'sm:grid-cols-3' => ! $med])>
                    @foreach ($coreServices as $svc)
                        @continue($med && in_array($svc->key, ['store', 'menu'], true)) {{-- المنشأة الطبية بلا متجر ولا منيو (BUG-4572) --}}
                        <label class="flex cursor-pointer flex-col rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white">
                            <span class="flex items-center gap-2 font-bold"><input type="checkbox" name="services[]" value="{{ $svc->key }}" @checked(in_array($svc->key, (array) $picked, true))> {{ $svc->label() }}</span>
                            <span class="mt-1 text-xs text-slate-500">{{ $svc->label('description') }}</span>
                            @if ($u)
                                {{-- السعر بالقناة (TAS-3926) --}}
                                <span class="mt-2 text-xs text-slate-500">{{ in_array($svc->key, \App\Platform\ServicePricing::CHANNEL_SERVICES, true) ? __('قناة بيع: الأولى بالسعر الأساسي، والإضافية بخصم :pct%', ['pct' => \App\Platform\ServicePricing::pctLabel($u['channel_pct'])]) : __('ضمن السعر الأساسي') }}</span>
                            @else
                            <span class="mt-2 text-sm"><bdi class="font-bold">{{ $fmtN($svc->price('yearly')) }}</bdi> <x-sar /> {{ __('سنويًا') }}</span>
                            <span class="text-xs text-slate-500">{{ $svc->priceNote('yearly') }}</span>
                            @endif
                        </label>
                    @endforeach
                </div>
                @error('services')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    @foreach (\App\Platform\ServicePricing::CYCLES as $c)
                        <label class="flex cursor-pointer items-center justify-between gap-2 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white" data-cycle-card="{{ $c }}">
                            <span class="flex items-center gap-2 font-bold"><input type="radio" name="cycle" value="{{ $c }}" @checked($svcCycle === $c)> {{ __(\App\Models\Subscription::CYCLES[$c]) }}</span>
                            <span class="text-sm"><bdi class="font-bold" data-v="total">—</bdi> <x-sar /> <span class="text-xs text-slate-500">{{ $c === 'yearly' ? __('كل سنة') : __('كل شهر') }}</span></span>
                        </label>
                    @endforeach
                </div>
                <p class="mt-2 hidden text-xs text-slate-500" data-bundle-note>{!! str_replace(':pct', '<span data-v="pct"></span>', e(__('يشمل خصم الجمع :pct%.'))) !!}</p>
                @error('cycle')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                @if ($u)
                    <p class="mt-2 text-xs text-slate-500" data-unified-note>{{ __('سعر واحد لكل الأنشطة لقناة بيع واحدة وفرع واحد فيه :registers و:users. السنوي :yearly ريال للسنة الأولى (:month ريال شهريًا بدل :monthly)، ثم :renewal ريال لكل تجديد. وما يزيد يُضاف تلقائيًا إلى فاتورتك القادمة.', ['registers' => trans_choice(\App\Models\CoreService::REGISTERS, $u['registers'], ['count' => $u['registers']]), 'users' => trans_choice(\App\Models\CoreService::USERS, $u['users'], ['count' => $u['users']]), 'yearly' => $fmtN($u['yearly']), 'month' => $fmtN($u['yearly'] / 12), 'monthly' => $fmtN($u['monthly']), 'renewal' => $fmtN($u['renewal'])]) }}</p>
                    <p class="mt-1 text-xs text-slate-500" data-branch-note>{{ $med ? __('وكل فرع إضافي بـ :yearly ريال سنويًا (:monthly ريال شهريًا).', ['yearly' => $fmtN($u['branch_yearly']), 'monthly' => $fmtN($u['branch_monthly'])]) : __('وكل قناة بيع إضافية (محل، أو متجر إلكتروني، أو منيو) بالسعر الأساسي نفسه بخصم :pct%، وكل فرع إضافي بـ :yearly ريال سنويًا (:monthly ريال شهريًا).', ['pct' => \App\Platform\ServicePricing::pctLabel($u['channel_pct']), 'yearly' => $fmtN($u['branch_yearly']), 'monthly' => $fmtN($u['branch_monthly'])]) }}</p>
                @else
                <p class="mt-2 text-xs text-slate-500">{{ __('السعر لفرع واحد. نقطة البيع تشمل صندوقين و5 مستخدمين لكل فرع، وما يزيد يُضاف تلقائيًا إلى فاتورتك القادمة.') }}</p>
                @endif
                <p class="mt-1 text-xs text-slate-500">{{ $trialDays > 0
                    ? ($med ? __('منشأتك جاهزة فور التسجيل بتجربة مجانية :days دون دفع، وعند نهايتها تدفع إلكترونيًا بمدى أو فيزا أو ماستركارد لتستمر. الأسعار لا تشمل ضريبة القيمة المضافة.', ['days' => $trialText]) : __('متجرك جاهز فور التسجيل بتجربة مجانية :days دون دفع، وعند نهايتها تدفع إلكترونيًا بمدى أو فيزا أو ماستركارد لتستمر. الأسعار لا تشمل ضريبة القيمة المضافة.', ['days' => $trialText]))
                    : ($med ? __('منشأتك جاهزة فور التسجيل، وتكمل الدفع إلكترونيًا خلال :days أيام بمدى أو فيزا أو ماستركارد. الأسعار لا تشمل ضريبة القيمة المضافة.', ['days' => $paymentDays]) : __('متجرك جاهز فور التسجيل، وتكمل الدفع إلكترونيًا خلال :days أيام بمدى أو فيزا أو ماستركارد. الأسعار لا تشمل ضريبة القيمة المضافة.', ['days' => $paymentDays])) }}</p>
            </fieldset>
        @elseif ($plans->count() === 1 && $plan)
            <input type="hidden" name="plan" value="{{ $plan->code }}">
            @php $sectorTable = \App\Platform\PlanPricing::table($plan); $fmtN = fn ($v) => number_format($v, $v == floor($v) ? 0 : 2); @endphp
            <div class="sm:col-span-2" data-single-plan @if ($sectorTable) data-sector-table="{{ json_encode($sectorTable) }}" data-kind-sectors="{{ json_encode(\App\Platform\PlanPricing::kindSectors()) }}" @endif>
                <span class="label">{{ __('الاشتراك') }}</span>
                <div @class(['grid gap-2', 'sm:grid-cols-3' => count($plan->cycles()) === 3, 'sm:grid-cols-2' => count($plan->cycles()) === 2])>
                    @foreach ($plan->cycles() as $c)
                        <label class="relative flex cursor-pointer flex-col rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white" data-cycle-card="{{ $c }}" data-base="{{ json_encode([$plan->price($c), $plan->perMonth($c), $plan->savingPct($c)]) }}">
                            <span class="flex items-center gap-2 font-bold"><input type="radio" name="cycle" value="{{ $c }}" @checked(old('cycle', $cycle) === $c)> {{ __(\App\Models\Subscription::CYCLES[$c]) }}</span>
                            <span class="mt-1 text-sm"><bdi class="font-bold" data-v="pm">{{ $fmtN($plan->perMonth($c)) }}</bdi> <x-sar /> {{ __('/ شهريًا') }}</span>
                            <span class="mt-0.5 text-xs text-slate-500">@if ($c === 'monthly'){{ __('يُدفع كل شهر') }}@else<bdi data-v="total">{{ $fmtN($plan->price($c)) }}</bdi> <x-sar /> {{ $c === 'yearly' ? __('كل سنة') : __('كل سنتين') }}@endif</span>
                            <span @class(['absolute end-2 top-2 badge', 'hidden' => $plan->savingPct($c) <= 0]) data-v="pct-wrap">{!! str_replace(':pct', '<span data-v="pct">'.$plan->savingPct($c).'</span>', e(__('وفّر :pct%'))) !!}</span>
                        </label>
                    @endforeach
                </div>
                @error('cycle')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                @if (\App\Platform\PlanPricing::extraUnit($plan, 'monthly') > 0 || \App\Platform\PlanPricing::extraUnit($plan, 'yearly') > 0)
                    <p class="mt-2 text-xs text-slate-500" data-extra-activity>{{ __('السعر يشمل نشاطًا واحدًا، وكل نشاط تضيفه لاحقًا بـ :monthly ريال شهريًا أو :yearly ريال سنويًا.', ['monthly' => $fmtN(\App\Platform\PlanPricing::extraUnit($plan, 'monthly')), 'yearly' => $fmtN(\App\Platform\PlanPricing::extraUnit($plan, 'yearly'))]) }}</p>
                @endif
                <p class="mt-2 text-xs text-slate-500">{{ $trialDays > 0
                    ? ($med ? __('منشأتك جاهزة فور التسجيل بتجربة مجانية :days دون دفع، وعند نهايتها تدفع إلكترونيًا بمدى أو فيزا أو ماستركارد لتستمر. الأسعار لا تشمل ضريبة القيمة المضافة.', ['days' => $trialText]) : __('متجرك جاهز فور التسجيل بتجربة مجانية :days دون دفع، وعند نهايتها تدفع إلكترونيًا بمدى أو فيزا أو ماستركارد لتستمر. الأسعار لا تشمل ضريبة القيمة المضافة.', ['days' => $trialText]))
                    : ($med ? __('منشأتك جاهزة فور التسجيل، وتكمل الدفع إلكترونيًا خلال :days أيام بمدى أو فيزا أو ماستركارد. الأسعار لا تشمل ضريبة القيمة المضافة.', ['days' => $paymentDays]) : __('متجرك جاهز فور التسجيل، وتكمل الدفع إلكترونيًا خلال :days أيام بمدى أو فيزا أو ماستركارد. الأسعار لا تشمل ضريبة القيمة المضافة.', ['days' => $paymentDays])) }}</p>
            </div>
        @else
            <div class="sm:col-span-2">
                <span class="label">{{ __('الباقة') }}</span>
                <div @class(['grid gap-2', 'sm:grid-cols-3' => $plans->count() >= 3, 'sm:grid-cols-2' => $plans->count() < 3])>
                    @foreach ($plans as $p)
                        <label class="flex cursor-pointer flex-col rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white">
                            <span class="flex items-center gap-2 font-bold"><input type="radio" name="plan" value="{{ $p->code }}" @checked(old('plan', $plan?->code) === $p->code)> {{ $p->label('name') }}</span>
                            <span class="mt-1 text-xs text-slate-500"><bdi>{{ number_format($p->price_monthly) }}</bdi> <x-sar /> {{ __('شهريًا') }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="sm:col-span-2">
                <span class="label">{{ __('دورة الدفع') }}</span>
                <div class="flex gap-4 text-sm">
                    @foreach (['monthly' => 'شهري', 'yearly' => 'سنوي', 'biennial' => 'سنتان'] as $c => $label)
                        <label class="flex items-center gap-2"><input type="radio" name="cycle" value="{{ $c }}" @checked(old('cycle', $cycle) === $c)> {{ __($label) }}</label>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="flex flex-col-reverse gap-3 sm:col-span-2 sm:flex-row sm:items-center sm:justify-between">
            <a href="{{ route('signup.method') }}" class="text-center text-sm text-slate-500 underline underline-offset-4">{{ __('تغيير طريقة الإعداد') }}</a>
            <button class="btn btn-primary w-full py-3 sm:w-auto sm:px-10">{{ $med ? ($trialDays > 0 ? __('إنشاء المنشأة وبدء التجربة المجانية') : __('إنشاء المنشأة')) : ($trialDays > 0 ? __('إنشاء المتجر وبدء التجربة المجانية') : __('إنشاء المتجر')) }}</button>
        </div>
    </form>
    <script>
        // اقتراح الخدمات وحاسبة السعر (TAS-3498): الفئة ومكان البيع يختاران الخدمات المقترحة، والمجموع بخصم الجمع لكل مدة
        (() => {
            const form = document.querySelector('[data-signup-setup]'), box = form.querySelector('[data-services]');
            if (!box) return;
            const calc = JSON.parse(box.dataset.calc);
            const fmt = (v) => Number(v).toLocaleString('en-US', {maximumFractionDigits: 2, minimumFractionDigits: Number(v) % 1 ? 2 : 0});
            const picked = () => [...box.querySelectorAll('[name="services[]"]:checked')].map(i => i.value);
            const pct = (n) => Object.entries(calc.bundle).reduce((p, [k, v]) => (+k > 1 && +k <= n ? Math.max(p, +v) : p), 0);
            const update = () => {
                const keys = picked(), off = calc.unified ? 0 : pct(keys.length);
                box.querySelectorAll('[data-cycle-card]').forEach(card => {
                    // السعر بالقناة (TAS-3926): القناة الأولى كاملة، وكل قناة إضافية بخصم channel_pct%
                    const extra = Math.max(0, keys.filter(k => Object.values(calc.channelServices).includes(k)).length - 1);
                    const sum = calc.unified ? calc.unified[card.dataset.cycleCard] * (1 + extra * (100 - calc.unified.channel_pct) / 100) : keys.reduce((t, k) => t + (calc.services[k]?.[card.dataset.cycleCard] || 0), 0);
                    card.querySelector('[data-v="total"]').textContent = keys.length ? fmt(Math.round(sum * (100 - off)) / 100) : '—';
                });
                box.querySelector('[data-bundle-note]').classList.toggle('hidden', off <= 0);
                box.querySelector('[data-v="pct"]').textContent = off;
            };
            const suggest = () => {
                // خدمة لكل قناة مختارة (TAS-3921)، والشحن والتوصيل على جدوله
                const mode = form.querySelector('[name="business_mode"]:checked')?.value || 'retail', channels = [...form.querySelectorAll('[name="channels[]"]:checked')].map(i => i.value);
                const keys = mode === 'courier' ? (calc.suggest.courier?.shop || []) : channels.map(c => calc.channelServices[c]);
                box.querySelectorAll('[name="services[]"]').forEach(i => i.checked = keys.includes(i.value));
                update();
            };
            form.addEventListener('change', (e) => { if (e.target.matches('[name="business_mode"], [name="channels[]"]')) suggest(); else if (e.target.closest('[data-services]')) update(); });
            form.addEventListener('submit', (e) => { const ch = form.querySelector('[name="channels[]"]'); if (ch && !form.querySelector('[name="channels[]"]:checked')) { e.preventDefault(); ch.focus(); ch.closest('fieldset').scrollIntoView({block: 'center'}); return; } if (!picked().length) { e.preventDefault(); box.querySelector('[name="services[]"]').focus(); box.scrollIntoView({block: 'center'}); } });
            update();
        })();
    </script>
    <script>
        // سعر الاشتراك حسب فئة النشاط المختار (TAS-3164)
        (() => {
            const box = document.querySelector('[data-single-plan][data-sector-table]'), sel = document.querySelector('[data-business-kind]');
            if (!box || !sel) return;
            const table = JSON.parse(box.dataset.sectorTable), kinds = JSON.parse(box.dataset.kindSectors);
            const fmt = (v) => Number(v).toLocaleString('en-US', {maximumFractionDigits: Number(v) % 1 ? 2 : 0, minimumFractionDigits: Number(v) % 1 ? 2 : 0});
            const update = () => {
                const row = table[kinds[sel.value]] || {};
                box.querySelectorAll('[data-cycle-card]').forEach(card => {
                    const [price, pm, pct] = row[card.dataset.cycleCard] || JSON.parse(card.dataset.base);
                    const put = (k, v) => card.querySelectorAll(`[data-v="${k}"]`).forEach(e => e.textContent = v);
                    put('pm', fmt(pm)); put('total', fmt(price)); put('pct', pct);
                    card.querySelector('[data-v="pct-wrap"]')?.classList.toggle('hidden', pct <= 0);
                });
            };
            sel.addEventListener('change', update); update();
        })();
    </script>
    @if ($ai)
    <script>
        (() => {
            const form = document.querySelector('[data-signup-setup]'), btn = form.querySelector('[data-ai-suggest]'), out = form.querySelector('[data-ai-result]'), status = form.querySelector('[data-ai-status]');
            const t = {{ \Illuminate\Support\Js::from(['wait' => __('نحلل الوصف…'), 'fail' => __('تعذر الاقتراح — اختر الإعداد يدويًا.')]) }};
            const pick = (mode, kind) => {
                const radio = form.querySelector(`[name="business_mode"][value="${mode}"]`);
                if (radio) { radio.checked = true; radio.dispatchEvent(new Event('change', { bubbles: true })); }
                const sel = form.querySelector('[data-business-kind]');
                if (sel && kind) { sel.value = kind; sel.dispatchEvent(new Event('change', { bubbles: true })); }
            };
            out.addEventListener('click', (e) => { const b = e.target.closest('[data-pick-kind]'); if (b) pick(b.dataset.pickMode, b.dataset.pickKind); });
            btn.addEventListener('click', async () => {
                const text = form.querySelector('[name="description"]').value.trim();
                if (text.length < 3) { form.querySelector('[name="description"]').focus(); return; }
                btn.disabled = true; status.textContent = t.wait;
                try {
                    const res = await fetch(btn.dataset.url, { method: 'POST', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name=_token]').value }, body: JSON.stringify({ description: text }) });
                    if (!res.ok) throw new Error();
                    const s = await res.json();
                    pick(s.mode, s.kind);
                    const chs = form.querySelectorAll('[name="channels[]"]'); chs.forEach(i => i.checked = (s.channels || []).includes(i.value)); chs[0]?.dispatchEvent(new Event('change', { bubbles: true }));
                    out.innerHTML = s.html; status.textContent = '';
                } catch { status.textContent = t.fail; }
                btn.disabled = false;
            });
        })();
    </script>
    @endif
</x-signup-shell>
