@php
    use App\Models\PrepaidExpense;
    $fmt = fn ($v) => number_format((float) $v, 2);
    $thisMonth = now(config('app.display_timezone'))->format('Y-m');
@endphp
<x-layouts.app :title="$p->description" :subtitle="$p->number.' — '.__($p->typeLabel()).' — '.__(':count شهر', ['count' => $p->months])">
    <x-slot:actions>
        <a href="{{ route('accounting.prepaids') }}" class="btn btn-ghost">{{ __('→ المصروفات المقدمة') }}</a>
        @if ($p->status === 'active')
            <form method="POST" action="{{ route('accounting.prepaids.close', $p) }}" onsubmit="return confirm(@js(__('إنهاء مبكر: المتبقي :amount يتحمله الشهر الحالي دفعة واحدة. هل أنت متأكد؟', ['amount' => $fmt($p->remaining())])))">@csrf<button class="btn btn-ghost text-rose-600">{{ __('إنهاء مبكر') }}</button></form>
        @endif
    </x-slot:actions>
    @include('accounting._tabs')

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('المبلغ المدفوع')" :value="(float) $p->amount" money :hint="__('دُفع في :date', ['date' => "\u{2066}".$p->paid_on->format('Y-m-d')."\u{2069}"])" />
        <x-stat :label="__('المُطفأ حتى الآن')" :value="(float) $p->amortized_amount" money />
        <x-stat :label="__('المتبقي (أصل)')" :value="$p->remaining()" money />
        <x-stat :label="__('الحالة')" :value="__(PrepaidExpense::STATUSES[$p->status])" :hint="__('من :from إلى :to', ['from' => "\u{2066}".$p->start_month."\u{2069}", 'to' => "\u{2066}".$p->endMonth()."\u{2069}"])" />
    </div>

    <div class="grid gap-4 xl:grid-cols-3">
        <div class="card overflow-x-auto !p-0 xl:col-span-2">
            <div class="border-b border-slate-200 p-4 font-semibold dark:border-slate-800">{{ __('جدول الإطفاء') }}</div>
            <table class="table">
                <thead><tr><th>{{ __('الشهر') }}</th><th class="text-end">{{ __('القسط') }}</th><th class="text-end">{{ __('المتبقي بعده') }}</th><th>{{ __('القيد') }}</th></tr></thead>
                <tbody>
                @php $left = (float) $p->amount; @endphp
                @foreach ($schedule as $month => $s)
                    @php $left = round($left - $s['amount'], 2); $entry = isset($rows[$month]) ? ($entries[$rows[$month]->id] ?? null) : null; @endphp
                    <tr @class(['font-semibold' => $month === $thisMonth, 'text-slate-400' => ! $s['posted']])>
                        <td class="whitespace-nowrap tabular-nums"><bdi dir="ltr">{{ $month }}</bdi>@if ($month === $thisMonth)<span class="badge ms-1 max-sm:hidden">{{ __('الشهر الحالي') }}</span>@endif</td>
                        <td class="text-end tabular-nums">{{ $fmt($s['amount']) }}@if ($s['early']) <span class="badge badge-warn">{{ __('إنهاء مبكر') }}</span>@endif</td>
                        <td class="text-end tabular-nums">{{ $fmt(max(0, $left)) }}</td>
                        <td class="whitespace-nowrap">@if ($entry)<a href="{{ route('accounting.entries.show', $entry) }}" class="hover:underline" dir="ltr">{{ $entry->number }}</a>@elseif ($s['posted']){{ __('مرحّل') }}@else<span class="text-xs">{{ __('مجدول') }}</span>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="card h-fit space-y-2 text-sm">
            <div class="font-semibold">{{ __('التفاصيل') }}</div>
            <div class="flex justify-between gap-3"><span class="text-slate-500">{{ __('مركز التكلفة') }}</span><span>{{ $p->department?->name ?? '—' }} · {{ $p->branch->name }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-slate-500">{{ __('المستفيد') }}</span><span>{{ $p->party?->name ?? '—' }}</span></div>
            <div class="flex justify-between gap-3"><span class="text-slate-500">{{ __('الدفع') }}</span><span>{{ $payment ? __(\App\Models\CashMovement::VOUCHER_METHODS[$payment->method] ?? $payment->method).' — '.$payment->financialAccount?->name : '—' }}</span></div>
            @if ($p->reference)<div class="flex justify-between gap-3"><span class="text-slate-500">{{ __('المرجع') }}</span><bdi dir="ltr">{{ $p->reference }}</bdi></div>@endif
            <div class="flex justify-between gap-3"><span class="text-slate-500">{{ __('سجّله') }}</span><span>{{ $p->user?->name }}</span></div>
            <p class="border-t border-slate-200 pt-2 text-xs text-slate-500 dark:border-slate-800">{{ __('الدفع: من «مصروفات مدفوعة مقدمًا 1150» على الصندوق/البنك. كل شهر: من حساب «:type» إلى 1150 بتاريخ أول الشهر — فيظهر في قائمة الدخل والموازنة ومراكز التكلفة بشهره.', ['type' => __($p->typeLabel())]) }}</p>
        </div>
    </div>
</x-layouts.app>
