{{-- مسوّق واحد (TAS-2975): الرمز والرابط، والرصيد، والمتاجر، والعمولات، وطلبات السحب --}}
<x-layouts.admin :title="$m->name" :subtitle="__('مسوّق بالعمولة · :phone', ['phone' => $m->phone])">
    @php $f = fn ($v) => number_format((float) $v, 2); $d = fn ($t) => $t?->timezone(config('app.display_timezone'))->format('Y-m-d'); $link = \App\Platform\Marketing::link($m);
        $mkForm = $m->only('name', 'phone', 'email', 'code', 'holder', 'max_uses', 'note', 'city', 'cr_number', 'commission_type', 'commission', 'discount_type', 'discount') + ['iban' => $m->iban, 'expires_on' => $m->expires_on?->toDateString()]; @endphp
    <x-slot:actions>
        <a href="{{ route('admin.marketers.index') }}" class="btn btn-ghost">{{ __('كل المسوقين') }}</a>
        @unless ($m->approved())
            <form method="POST" action="{{ route('admin.marketers.approve', $m) }}">@csrf<button class="btn btn-primary">{{ __('اعتماد الطلب') }}</button></form>
        @endunless
        <form method="POST" action="{{ route('admin.marketers.toggle', $m) }}">@csrf<button @class(['btn', 'btn-ghost text-rose-600 dark:text-rose-400' => $m->is_active, 'btn-primary' => ! $m->is_active])>{{ $m->is_active ? __('إيقاف') : __('تفعيل') }}</button></form>
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-marketer", @json($mkForm), @json(route('admin.marketers.update', $m)))'>{{ __('تعديل') }}</button>
    </x-slot:actions>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-marketer-balances>
        <div class="card"><p class="text-sm text-slate-500">{{ __('قابل للسحب') }}</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($balances['available']) }}</bdi> <x-sar /></p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('معلّق') }}</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($balances['pending']) }}</bdi> <x-sar /></p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('في طلب سحب') }}</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($balances['requested']) }}</bdi> <x-sar /></p></div>
        <div class="card"><p class="text-sm text-slate-500">{{ __('حُوّل له') }}</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ $f($balances['paid']) }}</bdi> <x-sar /></p></div>
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-3">
        <section class="card space-y-3 lg:col-span-1" data-marketer-code>
            <div class="flex items-center justify-between gap-2"><h2 class="font-bold">{{ __('الرمز والرابط') }}</h2>
                <span class="badge {{ $usable ? 'badge-good' : 'badge-bad' }}">{{ $usable ? __('فعّال') : (! $m->approved() ? __(\App\Models\Marketer::STATUSES[$m->status]) : ($m->is_active ? __('انتهى الرمز') : __('موقوف'))) }}</span></div>
            <div class="flex items-center justify-between rounded-xl bg-slate-100 px-3 py-2 dark:bg-slate-800"><span class="text-sm text-slate-500">{{ __('الرمز') }}</span><b class="font-mono text-lg tracking-widest" dir="ltr">{{ $m->code }}</b></div>
            <input class="input text-xs" dir="ltr" readonly value="{{ $link }}" onfocus="this.select()" aria-label="{{ __('الرابط') }}">
            <dl class="space-y-1.5 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('حد الاستخدام') }}</dt><dd class="tabular-nums">{{ $m->max_uses ? __('المتاجر: :n من :max', ['n' => $stores->count(), 'max' => $m->max_uses]) : __('بلا حد') }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('ينتهي') }}</dt><dd class="tabular-nums">{{ $m->expires_on?->toDateString() ?? __('لا ينتهي') }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('الآيبان') }}</dt><dd dir="ltr" class="font-mono text-xs">{{ $m->iban ? trim(chunk_split($m->iban, 4, ' ')) : '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('العمولة') }}</dt><dd class="tabular-nums" dir="ltr">{{ $m->commission_type ? ($m->commission_type === 'pct' ? $m->commission.'%' : $f($m->commission).' '.__('ر.س')) : __('نسب المنصة') }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('خصم من يستخدم رمزه') }}</dt><dd class="tabular-nums" dir="ltr">{{ $m->discount_type ? ($m->discount_type === 'pct' ? $m->discount.'%' : $f($m->discount).' '.__('ر.س')) : __('نسب المنصة') }}</dd></div>
                @php $st = \App\Platform\Marketing::stats($m); @endphp
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('النقرات / التحويل') }}</dt><dd class="tabular-nums" dir="ltr">{{ number_format($st['clicks']) }} / {{ $st['conversion'] === null ? '—' : $st['conversion'].'%' }}</dd></div>
                @if ($m->city || $m->channels)<div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('المدينة والقنوات') }}</dt><dd class="text-end">{{ collect([$m->city, ...collect($m->channels ?? [])->map(fn ($c) => __(\App\Models\Marketer::CHANNELS[$c] ?? $c))])->filter()->implode('، ') }}</dd></div>@endif
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('آخر دخول للبوابة') }}</dt><dd class="tabular-nums">{{ $d($m->last_login_at) ?? '—' }}</dd></div>
            </dl>
            @if ($m->note)<p class="rounded-lg bg-slate-100 p-2 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $m->note }}</p>@endif
        </section>

        <section class="card overflow-x-auto lg:col-span-2" data-marketer-stores>
            <h2 class="mb-3 font-bold">{{ __('المتاجر') }} <span class="text-sm font-normal text-slate-500">({{ $stores->count() }})</span></h2>
            @if ($stores->isEmpty())
                <x-empty>{{ __('لم يسجّل متجر برمزه بعد.') }}</x-empty>
            @else
                <table class="table">
                    <thead><tr><th>{{ __('المتجر') }}</th><th>{{ __('نُسب في') }}</th><th>{{ __('الاشتراك') }}</th></tr></thead>
                    <tbody>
                    @foreach ($stores as $s)
                        <tr><td><a href="{{ route('admin.stores.show', $s) }}" class="font-medium hover:underline">{{ $s->name }}</a></td><td class="tabular-nums">{{ $d($s->marketer_at) }}</td>
                            <td>{{ $s->subscription?->plan?->label() ?? '—' }} @if ($s->subscription)<span class="badge">{{ __(\App\Models\Subscription::STATUSES[$s->subscription->status] ?? $s->subscription->status) }}</span>@endif</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>

    <section class="card mt-4 overflow-x-auto" data-marketer-commissions>
        <h2 class="mb-3 font-bold">{{ __('العمولات') }}</h2>
        @if ($commissions->isEmpty())
            <x-empty>{{ __('لا توجد عمولات بعد.') }}</x-empty>
        @else
            <table class="table">
                <thead><tr><th>{{ __('المتجر') }}</th><th>{{ __('النوع') }}</th><th class="text-end">{{ __('سعر الباقة') }}</th><th class="text-end">{{ __('الخصم') }}</th><th class="text-end">{{ __('المدفوع') }}</th><th class="text-end">{{ __('العمولة') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                @foreach ($commissions as $c)
                    <tr>
                        <td><span class="font-medium">{{ $c->establishment->name ?? '—' }}</span><div class="text-xs text-slate-500">{{ $d($c->created_at) }}</div></td>
                        <td>{{ __(\App\Models\MarketerCommission::KINDS[$c->kind] ?? $c->kind) }}</td>
                        <td class="text-end tabular-nums">{{ $c->kind === 'reversal' ? '—' : $f($c->base) }}</td>
                        <td class="text-end tabular-nums">{{ $c->kind === 'reversal' ? '—' : $f($c->discount) }}</td>
                        <td class="text-end tabular-nums">{{ $c->kind === 'reversal' ? '—' : $f($c->paid) }}</td>
                        <td class="text-end font-semibold tabular-nums"><bdi dir="ltr">{{ $f($c->amount) }}</bdi></td>
                        <td><span class="badge {{ \App\Models\MarketerCommission::TONES[$c->state()] ?? '' }}">{{ $c->stateLabel() }}</span>@if ($c->state() === 'pending')<div class="text-xs text-slate-500">{{ __('متاحة في :date', ['date' => $d($c->available_at)]) }}</div>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>

    @if ($payouts->isNotEmpty())
        <section class="card mt-4 overflow-x-auto">
            <h2 class="mb-3 font-bold">{{ __('طلبات السحب') }}</h2>
            <table class="table">
                <thead><tr><th>{{ __('التاريخ') }}</th><th class="text-end">{{ __('المبلغ') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('رقم الحوالة') }}</th></tr></thead>
                <tbody>
                @foreach ($payouts as $p)
                    <tr><td class="tabular-nums">{{ $d($p->created_at) }}</td><td class="text-end tabular-nums">{{ $f($p->amount) }}</td><td><span class="badge {{ \App\Models\MarketerPayout::TONES[$p->status] ?? '' }}">{{ $p->statusLabel() }}</span>@if ($p->reject_reason)<div class="text-xs text-slate-500">{{ $p->reject_reason }}</div>@endif</td><td>{{ $p->reference ?? '—' }}</td></tr>
                @endforeach
                </tbody>
            </table>
            @if ($payouts->firstWhere('status', 'pending'))<a href="{{ route('admin.marketers.index', ['tab' => 'payouts']) }}" class="btn btn-ghost mt-3">{{ __('تنفيذ الطلب المعلّق') }}</a>@endif
        </section>
    @endif

    @include('admin.partials.marketer-dialog')
</x-layouts.admin>
