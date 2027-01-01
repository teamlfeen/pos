@php $n = fn ($v) => number_format((int) $v); @endphp
<x-layouts.app :title="__('برنامج الولاء')">
    <x-slot:actions><a href="{{ route('loyalty.card') }}" class="btn btn-ghost">{{ __('تصميم البطاقة') }}</a></x-slot:actions>
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('حالة البرنامج')" :value="$settings['enabled'] ? __('مفعّل') : __('موقوف')" :tone="$settings['enabled'] ? 'good' : 'warn'" :hint="__(':count عميل لديه رصيد', ['count' => $n($stats['members'])])" />
        <x-stat :label="__('التزام النقاط القائم')" :value="$stats['liability']" money :hint="__(':count نقطة غير مستبدلة (ح/2108)', ['count' => $n($stats['outstanding'])])" />
        <x-stat :label="__('هذا الشهر')" :value="'+'.$n($stats['earned_month'])" :hint="__('مكتسبة · :count مستبدلة', ['count' => $n($stats['redeemed_month'])])" />
        <x-stat :label="__('تنتهي خلال 30 يومًا')" :value="$n($stats['expiring'])" :tone="$stats['expiring'] ? 'warn' : null" :hint="__(':count نقطة انتهت سابقًا', ['count' => $n($stats['expired'])])" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="h-fit space-y-6">
        {{-- قواعد البرنامج: ملخص، والتعديل في نافذة --}}
        @php
            $back = $settings['earn_rate'] * $settings['point_value'] * 100;
            $rulesForm = collect($settings)->only(['earn_rate', 'point_value', 'min_redeem', 'max_redeem_pct', 'expiry_months', 'birthday_points', 'signup_points'])->all() + ['enabled' => (int) $settings['enabled']];
        @endphp
        <div class="card space-y-3">
            <div class="flex items-center justify-between gap-2">
                <div class="font-bold">{{ __('قواعد البرنامج') }}</div>
                <button type="button" class="btn btn-ghost !px-3 !py-1.5 text-sm" onclick='openForm("dlg-rules", {{ json_encode($rulesForm) }}, "{{ route('loyalty.update') }}")'>{{ __('قواعد البرنامج') }}</button>
            </div>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('نقاط لكل ريال') }}</dt><dd class="font-medium tabular-nums">{{ rtrim(rtrim(number_format($settings['earn_rate'], 2), '0'), '.') }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('قيمة النقطة') }}</dt><dd class="font-medium tabular-nums">{{ rtrim(rtrim(number_format($settings['point_value'], 4), '0'), '.') }} {{ __('ريال') }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('أقل رصيد للاستبدال') }}</dt><dd class="font-medium tabular-nums">{{ $n($settings['min_redeem']) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('أقصى % من الفاتورة') }}</dt><dd class="font-medium tabular-nums" dir="ltr">{{ $settings['max_redeem_pct'] }}%</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('صلاحية النقاط') }}</dt><dd class="font-medium">{{ $settings['expiry_months'] ? __(':n شهرًا', ['n' => $settings['expiry_months']]) : __('لا تنتهي') }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('هدية عيد الميلاد') }}</dt><dd class="font-medium">{{ $settings['birthday_points'] ? __(':n نقطة', ['n' => $n($settings['birthday_points'])]) : __('بدون') }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('مكافأة التسجيل') }}</dt><dd class="font-medium">{{ $settings['signup_points'] ? __(':n نقطة', ['n' => $n($settings['signup_points'])]) : __('بدون') }}</dd></div>
                <div class="flex items-center justify-between gap-3" id="rates"><dt class="text-slate-500">{{ __('نقاط خاصة') }}</dt><dd class="flex items-center gap-2 font-medium">{{ __(':c تصنيف · :p صنف', ['c' => count($settings['categories']), 'p' => count($settings['products'])]) }}<button type="button" class="act" title="{{ __('نقاط الأصناف والتصنيفات') }}" aria-label="{{ __('نقاط الأصناف والتصنيفات') }}" onclick='openForm("dlg-rates", {}, "{{ route('loyalty.rates') }}")'><x-icon name="edit" class="size-4" /></button></dd></div>
            </dl>
            <div class="rounded-xl bg-slate-50 p-3 text-sm leading-6 text-slate-600 dark:bg-slate-800/60 dark:text-slate-300">
                {{ __('فاتورة') }} <b>{{ __('100 ريال') }}</b> {{ __('تعطي') }} <b class="tabular-nums">{{ $n(floor(100 * $settings['earn_rate'])) }}</b> {{ __('نقطة =') }} <b class="tabular-nums">{{ number_format($back, 2) }}</b> {{ __('ريال') }}
                (<span dir="ltr">{{ rtrim(rtrim(number_format($back, 2), '0'), '.') }}%</span> {{ __('استرداد نقدي') }}).
                {{ \App\Platform\PosControls::words(__('النقاط تُكسب على المدفوع بغير النقاط، وتُستبدل في نقطة البيع كطريقة دفع والضريبة تبقى على كامل الفاتورة.'), __('النقاط تُكسب على المدفوع بغير النقاط، وتُستبدل كطريقة دفع والضريبة تبقى على كامل الفاتورة.')) }}
                {{ __('المرتجع يلغي نقاطه ويعيد النقاط المستبدلة.') }}
            </div>
        </div>

        {{-- الكاش باك (TAS-3373): مال مستقل عن النقاط بقيده الخاص (مصروف 5225 ↔ التزام 2112) --}}
        @php
            $cbForm = collect($cashback)->only(['rate', 'max_per_invoice', 'max_redeem_pct', 'expiry_days'])->all() + ['enabled' => (int) $cashback['enabled']];
            $pctOf = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%';
        @endphp
        <div class="card space-y-3" id="cashback">
            <div class="flex items-center justify-between gap-2">
                <div class="font-bold">{{ __('الكاش باك') }} @unless ($cashback['enabled'])<span class="badge">{{ __('موقوف') }}</span>@endunless</div>
                <button type="button" class="btn btn-ghost !px-3 !py-1.5 text-sm" onclick='openForm("dlg-cashback", {{ json_encode($cbForm) }}, "{{ route('loyalty.cashback') }}")'>{{ __('الإعداد') }}</button>
            </div>
            <p class="text-sm text-slate-500">{{ \App\Platform\PosControls::words(__('نسبة من مشتريات العميل تعود إليه رصيدًا ماليًا يستعمله في نقطة البيع، منفصلًا عن النقاط والقسائم، وفي هذا المتجر فقط.'), __('نسبة من مشتريات العميل تعود إليه رصيدًا ماليًا يستعمله في مشترياته التالية، منفصلًا عن النقاط والقسائم، وفي هذا المتجر فقط.')) }}</p>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('النسبة العامة') }}</dt><dd class="font-medium tabular-nums" dir="ltr">{{ $pctOf($cashback['rate']) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('نسب خاصة') }}</dt><dd class="font-medium">{{ __(':c تصنيف · :p صنف', ['c' => count($cashback['categories']), 'p' => count($cashback['products'])]) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('الحد الأعلى للفاتورة') }}</dt><dd class="font-medium tabular-nums">{{ $cashback['max_per_invoice'] > 0 ? number_format($cashback['max_per_invoice'], 2).' '.__('ريال') : __('بلا حد') }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('أقصى % من الفاتورة') }}</dt><dd class="font-medium tabular-nums" dir="ltr">{{ $cashback['max_redeem_pct'] }}%</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('صلاحية الكاش باك') }}</dt><dd class="font-medium">{{ $cashback['expiry_days'] ? __(':n يومًا', ['n' => $cashback['expiry_days']]) : __('لا ينتهي') }}</dd></div>
                <div class="flex justify-between gap-3 border-t border-slate-100 pt-2 dark:border-slate-800"><dt class="text-slate-500">{{ __('الالتزام القائم (ح/2112)') }}</dt><dd class="font-medium tabular-nums">{{ number_format($cbStats['liability'], 2) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('مكتسب هذا الشهر') }}</dt><dd class="font-medium tabular-nums">{{ number_format($cbStats['month'], 2) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('عملاء لديهم رصيد') }}</dt><dd class="font-medium tabular-nums">{{ $n($cbStats['members']) }}</dd></div>
            </dl>
        </div>

        {{-- مستويات العملاء: حسب مشتريات آخر 12 شهرًا، بخصم تلقائي ومضاعف نقاط --}}
        <div class="card space-y-3" id="tiers">
            <div class="flex items-center justify-between gap-2">
                <div class="font-bold">★ {{ __('مستويات العملاء') }}</div>
                @if ($tiers->count() < \App\Services\Loyalty::MAX_TIERS)<button type="button" class="btn btn-ghost !px-3 !py-1.5 text-sm" onclick='openForm("dlg-tier", {multiplier: 1})'>+ {{ __('مستوى') }}</button>@endif
            </div>
            @forelse ($tiers as $t)
                <div class="flex items-start justify-between gap-2 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700">
                    <div class="min-w-0">
                        <div class="font-semibold">{{ $t['name'] }} <span class="badge tabular-nums">{{ __(':n عميل', ['n' => $tierCounts[$t['key']] ?? 0]) }}</span></div>
                        <div class="mt-0.5 text-slate-500">{{ __('مشتريات :x ر.س فأكثر في آخر 12 شهرًا', ['x' => number_format($t['min'], 0)]) }}</div>
                        <div class="mt-0.5 text-xs text-slate-500">
                            @if ((float) $t['discount'] > 0){{ __('خصم :x% على كل فاتورة', ['x' => rtrim(rtrim(number_format($t['discount'], 2), '0'), '.')]) }}@endif
                            @if ((float) $t['discount'] > 0 && (float) $t['multiplier'] > 1) · @endif
                            @if ((float) $t['multiplier'] > 1){{ __('النقاط × :x', ['x' => rtrim(rtrim(number_format($t['multiplier'], 2), '0'), '.')]) }}@endif
                        </div>
                    </div>
                    <div class="flex shrink-0 gap-1">
                        <button type="button" class="act" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل') }}" onclick='openForm("dlg-tier", {{ json_encode(['name' => $t['name'], 'min' => $t['min'], 'discount' => (float) $t['discount'] ?: null, 'multiplier' => $t['multiplier']], JSON_UNESCAPED_UNICODE) }}, "{{ route('loyalty.tiers.update', $t['key']) }}")'><x-icon name="edit" class="size-4" /></button>
                        <form method="POST" action="{{ route('loyalty.tiers.destroy', $t['key']) }}" onsubmit="return confirm('{{ __('حذف هذا المستوى؟') }}')">@csrf @method('DELETE')<button class="act act-danger" title="{{ __('حذف') }}" aria-label="{{ __('حذف') }}"><x-icon name="trash" class="size-4" /></button></form>
                    </div>
                </div>
            @empty
                <p class="text-sm text-slate-500">{{ \App\Platform\PosControls::words(__('لا توجد مستويات. أضف مستويات مثل «فضي» و«ذهبي» يبلغها العميل بمشترياته في آخر 12 شهرًا، فيحصل على خصم تلقائي في نقطة البيع أو نقاط مضاعفة.'), __('لا توجد مستويات. أضف مستويات مثل «فضي» و«ذهبي» يبلغها العميل بمشترياته في آخر 12 شهرًا، فيحصل على خصم تلقائي أو نقاط مضاعفة.')) }}</p>
            @endforelse
        </div>

        {{-- فترات مضاعفة النقاط (TAS-3374): أعلى مضاعف ساري يُضرب في مضاعف المستوى --}}
        <div class="card space-y-3" id="boosts">
            <div class="flex items-center justify-between gap-2">
                <div class="font-bold">{{ __('مضاعفة النقاط') }}</div>
                @if (count($boosts) < \App\Services\Loyalty::MAX_BOOSTS)<button type="button" class="btn btn-ghost !px-3 !py-1.5 text-sm" onclick='openForm("dlg-boost", {multiplier: 2})'>+ {{ __('فترة') }}</button>@endif
            </div>
            @php
                $dayNames = [__('الأحد'), __('الاثنين'), __('الثلاثاء'), __('الأربعاء'), __('الخميس'), __('الجمعة'), __('السبت')];
                $today = now(config('app.display_timezone'))->toDateString();
            @endphp
            @forelse ($boosts as $b)
                <div class="flex items-start justify-between gap-2 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700">
                    <div class="min-w-0">
                        <div class="font-semibold">{{ $b['name'] }} <span class="badge tabular-nums" dir="ltr">×{{ rtrim(rtrim(number_format($b['multiplier'], 2), '0'), '.') }}</span>
                            @if ($b['to'] < $today)<span class="badge">{{ __('انتهت') }}</span>@elseif ($b['from'] <= $today)<span class="badge">{{ __('سارية') }}</span>@endif</div>
                        <div class="mt-0.5 text-slate-500"><span class="tabular-nums">{{ $b['from'] }}</span> — <span class="tabular-nums">{{ $b['to'] }}</span></div>
                        <div class="mt-0.5 text-xs text-slate-500">{{ $b['days'] ? implode(__('، '), array_map(fn ($d) => $dayNames[$d], $b['days'])) : __('كل الأيام') }}</div>
                    </div>
                    <div class="flex shrink-0 gap-1">
                        <button type="button" class="act" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل') }}" onclick='openForm("dlg-boost", {{ json_encode(['name' => $b['name'], 'from' => $b['from'], 'to' => $b['to'], 'multiplier' => $b['multiplier'], 'days[]' => array_map('strval', $b['days'])], JSON_UNESCAPED_UNICODE) }}, "{{ route('loyalty.boosts.update', $b['key']) }}")'><x-icon name="edit" class="size-4" /></button>
                        <form method="POST" action="{{ route('loyalty.boosts.destroy', $b['key']) }}" onsubmit="return confirm('{{ __('حذف هذه الفترة؟') }}')">@csrf @method('DELETE')<button class="act act-danger" title="{{ __('حذف') }}" aria-label="{{ __('حذف') }}"><x-icon name="trash" class="size-4" /></button></form>
                    </div>
                </div>
            @empty
                <p class="text-sm text-slate-500">{{ __('لا توجد فترات. أضف فترة مثل «أسبوع الافتتاح» أو «عطلة نهاية الأسبوع» يكسب فيها العملاء نقاطًا مضاعفة.') }}</p>
            @endforelse
        </div>

        {{-- أهداف الشراء: أكثر من هدف، لفترة أو على الفاتورة الواحدة --}}
        <div class="card space-y-3" id="goals">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="font-bold">🎯 {{ __('أهداف الشراء وبطاقات الأختام') }}</div>
                @if (count($goals) < \App\Services\CustomerGoals::MAX_GOALS)
                    <span class="flex gap-1">
                        <button type="button" class="btn btn-ghost whitespace-nowrap !px-3 !py-1.5 text-sm" onclick='openForm("dlg-goal", {metric: "visits", period: "lifetime", type: "voucher", scope: "all", active: 1, per_day: 1, min_basis: "invoice"})'>+ {{ __('بطاقة أختام') }}</button>
                        <button type="button" class="btn btn-ghost whitespace-nowrap !px-3 !py-1.5 text-sm" onclick='openForm("dlg-goal", {metric: "spend", period: "month", type: "voucher", scope: "all", active: 1})'>+ {{ __('هدف') }}</button>
                    </span>
                @endif
            </div>
            @forelse ($goals as $g)
                <div class="rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-semibold">{{ $g['metric'] !== 'spend' ? '🎟 ' : '' }}{{ $g['name'] ?: ($g['metric'] === 'spend' ? __('هدف :amount ر.س', ['amount' => number_format($g['amount'], 0)]) : __('بطاقة :amount', ['amount' => \App\Services\CustomerGoals::amountLabel($g)])) }}
                                @unless ($g['active'])<span class="badge">{{ __('موقوف') }}</span>@endunless
                                @if ($g['period'] === 'range' && $g['to'] && $g['to'] < now(config('app.display_timezone'))->toDateString())<span class="badge">{{ __('انتهت فترته') }}</span>@endif
                            </div>
                            <div class="mt-0.5 text-slate-500">{{ \App\Services\CustomerGoals::amountLabel($g) }}@if ($g['metric'] === 'visits' && $g['per_day']) {{ __('(زيارة واحدة يوميًا)') }}@endif @if ($g['metric'] === 'visits' && $g['min'] > 0) {{ $g['per_day'] && $g['min_basis'] === 'day' ? __('(مشتريات اليوم :x ر.س فأكثر)', ['x' => number_format($g['min'], 0)]) : __('(فاتورة :x ر.س فأكثر)', ['x' => number_format($g['min'], 0)]) }}@endif
                                @if ($g['metric'] === 'items') {{ __('من') }} {{ match ($g['scope']) { 'categories' => $categories->whereIn('id', $g['ids'])->pluck('name')->join('، '), 'products' => $products->whereIn('id', $g['ids'])->pluck('name')->join('، '), default => __('كل الأصناف') } }}@endif · {{ $g['period'] === 'range' ? __('من :from إلى :to', ['from' => $g['from'], 'to' => $g['to']]) : __(\App\Services\CustomerGoals::PERIODS[$g['period']]) }} ← {{ \App\Services\CustomerGoals::rewardLabel($g) }}</div>
                            <div class="mt-0.5 text-xs text-slate-500">{{ __('مكافآت صُرفت: :n', ['n' => $goalStats[$g['key']] ?? 0]) }}</div>
                        </div>
                        <div class="flex shrink-0 gap-1">
                            <button type="button" class="act" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل') }}" onclick='openForm("dlg-goal", {{ json_encode(['name' => $g['name'], 'metric' => $g['metric'], 'min' => $g['min'] ?: null, 'per_day' => (int) $g['per_day'], 'min_basis' => $g['min_basis'], 'scope' => $g['scope'], 'category_ids[]' => $g['scope'] === 'categories' ? array_map('strval', $g['ids']) : [], 'product_ids[]' => $g['scope'] === 'products' ? array_map('strval', $g['ids']) : [], 'amount' => $g['amount'], 'period' => $g['period'], 'from' => $g['from'], 'to' => $g['to'], 'type' => $g['type'], 'reward' => $g['reward'], 'reward_product_id' => $g['product_id'], 'active' => (int) $g['active']]) }}, "{{ route('loyalty.goals.update', $g['key']) }}")'><x-icon name="edit" class="size-4" /></button>
                            <form method="POST" action="{{ route('loyalty.goals.destroy', $g['key']) }}" onsubmit="return confirm('{{ __('حذف هذا الهدف؟') }}')">@csrf @method('DELETE')<button class="act act-danger" title="{{ __('حذف') }}" aria-label="{{ __('حذف') }}"><x-icon name="trash" class="size-4" /></button></form>
                        </div>
                    </div>
                </div>
            @empty
                <p class="text-sm text-slate-500">{{ __('لا توجد أهداف. أضف هدفًا يكافئ العميل عند بلوغ مبلغ مشتريات، أو بطاقة أختام تكافئه بعد عدد من الزيارات أو القطع (مثل: اشترِ 9 واحصل على العاشرة هدية).') }}</p>
            @endforelse
        </div>

        {{-- الإحالة بالعمولة (TAS-2974): العميل يسوّق للمتجر برمزه أو رابطه أو بطاقته، ويكسب نقاطًا عن كل عميل جديد --}}
        @php
            $refForm = $referral + ['on' => (int) $referral['on']];
            $refRule = match ($referral['reward']) {
                'fixed' => __(':n نقطة عن كل عميل جديد', ['n' => $n($referral['points'])]),
                'first_pct' => __(':pct% من أول طلب نقاطًا', ['pct' => rtrim(rtrim(number_format($referral['pct'], 2), '0'), '.')]),
                default => __(':pct% من طلباته خلال :days يومًا', ['pct' => rtrim(rtrim(number_format($referral['pct'], 2), '0'), '.'), 'days' => $referral['days']]),
            };
        @endphp
        <div class="card space-y-3" id="referral">
            <div class="flex items-center justify-between gap-2">
                <div class="font-bold">🤝 {{ __('برنامج الإحالة') }} @unless ($referral['on'])<span class="badge">{{ __('موقوف') }}</span>@endunless</div>
                <button type="button" class="btn btn-ghost !px-3 !py-1.5 text-sm" onclick='openForm("dlg-referral", {{ json_encode($refForm) }}, "{{ route('loyalty.referral') }}"); refReward({{ json_encode($referral['reward']) }})'>{{ __('الإعداد') }}</button>
            </div>
            <p class="text-sm text-slate-500">{{ __('لكل عميل رمز ورابط في بطاقته وحسابه بالمتجر. حين يطلب عميل جديد من المتجر الإلكتروني برابطه أو بتصوير بطاقته، يكسب صاحب البطاقة نقاطًا عند اكتمال الطلب، وتُسحب إن أُرجع.') }}</p>
            <dl class="space-y-1.5 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('المكافأة') }}</dt><dd class="text-end font-medium">{{ $refRule }}</dd></div>
                @if ($referral['new_bonus'] > 0)<div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('ترحيب العميل الجديد') }}</dt><dd class="font-medium tabular-nums">{{ trans_choice('{1} نقطة واحدة|{2} نقطتان|[3,10] :count نقاط|[11,*] :count نقطة', $referral['new_bonus'], ['count' => $n($referral['new_bonus'])]) }}</dd></div>@endif
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('الحد الشهري للمحيل') }}</dt><dd class="font-medium tabular-nums">{{ $referral['monthly_cap'] > 0 ? __(':n نقطة', ['n' => $n($referral['monthly_cap'])]) : __('بلا حد') }}</dd></div>
                @if ($referral['min_order'] > 0)<div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('أقل قيمة للطلب') }}</dt><dd class="font-medium tabular-nums">{{ number_format($referral['min_order'], 2) }}</dd></div>@endif
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('تحويل النقاط إلى مال') }}</dt><dd class="text-end font-medium">{{ $referral['cashout'] ? __(\App\Services\Referrals::CASHOUT_TO[$referral['cashout_to']]).' · '.__(':v للنقطة', ['v' => number_format(\App\Services\ReferralCashouts::unit(auth()->user()->establishment), 2)]) : __('غير متاح') }}</dd></div>
            </dl>
            <div class="grid grid-cols-3 gap-2 border-t border-slate-200 pt-3 text-center text-sm dark:border-slate-700">
                <div><div class="text-lg font-bold tabular-nums">{{ $n($refTotals['referred']) }}</div><div class="text-xs text-slate-500">{{ __('عميل مُحال') }}</div></div>
                <div><div class="text-lg font-bold tabular-nums">{{ number_format($refTotals['sales'], 0) }}</div><div class="text-xs text-slate-500">{{ __('مبيعاتهم') }}</div></div>
                <div><div class="text-lg font-bold tabular-nums">{{ $n($refTotals['points']) }}</div><div class="text-xs text-slate-500">{{ __('نقاط المحيلين') }}</div></div>
            </div>
        </div>
        </div>

        <div class="card overflow-x-auto xl:col-span-2">
            <div class="mb-3 font-bold">{{ __('آخر الحركات') }}</div>
            <table class="table">
                <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('العميل') }}</th><th>{{ __('الحركة') }}</th><th>{{ __('المستند') }}</th><th class="text-end">{{ __('النقاط') }}</th><th class="text-end">{{ __('القيمة') }}</th></tr></thead>
                <tbody>
                @forelse ($recent as $t)
                    <tr>
                        <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $t->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td>
                        <td><a href="{{ route('parties.show', $t->party) }}" class="hover:underline">{{ $t->party?->name }}</a></td>
                        <td>{{ __($t->label()) }}@if ($t->note)<div class="text-xs text-slate-500">{{ $t->note }}</div>@endif</td>
                        <td dir="ltr" class="text-start">@if ($t->invoice)<a href="{{ route('invoices.show', $t->invoice) }}" class="hover:underline">{{ $t->invoice->number }}</a>@elseif ($t->onlineOrder)<a href="{{ route('online-orders.show', $t->onlineOrder) }}" class="hover:underline">{{ $t->onlineOrder->number }}</a>@else<span class="text-slate-400">—</span>@endif</td>
                        <td @class(['text-end font-semibold tabular-nums', 'text-emerald-600 dark:text-emerald-400' => $t->points > 0, 'text-rose-600 dark:text-rose-400' => $t->points < 0])><bdi dir="ltr">{{ ($t->points > 0 ? '+' : '').$n($t->points) }}</bdi></td>
                        <td class="text-end tabular-nums">{{ number_format((float) $t->value, 2) }}</td>
                    </tr>
                @empty
                    <x-empty-row cols="6">{{ __('لا توجد حركات نقاط بعد.') }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($top->isNotEmpty())
        <div class="card mt-6 overflow-x-auto">
            <div class="mb-3 font-bold">{{ __('أعلى العملاء رصيدًا') }}</div>
            <table class="table">
                <thead><tr><th>{{ __('العميل') }}</th><th>{{ __('الجوال') }}</th><th class="text-end">{{ __('النقاط') }}</th><th class="text-end">{{ __('القيمة') }}</th></tr></thead>
                <tbody>
                @foreach ($top as $p)
                    <tr>
                        <td><a href="{{ route('parties.show', $p) }}" class="font-medium hover:underline">{{ $p->name }}</a></td>
                        <td dir="ltr" class="text-start text-slate-500">{{ $p->phone }}</td>
                        <td class="text-end font-semibold tabular-nums">{{ $n($p->loyalty_points) }}</td>
                        <td class="text-end tabular-nums">{{ number_format($p->loyalty_points * $settings['point_value'], 2) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($referrers->isNotEmpty())
        <div class="card mt-6 overflow-x-auto" id="referrers">
            <div class="mb-3 font-bold">{{ __('المحيلون') }}</div>
            <table class="table">
                <thead><tr><th>{{ __('العميل') }}</th><th>{{ __('الرمز') }}</th><th class="text-end">{{ __('عملاء جدد') }}</th><th class="text-end">{{ __('طلبات مكتملة') }}</th><th class="text-end">{{ __('المبيعات') }}</th><th class="text-end">{{ __('النقاط') }}</th></tr></thead>
                <tbody>
                @foreach ($referrers as $r)
                    <tr>
                        <td><a href="{{ route('parties.show', $r->party) }}" class="font-medium hover:underline">{{ $r->party->name }}</a><div dir="ltr" class="text-start text-xs text-slate-500">{{ $r->party->phone }}</div></td>
                        <td dir="ltr" class="text-start font-mono text-xs">{{ $r->party->referral_code ?? '—' }}</td>
                        <td class="text-end tabular-nums">{{ $n($r->customers) }}</td>
                        <td class="text-end tabular-nums">{{ $n($r->orders) }}</td>
                        <td class="text-end tabular-nums">{{ number_format($r->sales, 2) }}</td>
                        <td class="text-end font-semibold tabular-nums"><bdi dir="ltr">{{ $n($r->points) }}</bdi></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($cashouts->isNotEmpty())
        <div class="card mt-6 overflow-x-auto" id="cashouts">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div class="font-bold">{{ __('تحويل نقاط الإحالة') }} @if ($cashoutTotals['pending'])<span class="badge badge-warn">{{ __(':n بانتظار الاعتماد', ['n' => $cashoutTotals['pending']]) }}</span>@endif</div>
                <div class="text-sm text-slate-500">{{ __('رصيد شراء :a · سحب نقدي :b', ['a' => number_format($cashoutTotals['credit'], 2), 'b' => number_format($cashoutTotals['cash'], 2)]) }}</div>
            </div>
            <table class="table">
                <thead><tr><th>{{ __('العميل') }}</th><th>{{ __('النوع') }}</th><th class="text-end">{{ __('النقاط') }}</th><th class="text-end">{{ __('المبلغ') }}</th><th>{{ __('الآيبان') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                <tbody>
                @foreach ($cashouts as $c)
                    @php $coInfo = [$c->party->name, __(':n نقطة', ['n' => $n($c->points)]), number_format((float) $c->amount, 2), $c->iban ? trim(chunk_split($c->iban, 4, ' ')) : null]; @endphp
                    <tr data-cashout-row="{{ $c->status }}">
                        <td><a href="{{ route('parties.show', $c->party) }}" class="font-medium hover:underline">{{ $c->party->name }}</a><div class="text-xs text-slate-500">{{ $c->created_at->tz(config('app.display_timezone'))->format('Y-m-d H:i') }}</div></td>
                        <td>{{ $c->kindLabel() }}</td>
                        <td class="text-end tabular-nums">{{ $n($c->points) }}</td>
                        <td class="text-end font-semibold tabular-nums">{{ number_format((float) $c->amount, 2) }}</td>
                        <td dir="ltr" class="text-start font-mono text-xs">{{ $c->iban ? trim(chunk_split($c->iban, 4, ' ')) : '—' }}@if ($c->iban && $c->holder)<div class="font-sans text-slate-500" dir="auto">{{ $c->holder }}</div>@endif</td>
                        <td><span class="badge {{ \App\Models\PointCashout::TONES[$c->status] ?? '' }}">{{ $c->statusLabel() }}</span>@if ($c->reject_reason)<div class="mt-1 text-xs text-slate-500">{{ $c->reject_reason }}</div>@endif</td>
                        <td class="whitespace-nowrap text-end text-sm">
                            @if ($c->status === 'pending')
                                @can('manage-cash')<button type="button" class="btn btn-primary !px-3 !py-1.5" onclick='openForm("dlg-cashout-pay", {}, @json(route('loyalty.cashouts.pay', $c))); coInfo("dlg-cashout-pay", @json($coInfo))'>{{ __('دفع') }}</button>@endcan
                                <button type="button" class="btn btn-ghost !px-3 !py-1.5 text-rose-600" onclick='openForm("dlg-cashout-reject", {}, @json(route('loyalty.cashouts.reject', $c))); coInfo("dlg-cashout-reject", @json($coInfo))'>{{ __('رفض') }}</button>
                            @elseif ($c->giftCard)
                                <a class="hover:underline" href="{{ route('gift-cards.show', $c->giftCard) }}">{{ $c->giftCard->code }}</a>
                            @elseif ($c->decider)
                                <span class="text-xs text-slate-500">{{ $c->decider->name }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <x-form-dialog id="dlg-referral" :label="__('برنامج الإحالة')" :action="route('loyalty.referral')">
        <label class="fd-check sm:col-span-2"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1"><span><span class="block font-medium">{{ __('الإحالة مفعّلة') }}</span><span class="text-xs text-slate-500">{{ __('تعمل مع برنامج الولاء في المتجر الإلكتروني') }}</span></span></label>
        <div class="sm:col-span-2"><label class="label">{{ __('نوع المكافأة') }}</label>
            <select name="reward" class="input" required onchange="refReward(this.value)">@foreach (\App\Services\Referrals::REWARDS as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach</select></div>
        <div data-r="fixed"><label class="label">{{ __('نقاط عن كل عميل جديد') }}</label><input name="points" type="number" min="0" step="1" class="input tabular-nums"></div>
        <div data-r="pct" hidden><label class="label">{{ __('النسبة %') }}</label><input name="pct" type="number" min="0" max="100" step="0.5" class="input tabular-nums">
            <p class="mt-1 text-xs text-slate-500">{{ __('من قيمة المنتجات، تُمنح نقاطًا بقيمتها حسب قيمة النقطة') }}</p></div>
        <div data-r="period_pct" hidden><label class="label">{{ __('المدة بالأيام') }}</label><input name="days" type="number" min="1" max="3650" step="1" class="input tabular-nums"></div>
        <div><label class="label">{{ __('نقاط ترحيب للعميل الجديد') }}</label><input name="new_bonus" type="number" min="0" step="1" class="input tabular-nums" placeholder="0"></div>
        <div><label class="label">{{ __('الحد الشهري للمحيل (نقاط، 0 = بلا حد)') }}</label><input name="monthly_cap" type="number" min="0" step="1" class="input tabular-nums" placeholder="0"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('أقل قيمة للطلب (ر.س)') }}</label><input name="min_order" type="number" min="0" step="1" class="input tabular-nums" placeholder="0"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('لا تُحتسب إحالة العميل لنفسه، ولا العميل الذي له طلبات أو فواتير سابقة.') }}</p>
        <div class="fd-sec sm:col-span-2">{{ __('تحويل النقاط إلى مال') }}</div>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="cashout" value="0"><input type="checkbox" name="cashout" value="1"><span><span class="block font-medium">{{ __('يحوّل العميل نقاط الإحالة إلى مال') }}</span><span class="text-xs text-slate-500">{{ __('من حسابه في المتجر الإلكتروني. نقاط المشتريات لا تتحول.') }}</span></span></label>
        <div class="sm:col-span-2"><label class="label">{{ __('التحويل إلى') }}</label>
            <select name="cashout_to" class="input">@foreach (\App\Services\Referrals::CASHOUT_TO as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('رصيد الشراء فوري في بطاقة رصيد باسم العميل. والسحب النقدي طلب تعتمده هنا وتدفعه من الصندوق.'), __('رصيد الشراء فوري في بطاقة رصيد باسم العميل. والسحب النقدي طلب تعتمده هنا وتدفعه للعميل.')) }}</p></div>
        <div><label class="label">{{ __('قيمة النقطة عند التحويل (ر.س)') }}</label><input name="cashout_value" type="number" min="0" max="1000" step="0.0001" class="input tabular-nums" placeholder="{{ number_format($settings['point_value'], 2) }}">
            <p class="mt-1 text-xs text-slate-500">{{ __('اتركها فارغة لتكون قيمة النقطة في البرنامج') }}</p></div>
        <div><label class="label">{{ __('أقل عدد نقاط للتحويل') }}</label><input name="cashout_min" type="number" min="1" step="1" class="input tabular-nums"></div>
    </x-form-dialog>

    {{-- صرف نقاط الإحالة (TAS-2974): دفع طلب السحب من صندوق، أو رفضه بسبب يراه العميل --}}
    <x-form-dialog id="dlg-cashout-pay" :label="__('صرف نقاط إحالة')" :title="__('صرف نقاط إحالة')" :submit="__('دفع')" :action="'#'" wide>
        <div class="text-sm sm:col-span-2" data-co-info></div>
        @include('partials.pay-fields', ['prefix' => 'co'])
    </x-form-dialog>
    <x-form-dialog id="dlg-cashout-reject" :label="__('رفض طلب السحب')" :title="__('رفض طلب السحب')" :submit="__('رفض')" :action="'#'">
        <div class="text-sm sm:col-span-2" data-co-info></div>
        <div class="sm:col-span-2"><label class="label" for="cor-reason">{{ __('سبب الرفض') }}</label><input id="cor-reason" name="reason" class="input" required minlength="3" maxlength="255" placeholder="{{ __('مثال: الآيبان غير صحيح') }}"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('يرى العميل السبب في حسابه، وتبقى النقاط في رصيده.') }}</p>
    </x-form-dialog>

    <x-form-dialog id="dlg-rules" :label="__('قواعد البرنامج')" :action="route('loyalty.update')">
        <label class="fd-check sm:col-span-2"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1"><span><span class="block font-medium">{{ __('البرنامج مفعّل') }}</span><span class="text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('يكسب العملاء النقاط ويستبدلونها في نقطة البيع'), __('يكسب العملاء النقاط ويستبدلونها في مشترياتهم')) }}</span></span></label>
        <div><label class="label">{{ __('نقاط لكل ريال') }}</label><input name="earn_rate" type="number" step="0.01" min="0" class="input tabular-nums" required></div>
        <div><label class="label">{{ __('قيمة النقطة (ريال)') }}</label><input name="point_value" type="number" step="0.0001" min="0.0001" class="input tabular-nums" required></div>
        <div><label class="label">{{ __('أقل رصيد للاستبدال') }}</label><input name="min_redeem" type="number" min="0" class="input tabular-nums" required></div>
        <div><label class="label">{{ __('أقصى % من الفاتورة') }}</label><input name="max_redeem_pct" type="number" min="1" max="100" class="input tabular-nums" required></div>
        <div class="sm:col-span-2"><label class="label">{{ __('صلاحية النقاط (شهور، 0 = لا تنتهي)') }}</label><input name="expiry_months" type="number" min="0" max="120" class="input tabular-nums" required></div>
        <div class="sm:col-span-2">
            <label class="label">{{ __('🎂 هدية عيد الميلاد (نقاط، 0 = بدون)') }}</label>
            <input name="birthday_points" type="number" min="0" class="input tabular-nums">
            <p class="mt-1 text-xs text-slate-500">{{ __('تُضاف تلقائيًا صباح يوم ميلاد العميل (الأفراد بتاريخ ميلاد)، مرة في السنة') }}. {{ __('اكتب {points} في رسالة التهنئة.') }}</p>
        </div>
        <div class="sm:col-span-2">
            <label class="label">{{ __('مكافأة التسجيل (نقاط، 0 = بدون)') }}</label>
            <input name="signup_points" type="number" min="0" class="input tabular-nums">
            <p class="mt-1 text-xs text-slate-500">{{ __('تُضاف مرة واحدة حين يسجّل العميل في متجرك الإلكتروني أو يربط حسابه به أول مرة.') }}</p>
        </div>
    </x-form-dialog>

    <x-form-dialog id="dlg-rates" :label="__('نقاط الأصناف والتصنيفات')" :action="route('loyalty.rates')">
        @if ($categories->isNotEmpty())
        <div class="sm:col-span-2"><label class="label">{{ __('نقاط لكل ريال للتصنيف (فارغ = العامة)') }}</label>
            <div class="grid max-h-48 gap-1 overflow-y-auto rounded-xl border border-slate-200 p-2 sm:grid-cols-2 dark:border-slate-700">@foreach ($categories as $i => $c)<label class="flex items-center justify-between gap-2 rounded px-1 text-sm"><span class="truncate">{{ $c->name }}</span><input type="hidden" name="categories[{{ $i }}][id]" value="{{ $c->id }}"><input name="categories[{{ $i }}][rate]" type="number" min="0" max="100" step="0.01" value="{{ $settings['categories'][$c->id] ?? '' }}" class="input w-24 !py-1 tabular-nums" placeholder="{{ __('العامة') }}" aria-label="{{ __('نقاط لكل ريال') }}"></label>@endforeach</div></div>
        @endif
        <div class="sm:col-span-2"><label class="label">{{ __('نقاط لكل ريال للصنف (تغلب التصنيف)') }}</label>
            <div class="space-y-1.5">
                @foreach ([...collect($settings['products'])->map(fn ($r, $id) => ['id' => $id, 'rate' => $r])->values()->all(), ...array_fill(0, 3, ['id' => null, 'rate' => null])] as $i => $row)
                    <div class="flex gap-2"><select name="products[{{ $i }}][id]" class="input min-w-0 flex-1 !py-1" aria-label="{{ __('الصنف') }}"><option value="">{{ __('— اختر صنفًا —') }}</option>@foreach ($products as $pr)<option value="{{ $pr->id }}" @selected($row['id'] == $pr->id)>{{ $pr->name }}</option>@endforeach</select><input name="products[{{ $i }}][rate]" type="number" min="0" max="100" step="0.01" value="{{ $row['rate'] }}" class="input w-24 !py-1 tabular-nums" placeholder="0" aria-label="{{ __('نقاط لكل ريال') }}"></div>
                @endforeach
            </div>
        </div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ \App\Platform\PosControls::words(__('نقاط الصنف إن حُددت، وإلا نقاط تصنيفه، وإلا النسبة العامة. اكتب 0 لصنف لا يكسب نقاطًا. الحساب نفسه في نقطة البيع والمتجر الإلكتروني، ويُضرب في مضاعف المستوى والفترة.'), __('نقاط الصنف إن حُددت، وإلا نقاط تصنيفه، وإلا النسبة العامة. اكتب 0 لصنف لا يكسب نقاطًا. ويُضرب الحساب في مضاعف المستوى والفترة.')) }}</p>
    </x-form-dialog>

    <x-form-dialog id="dlg-boost" :label="__('فترة مضاعفة النقاط')" :action="route('loyalty.boosts.store')">
        <div class="sm:col-span-2"><label class="label">{{ __('اسم الفترة') }}</label><input name="name" class="input" maxlength="40" required placeholder="{{ __('مثل: أسبوع الافتتاح') }}"></div>
        <div><label class="label">{{ __('من') }}</label><input name="from" type="date" class="input" required></div>
        <div><label class="label">{{ __('إلى') }}</label><input name="to" type="date" class="input" required></div>
        <div class="sm:col-span-2"><label class="label">{{ __('مضاعف النقاط') }}</label><input name="multiplier" type="number" min="1.25" max="10" step="0.25" class="input tabular-nums" required></div>
        <div class="sm:col-span-2"><span class="label">{{ __('الأيام (لا شيء = كل الأيام)') }}</span>
            <div class="flex flex-wrap gap-1.5">@foreach ($dayNames as $d => $dn)<label class="flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100"><input type="checkbox" name="days[]" value="{{ $d }}" class="rounded"> {{ $dn }}</label>@endforeach</div></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('تُضرب نقاط كل فاتورة في الفترة بأعلى مضاعف ساري، ثم في مضاعف مستوى العميل.') }}</p>
    </x-form-dialog>

    <x-form-dialog id="dlg-cashback" :label="__('الكاش باك')" :action="route('loyalty.cashback')">
        <label class="fd-check sm:col-span-2"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1"><span><span class="block font-medium">{{ __('الكاش باك مفعّل') }}</span><span class="text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('يكسبه العملاء المسجلون من مشترياتهم ويستعملونه في نقطة البيع'), __('يكسبه العملاء المسجلون من مشترياتهم ويستعملونه في مشترياتهم التالية')) }}</span></span></label>
        <div><label class="label">{{ __('النسبة العامة %') }}</label><input name="rate" type="number" step="0.01" min="0" max="100" class="input tabular-nums" required></div>
        <div><label class="label">{{ __('الحد الأعلى للفاتورة (ريال، 0 = بلا حد)') }}</label><input name="max_per_invoice" type="number" step="0.01" min="0" class="input tabular-nums"></div>
        <div><label class="label">{{ __('أقصى % من الفاتورة') }}</label><input name="max_redeem_pct" type="number" min="1" max="100" class="input tabular-nums" required></div>
        <div><label class="label">{{ __('الصلاحية (أيام، 0 = لا ينتهي)') }}</label><input name="expiry_days" type="number" min="0" max="3650" class="input tabular-nums" required></div>
        @if ($categories->isNotEmpty())
        <div class="sm:col-span-2"><label class="label">{{ __('نسبة التصنيف % (فارغ = العامة)') }}</label>
            <div class="grid max-h-48 gap-1 overflow-y-auto rounded-xl border border-slate-200 p-2 sm:grid-cols-2 dark:border-slate-700">@foreach ($categories as $i => $c)<label class="flex items-center justify-between gap-2 rounded px-1 text-sm"><span class="truncate">{{ $c->name }}</span><input type="hidden" name="categories[{{ $i }}][id]" value="{{ $c->id }}"><input name="categories[{{ $i }}][rate]" type="number" min="0" max="100" step="0.01" value="{{ $cashback['categories'][$c->id] ?? '' }}" class="input w-24 !py-1 tabular-nums" placeholder="{{ __('العامة') }}" aria-label="{{ __('النسبة') }}"></label>@endforeach</div></div>
        @endif
        <div class="sm:col-span-2"><label class="label">{{ __('نسبة الصنف % (تغلب نسبة التصنيف)') }}</label>
            <div class="space-y-1.5">
                @foreach ([...collect($cashback['products'])->map(fn ($r, $id) => ['id' => $id, 'rate' => $r])->values()->all(), ...array_fill(0, 3, ['id' => null, 'rate' => null])] as $i => $row)
                    <div class="flex gap-2"><select name="products[{{ $i }}][id]" class="input min-w-0 flex-1 !py-1" aria-label="{{ __('الصنف') }}"><option value="">{{ __('— اختر صنفًا —') }}</option>@foreach ($products as $pr)<option value="{{ $pr->id }}" @selected($row['id'] == $pr->id)>{{ $pr->name }}</option>@endforeach</select><input name="products[{{ $i }}][rate]" type="number" min="0" max="100" step="0.01" value="{{ $row['rate'] }}" class="input w-24 !py-1 tabular-nums" placeholder="%" aria-label="{{ __('النسبة') }}"></div>
                @endforeach
            </div>
        </div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('يُحسب على المدفوع بغير الكاش باك والنقاط: نسبة الصنف إن حُددت، وإلا نسبة تصنيفه، وإلا النسبة العامة. المرتجع يلغي الكاش باك المكتسب ويعيد المستعمل، وكل دفعة تنتهي بعد مدة الصلاحية.') }}</p>
    </x-form-dialog>

    <x-form-dialog id="dlg-tier" :label="__('مستوى عملاء')" :action="route('loyalty.tiers.store')">
        <div class="sm:col-span-2"><label class="label">{{ __('اسم المستوى') }}</label><input name="name" class="input" maxlength="30" required placeholder="{{ __('مثل: ذهبي') }}"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('مشتريات آخر 12 شهرًا (ر.س) فأكثر') }}</label><input name="min" type="number" min="1" step="1" class="input tabular-nums" required></div>
        <div><label class="label">{{ __('نسبة الخصم % (اختياري)') }}</label><input name="discount" type="number" min="0" max="50" step="0.5" class="input tabular-nums" placeholder="0"></div>
        <div><label class="label">{{ __('مضاعف النقاط') }}</label><input name="multiplier" type="number" min="1" max="10" step="0.25" class="input tabular-nums" placeholder="1"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ \App\Platform\PosControls::words(__('يُحسب المستوى تلقائيًا من صافي مشتريات العميل (المبيعات ناقص المرتجعات) في آخر 12 شهرًا. الخصم يُطبَّق في نقطة البيع مثل العروض الترويجية: يُختار الأفضل للعميل بلا تراكم، ولا يُطبَّق على السعر المعدّل يدويًا. ومضاعف النقاط يضرب نقاط كل فاتورة.'), __('يُحسب المستوى تلقائيًا من صافي مشتريات العميل (المبيعات ناقص المرتجعات) في آخر 12 شهرًا. الخصم يُطبَّق مثل العروض الترويجية: يُختار الأفضل للعميل بلا تراكم، ولا يُطبَّق على السعر المعدّل يدويًا. ومضاعف النقاط يضرب نقاط كل فاتورة.')) }}</p>
    </x-form-dialog>

    <x-form-dialog id="dlg-goal" :label="__('هدف أو بطاقة أختام')" :action="route('loyalty.goals.store')">
        <div class="sm:col-span-2"><label class="label">{{ __('النوع') }}</label><select name="metric" class="input" data-on-open onchange="goalMetric(this.value)">@foreach (\App\Services\CustomerGoals::METRICS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div class="sm:col-span-2"><label class="label">{{ __('الاسم (اختياري)') }}</label><input name="name" class="input" maxlength="60" placeholder="{{ __('مثل: بطاقة القهوة، أو هدف رمضان') }}"></div>
        <div><label class="label" id="goalAmtLabel">{{ __('مبلغ الهدف (ر.س)') }}</label><input name="amount" type="number" min="1" step="1" class="input tabular-nums" required></div>
        <div data-m="visits" hidden><label class="label">{{ __('الحد الأدنى للزيارة (ر.س، اختياري)') }}</label><input name="min" type="number" min="0" step="1" class="input tabular-nums" placeholder="{{ __('أي قيمة') }}"></div>
        {{-- زيارة واحدة في اليوم مهما تعددت الفواتير، والحد الأدنى بالفاتورة الواحدة أو بمجموع اليوم (TAS-3407) --}}
        <div data-m="visits" hidden class="sm:col-span-2"><input type="hidden" name="per_day" value="0"><label class="flex items-start gap-2 text-sm"><input type="checkbox" name="per_day" value="1" class="mt-1"> <span>{{ __('زيارة واحدة في اليوم مهما تعددت الفواتير') }}<span class="block text-xs text-slate-500">{{ __('بدونها تُحسب كل فاتورة زيارة.') }}</span></span></label></div>
        <div data-m="visits" hidden class="sm:col-span-2"><label class="label">{{ __('يُحسب الحد الأدنى') }}</label><select name="min_basis" class="input"><option value="invoice">{{ __('بالفاتورة الواحدة') }}</option><option value="day">{{ __('بمجموع مشتريات اليوم') }}</option></select></div>
        <div data-m="items" hidden><label class="label">{{ __('الأصناف المحسوبة') }}</label><select name="scope" class="input" onchange="goalScope(this.value)"><option value="all">{{ __('كل الأصناف') }}</option><option value="categories">{{ __('تصنيفات محددة') }}</option><option value="products">{{ __('أصناف محددة') }}</option></select></div>
        <div data-s="categories" hidden class="sm:col-span-2"><label class="label">{{ __('التصنيفات') }}</label><div class="flex max-h-32 flex-wrap gap-2 overflow-y-auto">@foreach ($categories as $c)<label class="flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-sm dark:border-slate-700"><input type="checkbox" name="category_ids[]" value="{{ $c->id }}"> {{ $c->name }}</label>@endforeach</div></div>
        <div data-s="products" hidden class="sm:col-span-2"><label class="label">{{ __('الأصناف') }}</label>
            <input class="input mb-2 !py-1 text-sm" placeholder="{{ __('بحث…') }}" oninput="this.nextElementSibling.querySelectorAll('label').forEach(l => l.hidden = !l.textContent.toLowerCase().includes(this.value.toLowerCase()))">
            <div class="grid max-h-40 gap-1 overflow-y-auto rounded-xl border border-slate-200 p-2 sm:grid-cols-2 dark:border-slate-700">@foreach ($products as $pr)<label class="flex items-center gap-2 rounded px-1 text-sm hover:bg-slate-50 dark:hover:bg-slate-800"><input type="checkbox" name="product_ids[]" value="{{ $pr->id }}"> <span class="truncate">{{ $pr->name }}</span></label>@endforeach</div></div>
        <div><label class="label">{{ __('يُحسب') }}</label><select required name="period" class="input">@foreach (\App\Services\CustomerGoals::PERIODS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div class="hidden [form:has(select[name=period]_option[value=range]:checked)_&]:block"><label class="label">{{ __('من') }} <span class="text-rose-500">*</span></label><input name="from" type="date" class="input"></div>
        <div class="hidden [form:has(select[name=period]_option[value=range]:checked)_&]:block"><label class="label">{{ __('إلى') }} <span class="text-rose-500">*</span></label><input name="to" type="date" class="input"></div>
        <div><label class="label">{{ __('المكافأة') }}</label><select required name="type" class="input"><option value="voucher">{{ __('قسيمة (ر.س)') }}</option><option value="points">{{ __('نقاط ولاء') }}</option><option value="item">{{ __('صنف مجاني') }}</option></select></div>
        <div><label class="label"><span class="[form:has(select[name=type]_option[value=item]:checked)_&]:hidden">{{ __('قيمة المكافأة') }}</span><span class="hidden [form:has(select[name=type]_option[value=item]:checked)_&]:inline">{{ __('الكمية المجانية') }}</span></label><input name="reward" type="number" min="1" step="1" class="input tabular-nums" required></div>
        {{-- صنف مجاني (TAS-3407): يبقى للعميل حتى يستبدله في نقطة البيع --}}
        <div class="hidden sm:col-span-2 [form:has(select[name=type]_option[value=item]:checked)_&]:block"><label class="label">{{ __('الصنف المجاني') }} <span class="text-rose-500">*</span></label><select name="reward_product_id" class="input"><option value="">{{ __('اختر الصنف') }}</option>@foreach ($products as $pr)<option value="{{ $pr->id }}">{{ $pr->name }}</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('عند اكتمال البطاقة تُحفظ المكافأة للعميل، ويضيفها الكاشير من «مكافآت العميل» في نقطة البيع سطرًا بلا سعر.'), __('عند اكتمال البطاقة تُحفظ المكافأة في حساب العميل صنفًا بلا سعر.')) }}</p></div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" checked> {{ __('مفعّل') }}</label>
        <p class="text-xs text-slate-500 sm:col-span-2" data-m="spend">{{ __('شهريًا أو سنويًا أو تراكمي: كلما بلغت مشتريات العميل المبلغ في الفترة يُكافأ مرة. فترة محددة: المشتريات بين التاريخين فقط. على الفاتورة الواحدة: كل فاتورة تبلغ المبلغ تُكافأ مرة. المكافأة تلقائية بعد الفاتورة، والمرتجع يُنقص المشتريات.') }}</p>
        <p class="text-xs text-slate-500 sm:col-span-2" data-m="visits" hidden>{{ __('يُحسب للعميل ختم واحد في اليوم مهما تعددت فواتيره إذا بلغ الحد الأدنى (أو كل فاتورة ختم إن ألغيت الخيار)، والمرتجع يلغي الزيارة إن نزل بها تحت الحد. عند اكتمال العدد تُصرف المكافأة تلقائيًا وتبدأ بطاقة جديدة. «تراكمي» يعني أن الأختام لا تنتهي.') }}</p>
        <p class="text-xs text-slate-500 sm:col-span-2" data-m="items" hidden>{{ __('كل قطعة من الأصناف المحسوبة ختم (مثل: اشترِ 9 أكواب قهوة والعاشرة هدية: العدد 9 والمكافأة قسيمة بسعر الكوب). المرتجع يُنقص الأختام.') }}</p>
    </x-form-dialog>
    <script>
        function goalMetric(m) {
            const f = document.querySelector('#dlg-goal form') || document.getElementById('dlg-goal');
            f.querySelectorAll('[data-m]').forEach(el => el.hidden = el.dataset.m !== m);
            document.getElementById('goalAmtLabel').textContent = {spend: __('مبلغ الهدف (ر.س)'), visits: __('عدد الزيارات (الأختام)'), items: __('عدد القطع (الأختام)')}[m];
            const inv = f.querySelector('[name=period] option[value=invoice]'); if (inv) { inv.disabled = m === 'visits'; if (m === 'visits' && inv.selected) f.querySelector('[name=period]').value = 'lifetime'; }
            goalScope(m === 'items' ? f.querySelector('[name=scope]').value : 'all');
        }
        function refReward(r) {
            document.querySelectorAll('#dlg-referral [data-r]').forEach(el => el.hidden = !(el.dataset.r === r || (el.dataset.r === 'pct' && r !== 'fixed')));
        }
        // بيانات طلب السحب في نافذتي الدفع والرفض: كل جزء في <bdi> حتى لا يختلط الاتجاه
        function coInfo(id, parts) {
            const el = document.querySelector('#' + id + ' [data-co-info]');
            el.replaceChildren(...parts.filter(Boolean).flatMap((t, i) => { const b = document.createElement('bdi'); b.textContent = t; if (i === 0) b.className = 'font-bold'; if (i === 3) { b.dir = 'ltr'; b.className = 'font-mono'; } return i ? [' · ', b] : [b]; }));
        }
        function goalScope(s) { document.querySelectorAll('#dlg-goal [data-s]').forEach(el => el.hidden = el.dataset.s !== s); }
    </script>
    @if ($errors->any() && old('amount'))<script>addEventListener('DOMContentLoaded', () => goalMetric(document.querySelector('#dlg-goal [name=metric]').value))</script>@endif
</x-layouts.app>
