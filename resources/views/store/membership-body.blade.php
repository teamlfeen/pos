{{-- جسم «عضويتي» (TAS-3615): في البوابة بعنوانها (TAS-3618)، وفي المتجر القديم داخل قائمة الحساب --}}
    <div class="space-y-5" id="membership">
        @forelse ($memberships as $m)
            @php $st = $m->state(); $live = in_array($st, ['active', 'upcoming', 'frozen', 'exhausted'], true); @endphp
            <section class="card" data-membership="{{ $m->public_id }}">
                <div class="grid gap-5 md:grid-cols-[16rem_1fr]">
                    @if ($st !== 'cancelled' && $st !== 'expired')
                        <div class="text-center">
                            <div class="mx-auto grid aspect-square w-56 max-w-full place-items-center rounded-2xl bg-white p-3 shadow-sm ring-1 ring-slate-200 [&_svg]:h-full [&_svg]:w-full" data-qr
                                data-url="{{ $r('membership.code', [$m->public_id]) }}" aria-label="{{ __('رمز الدخول') }}" role="img">
                                <span class="text-sm text-slate-500">{{ __('جارٍ التحميل…') }}</span>
                            </div>
                            <div class="mx-auto mt-2 h-1 w-56 max-w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"><div class="h-full bg-slate-900 transition-[width] duration-1000 ease-linear dark:bg-white" data-qr-bar style="width:100%"></div></div>
                            <p class="mt-2 text-xs text-slate-500">{{ __('اعرضه عند الاستقبال. يتجدد كل 30 ثانية.') }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ __('رقم العضوية') }} <span class="font-semibold tabular-nums" dir="ltr">{{ $m->number }}</span></p>
                            @if ($gym['static_number'])<div class="mx-auto mt-3 w-56 max-w-full">@include('wallet.buttons', ['pass' => \App\Models\WalletPass::for($m)])</div>@endif
                        </div>
                    @endif
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-lg font-bold">{{ $m->plan->displayName() }}</h2>
                            @if ($m->plan->category)<span class="text-sm text-slate-500">{{ $m->plan->displayCategory() }}</span>@endif
                            <span @class(['ms-auto rounded-full px-3 py-1 text-xs font-semibold', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $st === 'active', 'bg-slate-100 dark:bg-slate-800' => $st !== 'active']) data-state>{{ __(\App\Models\GymMembership::STATES[$st]) }}</span>
                        </div>
                        <dl class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3">
                            <div><dt class="text-xs text-slate-500">{{ __('المتبقي') }}</dt><dd class="text-xl font-bold">{{ \App\Models\GymMembership::daysLabel($m->daysLeft()) }}</dd></div>
                            <div><dt class="text-xs text-slate-500">{{ __('تنتهي في') }}</dt><dd class="text-xl font-bold tabular-nums" dir="ltr">{{ $m->ends_on->format('Y-m-d') }}</dd></div>
                            <div><dt class="text-xs text-slate-500">{{ __('الزيارات') }}</dt><dd class="text-xl font-bold tabular-nums">{{ $m->visits_total !== null ? __(':a من :b', ['a' => $m->visits_used, 'b' => $m->visits_total]) : $m->visits_used }}</dd></div>
                            @if ($m->freeze_days_total)<div><dt class="text-xs text-slate-500">{{ __('رصيد التجميد') }}</dt><dd class="font-semibold">{{ $m->freezeDaysLeft() ? \App\Models\GymPlan::countLabel($m->freezeDaysLeft(), 'day') : __('لا يوجد') }}</dd></div>@endif
                            @if ($m->pt_sessions_left)<div><dt class="text-xs text-slate-500">{{ __('جلسات المدرب') }}</dt><dd class="font-semibold tabular-nums">{{ $m->pt_sessions_left }}</dd></div>@endif
                        </dl>

                        @if ($m->hasFreeze())
                            <div class="mt-4 flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 px-4 py-3 text-sm dark:border-slate-700">
                                <span class="flex-1">{{ __('تجميد من :a إلى :b', ['a' => $m->frozen_from->format('Y-m-d'), 'b' => $m->frozen_until->format('Y-m-d')]) }}</span>
                                @if ($gym['member_freeze'])<form method="POST" action="{{ $r('membership.unfreeze', [$m->public_id]) }}">@csrf<button class="btn btn-ghost !py-1.5">{{ __('فك التجميد') }}</button></form>@endif
                            </div>
                        @elseif ($gym['member_freeze'] && $live && $m->freezeDaysLeft() && $m->freezesLeft() && $m->ends_on->toDateString() >= $today)
                            <details class="mt-4 rounded-xl border border-slate-200 px-4 py-3 dark:border-slate-700">
                                <summary class="cursor-pointer text-sm font-semibold">{{ __('تجميد العضوية') }}</summary>
                                <form method="POST" action="{{ $r('membership.freeze', [$m->public_id]) }}" class="mt-3 grid gap-3 sm:grid-cols-[1fr_8rem_auto] sm:items-end">@csrf
                                    <div><label class="label" for="fz-from-{{ $m->id }}">{{ __('من') }}</label><input id="fz-from-{{ $m->id }}" name="from" type="date" class="input" required value="{{ $today }}" min="{{ $today }}" max="{{ $m->ends_on->format('Y-m-d') }}"></div>
                                    <div><label class="label" for="fz-days-{{ $m->id }}">{{ __('الأيام') }}</label><input id="fz-days-{{ $m->id }}" name="days" type="number" class="input tabular-nums" required min="1" max="{{ $m->freezeDaysLeft() }}" value="{{ min(7, $m->freezeDaysLeft()) }}"></div>
                                    <button class="btn btn-primary">{{ __('تجميد') }}</button>
                                </form>
                                <p class="mt-2 text-xs text-slate-500">{{ __('تتأخر نهاية العضوية بقدر أيام التجميد. وفك التجميد مبكرًا يعيد الأيام غير المستخدمة.') }}</p>
                            </details>
                        @endif
                    </div>
                </div>
            </section>
        @empty
            @if ($customer)
                <div class="card py-10 text-center" data-empty>
                    <div class="text-lg font-bold">{{ __('لا عضوية بعد') }}</div>
                    <p class="mt-1 text-sm text-slate-500">{{ __('اختر باقة واشترك الآن، وتصلك عضويتك ورمز الدخول فور الدفع.') }}</p>
                </div>
            @else
                {{-- زائر البوابة (TAS-3618): دخول المشتركين، والباقات تحته للاشتراك --}}
                <div class="card flex flex-wrap items-center gap-4" data-guest>
                    <div class="min-w-0 flex-1">
                        <div class="text-lg font-bold">{{ __('مشترك في النادي؟') }}</div>
                        <p class="mt-1 text-sm text-slate-500">{{ __('ادخل برقم جوالك لعرض عضويتك ورمز الدخول، والتجميد والتجديد والحجز.') }}</p>
                    </div>
                    <a href="{{ $r('login', ['next' => 'membership']) }}" class="btn btn-primary">{{ __('دخول المشتركين') }}</a>
                </div>
            @endif
        @endforelse

        @if (($memberships->where('status', 'active')->isNotEmpty() || $store->gym_portal) && \App\Services\Bookings::publicOn($store->establishment))
            <section class="card flex flex-wrap items-center gap-3" data-book>
                <div class="min-w-0 flex-1">
                    <h2 class="font-bold">{{ __('المدربون والحصص') }}</h2>
                    <p class="mt-0.5 text-sm text-slate-500">{{ __('احجز جلسة مع مدرب أو مقعدًا في حصة. المشمول في عضويتك لا يُدفع، وجلسات المدرب تُخصم من رصيدك.') }}</p>
                </div>
                <a href="{{ \App\Services\Bookings::publicUrl($store->establishment) }}" class="btn btn-primary">{{ __('احجز الآن') }}</a>
            </section>
        @endif

        @if ($plans->isNotEmpty())
            <section class="card" id="plans">
                <h2 class="font-bold">{{ $memberships->where('status', 'active')->isNotEmpty() ? __('التجديد والتمديد') : __('الباقات') }}</h2>
                <p class="mt-0.5 text-sm text-slate-500">{{ $mine->isNotEmpty() ? __('الباقة من فئة عضويتك تُضاف مدتها بعد نهاية عضويتك الحالية، فلا تخسر أي يوم.') : __('اختر باقتك واشترك من هنا، وتصلك عضويتك ورمز الدخول فور الدفع.') }}</p>
                @foreach ($plans->groupBy(fn ($p) => $p->category ?? '') as $category => $group)
                    @if ($category !== '')<h3 class="mt-4 text-sm font-semibold text-slate-500">{{ $group->first()->displayCategory() }}</h3>@endif
                    <div class="mt-2 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($group as $p)
                            <a href="{{ $store->gym_portal ? $r('membership.join', [$p->public_id]) : $r('product', [$p->product->public_id]) }}" class="flex flex-col rounded-xl border border-slate-200 p-4 hover:border-slate-900 dark:border-slate-700 dark:hover:border-white" data-plan>
                                <span class="font-semibold">{{ $p->displayName() }}</span>
                                <span class="text-sm text-slate-500">{{ $p->periodLabel() }} · {{ $p->visitsLabel() }}</span>
                                @if ($p->freeze_days)<span class="text-xs text-slate-500">{{ __('تجميد حتى :d', ['d' => \App\Models\GymPlan::countLabel($p->freeze_days, 'day')]) }}</span>@endif
                                @if ($p->pt_sessions)<span class="text-xs text-slate-500">{{ \App\Models\GymPlan::countLabel($p->pt_sessions, 'pt') }}</span>@endif
                                @if ($desc = $p->displayDescription())<span class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300" data-plan-desc>{{ $desc }}</span>@endif
                                <span class="mt-auto flex items-center justify-between gap-2 pt-3">
                                    <span class="text-lg font-bold tabular-nums">{{ $money($p->price) }} <x-sar /></span>
                                    <span class="btn btn-primary !py-1.5">{{ $mine->contains($p->category) ? __('مدّد') : __('اشترك') }}</span>
                                </span>
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </section>
        @endif
    </div>
