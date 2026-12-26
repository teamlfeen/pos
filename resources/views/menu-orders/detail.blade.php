{{-- محتوى نافذة الطلب (TAS-3943) من MenuOrderDetail: يُرسم في <template> لكل صف ويُنسخ إلى #mo-detail عند الضغط عليه --}}
@php $f = fn ($v) => number_format((float) $v, 2); @endphp
<div data-mo-title class="hidden">{{ $d['ref'] ? __('الطلب :ref', ['ref' => $d['ref']]) : __('الطلب #:n', ['n' => $d['number']]) }}</div>
<div class="grid gap-4">
    <div class="flex flex-wrap items-center gap-2">
        @if ($d['status'])<span class="badge {{ $d['status'][0] ? 'badge-'.$d['status'][0] : '' }}">{{ $d['status'][1] }}</span>@endif
        <span class="badge {{ $d['pay'][0] ? 'badge-'.$d['pay'][0] : '' }}">{{ $d['pay'][1] }}</span>
        @if ($d['source'])<span class="badge">{{ $d['source'] }}</span>@endif
    </div>
    <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm sm:grid-cols-3">
        {{-- الطلب الذي أدخله الموظف (هاتف أو طاولة) ليس له رقم قناة، فيكفيه الرقم الداخلي --}}
        @if ($d['ref'])<div><dt class="text-xs text-slate-500">{{ __('رقم الطلب') }}</dt><dd class="font-semibold tabular-nums">{{ $d['ref'] }}</dd></div>@endif
        {{-- الرقم الداخلي (الرقم اليومي للمطبخ والنداء) يُعطى عند القبول --}}
        <div><dt class="text-xs text-slate-500">{{ __('الرقم الداخلي') }}</dt><dd class="font-semibold tabular-nums">{{ $d['number'] ? '#'.$d['number'] : __('يُعطى عند القبول') }}</dd></div>
        <div><dt class="text-xs text-slate-500">{{ __('وقت الطلب') }}</dt><dd class="tabular-nums" dir="ltr" style="text-align:start">{{ $d['placed']->format('Y-m-d H:i') }}</dd></div>
        <div><dt class="text-xs text-slate-500">{{ __('النوع') }}</dt><dd>{{ $d['service'] }}@if ($d['place']) · {{ $d['place'] }}@endif</dd></div>
        @if ($d['at'])<div><dt class="text-xs text-slate-500">{{ __('الموعد') }}</dt><dd>{{ $d['at'] }}</dd></div>@endif
        @if ($d['branch'])<div><dt class="text-xs text-slate-500">{{ __('الفرع') }}</dt><dd>{{ $d['branch'] }}</dd></div>@endif
        <div><dt class="text-xs text-slate-500">{{ __('العميل') }}</dt><dd>{{ $d['name'] ?: '—' }}</dd></div>
        @if ($d['phone'])<div><dt class="text-xs text-slate-500">{{ __('الجوال') }}</dt><dd><a href="tel:{{ $d['phone'] }}" class="underline tabular-nums" dir="ltr">{{ $d['phone'] }}</a></dd></div>@endif
        @foreach ($d['extra'] as $label => $value)<div><dt class="text-xs text-slate-500">{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach
    </dl>
    <div class="rounded-xl border border-slate-200 dark:border-slate-800">
        <ul class="divide-y divide-slate-200 dark:divide-slate-800">
            @foreach ($d['lines'] as $l)
                <li class="flex items-start gap-3 px-3 py-2 text-sm">
                    <span class="min-w-8 font-semibold tabular-nums">{{ (float) $l['qty'] }}×</span>
                    <div class="min-w-0 flex-1"><div class="font-medium">{{ $l['name'] }}</div>
                        @if ($l['mods'])<div class="text-xs text-slate-500">{{ $l['mods'] }}</div>@endif
                        @if ($l['note'])<div class="text-xs text-slate-600 dark:text-slate-300">{{ __('ملاحظة: :note', ['note' => $l['note']]) }}</div>@endif</div>
                    @if ($l['total'] !== null)<span class="tabular-nums">{{ $f($l['total']) }}</span>@endif
                </li>
            @endforeach
        </ul>
        <div class="space-y-1 border-t border-slate-200 px-3 py-2 text-sm dark:border-slate-800">
            @if ($d['fee'] > 0)<div class="flex justify-between text-slate-500"><span>{{ __('رسوم التوصيل') }}</span><span class="tabular-nums">{{ $f($d['fee']) }}</span></div>@endif
            <div class="flex justify-between font-bold"><span>{{ __('الإجمالي') }}</span><span class="tabular-nums">{{ $f($d['total']) }} {{ __('ر.س') }}</span></div>
        </div>
    </div>
    @if ($d['notes'])<p class="rounded-xl bg-slate-50 px-3 py-2 text-sm dark:bg-slate-800/60"><span class="text-xs text-slate-500">{{ __('ملاحظات العميل') }}:</span> {{ $d['notes'] }}</p>@endif
    @if ($d['invoice'])<a href="{{ route('invoices.show', $d['invoice']) }}" class="text-sm underline">{{ __('عرض الفاتورة :n', ['n' => $d['invoice']->number]) }}</a>@endif
</div>
<div data-mo-actions class="hidden">@include('menu-orders.actions', $act)</div>
