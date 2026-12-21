<x-layouts.app :title="__('الاشتراك')" :subtitle="__('حالة اشتراكك، والدفع والتجديد، وضمان الاسترداد.')">
    @php
        $fmt = fn ($d) => $d?->timezone(config('app.display_timezone'))->format('Y-m-d');
        // السعر حسب فئة النشاط والأنشطة الإضافية وشروط الاشتراك المحفوظة (TAS-3164)
        $priceOf = fn ($plan, $c) => \App\Platform\PlanPricing::forSubscription($sub, $plan, $c);
    @endphp
    {{-- التجديد وتغيير الباقة في نافذة من زر الرأس (طلب حسن #104، TAS-3030) --}}
    @if ($sub && $canManage && $plans->isNotEmpty())
        <x-slot:actions>
            <button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-renew').showModal()" data-renew-open>
                <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 0 0-14.6-4.5L4 8m0-4v4h4M4 13a8 8 0 0 0 14.6 4.5L20 16m0 4v-4h-4"/></svg>
                {{ in_array($sub->status, ['pending', 'trial'], true) ? __('ادفع الاشتراك') : __('تجديد') }}
            </button>
        </x-slot:actions>
    @endif
    @if (! $sub)
        <div class="card text-sm text-slate-500">{{ __('هذه المنشأة غير مرتبطة باشتراك، فلا تنطبق عليها حدود الباقات.') }}</div>
    @else
        <div class="grid gap-4 lg:grid-cols-3">
            <div @class(['card', 'lg:col-span-2' => $canManage, 'lg:col-span-3' => ! $canManage])>
                @if ($sub->services)
                    @include('partials.subscription-services')
                {{-- التجربة المجانية (TAS-3386): الدفع قبل نهايتها لا يضيّع ما بقي منها، وبعدها يعود الدخول بالدفع --}}
                @if ($sub->status === 'trial')
                    <p class="mt-4 rounded-xl bg-slate-100 p-3 text-sm dark:bg-slate-800" data-trial-note>
                        {{ $sub->state() === 'trial'
                            ? __('أنت في التجربة المجانية. ادفع الاشتراك متى شئت قبل نهايتها، وتبدأ الفترة المدفوعة عند نهاية التجربة فلا يضيع منها شيء.')
                            : __('انتهت تجربتك المجانية. ادفع الاشتراك لتعود إلى العمل فورًا، وبياناتك محفوظة كما هي.') }}
                    </p>
                @endif
                @else
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-sm text-slate-500">{{ __('الباقة الحالية') }}</p>
                        <h2 class="mt-1 text-2xl font-extrabold">{{ $sub->plan->label() }}</h2>
                        @php $cur = $priceOf($sub->plan, $sub->cycle); @endphp
                        <p class="mt-1 text-sm text-slate-500">{{ __(\App\Models\Subscription::CYCLES[$sub->cycle] ?? $sub->cycle) }} · <bdi>{{ number_format($cur['total'], 2) }}</bdi> <x-sar /></p>
                        @if ($cur['special'] || $cur['extra'] > 0)
                            <p class="mt-1 text-xs text-slate-500" data-price-breakdown>
                                {{ $cur['special'] ? __('سعر فئة «:sector»', ['sector' => __(\App\Support\ActivityCatalog::SECTORS[$cur['sector']]['label'] ?? '')]) : __('سعر الباقة') }} <bdi>{{ number_format($cur['base'], 2) }}</bdi>
                                @if ($cur['extra'] > 0) + {{ trans_choice('{1} نشاط إضافي|{2} نشاطان إضافيان|[3,10] :count أنشطة إضافية|[11,*] :count نشاطًا إضافيًا', $cur['extra_count']) }} × <bdi>{{ number_format($cur['extra_unit'], 2) }}</bdi>@endif
                            </p>
                        @endif
                        @if ($sub->price_change_at?->isFuture() && ($next = \App\Platform\PlanPricing::forEstablishment($sub->plan, $sub->cycle, $sub->establishment))['total'] != $cur['total'])
                            <p class="mt-1 text-xs text-slate-500" data-price-change>{{ __('سعرك الحالي ثابت حتى :date، ثم يصير :amount ريال.', ['date' => $fmt($sub->price_change_at), 'amount' => number_format($next['total'], 2)]) }}
                                @if ($next['extra'] > 0) ({{ $next['special'] ? __('سعر فئة «:sector»', ['sector' => __(\App\Support\ActivityCatalog::SECTORS[$next['sector']]['label'] ?? '')]) : __('سعر الباقة') }} <bdi>{{ number_format($next['base'], 2) }}</bdi> + {{ trans_choice('{1} نشاط إضافي|{2} نشاطان إضافيان|[3,10] :count أنشطة إضافية|[11,*] :count نشاطًا إضافيًا', $next['extra_count']) }} × <bdi>{{ number_format($next['extra_unit'], 2) }}</bdi>)@endif</p>
                        @endif
                    </div>
                    <span class="badge {{ $sub->stateBadge() }}" data-sub-state="{{ $sub->state() }}">{{ __($sub->stateLabel()) }}</span>
                </div>
                <dl class="mt-5 grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-slate-500">{{ ['pending' => __('آخر موعد للدفع'), 'trial' => __('نهاية التجربة المجانية')][$sub->status] ?? __('نهاية الفترة المدفوعة') }}</dt><dd class="font-bold"><bdi>{{ $fmt($sub->endsOn()) ?? __('بلا نهاية') }}</bdi></dd></div>
                    @if ($sub->daysLeft() !== null)<div><dt class="text-slate-500">{{ __('الأيام المتبقية') }}</dt><dd class="font-bold">{{ $sub->daysLeft() }}</dd></div>@endif
                    @if ($sub->state() === 'suspended' && $sub->suspend_reason)<div class="sm:col-span-2"><dt class="text-slate-500">{{ __('سبب الإيقاف') }}</dt><dd class="font-bold">{{ $sub->suspend_reason }}</dd></div>@endif
                </dl>
                {{-- التجربة المجانية (TAS-3386): الدفع قبل نهايتها لا يضيّع ما بقي منها، وبعدها يعود الدخول بالدفع --}}
                @if ($sub->status === 'trial')
                    <p class="mt-4 rounded-xl bg-slate-100 p-3 text-sm dark:bg-slate-800" data-trial-note>
                        {{ $sub->state() === 'trial'
                            ? __('أنت في التجربة المجانية. ادفع الاشتراك متى شئت قبل نهايتها، وتبدأ الفترة المدفوعة عند نهاية التجربة فلا يضيع منها شيء.')
                            : __('انتهت تجربتك المجانية. ادفع الاشتراك لتعود إلى العمل فورًا، وبياناتك محفوظة كما هي.') }}
                    </p>
                @endif
                <div class="mt-5 grid gap-3 sm:grid-cols-3">
                    @foreach (\App\Models\Plan::LIMIT_LABELS as $key => $label)
                        @php $max = $sub->plan->limit($key); $used = $usage[$key]; @endphp
                        <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                            <div class="flex justify-between text-sm"><span>{{ __($label) }}</span><span class="font-bold"><bdi>{{ $used }} / {{ $max ?? '∞' }}</bdi></span></div>
                            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                <div class="h-full rounded-full bg-slate-900 dark:bg-white" style="width: {{ $max ? min(100, round($used / $max * 100)) : 0 }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
                @endif
            </div>
            {{-- حالة التجديد التلقائي بجوار الباقة الحالية مكان بيانات التحويل البنكي (طلب حسن #103) --}}
            @if ($canManage)
                @php
                    // رصيد الخدمات طريقة التجديد الأساسية (TAS-3762)، والبطاقة بعده أو قبله حسب اختيار المالك
                    $sw = \App\Platform\ServiceBalance::wallet($sub->establishment_id);
                    $swRenews = \App\Payments\Billing::renewable($sub->establishment_id);
                    $renewing = $sub->auto_renew && $swRenews;
                @endphp
                <section class="card flex flex-col" data-auto-renew>
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/></svg>
                            </span>
                            <h2 class="font-bold">{{ __('التجديد التلقائي') }}</h2>
                        </div>
                        <span class="badge {{ $renewing ? 'badge-good' : '' }}">{{ $renewing ? __('يعمل') : __('متوقف') }}</span>
                    </div>
                    <dl class="mt-4 grid flex-1 content-start gap-3 text-sm">
                        <div data-renew-wallet><dt class="text-slate-500">{{ __('طريقة التجديد') }}</dt>
                            <dd class="flex flex-wrap items-center gap-2 font-bold">{{ __(\App\Models\ServiceWallet::RENEW_SOURCES[$sw->renew_source]) }} <span class="badge">{{ __('طريقة أساسية') }}</span>
                                <a href="{{ route('service-wallet.show') }}" class="text-xs font-normal underline">{{ __('رصيد الخدمات :amount ريال', ['amount' => number_format((float) $sw->balance, 2)]) }}</a></dd></div>
                        <div><dt class="text-slate-500">{{ __('البطاقة') }}</dt>
                            <dd class="font-bold">@if ($card)<bdi>{{ $card->label() }}</bdi>@else<span class="font-normal text-slate-500">{{ __('لا توجد بطاقة محفوظة.') }}</span>@endif</dd></div>
                        @if ($card?->expiryText())<div><dt class="text-slate-500">{{ __('تنتهي البطاقة') }}</dt><dd class="font-bold"><bdi dir="ltr">{{ $card->expiryText() }}</bdi></dd></div>@endif
                        @if ($renewing && $sub->ends_at && ! $sub->renew_error)
                            <div data-next-charge><dt class="text-slate-500">{{ __('الخصم القادم') }}</dt>
                                <dd class="font-bold"><bdi>{{ number_format($priceOf($sub->plan, $sub->cycle)['total'], 2) }}</bdi> <x-sar /> · <bdi>{{ $fmt($sub->ends_at->copy()->subHours((int) config('hyperpay.renew_before_hours'))) }}</bdi></dd>
                                <dd class="text-xs text-slate-500">{{ __('لتجديد :cycle.', ['cycle' => __(\App\Models\Subscription::CYCLES[$sub->cycle] ?? $sub->cycle)]) }}</dd></div>
                        @endif
                    </dl>
                    @if ($sub->renew_error)
                        <p class="mt-3 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700" data-renew-error>
                            <span class="font-bold">{{ __('تعذّر التجديد:') }}</span> {{ $sub->renew_error }}
                            @if ($sub->next_renew_at) {{ __('المحاولة التالية :date.', ['date' => $sub->next_renew_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i')]) }}@else {{ __('توقفت المحاولات: اضغط «تجديد» في أعلى الصفحة.') }}@endif
                        </p>
                    @elseif (! $card)
                        <p class="mt-3 text-xs text-slate-500">{{ __('اشحن رصيد الخدمات أو اختر عند التجديد «احفظ البطاقة للتجديد التلقائي» ليُجدَّد اشتراكك بلا انقطاع.') }}</p>
                    @endif
                    @if ($card || $swRenews)
                        <div class="mt-4 flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('subscription.auto-renew') }}">@csrf @method('PUT')<input type="hidden" name="on" value="{{ $sub->auto_renew ? 0 : 1 }}">
                                <button @class(['btn', 'btn-ghost border border-slate-300 dark:border-slate-700' => $sub->auto_renew, 'btn-primary' => ! $sub->auto_renew])>{{ $sub->auto_renew ? __('إيقاف التجديد التلقائي') : __('تشغيل التجديد التلقائي') }}</button></form>
                            @if ($card)<form method="POST" action="{{ route('subscription.card.destroy', $card) }}" onsubmit="return confirm(@js(__('حذف البطاقة يوقف التجديد التلقائي. متابعة؟')))">@csrf @method('DELETE')<button class="btn btn-ghost">{{ __('حذف البطاقة') }}</button></form>@endif
                            <a href="{{ route('service-wallet.show') }}#topup" class="btn btn-ghost">{{ __('شحن الرصيد') }}</a>
                        </div>
                    @endif
                </section>
            @endif
        </div>

        @if ($canManage)
            @php $terms = app()->isLocale('en') ? route('terms.en') : route('terms'); @endphp
            <section class="card mt-4" data-guarantee>
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="flex min-w-0 gap-3">
                        <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z"/><path d="M9 12l2 2 4-4"/></svg></span>
                        <div class="min-w-0">
                            <h2 class="font-bold">{{ __('ضمان استرداد كامل لمدة شهر') }}</h2>
                            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                                @if ($sub->refunded_at)
                                    {{ __('استُرد لك :amount ريال في :date، وأُلغي الاشتراك.', ['amount' => number_format($sub->refund_amount, 2), 'date' => $fmt($sub->refunded_at)]) }}
                                @elseif (! $sub->started_at)
                                    {{ __('يبدأ الضمان من أول دفعة ويستمر شهرًا: إن لم يعجبك النظام خلاله، ألغِ اشتراكك واسترد كامل ما دفعته.') }}
                                @elseif ($sub->inGuarantee())
                                    {{ __('ساري حتى :date (المتبقي :days). إن ألغيت قبله تسترد كامل ما دفعته: :amount ريال.', ['date' => $fmt($sub->guaranteeEndsOn()), 'days' => app()->isLocale('en') ? trans_choice(':count day|:count days', $sub->guaranteeDaysLeft(), ['count' => $sub->guaranteeDaysLeft()]) : \App\Models\Subscription::daysText($sub->guaranteeDaysLeft()), 'amount' => number_format($paid, 2)]) }}
                                @else
                                    {{ __('انتهت مدة الضمان في :date. ويبقى لك إلغاء التجديد في أي وقت.', ['date' => $fmt($sub->guaranteeEndsOn())]) }}
                                @endif
                                <a href="{{ $terms }}#refund" target="_blank" data-peek="{{ $terms }}#refund" class="underline">{{ __('الشروط والأحكام') }}</a>
                            </p>
                        </div>
                    </div>
                    @if ($sub->hasOpenCancellation())
                        <form method="POST" action="{{ route('subscription.withdraw-cancel') }}">@csrf @method('DELETE')<button class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('التراجع عن الإلغاء') }}</button></form>
                    @elseif (! in_array($sub->status, ['cancelled', 'suspended'], true))
                        <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" onclick="document.getElementById('dlg-cancel').showModal()">{{ __('إلغاء الاشتراك') }}</button>
                    @endif
                </div>
                @if ($sub->hasOpenCancellation())
                    <p class="mt-4 rounded-xl bg-slate-100 p-3 text-sm dark:bg-slate-800" data-cancel-pending>
                        @if ($sub->cancel_refund)
                            {{ __('طلبت الإلغاء والاسترداد في :date. سنحوّل لك :amount ريال خلال :days يوم عمل، ويبقى الدخول متاحًا حتى التحويل.', ['date' => $fmt($sub->cancel_requested_at), 'amount' => number_format($paid, 2), 'days' => config('platform.refund_days')]) }}
                        @else
                            {{ __('طلبت الإلغاء في :date. يبقى اشتراكك فعالًا حتى :end ثم يتوقف دون تجديد.', ['date' => $fmt($sub->cancel_requested_at), 'end' => $fmt($sub->ends_at)]) }}
                        @endif
                    </p>
                @endif
            </section>

            @if (! $sub->hasOpenCancellation() && ! in_array($sub->status, ['cancelled', 'suspended'], true))
            <dialog id="dlg-cancel" class="m-auto w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
                <form method="POST" action="{{ route('subscription.cancel') }}" class="grid gap-4 p-6">
                    @csrf
                    <h3 class="text-lg font-bold">{{ __('إلغاء الاشتراك') }}</h3>
                    <p class="text-sm text-slate-600 dark:text-slate-300">
                        @if ($paid <= 0)
                            {{ __('لم تُسجَّل لك أي دفعة، فيُلغى الاشتراك فورًا ويتوقف الدخول.') }}
                        @elseif ($sub->inGuarantee())
                            {{ __('أنت في مدة الضمان: نحوّل لك كامل ما دفعته (:amount ريال) خلال :days يوم عمل، ويتوقف الدخول عند التحويل. صدّر ما تحتاجه من بياناتك قبل ذلك.', ['amount' => number_format($paid, 2), 'days' => config('platform.refund_days')]) }}
                        @else
                            {{ __('انتهت مدة الضمان، فلا يُسترد المبلغ. يبقى اشتراكك فعالًا حتى نهاية الفترة المدفوعة ثم يتوقف دون تجديد.') }}
                        @endif
                    </p>
                    <div>
                        <label class="label" for="cancel-reason">{{ __('سبب الإلغاء') }}</label>
                        <textarea id="cancel-reason" name="reason" rows="3" class="input" required minlength="3" maxlength="1000" placeholder="{{ __('ما الذي لم يناسبك؟ رأيك يساعدنا على التحسين.') }}">{{ old('reason') }}</textarea>
                        @error('reason')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm" value="1" class="mt-1" required> <span>{{ __('أؤكد إلغاء الاشتراك وفق') }} <a href="{{ $terms }}#refund" target="_blank" data-peek="{{ $terms }}#refund" class="underline">{{ __('الشروط والأحكام') }}</a>.</span></label>
                    @error('confirm')<p class="-mt-3 text-sm text-red-600">{{ $message }}</p>@enderror
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('رجوع') }}</button>
                        <button class="btn btn-primary">{{ __('تأكيد الإلغاء') }}</button>
                    </div>
                </form>
            </dialog>
            @if ($errors->has('reason') || $errors->has('confirm'))<script>document.getElementById('dlg-cancel').showModal()</script>@endif
            @endif
        @endif

        @if ($sub->requestedPlan)
            <div class="card mt-4 flex flex-wrap items-center justify-between gap-3" data-sub-request>
                <p class="text-sm">{{ __('طلبك قيد المراجعة: باقة «:plan» (:cycle) بمبلغ', ['plan' => $sub->requestedPlan->name, 'cycle' => __(\App\Models\Subscription::CYCLES[$sub->requested_cycle] ?? '')]) }} <bdi>{{ number_format($priceOf($sub->requestedPlan, $sub->requested_cycle ?? 'monthly')['total'], 2) }}</bdi> <x-sar />. {{ __('يُفعَّل بعد تأكيد التحويل.') }}</p>
                @if ($canManage)
                    <form method="POST" action="{{ route('subscription.cancel-request') }}">@csrf @method('DELETE')<button class="btn btn-ghost">{{ __('إلغاء الطلب') }}</button></form>
                @endif
            </div>
        @endif

        @if ($canManage && $coreServices->isNotEmpty() && ! in_array($sub->status, ['cancelled', 'suspended'], true))
            @if (! $sub->services)
                {{-- الاشتراك القديم بالباقة (TAS-3498): يبقى بشروطه، ويختار الخدمات متى شاء فتُطبّق من دفعته القادمة --}}
                <section class="card mt-4 flex flex-wrap items-center justify-between gap-3" data-switch-services>
                    <div class="min-w-0">
                        <h2 class="font-bold">{{ __('ادفع فقط مقابل ما تحتاجه') }}</h2>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ __('اختر خدماتك: نقطة البيع لكل فرع، أو المتجر الإلكتروني، أو المنيو الإلكتروني. اشتراكك الحالي يبقى كما هو حتى دفعتك القادمة.') }}</p>
                    </div>
                    <button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-services').showModal()">{{ __('اختر خدماتك') }}</button>
                </section>
            @endif
            @include('partials.subscription-services-dialog')
        @endif

        @if ($canManage && $plans->isNotEmpty())
            {{-- نافذة «تجديد» من رأس الصفحة (طلب حسن #104): الدفع إلكتروني فقط (#103)، والتحويل البنكي بديل حين لا تعمل البوابة --}}
            @php $mkEst = auth()->user()->establishment; $mk = $mkEst->marketer_id ? \App\Models\Marketer::find($mkEst->marketer_id) : null; @endphp
            <dialog id="dlg-renew" @class(['m-auto w-full overflow-hidden rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100', 'max-w-4xl' => $plans->count() > 1, 'max-w-md' => $plans->count() <= 1]) aria-labelledby="pay">
                <div class="max-h-[90dvh] overflow-y-auto p-6">
                    <div class="flex items-start justify-between gap-3">
                        <h2 id="pay" class="text-lg font-bold">{{ $plans->count() > 1 ? __('التجديد أو تغيير الباقة') : (in_array($sub->status, ['pending', 'trial'], true) ? __('دفع الاشتراك') : __('تجديد الاشتراك')) }}</h2>
                        <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
                    </div>
                    {{-- رمز مسوّق المنصة (TAS-2975): قبل أول اشتراك مدفوع، والخصم يظهر في الأسعار --}}
                    @if ($mk)
                        <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200" data-marketer-applied>
                            {{ __('رمز المسوّق :code مطبّق على متجرك.', ['code' => $mk->code]) }}
                        </div>
                    @elseif (\App\Platform\Marketing::canAttach($mkEst))
                        <form method="POST" action="{{ route('subscription.marketer') }}" class="mt-4 flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 p-4 dark:border-slate-800" data-marketer-form>@csrf
                            <div class="min-w-48 flex-1"><label class="label" for="marketer_code">{{ __('لديك رمز مسوّق؟') }}</label>
                                <input id="marketer_code" name="marketer_code" class="input font-mono uppercase" dir="ltr" maxlength="30" value="{{ old('marketer_code') }}" required placeholder="CODE">
                                @error('marketer_code')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror</div>
                            <button class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('تطبيق') }}</button>
                            <p class="w-full text-xs text-slate-500">{{ __('يحصل اشتراكك على خصم، ويُستخدم الرمز قبل أول دفعة فقط.') }}</p>
                        </form>
                    @endif
                    <div @class(['mt-4 grid gap-4', 'md:grid-cols-3' => $plans->count() > 1])>
                        @foreach ($plans as $plan)
                            <form method="POST" action="{{ route('subscription.pay') }}" @class(['flex flex-col rounded-xl border p-4', 'border-slate-900 dark:border-white' => $plan->id === $sub->plan_id, 'border-slate-200 dark:border-slate-800' => $plan->id !== $sub->plan_id])>
                                @csrf
                                <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                                <input type="hidden" name="purpose" value="subscription">
                                <div class="flex items-center justify-between gap-2"><h3 class="font-bold">{{ $sub->services ? __('خدماتك') : $plan->name }}</h3>@if ($plan->id === $sub->plan_id)<span class="badge">{{ __('الحالية') }}</span>@endif</div>
                                @unless ($sub->services)<p class="mt-1 text-xs text-slate-500">{{ $plan->tagline }}</p>@endunless
                                <div class="mt-3 space-y-2 text-sm">
                                    @foreach ($sub->services ? \App\Platform\ServicePricing::CYCLES : $plan->cycles() as $c)
                                        <label class="flex items-center justify-between gap-2">
                                            <span class="flex items-center gap-2"><input required type="radio" name="cycle" value="{{ $c }}" @checked(($sub->requested_cycle ?? $sub->cycle) === $c)> {{ __(\App\Models\Subscription::CYCLES[$c]) }}@if (! $sub->services && $plan->savingPct($c) > 0) <span class="badge">{{ __('وفّر :pct%', ['pct' => $plan->savingPct($c)]) }}</span>@endif</span>
                                            @php $pc = $priceOf($plan, $c)['total']; $q = $mk ? \App\Platform\Marketing::quote($mkEst, $plan->id, $c, $pc) : null; @endphp
                                            <span class="text-end">@if ($q && $q['discount'] > 0)<s class="me-1 text-xs text-slate-400"><bdi>{{ number_format($pc, 2) }}</bdi></s><bdi class="font-semibold" data-marketer-price>{{ number_format($pc - $q['discount'], 2) }}</bdi>@else<bdi>{{ number_format($pc, 2) }}</bdi>@endif <x-sar />@if ($q && $q['discount'] > 0)<span class="block text-xs text-emerald-700 dark:text-emerald-400">{{ __('خصم المسوّق :amount', ['amount' => number_format($q['discount'], 2)]) }}</span>@elseif ($c !== 'monthly' && ! $sub->services)<span class="block text-xs text-slate-500"><bdi>{{ number_format($pc / \App\Models\Plan::CYCLE_MONTHS[$c], 2) }}</bdi> {{ __('/ شهريًا') }}</span>@endif</span>
                                        </label>
                                    @endforeach
                                </div>
                                @if ($sub->services)
                                    <p class="mt-3 flex-1 text-xs text-slate-500" data-pay-services>{{ __('خدماتك وفروعك وما زاد على المشمول، مع بنود الإضافات المعلقة إن وُجدت.') }}</p>
                                @else
                                <p class="mt-3 flex-1 text-xs text-slate-500">
                                    @foreach (\App\Models\Plan::LIMIT_LABELS as $key => $label){{ __($label) }}: {{ $plan->limit($key) ?? __('بلا حد') }}@if (! $loop->last) · @endif @endforeach
                                </p>
                                @endif
                                @if ($methods)
                                    @include('billing.partials.methods')
                                    @error('method')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
                                    <button class="btn btn-primary mt-4 w-full" data-pay-now>{{ __('ادفع الآن') }}</button>
                                @else
                                    {{-- الدفع إلكتروني فقط (طلب حسن 05/12): لا تحويل بنكي ولا طلب يدوي --}}
                                    <p class="mt-3 text-xs text-slate-500" data-pay-off>{{ __('الدفع بالبطاقة غير متاح الآن. حاول بعد قليل أو تواصل مع الدعم.') }}</p>
                                    <button class="btn btn-primary mt-2 w-full" disabled>{{ __('ادفع الآن') }}</button>
                                @endif
                            </form>
                        @endforeach
                    </div>
                </div>
            </dialog>
            <script>
                // الرجوع من دفعة فاشلة (#pay) أو خطأ في النافذة يفتحها من جديد
                if (location.hash === '#pay' || @js($errors->hasAny(['method', 'cycle', 'plan_id', 'marketer_code']))) document.getElementById('dlg-renew').showModal();
            </script>
        @endif

        @if ($payments->isNotEmpty())
            <h2 class="mb-3 mt-8 text-lg font-bold">{{ __('المدفوعات') }}</h2>
            <div class="card overflow-x-auto p-0">
                <table class="table">
                    <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ $sub->services ? __('الخدمات') : __('الباقة') }}</th><th>{{ __('الفترة') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الطريقة') }}</th></tr></thead>
                    <tbody>
                    @foreach ($payments as $p)
                        <tr class="whitespace-nowrap">
                            <td><bdi>{{ $fmt($p->created_at) }}</bdi></td>
                            {{-- الدفعة بالخدمات (TAS-3498) تُعرض بخدماتها لا باسم الباقة الحاملة --}}
                            <td>{{ ($p->breakdown['pricing'] ?? null) === 'services' ? collect($p->breakdown['lines'] ?? [])->map(fn ($l) => $coreServices->firstWhere('key', $l['key'])?->label() ?? $l['name'])->implode(app()->isLocale('ar') ? '، ' : ', ') : $p->plan->label() }}</td>
                            <td>{{ __('من') }} <bdi>{{ $fmt($p->period_from) }}</bdi> {{ __('إلى') }} <bdi>{{ $fmt($p->period_to) }}</bdi></td>
                            <td><bdi>{{ number_format($p->amount, 2) }}</bdi> <x-sar />@if ((float) $p->discount > 0)<span class="block text-xs text-slate-500">{{ __('بعد خصم المسوّق :amount', ['amount' => number_format($p->discount, 2)]) }}</span>@endif</td>
                            <td>{{ __(\App\Models\SubscriptionPayment::METHODS[$p->method] ?? \App\Payments\Bnpl::NAMES[$p->method] ?? $p->method) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        {{-- الإضافات: نوعها ومبلغها وتجديدها وفواتيرها (TAS-2882) --}}
        @if ($canManage && ($addonSubs->isNotEmpty() || $addonEvents->isNotEmpty()))
            <div class="mb-3 mt-8 flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-bold">{{ __('الإضافات') }}</h2>
                <a href="{{ route('addons.index') }}" class="text-sm underline">{{ __('متجر الإضافات') }}</a>
            </div>
            @include('partials.addon-ledger', ['invoiceRoute' => 'subscription.invoice'])
        @endif

        @if ($canManage && $online->isNotEmpty())
            <h2 class="mb-3 mt-8 text-lg font-bold">{{ __('سجل الدفع الإلكتروني') }}</h2>
            <div class="card overflow-x-auto p-0" data-online-log>
                <table class="table">
                    <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('البند') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('الوسيلة') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('المرجع') }}</th><th>{{ __('الفاتورة') }}</th></tr></thead>
                    <tbody>
                    @foreach ($online as $o)
                        <tr class="whitespace-nowrap">
                            <td><bdi>{{ $o->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</bdi></td>
                            <td>{{ $o->label() }}@if ($o->recurring) <span class="badge">{{ __('تلقائي') }}</span>@endif</td>
                            <td><bdi>{{ number_format($o->amount, 2) }}</bdi> <x-sar /></td>
                            <td>{{ $o->methodLabel() }}@if ($o->last4) <bdi dir="ltr">•••• {{ $o->last4 }}</bdi>@endif</td>
                            <td><span class="badge {{ $o->statusBadge() }}" @if ($o->status === 'failed' && $o->result_message) title="{{ $o->result_message }}" @endif>{{ $o->statusLabel() }}</span></td>
                            <td class="font-mono text-xs"><bdi dir="ltr">{{ $o->merchant_reference }}</bdi></td>
                            <td>@if ($o->status === 'paid')<a class="underline" href="{{ route('subscription.invoice', $o) }}" target="_blank" rel="noopener">{{ __('عرض') }}</a>@else — @endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif
</x-layouts.app>
