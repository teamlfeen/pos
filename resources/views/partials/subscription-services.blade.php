{{-- خدمات الاشتراك وسعرها وما تشمله وبنود الفاتورة القادمة (TAS-3498) --}}
@php
    $q = \App\Platform\ServicePricing::forSubscription($sub, $sub->cycle);
    $fmtN = fn ($v) => number_format((float) $v, 2);
@endphp
<div class="flex flex-wrap items-start justify-between gap-3" data-sub-services>
    <div class="min-w-0">
        <p class="text-sm text-slate-500">{{ __('خدماتك') }}</p>
        <h2 class="mt-1 text-2xl font-extrabold">{{ collect($q['names'] ?? collect($q['lines'])->pluck('name'))->implode(app()->isLocale('ar') ? '، ' : ', ') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ __(\App\Models\Subscription::CYCLES[$sub->cycle] ?? $sub->cycle) }} · <bdi>{{ $fmtN($q['state_total']) }}</bdi> <x-sar /></p>
    </div>
    <span class="badge {{ $sub->stateBadge() }}" data-sub-state="{{ $sub->state() }}">{{ __($sub->stateLabel()) }}</span>
</div>
<dl class="mt-4 grid gap-1.5 text-sm" data-price-breakdown>
    @foreach ($q['lines'] as $line)
        <div class="flex justify-between gap-3">
            <dt>{{ $line['name'] }}@if ($line['extra_branches'] > 0) <span class="text-slate-500">({{ trans_choice(\App\Models\SubscriptionCharge::CHOICES['branches'], $line['extra_branches'], ['count' => $line['extra_branches']]) }})</span>@endif</dt>
            <dd><bdi>{{ $fmtN($line['amount']) }}</bdi></dd>
        </div>
    @endforeach
    {{-- السعر بالقناة (TAS-3926): سطر خصم لكل قناة إضافية --}}
    @foreach ($q['channel_discounts'] ?? [] as $d)
        <div class="flex justify-between gap-3 text-slate-500" data-channel-discount><dt>{{ $d['name'] }}</dt><dd><bdi>−{{ $fmtN($d['amount']) }}</bdi></dd></div>
    @endforeach
    @if (! empty($q['kept']))
        {{-- السعر الموحد (TAS-3635): باقٍ على سعره القديم حتى موعد التغيير المعلن --}}
        <p class="text-xs text-slate-500" data-kept-price>{{ __('باقٍ على سعرك الحالي حتى :date، ثم السعر الأساسي الموحد.', ['date' => $sub->price_change_at->timezone(config('app.display_timezone'))->format('Y-m-d')]) }}</p>
    @elseif (! empty($q['unified']) && $sub->cycle === 'yearly' && ! $q['renewal'])
        <p class="text-xs text-slate-500" data-renewal-price>{{ __('سعر السنة الأولى. وكل تجديد سنوي بعدها :amount ريال.', ['amount' => $fmtN(\App\Platform\ServicePricing::quote((array) $sub->services, 'yearly', [], ['renewal' => true])['state_total'])]) }}</p>
    @endif
    @if ($q['bundle'] > 0)
        <div class="flex justify-between gap-3 text-slate-500"><dt>{{ __('خصم الجمع :pct%', ['pct' => rtrim(rtrim(number_format($q['bundle_pct'], 1), '0'), '.')]) }}</dt><dd><bdi>−{{ $fmtN($q['bundle']) }}</bdi></dd></div>
    @endif
    @if ($q['extra_registers'] > 0)
        <div class="flex justify-between gap-3"><dt>{{ trans_choice(\App\Models\SubscriptionCharge::CHOICES['registers'], $q['extra_registers'], ['count' => $q['extra_registers']]) }}</dt><dd><bdi>{{ $fmtN($q['registers_amount']) }}</bdi></dd></div>
    @endif
    @if ($q['user_packs'] > 0)
        <div class="flex justify-between gap-3"><dt>{{ trans_choice(\App\Models\SubscriptionCharge::CHOICES['users'], $q['extra_users'], ['count' => $q['extra_users']]) }}</dt><dd><bdi>{{ $fmtN($q['users_amount']) }}</bdi></dd></div>
    @endif
    @if ($q['charges_total'] > 0)
        <div class="flex justify-between gap-3 border-t border-slate-200 pt-1.5 dark:border-slate-800" data-next-invoice><dt class="font-semibold">{{ __('الفاتورة القادمة مع الإضافات') }}</dt><dd class="font-semibold"><bdi>{{ $fmtN($q['total']) }}</bdi> <x-sar /></dd></div>
    @endif
</dl>
<dl class="mt-4 grid gap-1 text-sm sm:grid-cols-2">
    <div><dt class="text-slate-500">{{ ['pending' => __('آخر موعد للدفع'), 'trial' => __('نهاية التجربة المجانية')][$sub->status] ?? __('نهاية الفترة المدفوعة') }}</dt><dd class="font-bold"><bdi>{{ $sub->endsOn()?->timezone(config('app.display_timezone'))->format('Y-m-d') ?? __('بلا نهاية') }}</bdi></dd></div>
    @if ($sub->daysLeft() !== null)<div><dt class="text-slate-500">{{ __('الأيام المتبقية') }}</dt><dd class="font-bold">{{ $sub->daysLeft() }}</dd></div>@endif
</dl>
{{-- المشمول والمستخدم: لا حد يوقف العمل، وما يزيد يُضاف تلقائيًا --}}
<div class="mt-5 grid gap-3 sm:grid-cols-3" data-included>
    @foreach (['branches' => [__('الفروع'), null], 'registers' => [__('الصناديق'), $q['included']['registers']], 'users' => [__('المستخدمون'), $q['included']['users']]] as $key => [$label, $inc])
        @php $used = $usage[$key]; @endphp
        <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
            <div class="flex justify-between gap-2 text-sm"><span>{{ $label }}</span><span class="font-bold"><bdi>{{ $inc === null ? $used : $used.' / '.$inc }}</bdi></span></div>
            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                <div class="h-full rounded-full bg-slate-900 dark:bg-white" style="width: {{ $inc ? min(100, round($used / max(1, $inc) * 100)) : 100 }}%"></div>
            </div>
            <p class="mt-1.5 text-xs text-slate-500">{{ $inc === null ? (! empty($q['unified']) ? __('كل فرع إضافي :amount ريال', ['amount' => $fmtN(\App\Platform\ServicePricing::settings()['unified']['branch_'.$sub->cycle] ?? 0)]) : __('كل فرع بسعر خدمته')) : ($used > $inc ? __('الزيادة محسوبة في السعر') : __('مشمول في سعرك')) }}</p>
        </div>
    @endforeach
</div>
@if ($charges->isNotEmpty())
    <div class="mt-5" data-charges>
        <h3 class="text-sm font-bold">{{ __('تُضاف إلى فاتورتك القادمة') }}</h3>
        <p class="mt-0.5 text-xs text-slate-500">{{ __('ما أضفته أثناء الفترة المدفوعة، بنسبة المدة المتبقية منها. وإن أزلته قبل الفاتورة لا يُحسب عليك.') }}</p>
        <ul class="mt-2 divide-y divide-slate-200 text-sm dark:divide-slate-800">
            @foreach ($charges as $c)
                <li class="flex flex-wrap items-center justify-between gap-2 py-1.5">
                    <span>{{ $c->describe() }} <span class="text-xs text-slate-500"><bdi>{{ $c->created_at->timezone(config('app.display_timezone'))->format('Y-m-d') }}</bdi></span></span>
                    <span><bdi class="font-semibold">{{ $fmtN($c->amount) }}</bdi> <x-sar />@if ($c->subscription_payment_id) <span class="badge badge-good">{{ __('دُفع') }}</span>@endif</span>
                </li>
            @endforeach
        </ul>
    </div>
@endif
@if ($canManage && ! in_array($sub->status, ['cancelled', 'suspended'], true))
    <div class="mt-5"><button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" onclick="document.getElementById('dlg-services').showModal()" data-edit-services>{{ __('تعديل الخدمات') }}</button></div>
@endif
