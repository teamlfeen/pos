{{-- قائمة فحص السيارة عند الاستلام (يعبّئها موظف المعاينة من التطبيق، TAS-3285): البند وحالته وملاحظته، للعرض والطباعة --}}
@if (! empty($checks))
    <ul class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
        @foreach (\App\Models\WorkOrder::orderedChecks($checks) as $k => $c)
            <li class="flex items-baseline justify-between gap-2 border-b border-slate-100 py-0.5 dark:border-slate-800">
                <span>{{ __(\App\Models\WorkOrder::CHECKS[$k] ?? $k) }}@if (! empty($c['note']))<span class="text-slate-500"> — {{ $c['note'] }}</span>@endif</span>
                <b @class(['shrink-0 text-xs', 'underline' => $c['s'] === 'damaged'])>{{ __(\App\Models\WorkOrder::CHECK_STATES[$c['s']] ?? $c['s']) }}</b>
            </li>
        @endforeach
    </ul>
@endif
