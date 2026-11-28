<x-layouts.app title="الاشتراك والباقة" subtitle="باقتك الحالية وحدودها، والتجديد أو الترقية.">
    @php $fmt = fn ($d) => $d?->timezone(config('app.display_timezone'))->format('Y-m-d'); @endphp
    @if (! $sub)
        <div class="card text-sm text-slate-500">هذه المنشأة غير مرتبطة باشتراك، فلا تنطبق عليها حدود الباقات.</div>
    @else
        <div class="grid gap-4 lg:grid-cols-3">
            <div class="card lg:col-span-2">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-sm text-slate-500">الباقة الحالية</p>
                        <h2 class="mt-1 text-2xl font-extrabold">{{ $sub->plan->name }}</h2>
                        <p class="mt-1 text-sm text-slate-500">{{ \App\Models\Subscription::CYCLES[$sub->cycle] ?? $sub->cycle }} · <bdi>{{ number_format($sub->plan->price($sub->cycle), 2) }}</bdi> <x-sar /></p>
                    </div>
                    <span class="badge {{ $sub->stateBadge() }}" data-sub-state="{{ $sub->state() }}">{{ $sub->stateLabel() }}</span>
                </div>
                <dl class="mt-5 grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-slate-500">{{ $sub->status === 'trial' ? 'نهاية التجربة' : 'نهاية الفترة المدفوعة' }}</dt><dd class="font-bold"><bdi>{{ $fmt($sub->endsOn()) ?? 'بلا نهاية' }}</bdi></dd></div>
                    @if ($sub->daysLeft() !== null)<div><dt class="text-slate-500">الأيام المتبقية</dt><dd class="font-bold">{{ $sub->daysLeft() }}</dd></div>@endif
                    @if ($sub->state() === 'suspended' && $sub->suspend_reason)<div class="sm:col-span-2"><dt class="text-slate-500">سبب الإيقاف</dt><dd class="font-bold">{{ $sub->suspend_reason }}</dd></div>@endif
                </dl>
                <div class="mt-5 grid gap-3 sm:grid-cols-3">
                    @foreach (\App\Models\Plan::LIMIT_LABELS as $key => $label)
                        @php $max = $sub->plan->limit($key); $used = $usage[$key]; @endphp
                        <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                            <div class="flex justify-between text-sm"><span>{{ $label }}</span><span class="font-bold"><bdi>{{ $used }} / {{ $max ?? '∞' }}</bdi></span></div>
                            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                <div class="h-full rounded-full bg-slate-900 dark:bg-white" style="width: {{ $max ? min(100, round($used / $max * 100)) : 0 }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="card">
                <h3 class="font-bold">الدفع بالتحويل البنكي</h3>
                <dl class="mt-3 space-y-2 text-sm">
                    <div><dt class="text-slate-500">البنك</dt><dd>{{ config('platform.bank.name') }}</dd></div>
                    <div><dt class="text-slate-500">اسم المستفيد</dt><dd>{{ config('platform.bank.holder') }}</dd></div>
                    <div><dt class="text-slate-500">الآيبان</dt><dd class="break-all font-mono" dir="ltr">{{ config('platform.bank.iban') }}</dd></div>
                </dl>
                <p class="mt-3 text-xs text-slate-500">اكتب اسم متجرك في وصف التحويل. للاستفسار: <bdi dir="ltr">{{ config('platform.support_phone') }}</bdi></p>
            </div>
        </div>

        @if ($sub->requestedPlan)
            <div class="card mt-4 flex flex-wrap items-center justify-between gap-3" data-sub-request>
                <p class="text-sm">طلبك قيد المراجعة: باقة «{{ $sub->requestedPlan->name }}» ({{ \App\Models\Subscription::CYCLES[$sub->requested_cycle] ?? '' }}) بمبلغ <bdi>{{ number_format($sub->requestedPlan->price($sub->requested_cycle ?? 'monthly'), 2) }}</bdi> <x-sar />. يُفعَّل بعد تأكيد التحويل.</p>
                @if ($canManage)
                    <form method="POST" action="{{ route('subscription.cancel-request') }}">@csrf @method('DELETE')<button class="btn btn-ghost">إلغاء الطلب</button></form>
                @endif
            </div>
        @endif

        @if ($canManage)
            <h2 class="mb-3 mt-8 text-lg font-bold">التجديد أو تغيير الباقة</h2>
            <div class="grid gap-4 md:grid-cols-3">
                @foreach ($plans as $plan)
                    <form method="POST" action="{{ route('subscription.request') }}" @class(['card flex flex-col', 'ring-1 ring-slate-900 dark:ring-white' => $plan->id === $sub->plan_id])>
                        @csrf
                        <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                        <div class="flex items-center justify-between gap-2"><h3 class="font-bold">{{ $plan->name }}</h3>@if ($plan->id === $sub->plan_id)<span class="badge">الحالية</span>@endif</div>
                        <p class="mt-1 text-xs text-slate-500">{{ $plan->tagline }}</p>
                        <div class="mt-3 space-y-2 text-sm">
                            <label class="flex items-center justify-between gap-2"><span class="flex items-center gap-2"><input type="radio" name="cycle" value="monthly" @checked($sub->cycle === 'monthly')> شهري</span><span><bdi>{{ number_format($plan->price_monthly, 2) }}</bdi> <x-sar /></span></label>
                            <label class="flex items-center justify-between gap-2"><span class="flex items-center gap-2"><input type="radio" name="cycle" value="yearly" @checked($sub->cycle === 'yearly')> سنوي</span><span><bdi>{{ number_format($plan->price_yearly, 2) }}</bdi> <x-sar /></span></label>
                        </div>
                        <p class="mt-3 flex-1 text-xs text-slate-500">
                            @foreach (\App\Models\Plan::LIMIT_LABELS as $key => $label){{ $label }}: {{ $plan->limit($key) ?? 'بلا حد' }}@if (! $loop->last) · @endif @endforeach
                        </p>
                        <button class="btn btn-primary mt-4 w-full">{{ $plan->id === $sub->plan_id ? 'طلب التجديد' : 'طلب هذه الباقة' }}</button>
                    </form>
                @endforeach
            </div>
        @endif

        @if ($payments->isNotEmpty())
            <h2 class="mb-3 mt-8 text-lg font-bold">المدفوعات</h2>
            <div class="card overflow-x-auto p-0">
                <table class="table">
                    <thead><tr><th>التاريخ</th><th>الباقة</th><th>الفترة</th><th>المبلغ</th><th>الطريقة</th></tr></thead>
                    <tbody>
                    @foreach ($payments as $p)
                        <tr>
                            <td><bdi>{{ $fmt($p->created_at) }}</bdi></td>
                            <td>{{ $p->plan->name }}</td>
                            <td>من <bdi>{{ $fmt($p->period_from) }}</bdi> إلى <bdi>{{ $fmt($p->period_to) }}</bdi></td>
                            <td><bdi>{{ number_format($p->amount, 2) }}</bdi> <x-sar /></td>
                            <td>{{ \App\Models\SubscriptionPayment::METHODS[$p->method] ?? $p->method }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif
</x-layouts.app>
