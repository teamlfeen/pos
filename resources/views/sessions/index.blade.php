<x-layouts.app title="الورديات">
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
