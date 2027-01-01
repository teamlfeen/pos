{{-- تقرير بطاقات الخصم (TAS-2984): المبيعات والإيراد، والسارية والمنتهية قريبًا، والاستخدام والتوفير، وحسب الخطة والشريك والشهر --}}
@php $cur = \App\Support\Currency::symbol(auth()->user()->establishment->currency); $m = fn ($v) => number_format((float) $v, 2); @endphp
<x-layouts.app :title="__('تقرير بطاقات الخصم')">
    @include('discount-cards._nav')
    <form method="GET" class="mb-4 flex flex-wrap items-center gap-2"><x-date-range :from="$from" :to="$to" submit class="w-64" /><button class="btn btn-primary">{{ __('تصفية') }}</button></form>

    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-6">
        <x-stat :label="__('البطاقات المباعة')" :value="number_format($r['sold'])" />
        <x-stat :label="__('إيراد البطاقات')" :value="$m($r['revenue']).' '.$cur" money />
        <x-stat :label="__('البطاقات السارية')" :value="number_format($r['active'])" />
        <x-stat :label="__('تنتهي خلال 30 يومًا')" :value="number_format($r['expiring'])" :tone="$r['expiring'] ? 'warn' : null" />
        <x-stat :label="__('مرات الاستخدام')" :value="number_format($r['uses'])" :hint="__('فواتير بقيمة :n', ['n' => $m($r['bills'])])" />
        <x-stat :label="__('وفّر الأعضاء')" :value="$m($r['saved']).' '.$cur" money />
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="card !p-0">
            <div class="border-b border-slate-200 px-5 py-3 font-bold dark:border-slate-800">{{ __('حسب الخطة') }}</div>
            <div class="overflow-x-auto"><table class="table w-full">
                <thead><tr><th>{{ __('الخطة') }}</th><th class="text-end">{{ __('المباعة في الفترة') }}</th><th class="text-end">{{ __('السارية') }}</th></tr></thead>
                <tbody>@forelse ($r['plans'] as $row)<tr><td>{{ $row['plan']->displayName() }}</td><td class="text-end tabular-nums">{{ $row['sold'] }}</td><td class="text-end tabular-nums">{{ $row['active'] }}</td></tr>@empty<tr><td colspan="3" class="py-8 text-center text-slate-500">{{ __('لا خطط.') }}</td></tr>@endforelse</tbody>
            </table></div>
        </div>
        <div class="card !p-0">
            <div class="border-b border-slate-200 px-5 py-3 font-bold dark:border-slate-800">{{ __('حسب الشهر') }}</div>
            <div class="overflow-x-auto"><table class="table w-full">
                <thead><tr><th>{{ __('الشهر') }}</th><th class="text-end">{{ __('الاستخدام') }}</th><th class="text-end">{{ __('التوفير') }}</th></tr></thead>
                <tbody>@forelse ($r['months'] as $k => $row)<tr><td class="tabular-nums" dir="ltr">{{ $k }}</td><td class="text-end tabular-nums">{{ $row['uses'] }}</td><td class="text-end tabular-nums">{{ $m($row['saved']) }}</td></tr>@empty<tr><td colspan="3" class="py-8 text-center text-slate-500">{{ __('لا استخدامات في الفترة.') }}</td></tr>@endforelse</tbody>
            </table></div>
        </div>
        <div class="card !p-0 lg:col-span-2">
            <div class="border-b border-slate-200 px-5 py-3 font-bold dark:border-slate-800">{{ __('الاستخدام لكل شريك') }}</div>
            <div class="overflow-x-auto"><table class="table w-full">
                <thead><tr><th>{{ __('الشريك') }}</th><th class="text-end">{{ __('مرات الاستخدام') }}</th><th class="text-end">{{ __('البطاقات') }}</th><th class="text-end">{{ __('قيمة الفواتير') }}</th><th class="text-end">{{ __('التوفير') }}</th></tr></thead>
                <tbody>@forelse ($r['partners'] as $row)<tr><td>@can('settings')<a href="{{ route('discount-cards.network.show', $row['partner']) }}" class="underline">{{ $row['partner']->name }}</a>@else{{ $row['partner']->name }}@endcan</td><td class="text-end tabular-nums">{{ $row['uses'] }}</td><td class="text-end tabular-nums">{{ $row['cards'] }}</td><td class="text-end tabular-nums">{{ $m($row['bills']) }}</td><td class="text-end tabular-nums">{{ $m($row['saved']) }}</td></tr>@empty<tr><td colspan="5" class="py-8 text-center text-slate-500">{{ __('لا استخدامات في الفترة.') }}</td></tr>@endforelse</tbody>
            </table></div>
        </div>
    </div>
</x-layouts.app>
