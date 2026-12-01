{{-- ملخص أمر التفصيل: القطع والبروفة والقماش، والمقاس بقيمه، والتفصيلات، والعربون المقبوض --}}
@php
    $in = $order->intake ?? [];
    $m = $in['measure'] ?? [];
    $fab = $in['fabric'] ?? [];
    $paid = round((float) $deposits->sum('amount') - (float) $deposits->sum('refunded_amount'), 2);
@endphp
<div class="card space-y-4" id="tailor">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div><div class="font-bold">{{ __('أمر التفصيل') }}</div>
            <div class="text-sm text-slate-500">{{ $m ? __($m['title'] ?? '').(! empty($m['person']) ? ' — '.$m['person'] : '') : __('لم يُسجَّل المقاس بعد.') }}</div></div>
        <div class="flex flex-wrap gap-1.5 text-sm">
            @isset($in['pieces'])<span class="badge">{{ __('عدد القطع: :n', ['n' => $in['pieces']]) }}</span>@endisset
            @isset($in['fitting_on'])<span @class(['badge', 'badge-warn' => $order->isOpen() && $in['fitting_on'] <= now(config('app.display_timezone'))->toDateString()])>{{ __('البروفة :date', ['date' => $in['fitting_on']]) }}</span>@endisset
        </div>
    </div>
    @if (! empty($m['values']))
        <dl class="grid grid-cols-3 gap-2 sm:grid-cols-5">
            @foreach (\App\Support\Tailoring::ordered($m['values'], $m['template'] ?? null, $order->establishment) as $k => $v)
                <div class="min-w-0 rounded-lg border border-slate-200 px-2 py-1.5 text-center dark:border-slate-700"><dt class="truncate text-xs text-slate-500" title="{{ __($k) }}">{{ __($k) }}</dt><dd class="text-lg font-bold tabular-nums">{{ \App\Support\Tailoring::cm($v) }}</dd></div>
            @endforeach
        </dl>
        @if (! empty($m['notes']))<p class="text-sm"><span class="text-slate-500">{{ __('ملاحظات المقاس') }}:</span> {{ $m['notes'] }}</p>@endif
    @endif
    @if (! empty($in['style']) || ! empty($in['style_notes']) || $fab)
        <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
            @foreach (\App\Support\Tailoring::ordered($in['style'] ?? [], $m['template'] ?? null, $order->establishment, 'styles') as $k => $v)<div class="flex gap-2"><dt class="text-slate-500">{{ __($k) }}:</dt><dd class="font-medium">{{ __($v) }}</dd></div>@endforeach
            @if ($fab)<div class="flex gap-2"><dt class="text-slate-500">{{ __('القماش') }}:</dt><dd class="font-medium">{{ __(\App\Models\WorkOrder::FABRIC_SOURCES[$fab['source'] ?? 'shop']) }}@if (! empty($fab['text'])) · {{ $fab['text'] }}@endif @if (! empty($fab['meters'])) · {{ __(':n متر', ['n' => \App\Support\Tailoring::cm($fab['meters'])]) }}@endif</dd></div>@endif
            @if (! empty($in['style_notes']))<div class="sm:col-span-2 flex gap-2"><dt class="shrink-0 text-slate-500">{{ __('تفصيلات أخرى') }}:</dt><dd class="whitespace-pre-line">{{ $in['style_notes'] }}</dd></div>@endif
        </dl>
    @endif
    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
        <div class="text-sm">{{ __('العربون') }}: <span class="font-bold tabular-nums">{{ number_format($paid, 2) }}</span> <x-sar class="text-[0.85em] opacity-70" />
            @if ($paid > 0 && $cost['total'] > 0)<span class="text-slate-500"> · {{ __('المتبقي :amount', ['amount' => number_format(max(0, $cost['total'] - $paid), 2)]) }}</span>@endif
            @foreach ($deposits as $d)<a href="{{ route('deposits.voucher', $d) }}" target="_blank" class="ms-2 text-xs text-slate-500 underline" dir="ltr">{{ $d->number }}</a>@endforeach</div>
        @if ($depositOn && $order->isOpen())<button type="button" class="btn btn-ghost" onclick="document.getElementById('dlg-wo-deposit').showModal()">+ {{ __('قبض عربون') }}</button>
        @elseif (! $order->party_id && $order->isOpen())<span class="text-xs text-slate-500">{{ __('العربون يُقبض لعميل مسجل.') }}</span>@endif
    </div>
</div>
