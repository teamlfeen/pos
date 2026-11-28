<x-layouts.app :title="__('الورديات')">
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat :label="__('ورديات مفتوحة الآن')" :value="$stats['open']" :tone="$stats['open'] ? 'good' : null" />
        <x-stat :label="__('ورديات مغلقة')" :value="$stats['closed']" :hint="$range->label()" />
        <x-stat :label="__('النقد المتوقع المسلّم')" :value="$stats['expected']" money />
        <x-stat :label="__('العجز')" :value="$stats['short']" money :tone="$stats['short'] < 0 ? 'bad' : null" :hint="__(':n وردية فيها عجز', ['n' => $stats['short_n']])" />
        <x-stat :label="__('الزيادة')" :value="$stats['over']" money :tone="$stats['over'] > 0 ? 'warn' : null" />
    </div>
    <x-filter-bar :range="$range">
        <div><label class="label !text-xs">{{ __('الصندوق') }}</label><select name="register" class="input !w-52"><option value="">{{ __('كل الصناديق') }}</option>@foreach ($registers as $r)<option value="{{ $r->id }}" @selected(request('register') == $r->id)>{{ $r->branch->name }} · {{ $r->name }}</option>@endforeach</select></div>
        <div><label class="label !text-xs">{{ __('الكاشير') }}</label><select name="user" class="input !w-44"><option value="">{{ __('الكل') }}</option>@foreach ($users as $u)<option value="{{ $u->id }}" @selected(request('user') == $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        <div><label class="label !text-xs">{{ __('الحالة') }}</label><select name="status" class="input !w-36"><option value="">{{ __('الكل') }}</option>@foreach (['open' => __('مفتوحة'), 'closed' => __('مغلقة'), 'short' => __('فيها عجز'), 'over' => __('فيها زيادة')] as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
    </x-filter-bar>
    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>{{ __('الصندوق') }}</th><th>{{ __('الفتح') }}</th><th>{{ __('الإغلاق') }}</th><th>{{ __('العهدة') }}</th><th>{{ __('المتوقع') }}</th><th>{{ __('المعدود') }}</th><th>{{ __('الفرق') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($sessions as $s)
                @php $diff = $s->counted_cash !== null ? (float) $s->counted_cash - (float) $s->expected_cash : null; @endphp
                <tr>
                    <td>{{ $s->cashRegister->branch->name }} · {{ $s->cashRegister->name }}</td>
                    <td class="tabular-nums text-slate-500">{{ $s->opened_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}<div class="text-xs">{{ $s->opener->name }}</div></td>
                    <td class="tabular-nums text-slate-500">@if ($s->closed_at){{ $s->closed_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}<div class="text-xs">{{ $s->closer?->name }}</div>@else<span class="badge bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">{{ __('مفتوحة') }}</span>@endif</td>
                    <td class="tabular-nums">{{ number_format((float) $s->opening_cash, 2) }}</td>
                    <td class="tabular-nums">{{ $s->expected_cash !== null ? number_format((float) $s->expected_cash, 2) : '—' }}</td>
                    <td class="tabular-nums">{{ $s->counted_cash !== null ? number_format((float) $s->counted_cash, 2) : '—' }}</td>
                    <td @class(['tabular-nums font-semibold', 'text-rose-600' => $diff < 0, 'text-emerald-600' => $diff > 0])>{{ $diff !== null ? number_format($diff, 2) : '—' }}</td>
                    <td><a class="text-brand-600" href="{{ route('sessions.show', $s) }}">{{ __('التفاصيل') }}</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="py-6 text-center text-slate-500">{{ __('لا توجد ورديات.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $sessions->links() }}</div>
    </div>
</x-layouts.app>
