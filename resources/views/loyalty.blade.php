@php $n = fn ($v) => number_format((int) $v); @endphp
<x-layouts.app title="برنامج الولاء">
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="حالة البرنامج" :value="$settings['enabled'] ? 'مفعّل' : 'موقوف'" :tone="$settings['enabled'] ? 'good' : 'warn'" :hint="$n($stats['members']).' عميل لديه رصيد'" />
        <x-stat label="التزام النقاط القائم" :value="$stats['liability']" money :hint="$n($stats['outstanding']).' نقطة غير مستبدلة (ح/2108)'" />
        <x-stat label="هذا الشهر" :value="'+'.$n($stats['earned_month'])" :hint="'مكتسبة · '.$n($stats['redeemed_month']).' مستبدلة'" />
        <x-stat label="تنتهي خلال 30 يومًا" :value="$n($stats['expiring'])" :tone="$stats['expiring'] ? 'warn' : null" :hint="$n($stats['expired']).' نقطة انتهت سابقًا'" />
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <form method="POST" action="{{ route('loyalty.update') }}" class="card h-fit space-y-4">
            @csrf @method('PUT')
            <div class="flex items-center justify-between">
                <div class="font-bold">قواعد البرنامج</div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="enabled" value="1" @checked($settings['enabled'])> مفعّل</label>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="label">نقاط لكل ريال</label><input name="earn_rate" type="number" step="0.01" min="0" class="input tabular-nums" value="{{ $settings['earn_rate'] }}" required></div>
                <div><label class="label">قيمة النقطة (ريال)</label><input name="point_value" type="number" step="0.0001" min="0.0001" class="input tabular-nums" value="{{ $settings['point_value'] }}" required></div>
                <div><label class="label">أقل رصيد للاستبدال</label><input name="min_redeem" type="number" min="0" class="input tabular-nums" value="{{ $settings['min_redeem'] }}" required></div>
                <div><label class="label">أقصى % من الفاتورة</label><input name="max_redeem_pct" type="number" min="1" max="100" class="input tabular-nums" value="{{ $settings['max_redeem_pct'] }}" required></div>
                <div class="col-span-2"><label class="label">صلاحية النقاط (شهور، 0 = لا تنتهي)</label><input name="expiry_months" type="number" min="0" max="120" class="input tabular-nums" value="{{ $settings['expiry_months'] }}" required></div>
                <div class="col-span-2">
                    <label class="label">🎂 هدية عيد الميلاد (نقاط، 0 = بدون)</label>
                    <input name="birthday_points" type="number" min="0" class="input tabular-nums" value="{{ $settings['birthday_points'] }}">
                    <p class="mt-1 text-xs text-slate-500">تُضاف تلقائيًا صباح يوم ميلاد العميل (الأفراد بتاريخ ميلاد)، مرة في السنة@if ($settings['birthday_points'] > 0) — قيمتها <span class="tabular-nums">{{ number_format($settings['birthday_points'] * $settings['point_value'], 2) }}</span> ريال@endif. اكتب {points} في رسالة التهنئة.</p>
                </div>
            </div>
            @php $back = $settings['earn_rate'] * $settings['point_value'] * 100; @endphp
            <div class="rounded-xl bg-slate-50 p-3 text-sm leading-6 text-slate-600 dark:bg-slate-800/60 dark:text-slate-300">
                فاتورة <b>100 ريال</b> تعطي <b class="tabular-nums">{{ $n(floor(100 * $settings['earn_rate'])) }}</b> نقطة = <b class="tabular-nums">{{ number_format($back, 2) }}</b> ريال
                (<span dir="ltr">{{ rtrim(rtrim(number_format($back, 2), '0'), '.') }}%</span> استرداد).
                النقاط تُكسب على المدفوع بغير النقاط، وتُستبدل في نقطة البيع كطريقة دفع والضريبة تبقى على كامل الفاتورة.
                المرتجع يلغي نقاطه ويعيد النقاط المستبدلة.
            </div>
            <button class="btn btn-primary w-full">حفظ</button>
        </form>

        <div class="card overflow-x-auto xl:col-span-2">
            <div class="mb-3 font-bold">آخر الحركات</div>
            <table class="table">
                <thead><tr><th>التاريخ</th><th>العميل</th><th>الحركة</th><th>المستند</th><th class="text-end">النقاط</th><th class="text-end">القيمة</th></tr></thead>
                <tbody>
                @forelse ($recent as $t)
                    <tr>
                        <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $t->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td>
                        <td><a href="{{ route('parties.show', $t->party_id) }}" class="hover:underline">{{ $t->party?->name }}</a></td>
                        <td>{{ $t->label() }}@if ($t->note)<div class="text-xs text-slate-500">{{ $t->note }}</div>@endif</td>
                        <td dir="ltr" class="text-start">@if ($t->invoice)<a href="{{ route('invoices.show', $t->invoice_id) }}" class="hover:underline">{{ $t->invoice->number }}</a>@else<span class="text-slate-400">—</span>@endif</td>
                        <td @class(['text-end font-semibold tabular-nums', 'text-emerald-600 dark:text-emerald-400' => $t->points > 0, 'text-rose-600 dark:text-rose-400' => $t->points < 0])><bdi dir="ltr">{{ ($t->points > 0 ? '+' : '').$n($t->points) }}</bdi></td>
                        <td class="text-end tabular-nums">{{ number_format((float) $t->value, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-slate-500">لا توجد حركات نقاط بعد.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($top->isNotEmpty())
        <div class="card mt-6 overflow-x-auto">
            <div class="mb-3 font-bold">أعلى العملاء رصيدًا</div>
            <table class="table">
                <thead><tr><th>العميل</th><th>الجوال</th><th class="text-end">النقاط</th><th class="text-end">القيمة</th></tr></thead>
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
