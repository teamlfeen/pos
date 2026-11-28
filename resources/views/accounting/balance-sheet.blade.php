@php use App\Support\Money; @endphp
<x-layouts.app :title="__('الميزانية العمومية')" :subtitle="__('المركز المالي في :date', ['date' => $asOf->toDateString()])">
    <x-slot:actions><button type="button" onclick="print()" class="btn btn-ghost">{{ __('طباعة') }}</button></x-slot:actions>
    @include('accounting._tabs')
    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 !p-3">
        @if (request('branch'))<input type="hidden" name="branch" value="{{ request('branch') }}">@endif
        <div><label class="label !text-xs">{{ __('في تاريخ') }}</label><input type="date" name="date" value="{{ $asOf->toDateString() }}" class="input !w-44"></div>
        <button class="btn btn-primary">{{ __('عرض') }}</button>
    </form>

    <div @class(['card mb-4 !p-3 text-sm font-semibold', 'text-emerald-700 dark:text-emerald-400' => $bs['balanced'], 'text-rose-600' => ! $bs['balanced']])>
        {{ $bs['balanced'] ? __('الميزانية متوازنة ✓') : __('الميزانية غير متوازنة') }} — {{ __('الأصول :assets = الخصوم وحقوق الملكية :total', ['assets' => number_format($bs['assets']['total'], 2), 'total' => number_format($bs['liabilitiesAndEquity'], 2)]) }}
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach ([
            [['الأصول', $bs['assets'], null, $bs['assets']['total']]],
            [['الخصوم', $bs['liabilities'], null, $bs['liabilities']['total']], ['حقوق الملكية', $bs['equity'], $bs['earnings'], $bs['equityTotal']]],
        ] as $column)
            <div class="card overflow-x-auto">
                <table class="table">
                    @foreach ($column as [$title, $data, $earnings, $sum])
                        <tbody>
                        <tr class="bg-slate-50 text-base font-bold dark:bg-slate-800/40"><td colspan="2">{{ __($title) }}</td></tr>
                        @foreach ($data['groups'] as $g)
                            @if (count($g['lines']) > 1 || $g['group']->id !== $g['lines'][0]['account']->id)
                                <tr class="font-semibold"><td class="ps-6">{{ $g['group']->name }}</td><td></td></tr>
                            @endif
                            @foreach ($g['lines'] as $l)
                                <tr><td class="ps-10"><a class="hover:underline" href="{{ route('accounting.statement', ['account' => $l['account']->id, 'to' => $asOf->toDateString()] + request()->only('branch')) }}">{{ $l['account']->name }}</a></td><td class="text-end">{{ Money::show($l['amount']) }}</td></tr>
                            @endforeach
                            @if (count($g['lines']) > 1)<tr class="text-sm font-semibold"><td class="ps-6">{{ __('إجمالي') }} {{ $g['group']->name }}</td><td class="text-end">{{ Money::show($g['total'], false) }}</td></tr>@endif
                        @endforeach
                        @if ($earnings !== null)
                            <tr><td class="ps-10">{{ __('أرباح (خسائر) الفترة غير المقفلة') }}</td><td class="text-end">{{ Money::show($earnings, false) }}</td></tr>
                        @endif
                        <tr class="border-t-2 border-slate-900 font-bold dark:border-white"><td>{{ __('إجمالي') }} {{ __($title) }}</td><td class="text-end">{{ Money::show($sum, false) }}</td></tr>
                        </tbody>
                    @endforeach
                    @if (count($column) > 1)
                        <tfoot><tr class="border-y-4 border-double border-slate-900 text-lg font-bold dark:border-white"><td>{{ __('إجمالي الخصوم وحقوق الملكية') }}</td><td class="text-end">{{ Money::show($bs['liabilitiesAndEquity'], false) }}</td></tr></tfoot>
                    @else
                        <tfoot><tr class="border-y-4 border-double border-slate-900 text-lg font-bold dark:border-white"><td>{{ __('إجمالي الأصول') }}</td><td class="text-end">{{ Money::show($bs['assets']['total'], false) }}</td></tr></tfoot>
                    @endif
                </table>
            </div>
        @endforeach
    </div>
</x-layouts.app>
