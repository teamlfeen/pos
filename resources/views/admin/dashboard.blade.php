<x-layouts.admin title="نظرة عامة" subtitle="حالة المتاجر والاشتراكات في المنصة.">
    @php $fmt = fn ($d) => $d?->timezone(config('app.display_timezone'))->format('Y-m-d'); @endphp
    <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
        <x-stat label="كل المتاجر" :value="$total" :hint="'جديدة هذا الشهر: '.$signupsMonth" />
        <x-stat label="فعالة" :value="$states['active'] ?? 0" tone="good" />
        <x-stat label="في التجربة" :value="$states['trial'] ?? 0" />
        <x-stat label="منتهية" :value="$states['expired'] ?? 0" tone="warn" :hint="'في مهلة السداد: '.($states['grace'] ?? 0)" />
        <x-stat label="موقوفة" :value="$states['suspended'] ?? 0" tone="bad" />
        <x-stat label="الإيراد الشهري المتكرر" :value="$mrr" money :hint="'محصّل هذا الشهر: '.number_format($revenueMonth, 2)" />
    </div>

    <div class="mt-6 grid gap-4 lg:grid-cols-2">
        <section class="card">
            <h2 class="font-bold">طلبات الترقية والتجديد</h2>
            @forelse ($requests as $s)
                <a href="{{ route('admin.stores.show', $s->establishment_id) }}" class="mt-3 flex items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 text-sm hover:border-slate-400 dark:border-slate-800">
                    <span class="min-w-0"><span class="block truncate font-medium">{{ $s->establishment?->name }}</span><span class="text-slate-500">{{ $s->plan->name }} ← {{ $s->requestedPlan?->name }} ({{ \App\Models\Subscription::CYCLES[$s->requested_cycle] ?? '' }})</span></span>
                    <bdi class="shrink-0 text-slate-500">{{ $fmt($s->requested_at) }}</bdi>
                </a>
            @empty
                <p class="mt-3 text-sm text-slate-500">لا توجد طلبات.</p>
            @endforelse
        </section>
        <section class="card">
            <h2 class="font-bold">تنتهي خلال 7 أيام</h2>
            @forelse ($ending as $s)
                <a href="{{ route('admin.stores.show', $s->establishment_id) }}" class="mt-3 flex items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 text-sm hover:border-slate-400 dark:border-slate-800">
                    <span class="min-w-0"><span class="block truncate font-medium">{{ $s->establishment?->name }}</span><span class="text-slate-500">{{ $s->plan->name }} · {{ $s->stateLabel() }}</span></span>
                    <bdi class="shrink-0 text-slate-500">{{ $fmt($s->endsOn()) }}</bdi>
                </a>
            @empty
                <p class="mt-3 text-sm text-slate-500">لا توجد اشتراكات قريبة من الانتهاء.</p>
            @endforelse
        </section>
    </div>

    <section class="card mt-4 overflow-x-auto p-0">
        <h2 class="px-5 pt-4 font-bold">أحدث المتاجر</h2>
        <table class="table mt-2">
            <thead><tr><th>المتجر</th><th>الباقة</th><th>الحالة</th><th>تاريخ التسجيل</th></tr></thead>
            <tbody>
            @foreach ($recent as $e)
                <tr>
                    <td><a href="{{ route('admin.stores.show', $e) }}" class="font-medium hover:underline">{{ $e->name }}</a></td>
                    <td>{{ $e->subscription?->plan?->name ?? '—' }}</td>
                    <td>@if ($e->subscription)<span class="badge {{ $e->subscription->stateBadge() }}">{{ $e->subscription->stateLabel() }}</span>@else — @endif</td>
                    <td><bdi>{{ $fmt($e->created_at) }}</bdi></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>
</x-layouts.admin>
