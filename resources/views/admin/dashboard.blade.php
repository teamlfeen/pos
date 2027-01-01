<x-layouts.admin title="نظرة عامة" subtitle="حالة المتاجر والاشتراكات والمدفوعات في المنصة.">
    <x-slot:beside><x-admin.store-scope /></x-slot:beside>
    @php
        $fmt = fn ($d) => $d?->timezone(config('app.display_timezone'))->format('Y-m-d');
        $d = $counts['detail'];
        $waiting = ($states['pending'] ?? 0) + ($states['trial'] ?? 0);
        // ما يحتاج إجراء: [العدد، النص، الرابط]
        // كل مشرف يرى ما يخص صلاحياته فقط (TAS-3177): الإيراد لمن يملك التحصيل، والمتاجر لمن يملكها
        $me = auth('platform')->user();
        $sees = fn (string $area) => (bool) $me?->allows($area);
        $todo = array_filter([
            [$d['support'], __('تذاكر دعم بانتظار ردنا'), route('admin.support.index'), 'support'],
            [$mine ?? 0, __('تذاكر مسندة إليك'), route('admin.support.index', ['tab' => 'open', 'assigned' => 'me']), 'support'],
            [$d['subscription_requests'], __('طلبات اشتراك وتغيير باقة'), route('admin.stores.index'), 'stores'],
            [$d['cancellations'], __('طلبات إلغاء'), route('admin.stores.index'), 'stores'],
            [$d['legal'], __('طلبات توثيق'), route('admin.stores.index', ['legal' => 'pending']), 'stores'],
            [$d['sector_requests'], __('طلبات فتح فئة نشاط'), route('admin.stores.index', ['legal' => 'sectors']), 'stores'],
            [$d['payments_review'], __('متاجر تنتظر اعتماد الدفع'), route('admin.store-payments.index', ['status' => 'pending']), 'store_payments'],
            [$d['payout_accounts'], __('حسابات تسوية تنتظر المراجعة'), route('admin.store-payments.index', ['tab' => 'accounts']), 'store_payments'],
            [$d['payouts_due'], __('تسويات مستحقة التحويل'), route('admin.store-payments.index', ['tab' => 'payouts']), 'store_payments'],
            [$d['data_requests'], __('طلبات بيانات جديدة'), route('admin.data-requests.index'), 'data_requests'],
            [$d['service_orders'], __('طلبات خدمات مدفوعة تنتظر التنفيذ'), route('admin.services.index'), 'services'],
            [$d['marketer_payouts'], __('طلبات صرف عمولات المسوقين'), route('admin.marketers.index'), 'marketers'],
        ], fn ($t) => $t[0] > 0 && $sees($t[3]));
        $max = max(1, $months->max('amount'));
        $kindIcon = [
            'signup' => 'M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6',
            'payment' => 'M3 6h18v12H3zM3 10h18M7 15h3',
            'data' => 'M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z',
            'payout' => 'M4 7h14l-3-3M20 17H6l3 3',
        ];
    @endphp

    @if ($sees('stores'))
    <div class="grid grid-cols-2 gap-3 xl:grid-cols-4" data-admin-kpis>
        <x-stat :label="__('المتاجر النشطة')" :value="$states['active'] ?? 0" :hint="__('كل المتاجر: :n، والجديدة هذا الشهر: :m', ['n' => $total, 'm' => $signupsMonth])" :href="route('admin.stores.index')" />
        <x-stat :label="__('اشتراكات منتظرة')" :value="$waiting + $d['subscription_requests']" :hint="__('بانتظار الدفع: :a، وطلبات تغيير: :b', ['a' => $waiting, 'b' => $d['subscription_requests']])" :href="route('admin.stores.index')" />
        @if ($sees('billing'))
            <x-stat :label="__('الإيراد الشهري المتكرر')" :value="$mrr" money :hint="__('من الاشتراكات الفعالة')" />
            <x-stat :label="__('المحصّل هذا الشهر')" :value="$revenueMonth" money :hint="__('دفعات الاشتراكات')" :href="route('admin.payments.index')" />
        @endif
    </div>
    @endif

    <div @class(['grid gap-4 lg:grid-cols-3', 'mt-4' => $sees('stores')])>
        @if ($sees('billing'))
        <section class="card lg:col-span-2" data-admin-revenue>
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="font-bold">{{ __('الإيراد المحصّل') }}</h2>
                <span class="text-xs text-slate-500">{{ __('آخر 6 أشهر') }}</span>
            </div>
            <div class="mt-5 grid h-48 grid-cols-6 items-end gap-3" role="list">
                @foreach ($months as $m)
                    @php $h = $m['amount'] > 0 ? max(4, round($m['amount'] / $max * 100)) : 0; @endphp
                    <div class="flex h-full flex-col items-center justify-end gap-1.5" role="listitem" aria-label="{{ $m['month']->translatedFormat('F Y') }}: {{ number_format($m['amount'], 2) }}">
                        <span class="text-[11px] font-semibold tabular-nums text-slate-500"><bdi>{{ $m['amount'] >= 1000 ? number_format($m['amount'] / 1000, 1).'k' : number_format($m['amount']) }}</bdi></span>
                        <span @class(['w-full max-w-12 rounded-t-lg', 'bg-slate-900 dark:bg-white' => $loop->last, 'bg-slate-300 dark:bg-slate-600' => ! $loop->last]) style="height: {{ $h }}%"></span>
                        <span class="h-px w-full bg-slate-200 dark:bg-slate-800"></span>
                        <span class="text-xs text-slate-500">{{ $m['month']->translatedFormat('M') }}</span>
                    </div>
                @endforeach
            </div>
        </section>
        @endif

        <section @class(['card', 'lg:col-span-3' => ! $sees('billing')]) data-admin-todo>
            <h2 class="font-bold">{{ __('يحتاج إجراء') }}</h2>
            @forelse ($todo as [$n, $label, $url, $area])
                <a href="{{ $url }}" @if ($label === __('طلبات توثيق')) data-legal-pending @endif class="mt-3 flex items-center gap-3 rounded-xl border border-slate-200 p-3 text-sm hover:border-slate-400 dark:border-slate-800 dark:hover:border-slate-600">
                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-slate-900 text-xs font-bold tabular-nums text-white dark:bg-white dark:text-slate-900">{{ $n > 99 ? '99+' : $n }}</span>
                    <span class="min-w-0 flex-1 font-medium">{{ $label }}</span>
                    <svg class="size-4 shrink-0 text-slate-400 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
                </a>
            @empty
                <div class="mt-6 flex flex-col items-center gap-2 py-6 text-center text-sm text-slate-500">
                    <svg class="size-8 text-slate-300 dark:text-slate-600" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4M12 21a9 9 0 110-18 9 9 0 010 18z"/></svg>
                    {{ __('لا شيء ينتظر الإجراء.') }}
                </div>
            @endforelse
        </section>
    </div>

    @if ($sees('stores'))
    {{-- توزيع المتاجر على حالات الاشتراك (TAS-3877): شريط واحد بدل صف أرقام يكرر البطاقات العلوية، وكل حالة رابط لقائمتها --}}
    @php
        $dist = collect(\App\Models\Subscription::STATES)->map(fn ($v, $k) => [__($v[0]), (int) ($states[$k] ?? 0)])->put('none', [__('بلا اشتراك'), max(0, $total - $states->sum())])->filter(fn ($x) => $x[1] > 0);
        $shade = ['active' => 'bg-slate-900 dark:bg-white', 'trial' => 'bg-slate-600 dark:bg-slate-300', 'pending' => 'bg-slate-400', 'grace' => 'bg-slate-300 dark:bg-slate-500', 'expired' => 'bg-slate-200 dark:bg-slate-600', 'suspended' => 'bg-slate-500 dark:bg-slate-400', 'cancelled' => 'bg-slate-100 dark:bg-slate-700', 'none' => 'bg-slate-100 dark:bg-slate-800'];
    @endphp
    <section class="card mt-4" data-admin-states>
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="font-bold">{{ __('المتاجر حسب حالة الاشتراك') }}</h2>
            <a href="{{ route('admin.stores.index') }}" class="text-sm text-slate-500 hover:underline">{{ __('كل المتاجر') }} ({{ $total }})</a>
        </div>
        @if ($total)
            <div class="mt-4 flex h-3 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800" aria-hidden="true">
                @foreach ($dist as $k => [$label, $n])<span class="{{ $shade[$k] ?? 'bg-slate-300' }} border-e border-white last:border-0 dark:border-slate-900" style="width: {{ round($n / $total * 100, 2) }}%"></span>@endforeach
            </div>
            <ul class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
                @foreach ($dist as $k => [$label, $n])
                    <li><a href="{{ route('admin.stores.index', ['state' => $k]) }}" class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm hover:border-slate-400 dark:border-slate-800 dark:hover:border-slate-600" data-state-link="{{ $k }}">
                        <span class="size-2.5 shrink-0 rounded-full {{ $shade[$k] ?? 'bg-slate-300' }}" aria-hidden="true"></span>
                        <span class="min-w-0 flex-1 truncate">{{ $label }}</span>
                        <span class="font-bold tabular-nums">{{ $n }}</span>
                    </a></li>
                @endforeach
            </ul>
        @else
            <p class="mt-3 text-sm text-slate-500">{{ __('لا توجد متاجر في هذا النطاق.') }}</p>
        @endif
    </section>

    <div class="mt-4 grid items-start gap-4 lg:grid-cols-3">
        <section class="card lg:col-span-2" data-admin-activity>
            <div class="flex items-baseline justify-between gap-2">
                <h2 class="font-bold">{{ __('آخر النشاط') }}</h2>
                <a href="{{ route('admin.stores.index') }}" class="text-sm text-slate-500 hover:underline">{{ __('كل المتاجر') }}</a>
            </div>
            <ol class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($activity as $a)
                    <li>
                        <a @if ($a['url']) href="{{ $a['url'] }}" @endif class="-mx-2 flex items-center gap-3 rounded-xl px-2 py-2.5 text-sm hover:bg-slate-50 dark:hover:bg-slate-800/60">
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $kindIcon[$a['kind']] }}"/></svg></span>
                            <span class="min-w-0 flex-1"><span class="block truncate font-medium">{{ $a['title'] }}</span><span class="block truncate text-slate-500">{{ $a['text'] }}</span></span>
                            @isset($a['amount'])<span class="shrink-0 font-semibold tabular-nums"><bdi>{{ number_format($a['amount'], 2) }}</bdi> <x-sar /></span>@endisset
                            <time class="shrink-0 text-xs text-slate-500" datetime="{{ $a['at']->toIso8601String() }}">{{ $a['at']->diffForHumans() }}</time>
                        </a>
                    </li>
                @empty
                    <li class="py-6 text-center text-sm text-slate-500">{{ __('لا يوجد نشاط بعد.') }}</li>
                @endforelse
            </ol>
        </section>

        <div class="space-y-4">
            <section class="card">
                <h2 class="font-bold">{{ __('طلبات الاشتراك والإلغاء') }}</h2>
                @foreach ($refunds as $s)
                    <a href="{{ route('admin.stores.show', $s->establishment) }}" class="mt-3 flex items-center justify-between gap-3 rounded-xl border border-slate-900 p-3 text-sm dark:border-white" data-refund-request>
                        <span class="min-w-0"><span class="block truncate font-medium">{{ $s->establishment?->name }}</span><span class="text-slate-500">{{ __('إلغاء واسترداد') }}: <bdi>{{ number_format($s->paidTotal(), 2) }}</bdi> <x-sar /></span></span>
                        <bdi class="shrink-0 text-slate-500">{{ $fmt($s->cancel_requested_at) }}</bdi>
                    </a>
                @endforeach
                @forelse ($requests as $s)
                    <a href="{{ route('admin.stores.show', $s->establishment) }}" class="mt-3 flex items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 text-sm hover:border-slate-400 dark:border-slate-800">
                        <span class="min-w-0"><span class="block truncate font-medium">{{ $s->establishment?->name }}</span><span class="text-slate-500">{{ $s->status === 'pending' ? __('اشتراك جديد') : $s->plan->label().' ←' }} {{ $s->requestedPlan?->label() }} ({{ __(\App\Models\Subscription::CYCLES[$s->requested_cycle] ?? '') }})</span></span>
                        <bdi class="shrink-0 text-slate-500">{{ $fmt($s->requested_at) }}</bdi>
                    </a>
                @empty
                    @if ($refunds->isEmpty())<p class="mt-3 text-sm text-slate-500">{{ __('لا توجد طلبات.') }}</p>@endif
                @endforelse
            </section>
            <section class="card">
                <h2 class="font-bold">{{ __('تنتهي خلال 7 أيام') }}</h2>
                @forelse ($ending as $s)
                    <a href="{{ route('admin.stores.show', $s->establishment) }}" class="mt-3 flex items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 text-sm hover:border-slate-400 dark:border-slate-800">
                        <span class="min-w-0"><span class="block truncate font-medium">{{ $s->establishment?->name }}</span><span class="text-slate-500">{{ $s->plan->label() }} · {{ $s->stateLabel() }}</span></span>
                        <bdi class="shrink-0 text-slate-500">{{ $fmt($s->endsOn()) }}</bdi>
                    </a>
                @empty
                    <p class="mt-3 text-sm text-slate-500">{{ __('لا توجد اشتراكات قريبة من الانتهاء.') }}</p>
                @endforelse
            </section>
        </div>
    </div>

    @endif
</x-layouts.admin>
