@php $fmt = fn ($v) => number_format((float) $v, 2); $show = fn ($v) => \App\Support\Money::show($v, false); $owner = auth()->user()->isOwner(); $tzNow = now(config('app.display_timezone')); $pl = fn ($l) => preg_replace_callback('/^(الربع \S+|\S+)/u', fn ($m) => __($m[0]), (string) $l); @endphp
<x-layouts.app :title="__('إقرارات ضريبة القيمة المضافة')" :subtitle="__('مطابقة الإقرار مع الدفاتر لكل فترة، وتسجيل التقديم للهيئة والسداد أو الاسترداد')">
    @include('accounting._tabs')

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('ضريبة المخرجات غير المسوّاة (2102)')" :value="$unsettled['output']" money />
        <x-stat :label="__('ضريبة المدخلات غير المسوّاة (1130)')" :value="$unsettled['input']" money />
        @php $openNet = round($unsettled['output'] - $unsettled['input'], 2); @endphp
        <x-stat :label="$openNet >= 0 ? __('صافي مستحق للفترات المفتوحة') : __('صافي مسترد للفترات المفتوحة')" :value="abs($openNet)" money :tone="$openNet > 0 ? 'warn' : 'good'" />
        <x-stat :label="$unsettled['payable'] >= 0 ? __('مقدّم وغير مسدد للهيئة (2106)') : __('مسترد لنا من الهيئة (2106)')" :value="abs($unsettled['payable'])" money :tone="$unsettled['payable'] > 0.004 ? 'bad' : null" />
    </div>

    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <nav class="flex gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
            @foreach (['quarterly' => 'ربع سنوي', 'monthly' => 'شهري'] as $k => $l)
                <a href="{{ route('accounting.vat', ['frequency' => $k]) }}" @class(['rounded-lg px-3 py-1.5', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $frequency === $k, 'text-slate-500' => $frequency !== $k])>{{ __($l) }}</a>
            @endforeach
        </nav>
        <p class="text-xs text-slate-500">{{ __('الإقرار من المستندات (الفواتير والمشتريات والأصول)، والدفاتر من القيود — يجب أن يكون الفرق صفرًا.') }}</p>
    </div>

    <div class="card overflow-x-auto !p-0">
        <table class="table">
            <thead><tr><th>{{ __('الفترة') }}</th><th class="text-end">{{ __('ضريبة المبيعات') }}</th><th class="text-end">{{ __('ضريبة المشتريات') }}</th><th class="text-end">{{ __('الصافي حسب الإقرار') }}</th><th class="text-end">{{ __('الصافي في الدفاتر') }}</th><th class="text-end">{{ __('الفرق') }}</th><th>{{ __('الحالة') }}</th><th class="text-end">{{ __('إجراء') }}</th></tr></thead>
            <tbody>
            @foreach ($periods as $p)
                @php $s = $p['summary']; $r = $p['return']; $booksNet = round($s['books_output'] - $s['books_input'], 2); @endphp
                <tr>
                    <td class="min-w-40"><div class="font-semibold">{{ $pl($p['label']) }}</div><div class="whitespace-nowrap text-xs text-slate-500"><bdi dir="ltr">{{ $p['start'] }}</bdi> ← <bdi dir="ltr">{{ $p['end'] }}</bdi></div></td>
                    <td class="whitespace-nowrap text-end tabular-nums">{{ $fmt($s['output']) }}</td>
                    <td class="whitespace-nowrap text-end tabular-nums">{{ $fmt($s['input']) }}</td>
                    <td class="whitespace-nowrap text-end font-semibold">{{ $show($s['net']) }}</td>
                    <td class="whitespace-nowrap text-end">{{ $show($booksNet) }}</td>
                    <td @class(['whitespace-nowrap text-end tabular-nums', 'text-rose-600 font-semibold' => abs($s['diff']) >= 0.01, 'text-emerald-600 dark:text-emerald-400' => abs($s['diff']) < 0.01])>{{ abs($s['diff']) < 0.01 ? __('مطابق ✓') : $show($s['diff']) }}</td>
                    <td class="min-w-36 text-sm">
                        @if ($r)
                            @php $open = $r->outstanding(); @endphp
                            <span @class(['badge', 'badge-good' => abs($open) < 0.005])>{{ abs($open) < 0.005 ? __('مقدّم ومسوّى') : __('مقدّم') }}</span>
                            <div class="mt-1 text-xs text-slate-500">@if ($r->reference)<bdi dir="ltr">{{ $r->reference }}</bdi> · @endif<bdi dir="ltr">{{ $r->filed_on->toDateString() }}</bdi>@if (abs($open) >= 0.005)<br>{{ $open > 0 ? __('المتبقي للسداد') : __('المتبقي للاسترداد') }} {{ $fmt(abs($open)) }}@endif</div>
                        @elseif (! $p['ended'])
                            <span class="badge">{{ __('الفترة جارية') }}</span>
                        @else
                            <span class="badge badge-bad">{{ __('لم يُقدّم') }}</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap text-end text-sm">
                        @can('reports')<a href="{{ route('reports.show', ['vat-return', 'from' => $p['start'], 'to' => $p['end']]) }}" class="text-slate-600 hover:underline dark:text-slate-300">{{ __('الإقرار') }}</a>@endcan
                        @if ($r)
                            @if ($r->entry) · <a href="{{ route('accounting.entries.show', $r->entry) }}" class="text-slate-600 hover:underline dark:text-slate-300">{{ __('القيد') }}</a>@endif
                            @if ($owner && abs($r->outstanding()) >= 0.005)
                                · <button type="button" class="font-semibold hover:underline" onclick='openForm("dlg-vat-pay", {amount: {{ json_encode(abs($r->outstanding())) }}, reference: {{ json_encode($r->reference) }}}, "{{ route('accounting.vat.pay', $r) }}"); document.querySelector("#dlg-vat-pay [data-title]").textContent = {{ json_encode(($r->outstanding() > 0 ? __('سداد للهيئة') : __('استلام المسترد')).' — '.$pl($r->label()), JSON_UNESCAPED_UNICODE) }}'>{{ $r->outstanding() > 0 ? __('سداد') : __('استلام') }}</button>
                            @endif
                            @if ($owner && $lastFiled?->id === $r->id && $r->payments->isEmpty())
                                · <form method="POST" action="{{ route('accounting.vat.undo', $r) }}" class="inline" onsubmit="return confirm(@js(__('إلغاء تسجيل إقرار :period؟ سيُحذف قيد التسوية.', ['period' => $pl($r->label())])))">@csrf @method('DELETE')<button class="text-rose-600 hover:underline">{{ __('تراجع') }}</button></form>
                            @endif
                        @elseif ($owner && $p['ended'] && (! $lastFiled || $p['start'] > $lastFiled->period_end->toDateString()))
                            · <button type="button" class="font-semibold hover:underline" onclick='openForm("dlg-vat-file", {period_start: "{{ $p['start'] }}"}); document.querySelector("#dlg-vat-file [data-title]").textContent = {{ json_encode(__('تسجيل تقديم إقرار :period', ['period' => $pl($p['label'])]), JSON_UNESCAPED_UNICODE) }}'>{{ __('تسجيل التقديم') }}</button>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <p class="mt-3 text-xs text-slate-500">{{ __('تسجيل التقديم ينقل رصيد 2102 و1130 حتى نهاية الفترة إلى 2106 (صافي مستحق للهيئة) ويُقفل الدفاتر حتى نهايتها، ويُصرف السداد من الحساب الذي تختاره ويُصفّي 2106.') }}</p>

    @if ($owner)
        <x-form-dialog id="dlg-vat-file" :label="__('إقرار')" :action="route('accounting.vat.file')">
            <input type="hidden" name="frequency" value="{{ $frequency }}">
            <input type="hidden" name="period_start">
            <div><label class="label" for="vf-ref">{{ __('رقم الإقرار في بوابة الهيئة') }}</label><input id="vf-ref" name="reference" maxlength="60" class="input" dir="ltr" placeholder="{{ __('اختياري') }}"></div>
            <div><label class="label" for="vf-date">{{ __('تاريخ التقديم') }}</label><input id="vf-date" name="filed_on" type="date" value="{{ $tzNow->toDateString() }}" max="{{ $tzNow->toDateString() }}" class="input" required></div>
            <div class="sm:col-span-2"><label class="label" for="vf-notes">{{ __('ملاحظات') }}</label><input id="vf-notes" name="notes" maxlength="500" class="input" placeholder="{{ __('اختياري') }}"></div>
            <input type="hidden" name="lock" value="0">
            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="lock" value="1" checked> {{ __('إقفال الدفاتر حتى نهاية الفترة (لا يمكن إضافة قيد يدوي بتاريخ يسبقها)') }}</label>
        </x-form-dialog>
        <x-form-dialog id="dlg-vat-pay" :label="__('سداد')" action="#">
            <div><label class="label" for="vp-amount">{{ __('المبلغ') }}</label><input id="vp-amount" name="amount" type="number" step="0.01" min="0.01" class="input" dir="ltr" required></div>
            <div><label class="label" for="vp-date">{{ __('التاريخ') }}</label><input id="vp-date" name="paid_on" type="date" value="{{ $tzNow->toDateString() }}" max="{{ $tzNow->toDateString() }}" class="input" required></div>
            <div><label class="label" for="vp-acc">{{ __('الحساب') }}</label><select id="vp-acc" name="financial_account_id" class="input">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }} ({{ $fmt($a->balance) }})</option>@endforeach</select></div>
            <div><label class="label" for="vp-ref">{{ __('رقم السداد (سداد)') }}</label><input id="vp-ref" name="reference" maxlength="60" class="input" dir="ltr"></div>
        </x-form-dialog>
    @endif
</x-layouts.app>
