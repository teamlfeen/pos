@php
    use App\Models\Influencer;
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone');
    $q = ['from' => $from, 'to' => $to];
    $p = $i->promotion;
    $values = [
        'name' => $i->name, 'phone' => $i->phone, 'notes' => $i->notes, 'is_active' => $i->is_active, 'ref' => $i->ref,
        'code_mode' => ! $p ? 'none' : ($p->type === 'percent' && $p->scope === 'all' ? 'new' : 'existing'),
        'code' => $p?->code, 'discount' => $p?->value, 'max_uses' => $p?->max_uses, 'promotion_id' => $p?->id ? (string) $p->id : '',
        'commission_type' => $i->commission_type, 'commission_value' => $i->commission_value,
    ] + collect(Influencer::PLATFORMS)->mapWithKeys(fn ($l, $k) => ["accounts[$k]" => $i->accounts[$k] ?? ''])->all();
    $states = ['scheduled' => ['مجدولة', 'badge-warn'], 'running' => ['جارية', 'badge-good'], 'ended' => ['منتهية', '']];
    $pct = fn ($v) => $v === null ? '—' : ($v > 0 ? '+' : '').number_format($v, 1).'%';
@endphp
<x-layouts.app :title="$i->name">
    <x-slot:actions>
        <a href="{{ route('influencers.index', $q) }}" class="btn btn-ghost">{{ __('كل المؤثرين') }}</a>
        <a href="{{ route('influencers.export', [$i] + $q) }}" class="btn btn-ghost">{{ __('كشف CSV') }}</a>
        <form method="POST" action="{{ route('influencers.toggle', $i) }}">@csrf<button class="btn btn-ghost">{{ $i->is_active ? __('إيقاف') : __('تفعيل') }}</button></form>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-inf', {{ json_encode($values, JSON_UNESCAPED_UNICODE) }}, '{{ route('influencers.update', $i) }}')">{{ __('تعديل') }}</button>
    </x-slot:actions>

    <div class="mb-4 grid gap-4 lg:grid-cols-3">
        <div class="card lg:col-span-2">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2"><span class="text-lg font-bold">{{ $i->name }}</span>@unless ($i->is_active)<span class="badge badge-bad">{{ __('موقوف') }}</span>@endunless</div>
                    <div class="mt-1 text-sm text-slate-500">{{ $i->commissionLabel() }}@if ($i->phone) · <span dir="ltr">{{ $i->phone }}</span>@endif</div>
                    @if ($i->accounts)
                        <div class="mt-2 flex flex-wrap gap-1.5 text-xs">@foreach ($i->accounts as $k => $h)<span class="rounded-md border border-slate-200 px-2 py-0.5 dark:border-slate-700"><span class="text-slate-500">{{ Influencer::PLATFORMS[$k] ?? $k }}</span> <span dir="ltr">{{ $h }}</span></span>@endforeach</div>
                    @endif
                </div>
                @if ($p?->code)
                    <div class="text-end"><div class="text-xs text-slate-500">{{ __('كود الخصم') }}</div>
                        <div class="mt-1 inline-flex items-center gap-1.5 rounded-md border border-dashed border-slate-400 px-2 py-0.5 dark:border-slate-500"><b class="font-mono tracking-wider" dir="ltr">{{ $p->code }}</b></div>
                        <div class="mt-1 text-xs text-slate-500">{{ $p->summary() }}@if ($p->max_uses !== null) · {{ __(':used من :max', ['used' => $p->uses_count, 'max' => $p->max_uses]) }}@endif</div></div>
                @endif
            </div>
            <div class="mt-4 border-t border-slate-100 pt-3 dark:border-slate-800">
                <div class="mb-2 text-sm font-semibold">{{ __('روابط التتبع') }}</div>
                @forelse ($links as $l)
                    <div class="flex items-center gap-2 py-1 text-sm"><span class="w-28 shrink-0 truncate text-slate-500">{{ $l['name'] }}</span>
                        <input class="input !py-1 font-mono text-xs" dir="ltr" readonly value="{{ $l['url'] }}" onclick="this.select()">
                        <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs shrink-0" onclick="navigator.clipboard.writeText(this.previousElementSibling.value).then(() => toast(__('تم نسخ الرابط.'), 'success'))">{{ __('نسخ') }}</button></div>
                @empty
                    <p class="text-sm text-slate-500">{{ __('لا يوجد متجر إلكتروني مفعّل. الكود يعمل في نقطة البيع.') }}</p>
                @endforelse
            </div>
        </div>
        <div class="card">
            <div class="mb-3 text-sm font-semibold">{{ __('عمولة المؤثر') }}</div>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between"><dt class="text-slate-500">{{ __('المكتسبة منذ البداية') }}</dt><dd class="tabular-nums">{{ $f($balance['earned']) }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">{{ __('المدفوعة') }}</dt><dd class="tabular-nums">{{ $f($balance['paid']) }}</dd></div>
                <div class="flex justify-between border-t border-slate-100 pt-2 font-bold dark:border-slate-800"><dt>{{ __('المستحقة الآن') }}</dt><dd class="tabular-nums">{{ $f($balance['due']) }}</dd></div>
            </dl>
            <button type="button" class="btn btn-primary mt-4 w-full" onclick="openForm('dlg-payout', {amount: {{ max(0, $balance['due']) }}, paid_on: '{{ now($tz)->toDateString() }}'})" @disabled($balance['due'] <= 0)>{{ __('تسوية العمولة') }}</button>
        </div>
    </div>

    <form class="mb-4 flex flex-wrap items-center gap-2"><x-date-range :from="$from" :to="$to" submit class="w-64" /></form>
    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="__('صافي المبيعات')" :value="$stats['sales']" money :hint="__('بعد مرتجعات :amount وقبل الضريبة', ['amount' => $f($stats['returns'])])" />
        <x-stat :label="__('الطلبات')" :value="$stats['orders']" icon="cart" :hint="__('متوسط الطلب :amount', ['amount' => $f($stats['aov'])])" />
        <x-stat :label="__('زيارات الرابط')" :value="$stats['visits']" icon="eye" :hint="$stats['conversion'] !== null ? __('تحويل :pct%', ['pct' => $stats['conversion']]) : __('لا زيارات في الفترة')" />
        <x-stat :label="__('العملاء الجدد')" :value="$stats['new_customers']" icon="users" :hint="__('عمولة الفترة :amount', ['amount' => $f($stats['commission'])])" />
    </div>

    <div class="card mb-4 !p-0">
        <div class="flex items-center justify-between gap-2 px-5 py-3"><h2 class="font-bold">{{ __('الحملات') }}</h2>
            <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick="openForm('dlg-camp', {target_roas: 2, ad_cost: 0, starts_on: '{{ now($tz)->toDateString() }}', ends_on: '{{ now($tz)->addDays(6)->toDateString() }}'})">+ {{ __('حملة') }}</button></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('الحملة') }}</th><th>{{ __('الفترة') }}</th><th class="text-end">{{ __('تكلفة الإعلان') }}</th><th class="text-end">{{ __('الطلبات') }}</th><th class="text-end">{{ __('صافي المبيعات') }}</th><th class="text-end">{{ __('العائد') }}</th><th>{{ __('النتيجة') }}</th><th>{{ __('قبل الحملة وأثناءها (متوسط اليوم)') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($campaigns as $r)
                        @php $c = $r['c']; [$sl, $sc] = $states[$r['state']]; $cmp = $r['compare']; @endphp
                        <tr>
                            <td><div class="font-semibold">{{ $c->name }}</div><span class="badge {{ $sc }}">{{ __($sl) }}</span></td>
                            <td class="whitespace-nowrap tabular-nums text-xs">{{ $c->starts_on->toDateString() }}<br>{{ $c->ends_on->toDateString() }}</td>
                            <td class="text-end tabular-nums">{{ $f($c->ad_cost) }}</td>
                            <td class="text-end tabular-nums">{{ $r['stats']['orders'] ?? '—' }}</td>
                            <td class="text-end tabular-nums">{{ $r['stats'] ? $f($r['stats']['sales']) : '—' }}</td>
                            <td class="text-end tabular-nums whitespace-nowrap">{{ $r['roas'] !== null ? number_format($r['roas'], 1).'×' : '—' }}<div class="text-xs text-slate-500">{{ __('المطلوب :x×', ['x' => rtrim(rtrim(number_format($c->target_roas, 2), '0'), '.')]) }}</div></td>
                            <td class="whitespace-nowrap">
                                @if ($r['verdict'] === null)<span class="text-slate-400">{{ __('لم تبدأ') }}</span>
                                @else<span @class(['badge', 'badge-good' => $r['verdict'], 'badge-bad' => ! $r['verdict']])>{{ $r['verdict'] ? __('حقق نتيجة') : __('لم يحقق') }}</span>@if ($r['state'] === 'running')<div class="text-xs text-slate-500">{{ __('حتى الآن') }}</div>@endif
                                    <div class="text-xs text-slate-500 tabular-nums">{{ __('الربح بعد العمولة والإعلان :amount', ['amount' => $f($r['profit'])]) }}</div>@endif
                            </td>
                            <td class="text-xs tabular-nums">
                                @if ($cmp)
                                    <div>{{ __('المتجر: :a ← :b', ['a' => $f($cmp['store_before']), 'b' => $f($cmp['store_during'])]) }} <b @class(['text-emerald-600 dark:text-emerald-400' => ($cmp['store_change'] ?? 0) > 0, 'text-rose-600 dark:text-rose-400' => ($cmp['store_change'] ?? 0) < 0])>{{ $pct($cmp['store_change']) }}</b></div>
                                    <div class="text-slate-500">{{ __('المؤثر: :a ← :b', ['a' => $f($cmp['inf_before']), 'b' => $f($cmp['inf_during'])]) }}</div>
                                    <div class="text-slate-400">{{ __(':days يوم قبلها مقابل :days يوم', ['days' => $cmp['days']]) }}</div>
                                @else — @endif
                            </td>
                            <td class="text-end whitespace-nowrap">
                                <button type="button" class="btn btn-ghost !px-2 !py-1 text-xs" onclick="openForm('dlg-camp', {{ json_encode(['name' => $c->name, 'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->ends_on->toDateString(), 'ad_cost' => $c->ad_cost, 'target_roas' => $c->target_roas, 'notes' => $c->notes], JSON_UNESCAPED_UNICODE) }}, '{{ route('influencers.campaigns.update', [$i, $c]) }}')">{{ __('تعديل') }}</button>
                                <form method="POST" action="{{ route('influencers.campaigns.destroy', [$i, $c]) }}" class="inline" onsubmit="return confirm(__('حذف الحملة؟'))">@csrf @method('DELETE')<button class="btn btn-ghost !px-2 !py-1 text-xs">{{ __('حذف') }}</button></form>
                            </td>
                        </tr>
                    @empty
                        <x-empty-row :cols="9" compact :filtered="false">{{ __('لا توجد حملات. أضف حملة بتاريخها وتكلفة الإعلان لتعرف هل حقق الإعلان نتيجة.') }}</x-empty-row>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid gap-4 xl:grid-cols-3">
        <div class="card !p-0 xl:col-span-2">
            <h2 class="px-5 py-3 font-bold">{{ __('الطلبات المنسوبة في الفترة') }}</h2>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('الفاتورة') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('القناة') }}</th><th>{{ __('العميل') }}</th><th class="text-end">{{ __('الصافي') }}</th><th class="text-end">{{ __('عمولة المؤثر') }}</th></tr></thead>
                    <tbody>
                        @forelse ($invoices->sortByDesc('issued_at') as $r)
                            @php $net = max(0, $r->subtotal - $r->returned); @endphp
                            <tr>
                                <td><a href="{{ route('invoices.show', $r->public_id) }}" class="whitespace-nowrap font-mono text-xs hover:underline" dir="ltr">{{ $r->number }}</a></td>
                                <td class="whitespace-nowrap tabular-nums text-xs">{{ \Carbon\Carbon::parse($r->issued_at)->timezone($tz)->format('Y-m-d H:i') }}</td>
                                <td>{{ $r->online_order_id ? __('المتجر الإلكتروني') : __('نقطة البيع') }}</td>
                                <td>{{ $r->party_name ?? '—' }}</td>
                                <td class="text-end tabular-nums">{{ $f($net) }}@if ($r->returned > 0)<div class="text-xs text-rose-600 dark:text-rose-400">{{ __('مرتجع :amount', ['amount' => $f($r->returned)]) }}</div>@endif</td>
                                <td class="text-end tabular-nums">{{ $f(\App\Services\Influencers::commission($i, $net, $net > 0.009 ? 1 : 0)) }}</td>
                            </tr>
                        @empty
                            <x-empty-row :cols="6" compact>{{ __('لا توجد طلبات منسوبة في هذه الفترة.') }}</x-empty-row>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card !p-0">
            <h2 class="px-5 py-3 font-bold">{{ __('تسويات العمولة') }}</h2>
            <table class="table">
                <tbody>
                    @forelse ($i->payouts as $po)
                        <tr>
                            <td class="tabular-nums text-xs">{{ $po->paid_on->toDateString() }}<div class="text-slate-500">{{ $po->reference }}</div></td>
                            <td class="text-end tabular-nums font-semibold">{{ $f($po->amount) }}</td>
                            <td class="text-end"><form method="POST" action="{{ route('influencers.payouts.destroy', [$i, $po]) }}" onsubmit="return confirm(__('حذف التسوية؟'))">@csrf @method('DELETE')<button class="btn btn-ghost !px-2 !py-1 text-xs">{{ __('حذف') }}</button></form></td>
                        </tr>
                    @empty
                        <x-empty-row :cols="3" compact :filtered="false" icon="money">{{ __('لا توجد تسويات بعد. سجّل هنا ما تدفعه للمؤثر من عمولته.') }}</x-empty-row>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @include('influencers._form')
    <x-form-dialog id="dlg-camp" :label="__('حملة')" :action="route('influencers.campaigns.store', $i)">
        <div class="sm:col-span-2"><label class="label">{{ __('اسم الحملة') }}</label><input name="name" class="input" required maxlength="120" placeholder="{{ __('مثال: سناب العيد') }}"></div>
        <div><label class="label">{{ __('تبدأ') }}</label><input name="starts_on" type="date" class="input" dir="ltr" required></div>
        <div><label class="label">{{ __('تنتهي') }}</label><input name="ends_on" type="date" class="input" dir="ltr" required></div>
        <div><label class="label">{{ __('تكلفة الإعلان المدفوعة') }}</label><input name="ad_cost" type="number" step="0.01" min="0" class="input" dir="ltr" required></div>
        <div><label class="label">{{ __('العائد المطلوب (×)') }}</label><input name="target_roas" type="number" step="0.1" min="0.1" class="input" dir="ltr" required></div>
        <div class="sm:col-span-2"><label class="label">{{ __('ملاحظات (اختياري)') }}</label><input name="notes" class="input" maxlength="500"></div>
        <p class="sm:col-span-2 text-xs text-slate-500">{{ __('تحقق الحملة نتيجة إذا بلغ صافي مبيعاتها المنسوبة العائد المطلوب من تكلفة الإعلان (مثلًا 2× = ضعف التكلفة). وبلا تكلفة يكفي طلب واحد.') }}</p>
    </x-form-dialog>
    <x-form-dialog id="dlg-payout" :label="__('تسوية عمولة')" :action="route('influencers.payouts.store', $i)">
        <div><label class="label">{{ __('المبلغ المدفوع') }}</label><input name="amount" type="number" step="0.01" min="0.01" class="input" dir="ltr" required></div>
        <div><label class="label">{{ __('تاريخ الدفع') }}</label><input name="paid_on" type="date" class="input" dir="ltr" required></div>
        <div class="sm:col-span-2"><label class="label">{{ __('المرجع (اختياري)') }}</label><input name="reference" class="input" maxlength="120" placeholder="{{ __('رقم التحويل أو السند') }}"></div>
        <p class="sm:col-span-2 text-xs text-slate-500">{{ __('سجّل الدفع نفسه مصروفًا من «حركة الصندوق» حتى يدخل القيود.') }}</p>
    </x-form-dialog>
</x-layouts.app>
