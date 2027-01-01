@php
    $fmt = fn ($v) => number_format((float) $v, 2);
    $net = round((float) $pending->value - (float) $pending->fee, 2);
@endphp
<x-layouts.app :title="__('نقاط لفين')" :subtitle="__('برنامج نقاط تديره لفين: تدفع رسوم ما تمنحه من نقاط، وتستحق قيمة ما يستبدله العملاء عندك، ويُسوّى الفرق شهريًا')">
    @include('accounting._tabs')

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-lfeen-statement>
        <x-stat :label="__('حالة المشاركة')" :value="$enabled ? __('مشارك') : __('غير مشارك')" :tone="$enabled ? 'good' : null" :hint="$enabled ? __('قيمة النقطة :value، ورسوم المنح :fee', ['value' => $settings['point_value'], 'fee' => $settings['issue_fee']]) : null" />
        <x-stat :label="__('رسوم المنح غير المسوّاة')" :value="$pending->fee" money />
        <x-stat :label="__('قيمة المستبدل غير المسوّاة')" :value="$pending->value" money />
        <x-stat :label="__('الصافي المتوقع')" :value="abs($net)" money :hint="$net >= 0 ? __('تحوّله لفين إليك') : __('تدفعه للفين')" />
    </div>

    <section class="card overflow-x-auto !p-0">
        <h2 class="px-4 pt-4 font-bold">{{ __('التسويات الشهرية') }}</h2>
        <table class="table">
            <thead><tr><th>{{ __('التسوية') }}</th><th class="text-end">{{ __('النقاط الممنوحة') }}</th><th class="text-end">{{ __('رسوم المنح') }}</th><th class="text-end">{{ __('النقاط المستبدلة') }}</th><th class="text-end">{{ __('قيمة المستبدل') }}</th><th class="text-end">{{ __('الصافي') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
            <tbody>
            @forelse ($settlements as $s)
                <tr class="whitespace-nowrap">
                    <td><bdi dir="ltr" class="font-semibold">{{ $s->number }}</bdi><div class="text-xs text-slate-500"><bdi dir="ltr">{{ $s->month() }}</bdi></div></td>
                    <td class="text-end tabular-nums">{{ number_format($s->issued_points) }}</td>
                    <td class="text-end tabular-nums">{{ $fmt($s->issued_fee) }}</td>
                    <td class="text-end tabular-nums">{{ number_format($s->redeemed_points) }}</td>
                    <td class="text-end tabular-nums">{{ $fmt($s->redeemed_value) }}</td>
                    <td class="text-end font-bold tabular-nums">{{ $fmt(abs((float) $s->net)) }}<div class="text-xs font-normal text-slate-500">{{ (float) $s->net >= 0 ? __('لك') : __('عليك') }}</div></td>
                    <td><span @class(['badge', 'badge-warn' => $s->status === 'open', 'badge-good' => $s->status === 'paid'])>{{ $s->statusLabel() }}</span>
                        @if ($s->status === 'paid')<div class="text-xs text-slate-500">{{ $s->financialAccount?->name }} · <bdi dir="ltr">{{ $s->reference }}</bdi></div>@endif</td>
                </tr>
            @empty
                <x-empty-row cols="7" compact :hint="__('تظهر هنا بعد أول تسوية.')">{{ __('لا توجد تسويات بعد. تُعدّ لفين التسوية أول كل شهر للشهر الماضي.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
        <div class="px-4 pb-3">{{ $settlements->links() }}</div>
    </section>

    <section class="card mt-4 overflow-x-auto !p-0">
        <h2 class="px-4 pt-4 font-bold">{{ __('حركات لم تدخل تسوية بعد') }}</h2>
        <table class="table">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الحركة') }}</th><th>{{ __('الفاتورة') }}</th><th class="text-end">{{ __('النقاط') }}</th><th class="text-end">{{ __('رسوم المنح') }}</th><th class="text-end">{{ __('قيمة المستبدل') }}</th></tr></thead>
            <tbody>
            @forelse ($transactions as $t)
                <tr class="whitespace-nowrap">
                    <td><bdi dir="ltr">{{ $t->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</bdi></td>
                    <td>{{ __(\App\Models\LfeenPointTransaction::TYPES[$t->type] ?? $t->type) }}</td>
                    <td>@if ($t->invoice)<a class="underline" href="{{ route('invoices.show', $t->invoice) }}"><bdi dir="ltr">{{ $t->invoice->number }}</bdi></a>@endif</td>
                    <td class="text-end tabular-nums" dir="ltr">{{ number_format($t->points) }}</td>
                    <td class="text-end tabular-nums">{{ (float) $t->fee ? $fmt($t->fee) : '—' }}</td>
                    <td class="text-end tabular-nums">{{ (float) $t->value ? $fmt($t->value) : '—' }}</td>
                </tr>
            @empty
                <x-empty-row cols="6" compact :hint="__('تظهر هنا حركات الكسب والاستبدال حتى تدخل تسوية الشهر.')">{{ __('لا توجد حركات غير مسوّاة.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
        <div class="px-4 pb-3">{{ $transactions->links() }}</div>
    </section>
</x-layouts.app>
