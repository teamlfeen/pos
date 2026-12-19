{{-- قائمة فحص السيارة أو الجهاز عند الاستلام (يعبّئها موظف الاستقبال من التطبيق، TAS-3285/3286): البند وحالته وملاحظته، للعرض والطباعة. $kind نوع الأمر --}}
@if (! empty($checks))
    <ul class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
        @foreach (\App\Models\WorkOrder::orderedChecks($checks, $kind ?? 'vehicle') as $k => $c)
            <li class="flex items-baseline justify-between gap-2 border-b border-slate-100 py-0.5 dark:border-slate-800">
                <span>{{ \App\Models\WorkOrder::checkLabel($k, $kind ?? 'vehicle') }}@if (! empty($c['note']))<span class="text-slate-500"> — <bdi>{{ $c['note'] }}</bdi></span>@endif</span>
                <b @class(['shrink-0 text-xs', 'underline' => $c['s'] === 'damaged'])>{{ __(\App\Models\WorkOrder::CHECK_STATES[$c['s']] ?? $c['s']) }}</b>
            </li>
        @endforeach
    </ul>
@endif
