@php $n = fn ($v) => number_format((int) $v); @endphp
<x-layouts.app :title="__('برنامج الولاء')">
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('حالة البرنامج')" :value="$settings['enabled'] ? __('مفعّل') : __('موقوف')" :tone="$settings['enabled'] ? 'good' : 'warn'" :hint="__(':count عميل لديه رصيد', ['count' => $n($stats['members'])])" />
        <x-stat :label="__('التزام النقاط القائم')" :value="$stats['liability']" money :hint="__(':count نقطة غير مستبدلة (ح/2108)', ['count' => $n($stats['outstanding'])])" />
        <x-stat :label="__('هذا الشهر')" :value="'+'.$n($stats['earned_month'])" :hint="__('مكتسبة · :count مستبدلة', ['count' => $n($stats['redeemed_month'])])" />
        <x-stat :label="__('تنتهي خلال 30 يومًا')" :value="$n($stats['expiring'])" :tone="$stats['expiring'] ? 'warn' : null" :hint="__(':count نقطة انتهت سابقًا', ['count' => $n($stats['expired'])])" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <form method="POST" action="{{ route('loyalty.update') }}" class="card h-fit space-y-4">
            @csrf @method('PUT')
            <div class="flex items-center justify-between">
                <div class="font-bold">{{ __('قواعد البرنامج') }}</div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="enabled" value="1" @checked($settings['enabled'])> {{ __('مفعّل') }}</label>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="label">{{ __('نقاط لكل ريال') }}</label><input name="earn_rate" type="number" step="0.01" min="0" class="input tabular-nums" value="{{ $settings['earn_rate'] }}" required></div>
                <div><label class="label">{{ __('قيمة النقطة (ريال)') }}</label><input name="point_value" type="number" step="0.0001" min="0.0001" class="input tabular-nums" value="{{ $settings['point_value'] }}" required></div>
                <div><label class="label">{{ __('أقل رصيد للاستبدال') }}</label><input name="min_redeem" type="number" min="0" class="input tabular-nums" value="{{ $settings['min_redeem'] }}" required></div>
                <div><label class="label">{{ __('أقصى % من الفاتورة') }}</label><input name="max_redeem_pct" type="number" min="1" max="100" class="input tabular-nums" value="{{ $settings['max_redeem_pct'] }}" required></div>
                <div class="col-span-2"><label class="label">{{ __('صلاحية النقاط (شهور، 0 = لا تنتهي)') }}</label><input name="expiry_months" type="number" min="0" max="120" class="input tabular-nums" value="{{ $settings['expiry_months'] }}" required></div>
                <div class="col-span-2">
                    <label class="label">{{ __('🎂 هدية عيد الميلاد (نقاط، 0 = بدون)') }}</label>
                    <input name="birthday_points" type="number" min="0" class="input tabular-nums" value="{{ $settings['birthday_points'] }}">
                    <p class="mt-1 text-xs text-slate-500">{{ __('تُضاف تلقائيًا صباح يوم ميلاد العميل (الأفراد بتاريخ ميلاد)، مرة في السنة') }}@if ($settings['birthday_points'] > 0) — {{ __('قيمتها') }} <span class="tabular-nums">{{ number_format($settings['birthday_points'] * $settings['point_value'], 2) }}</span> {{ __('ريال') }}@endif. {{ __('اكتب {points} في رسالة التهنئة.') }}</p>
                </div>
            </div>
            {{-- هدف الشراء: مكافأة عند بلوغ مجموع مشتريات معيّن في الفترة --}}
            <fieldset class="space-y-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                <legend class="px-1 text-sm font-bold">🎯 {{ __('هدف الشراء') }}</legend>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label">{{ __('مبلغ الهدف (0 = بدون)') }}</label><input name="goal_amount" type="number" min="0" step="1" class="input tabular-nums" value="{{ (float) $settings['goal_amount'] }}"></div>
                    <div><label class="label">{{ __('الفترة') }}</label><select name="goal_period" class="input">@foreach (\App\Services\CustomerGoals::PERIODS as $k => $l)<option value="{{ $k }}" @selected($settings['goal_period'] === $k)>{{ __($l) }}</option>@endforeach</select></div>
                    <div><label class="label">{{ __('المكافأة') }}</label><select name="goal_reward_type" class="input"><option value="points" @selected($settings['goal_reward_type'] === 'points')>{{ __('نقاط ولاء') }}</option><option value="voucher" @selected($settings['goal_reward_type'] === 'voucher')>{{ __('قسيمة (ر.س)') }}</option></select></div>
                    <div><label class="label">{{ __('قيمة المكافأة') }}</label><input name="goal_reward" type="number" min="0" step="1" class="input tabular-nums" value="{{ (float) $settings['goal_reward'] }}"></div>
                </div>
                <p class="text-xs text-slate-500">{{ __('مثال: 1000 ر.س شهريًا ← قسيمة 50 ر.س. كلما اكتمل الهدف في الفترة يُكافأ العميل تلقائيًا بعد الفاتورة، ويرى تقدّمه في نقطة البيع وشاشة العميل. المرتجع يُنقص المشتريات.') }}</p>
            </fieldset>
            @php $back = $settings['earn_rate'] * $settings['point_value'] * 100; @endphp
            <div class="rounded-xl bg-slate-50 p-3 text-sm leading-6 text-slate-600 dark:bg-slate-800/60 dark:text-slate-300">
                {{ __('فاتورة') }} <b>{{ __('100 ريال') }}</b> {{ __('تعطي') }} <b class="tabular-nums">{{ $n(floor(100 * $settings['earn_rate'])) }}</b> {{ __('نقطة =') }} <b class="tabular-nums">{{ number_format($back, 2) }}</b> {{ __('ريال') }}
                (<span dir="ltr">{{ rtrim(rtrim(number_format($back, 2), '0'), '.') }}%</span> {{ __('استرداد') }}).
                {{ __('النقاط تُكسب على المدفوع بغير النقاط، وتُستبدل في نقطة البيع كطريقة دفع والضريبة تبقى على كامل الفاتورة.') }}
                {{ __('المرتجع يلغي نقاطه ويعيد النقاط المستبدلة.') }}
            </div>
            <button class="btn btn-primary w-full">{{ __('حفظ') }}</button>
        </form>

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
</x-layouts.app>
