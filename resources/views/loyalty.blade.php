@php $n = fn ($v) => number_format((int) $v); @endphp
<x-layouts.app :title="__('برنامج الولاء')">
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
            $rulesForm = collect($settings)->only(['earn_rate', 'point_value', 'min_redeem', 'max_redeem_pct', 'expiry_months', 'birthday_points'])->all() + ['enabled' => (int) $settings['enabled']];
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
            </dl>
            <div class="rounded-xl bg-slate-50 p-3 text-sm leading-6 text-slate-600 dark:bg-slate-800/60 dark:text-slate-300">
                {{ __('فاتورة') }} <b>{{ __('100 ريال') }}</b> {{ __('تعطي') }} <b class="tabular-nums">{{ $n(floor(100 * $settings['earn_rate'])) }}</b> {{ __('نقطة =') }} <b class="tabular-nums">{{ number_format($back, 2) }}</b> {{ __('ريال') }}
                (<span dir="ltr">{{ rtrim(rtrim(number_format($back, 2), '0'), '.') }}%</span> {{ __('استرداد') }}).
                {{ __('النقاط تُكسب على المدفوع بغير النقاط، وتُستبدل في نقطة البيع كطريقة دفع والضريبة تبقى على كامل الفاتورة.') }}
                {{ __('المرتجع يلغي نقاطه ويعيد النقاط المستبدلة.') }}
            </div>
        </div>

        {{-- أهداف الشراء: أكثر من هدف، لفترة أو على الفاتورة الواحدة --}}
        <div class="card space-y-3" id="goals">
            <div class="flex items-center justify-between gap-2">
                <div class="font-bold">🎯 {{ __('أهداف الشراء') }}</div>
                @if (count($goals) < \App\Services\CustomerGoals::MAX_GOALS)<button type="button" class="btn btn-ghost !px-3 !py-1.5 text-sm" onclick='openForm("dlg-goal", {period: "month", type: "voucher", active: 1})'>+ {{ __('هدف') }}</button>@endif
            </div>
            @forelse ($goals as $g)
                <div class="rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-semibold">{{ $g['name'] ?: __('هدف :amount ر.س', ['amount' => number_format($g['amount'], 0)]) }}
                                @unless ($g['active'])<span class="badge">{{ __('موقوف') }}</span>@endunless
                                @if ($g['period'] === 'range' && $g['to'] && $g['to'] < now(config('app.display_timezone'))->toDateString())<span class="badge">{{ __('انتهت فترته') }}</span>@endif
                            </div>
                            <div class="mt-0.5 text-slate-500">{{ number_format($g['amount'], 0) }} {{ __('ر.س') }} · {{ $g['period'] === 'range' ? __('من :from إلى :to', ['from' => $g['from'], 'to' => $g['to']]) : __(\App\Services\CustomerGoals::PERIODS[$g['period']]) }} ← {{ \App\Services\CustomerGoals::rewardLabel($g) }}</div>
                            <div class="mt-0.5 text-xs text-slate-500">{{ __('مكافآت صُرفت: :n', ['n' => $goalStats[$g['key']] ?? 0]) }}</div>
                        </div>
                        <div class="flex shrink-0 gap-1">
                            <button type="button" class="act" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل') }}" onclick='openForm("dlg-goal", {{ json_encode(['name' => $g['name'], 'amount' => $g['amount'], 'period' => $g['period'], 'from' => $g['from'], 'to' => $g['to'], 'type' => $g['type'], 'reward' => $g['reward'], 'active' => (int) $g['active']]) }}, "{{ route('loyalty.goals.update', $g['key']) }}")'><x-icon name="edit" class="size-4" /></button>
                            <form method="POST" action="{{ route('loyalty.goals.destroy', $g['key']) }}" onsubmit="return confirm('{{ __('حذف هذا الهدف؟') }}')">@csrf @method('DELETE')<button class="act act-danger" title="{{ __('حذف') }}" aria-label="{{ __('حذف') }}"><x-icon name="trash" class="size-4" /></button></form>
                        </div>
                    </div>
                </div>
            @empty
                <p class="text-sm text-slate-500">{{ __('لا توجد أهداف. أضف هدفًا يكافئ العميل عند بلوغ مبلغ مشتريات في الشهر أو السنة أو فترة محددة، أو في فاتورة واحدة.') }}</p>
            @endforelse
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
                        <td><a href="{{ route('parties.show', $t->party_id) }}" class="hover:underline">{{ $t->party?->name }}</a></td>
                        <td>{{ __($t->label()) }}@if ($t->note)<div class="text-xs text-slate-500">{{ $t->note }}</div>@endif</td>
                        <td dir="ltr" class="text-start">@if ($t->invoice)<a href="{{ route('invoices.show', $t->invoice_id) }}" class="hover:underline">{{ $t->invoice->number }}</a>@else<span class="text-slate-400">—</span>@endif</td>
                        <td @class(['text-end font-semibold tabular-nums', 'text-emerald-600 dark:text-emerald-400' => $t->points > 0, 'text-rose-600 dark:text-rose-400' => $t->points < 0])><bdi dir="ltr">{{ ($t->points > 0 ? '+' : '').$n($t->points) }}</bdi></td>
                        <td class="text-end tabular-nums">{{ number_format((float) $t->value, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-slate-500">{{ __('لا توجد حركات نقاط بعد.') }}</td></tr>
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

    <x-form-dialog id="dlg-rules" :label="__('قواعد البرنامج')" :action="route('loyalty.update')">
        <label class="fd-check sm:col-span-2"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1"><span><span class="block font-medium">{{ __('البرنامج مفعّل') }}</span><span class="text-xs text-slate-500">{{ __('يكسب العملاء النقاط ويستبدلونها في نقطة البيع') }}</span></span></label>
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
    </x-form-dialog>

    <x-form-dialog id="dlg-goal" :label="__('هدف شراء')" :action="route('loyalty.goals.store')">
        <div class="sm:col-span-2"><label class="label">{{ __('الاسم (اختياري)') }}</label><input name="name" class="input" maxlength="60" placeholder="{{ __('مثل: هدف رمضان') }}"></div>
        <div><label class="label">{{ __('مبلغ الهدف (ر.س)') }}</label><input name="amount" type="number" min="1" step="1" class="input tabular-nums" required></div>
        <div><label class="label">{{ __('يُحسب') }}</label><select name="period" class="input">@foreach (\App\Services\CustomerGoals::PERIODS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div class="hidden [form:has(select[name=period]_option[value=range]:checked)_&]:block"><label class="label">{{ __('من') }} <span class="text-rose-500">*</span></label><input name="from" type="date" class="input"></div>
        <div class="hidden [form:has(select[name=period]_option[value=range]:checked)_&]:block"><label class="label">{{ __('إلى') }} <span class="text-rose-500">*</span></label><input name="to" type="date" class="input"></div>
        <div><label class="label">{{ __('المكافأة') }}</label><select name="type" class="input"><option value="voucher">{{ __('قسيمة (ر.س)') }}</option><option value="points">{{ __('نقاط ولاء') }}</option></select></div>
        <div><label class="label">{{ __('قيمة المكافأة') }}</label><input name="reward" type="number" min="1" step="1" class="input tabular-nums" required></div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" checked> {{ __('مفعّل') }}</label>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('شهريًا أو سنويًا أو تراكمي: كلما بلغت مشتريات العميل المبلغ في الفترة يُكافأ مرة. فترة محددة: المشتريات بين التاريخين فقط. على الفاتورة الواحدة: كل فاتورة تبلغ المبلغ تُكافأ مرة. المكافأة تلقائية بعد الفاتورة، والمرتجع يُنقص المشتريات.') }}</p>
    </x-form-dialog>
</x-layouts.app>
