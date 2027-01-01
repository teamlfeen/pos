@php $m = \App\Models\CashMovement::REPORT_METHODS; $f = fn ($v) => number_format((float) $v, 2); @endphp
<x-layouts.app :title="__('وردية :name', ['name' => $session->cashRegister->name])">
    <div class="mb-4 text-sm text-slate-500">{{ $session->cashRegister->branch->name }} · {{ __('فتحها') }} {{ $session->opener->name }} {{ $session->opened_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}
        @if ($session->closed_at) · {{ __('أغلقها') }} {{ $session->closer?->name }} {{ $session->closed_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}@endif</div>
    @if ($session->opening_denominations)
        {{-- جرد الدرج عند الافتتاح --}}
        <div class="mb-4 flex flex-wrap items-center gap-1.5 text-xs text-slate-500"><span class="font-semibold">{{ __('جرد الافتتاح') }}:</span>
            @foreach ($session->opening_denominations as $d)<span class="badge tabular-nums">{{ rtrim(rtrim(number_format($d['value'], 2), '0'), '.') }} × {{ $d['count'] }}</span>@endforeach
            <span>= {{ $f($session->opening_cash) }}</span></div>
    @endif

    <div class="mb-6 grid gap-4 sm:grid-cols-4">
        <x-stat :label="__('المبيعات')" :value="$summary['sales']['total']" money icon="cart" :hint="__(':count فاتورة · ضريبة :vat', ['count' => $summary['sales']['count'], 'vat' => $f($summary['sales']['vat'])])" />
        <x-stat :label="__('المرتجعات')" :value="$summary['returns']['total']" money icon="return" :tone="$summary['returns']['total'] > 0 ? 'bad' : null" :hint="__(':count إشعار', ['count' => $summary['returns']['count']])">
            @if (! empty($summary['voids']['count']) && auth()->user()->can('reports'))<a href="{{ route('reports.show', ['key' => 'pos-voids', 'session' => $session->id, 'from' => $session->opened_at->timezone(config('app.display_timezone'))->toDateString(), 'to' => ($session->closed_at ?? now())->timezone(config('app.display_timezone'))->toDateString()]) }}" class="mt-2 block border-t border-slate-200 pt-2 text-xs hover:underline dark:border-slate-700"><span class="font-semibold">{{ __('إلغاءات قبل الإصدار ←') }}</span><span class="block tabular-nums text-slate-500">{{ __(':count حدث', ['count' => $summary['voids']['count']]) }} · {{ $f($summary['voids']['amount']) }}@if ($summary['voids']['cleared']) · {{ __(':count فاتورة ممسوحة', ['count' => $summary['voids']['cleared']]) }}@endif</span></a>@endif</x-stat>
        <x-stat :label="__('العهدة الافتتاحية')" :value="$summary['opening_cash']" money icon="wallet" />
        <x-stat :label="__('النقد المتوقع بالدرج')" :value="$summary['expected_cash']" money icon="scale">
            @isset($summary['difference'])<div @class(['mt-1 text-sm font-semibold', 'text-rose-600' => $summary['difference'] < 0, 'text-emerald-600' => $summary['difference'] >= 0])>{{ __('الفرق') }} {{ $f($summary['difference']) }}</div>@endisset</x-stat>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="mb-2 font-bold">{{ __('حسب طريقة الدفع') }}</div>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>{{ __('الطريقة') }}</th><th>{{ __('داخل') }}</th><th>{{ __('خارج') }}</th><th class="text-end">{{ __('الصافي') }}</th></tr></thead>
                <tbody>@foreach ($summary['methods'] as $k => $row)<tr><td>{{ __($m[$k]) }}</td><td class="tabular-nums text-emerald-600">{{ $f($row['in']) }}</td><td class="tabular-nums text-rose-600">{{ $f($row['out']) }}</td><td class="text-end font-semibold tabular-nums">{{ $f($row['net']) }}</td></tr>
                    @if ($k === 'card')@foreach ($summary['card_schemes'] ?? [] as $c)<tr class="text-xs text-slate-500" data-card-scheme><td class="ps-6">{{ $c['label'] }} ({{ $c['count'] }})</td><td></td><td></td><td class="text-end tabular-nums">{{ $f($c['net']) }}</td></tr>@endforeach @endif
                    @if ($k === 'online')@foreach ($summary['online_cards'] ?? [] as $c)<tr class="text-xs text-slate-500" data-online-card><td class="ps-6">{{ $c['label'] }} ({{ $c['count'] }})</td><td></td><td></td><td class="text-end tabular-nums">{{ $f($c['net']) }}</td></tr>@endforeach @endif
                @endforeach</tbody>
            </table></div>
            @if (! empty($summary['movements']))
                {{-- حركات الصندوق غير البيع بأنواعها (TAS-4134): المصروف بنوعه، ودفعات الموردين، والسلف، والعهد، والسحب والإيداع --}}
                <div class="mb-2 mt-6 font-bold">{{ __('حركات الصندوق الأخرى') }}</div>
                <div class="overflow-x-auto"><table class="table" data-movements>
                    <thead><tr><th>{{ __('النوع') }}</th><th>{{ __('داخل') }}</th><th>{{ __('خارج') }}</th><th class="text-end">{{ __('الصافي') }}</th></tr></thead>
                    <tbody>@foreach ($summary['movements'] as $mv)<tr><td>{{ $mv['label'] }} <span class="text-xs text-slate-500">({{ $mv['count'] }})</span></td><td class="tabular-nums text-emerald-600">{{ $mv['in'] ? $f($mv['in']) : '' }}</td><td class="tabular-nums text-rose-600">{{ $mv['out'] ? $f($mv['out']) : '' }}</td><td class="text-end font-semibold tabular-nums">{{ $f($mv['in'] - $mv['out']) }}</td></tr>@endforeach</tbody>
                </table></div>
            @endif
            <div class="mb-2 mt-6 font-bold">{{ __('أجهزة الشبكة') }}</div>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>{{ __('الجهاز') }}</th><th>TID</th><th>{{ __('عدد العمليات') }}</th><th class="text-end">{{ __('الصافي') }}</th></tr></thead>
                <tbody>
                @forelse ($summary['terminals'] as $t)<tr><td>{{ $t['terminal'] }}</td><td dir="ltr" class="text-start">{{ $t['tid'] }}</td><td>{{ $t['count'] }}</td><td class="text-end font-semibold tabular-nums">{{ $f($t['in'] - $t['out']) }}</td></tr>
                @empty<x-empty-row cols="4" compact>{{ __('لا توجد عمليات شبكة.') }}</x-empty-row>@endforelse
                </tbody>
            </table></div>
        </div>

        @if ($session->isOpen() && auth()->user()->can('open-registers'))
            @php
                $exp = collect($summary['terminals'])->keyBy('id');
            @endphp
            <form method="POST" action="{{ route('sessions.close', $session) }}" class="card h-fit space-y-4" id="close-form">
                @csrf
                <div class="flex items-center justify-between">
                    <div class="font-bold">{{ __('إغلاق الوردية') }}</div>
                    <a href="{{ route('sessions.report', $session) }}" target="_blank" class="text-sm text-slate-500 hover:underline">{{ __('تقرير X') }}</a>
                </div>
                <div>
                    <div class="mb-2 flex items-center justify-between text-sm"><span class="font-semibold">{{ __('عدّ الفئات') }}</span><button type="button" class="text-slate-500 hover:underline" data-clear>{{ __('تصفير') }}</button></div>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach ($denominations as $v)
                            <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-2 py-1.5 dark:border-slate-700">
                                <span class="w-12 shrink-0 text-sm font-semibold tabular-nums">{{ rtrim(rtrim(number_format($v, 2), '0'), '.') }}</span>
                                <span class="text-xs text-slate-400">×</span>
                                <input type="number" min="0" step="1" inputmode="numeric" name="denominations[{{ $v }}]" data-denom="{{ $v }}" class="input !h-8 !px-2 text-center tabular-nums" placeholder="0" value="{{ old('denominations.'.$v) }}">
                            </label>
                        @endforeach
                    </div>
                </div>
                <div>
                    <label class="label">{{ __('النقد المعدود فعليًا') }}</label>
                    <input name="counted_cash" type="number" step="0.01" min="0" class="input text-lg tabular-nums" data-counted value="{{ old('counted_cash') }}" placeholder="{{ $mustCount ? __('مجموع الفئات') : __('مجموع الفئات أو اكتبه مباشرة') }}" @readonly($mustCount)>
                    <div class="mt-1 flex justify-between text-sm"><span class="text-slate-500">{{ __('المتوقع') }} {{ $f($summary['expected_cash']) }}</span><span class="font-semibold tabular-nums" data-diff></span></div>
                </div>
                @if ($terms->isNotEmpty())
                    <div>
                        <div class="mb-1 text-sm font-semibold">{{ __('مطابقة أجهزة الشبكة') }}</div>
                        <div class="mb-2 text-xs text-slate-500">{{ __('اكتب إجمالي تقرير التسوية من كل جهاز.') }}</div>
                        <div class="space-y-2">
                            @foreach ($terms as $t)
                                @php $e = round(($exp[$t->id]['in'] ?? 0) - ($exp[$t->id]['out'] ?? 0), 2); @endphp
                                <div class="rounded-lg border border-slate-200 p-2 dark:border-slate-700">
                                    <div class="flex justify-between text-sm"><span class="font-semibold">{{ $t->name }}</span><span class="text-slate-500" dir="ltr">TID {{ $t->terminal_id }}</span></div>
                                    <div class="mt-1 flex items-center gap-2">
                                        <span class="text-xs text-slate-500">{{ __('النظام') }} {{ $f($e) }}</span>
                                        <input type="number" step="0.01" min="0" name="terminals[{{ $t->id }}]" data-term="{{ $e }}" class="input !h-8 flex-1 tabular-nums" placeholder="{{ __('تقرير الجهاز') }}" value="{{ old('terminals.'.$t->id) }}">
                                        <span class="w-20 text-end text-xs font-semibold tabular-nums" data-term-diff></span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div><label class="label">{{ __('ملاحظات') }}</label><textarea name="notes" class="input" rows="2">{{ old('notes') }}</textarea></div>
                <button class="btn btn-primary w-full" onclick="return confirm({{ Js::from(__('إغلاق الوردية؟ أي فرق نقدي يُسجّل في حساب عجز وزيادة الصناديق.')) }})">{{ __('إغلاق الوردية') }}</button>
            </form>
            <script>
                (() => {
                    const form = document.getElementById('close-form'), expected = {{ (float) $summary['expected_cash'] }};
                    const counted = form.querySelector('[data-counted]'), diffEl = form.querySelector('[data-diff]');
                    const fmt = v => v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    const showDiff = (el, d) => { el.textContent = Math.abs(d) < 0.005 ? {{ Js::from(__('مطابق')) }} : (d < 0 ? {{ Js::from(__('عجز')) }} : {{ Js::from(__('زيادة')) }}) + ' ' + fmt(Math.abs(d)); el.className = el.className.replace(/ ?text-rose-600/g, '') + (d < -0.005 ? ' text-rose-600' : ''); };
                    const sumDenoms = () => {
                        let total = 0, any = false;
                        form.querySelectorAll('[data-denom]').forEach(i => { const n = parseInt(i.value || '0', 10); if (n > 0) { any = true; total += n * parseFloat(i.dataset.denom); } });
                        if (any) { counted.value = total.toFixed(2); counted.readOnly = true; } else { counted.readOnly = false; }
                        update();
                    };
                    const update = () => { if (counted.value !== '') showDiff(diffEl, parseFloat(counted.value) - expected); else diffEl.textContent = ''; };
                    form.querySelectorAll('[data-denom]').forEach(i => i.addEventListener('input', sumDenoms));
                    counted.addEventListener('input', update);
                    form.querySelectorAll('[data-term]').forEach(i => i.addEventListener('input', () => {
                        const out = i.parentElement.querySelector('[data-term-diff]');
                        if (i.value === '') out.textContent = ''; else showDiff(out, parseFloat(i.value) - parseFloat(i.dataset.term));
                    }));
                    form.querySelector('[data-clear]').addEventListener('click', () => { form.querySelectorAll('[data-denom]').forEach(i => i.value = ''); sumDenoms(); });
                    sumDenoms();
                })();
            </script>
        @else
            <div class="card h-fit space-y-2">
                <div class="font-bold">{{ __('ملخص الإغلاق') }}</div>
                <div class="flex justify-between text-sm"><span>{{ __('المتوقع') }}</span><span class="tabular-nums">{{ $f($session->expected_cash) }}</span></div>
                <div class="flex justify-between text-sm"><span>{{ __('المعدود') }}</span><span class="tabular-nums">{{ $f($session->counted_cash) }}</span></div>
                @isset($summary['difference'])
                    <div class="flex justify-between text-sm font-semibold"><span>{{ __('الفرق') }}</span><span @class(['tabular-nums', 'text-rose-600' => $summary['difference'] < 0])>{{ abs($summary['difference']) < 0.01 ? __('مطابق') : ($summary['difference'] < 0 ? __('عجز') : __('زيادة')).' '.$f(abs($summary['difference'])) }}</span></div>
                    @if (abs($summary['difference']) >= 0.01)<div class="text-xs text-slate-500">{{ __('سُجّل الفرق في حساب «عجز وزيادة الصناديق» فأصبح رصيد الصندوق = المعدود.') }}</div>@endif
                @endisset
                @if (! empty($summary['denominations']))
                    <div class="border-t border-slate-200 pt-2 text-sm dark:border-slate-700">
                        <div class="mb-1 font-semibold">{{ __('عدّ الفئات') }}</div>
                        @foreach ($summary['denominations'] as $d)<div class="flex justify-between text-slate-600 dark:text-slate-300"><span class="tabular-nums">{{ rtrim(rtrim(number_format($d['value'], 2), '0'), '.') }} × {{ $d['count'] }}</span><span class="tabular-nums">{{ $f($d['total']) }}</span></div>@endforeach
                    </div>
                @endif
                @if (! empty($summary['terminal_check']))
                    <div class="border-t border-slate-200 pt-2 text-sm dark:border-slate-700">
                        <div class="mb-1 font-semibold">{{ __('مطابقة أجهزة الشبكة') }}</div>
                        @foreach ($summary['terminal_check'] as $t)
                            <div class="flex justify-between"><span>{{ $t['terminal'] }}</span><span @class(['tabular-nums', 'text-rose-600' => $t['difference'] !== null && abs($t['difference']) >= 0.01])>{{ $t['reported'] === null ? __('لم يُدخل') : (abs($t['difference']) < 0.01 ? __('مطابق') : __('فرق').' '.$f($t['difference'])) }}</span></div>
                        @endforeach
                    </div>
                @endif
                @if ($session->notes)<div class="text-sm text-slate-500">{{ $session->notes }}</div>@endif
                <a href="{{ route('sessions.report', $session) }}" target="_blank" class="btn btn-primary w-full">{{ __('طباعة تقرير Z (حراري)') }}</a>
                <a href="{{ route('sessions.report.pdf', $session) }}" target="_blank" class="btn btn-ghost w-full">PDF</a>
            </div>
        @endif
    </div>
</x-layouts.app>
