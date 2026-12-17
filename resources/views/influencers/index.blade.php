@php
    $f = fn ($v) => number_format((float) $v, 2);
    $sum = fn ($k) => collect($stats)->sum($k);
    $q = ['from' => $from, 'to' => $to];
@endphp
<x-layouts.app :title="__('المؤثرون والتسويق بالعمولة')">
    <x-slot:actions>
        <a href="{{ route('influencers.export-all', $q) }}" class="btn btn-ghost">{{ __('تصدير CSV') }}</a>
        @if (auth()->user()->canRoute('influencers.store', 'POST'))<button type="button" class="btn btn-primary" onclick="openForm('dlg-inf', {code_mode: 'new', commission_type: 'percent', commission_value: 10, discount: 10, is_active: 1})">+ {{ __('مؤثر جديد') }}</button>@endif
    </x-slot:actions>
    <form class="mb-4 flex flex-wrap items-center gap-2">
        <x-date-range :from="$from" :to="$to" submit class="w-64" />
    </form>
    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="__('صافي المبيعات المنسوبة')" :value="$sum('sales')" money :hint="__(':count طلب · بعد المرتجعات وقبل الضريبة', ['count' => $sum('orders')])" />
        <x-stat :label="__('زيارات الروابط')" :value="$sum('visits')" icon="eye" :hint="__('زيارة واحدة لكل جلسة في اليوم')" />
        <x-stat :label="__('العملاء الجدد')" :value="$sum('new_customers')" icon="users" :hint="__('أول شراء لهم بكود أو رابط مؤثر')" />
        <x-stat :label="__('العمولات المستحقة للفترة')" :value="$sum('commission')" money :hint="__('تكلفة الإعلانات :amount', ['amount' => $f($cost->sum())])" />
    </div>
    <div class="card overflow-x-auto !p-0">
        <table class="table">
            <thead><tr>
                <th>{{ __('المؤثر') }}</th><th>{{ __('الكود') }}</th><th class="text-end">{{ __('الزيارات') }}</th><th class="text-end">{{ __('الطلبات') }}</th>
                <th class="text-end">{{ __('صافي المبيعات') }}</th><th class="text-end">{{ __('العملاء الجدد') }}</th><th class="text-end">{{ __('متوسط الطلب') }}</th>
                <th class="text-end">{{ __('عمولة المؤثر') }}</th><th class="text-end">{{ __('العائد على الإعلان') }}</th><th></th>
            </tr></thead>
            <tbody>
                @forelse ($influencers as $i)
                    @php $s = $stats[$i->id]; $c = (float) ($cost[$i->id] ?? 0); $roas = $c > 0 ? $s['sales'] / $c : null; @endphp
                    <tr @class(['opacity-60' => ! $i->is_active])>
                        <td><a href="{{ route('influencers.show', [$i] + $q) }}" class="font-semibold hover:underline">{{ $i->name }}</a>
                            <div class="text-xs text-slate-500">{{ $i->commissionLabel() }}@unless ($i->is_active) · {{ __('موقوف') }}@endunless</div></td>
                        <td>@if ($i->promotion?->code)<span class="font-mono text-xs tracking-wider" dir="ltr">{{ $i->promotion->code }}</span>@else<span class="text-slate-400">—</span>@endif</td>
                        <td class="text-end tabular-nums">{{ $s['visits'] }}</td>
                        <td class="text-end tabular-nums">{{ $s['orders'] }}@if ($s['conversion'] !== null)<div class="text-xs text-slate-500">{{ __('تحويل :pct%', ['pct' => $s['conversion']]) }}</div>@endif</td>
                        <td class="text-end tabular-nums font-semibold">{{ $f($s['sales']) }}</td>
                        <td class="text-end tabular-nums">{{ $s['new_customers'] }}</td>
                        <td class="text-end tabular-nums">{{ $f($s['aov']) }}</td>
                        <td class="text-end tabular-nums">{{ $f($s['commission']) }}</td>
                        <td class="text-end tabular-nums whitespace-nowrap">@if ($roas !== null)<span @class(['badge', 'badge-good' => $roas >= 1, 'badge-bad' => $roas < 1])>{{ number_format($roas, 1) }}×</span>@else<span class="text-slate-400">—</span>@endif</td>
                        <td class="text-end"><a href="{{ route('influencers.show', [$i] + $q) }}" class="btn btn-ghost !px-3 !py-1 text-xs">{{ __('التفاصيل') }}</a></td>
                    </tr>
                @empty
                    <x-empty-row :cols="10">{{ __('لا يوجد مؤثرون بعد.') }}
                        <x-slot:action>@if (auth()->user()->canRoute('influencers.store', 'POST'))<button type="button" class="btn btn-primary" onclick="openForm('dlg-inf', {code_mode: 'new', commission_type: 'percent', commission_value: 10, discount: 10, is_active: 1})">+ {{ __('مؤثر جديد') }}</button>@endif</x-slot:action>
                    </x-empty-row>
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="mt-3 text-xs text-slate-500">{{ __('العائد على الإعلان = صافي المبيعات المنسوبة ÷ تكلفة حملات الفترة. التفاصيل والحكم لكل حملة في صفحة المؤثر.') }}</p>
    @include('influencers._form')
</x-layouts.app>
