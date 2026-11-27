<x-layouts.app title="الورديات">
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat label="ورديات مفتوحة الآن" :value="$stats['open']" :tone="$stats['open'] ? 'good' : null" />
        <x-stat label="ورديات مغلقة" :value="$stats['closed']" :hint="$range->label()" />
        <x-stat label="النقد المتوقع المسلّم" :value="$stats['expected']" money />
        <x-stat label="العجز" :value="$stats['short']" money :tone="$stats['short'] < 0 ? 'bad' : null" :hint="$stats['short_n'].' وردية فيها عجز'" />
        <x-stat label="الزيادة" :value="$stats['over']" money :tone="$stats['over'] > 0 ? 'warn' : null" />
    </div>
    <x-filter-bar :range="$range">
        <div><label class="label !text-xs">الصندوق</label><select name="register" class="input !w-52"><option value="">كل الصناديق</option>@foreach ($registers as $r)<option value="{{ $r->id }}" @selected(request('register') == $r->id)>{{ $r->branch->name }} · {{ $r->name }}</option>@endforeach</select></div>
        <div><label class="label !text-xs">الكاشير</label><select name="user" class="input !w-44"><option value="">الكل</option>@foreach ($users as $u)<option value="{{ $u->id }}" @selected(request('user') == $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        <div><label class="label !text-xs">الحالة</label><select name="status" class="input !w-36"><option value="">الكل</option>@foreach (['open' => 'مفتوحة', 'closed' => 'مغلقة', 'short' => 'فيها عجز', 'over' => 'فيها زيادة'] as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
    </x-filter-bar>
    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>الصندوق</th><th>الفتح</th><th>الإغلاق</th><th>العهدة</th><th>المتوقع</th><th>المعدود</th><th>الفرق</th><th></th></tr></thead>
            <tbody>
            @forelse ($sessions as $s)
                @php $diff = $s->counted_cash !== null ? (float) $s->counted_cash - (float) $s->expected_cash : null; @endphp
                <tr>
                    <td>{{ $s->cashRegister->branch->name }} · {{ $s->cashRegister->name }}</td>
                    <td class="tabular-nums text-slate-500">{{ $s->opened_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}<div class="text-xs">{{ $s->opener->name }}</div></td>
                    <td class="tabular-nums text-slate-500">@if ($s->closed_at){{ $s->closed_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}<div class="text-xs">{{ $s->closer?->name }}</div>@else<span class="badge bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">مفتوحة</span>@endif</td>
                    <td class="tabular-nums">{{ number_format((float) $s->opening_cash, 2) }}</td>
                    <td class="tabular-nums">{{ $s->expected_cash !== null ? number_format((float) $s->expected_cash, 2) : '—' }}</td>
                    <td class="tabular-nums">{{ $s->counted_cash !== null ? number_format((float) $s->counted_cash, 2) : '—' }}</td>
                    <td @class(['tabular-nums font-semibold', 'text-rose-600' => $diff < 0, 'text-emerald-600' => $diff > 0])>{{ $diff !== null ? number_format($diff, 2) : '—' }}</td>
                    <td><a class="text-brand-600" href="{{ route('sessions.show', $s) }}">التفاصيل</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="py-6 text-center text-slate-500">لا توجد ورديات.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $sessions->links() }}</div>
    </div>
</x-layouts.app>
