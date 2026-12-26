{{-- سعر الإضافة ونوعه وحق المنشأة فيها (قسم الإضافات وإضافات المتجر، TAS-2882): مجانية، أو لمرة واحدة، أو شهري/سنوي، مع التجربة.
     $key و$name و$paid و$asub و$active و$isOwner و$methods و$hasCard --}}
@php $canBuy = $methods || \App\Platform\ServiceBalance::canSpend(auth()->user()?->establishment_id); /* البطاقة أو رصيد الخدمات (TAS-3762) */ @endphp
@php
    $model = \App\Support\Addons::model($key);
    $cycles = \App\Support\Addons::cycles($key);
    $trialDays = \App\Support\Addons::trialDays($key);
    $canTrial = $paid && $isOwner && \App\Support\Addons::canTrial($est ?? null, $key);
    $inTrial = $active && $asub?->cycle === 'trial';
    $owned = $active && $asub?->cycle === 'once';
    $unit = ['once' => __('لمرة واحدة'), 'monthly' => __('/ شهريًا'), 'yearly' => __('/ سنويًا')];
    $date = fn ($v) => $v?->timezone(config('app.display_timezone'))->format('Y-m-d');
@endphp
<div class="rounded-xl bg-slate-50 px-3 py-2 text-sm dark:bg-slate-800/60" data-addon-price data-model="{{ $model }}">
    <div class="flex flex-wrap items-center justify-between gap-2">
        @if (! $paid)
            <span class="badge badge-good" data-free>{{ __('مجانية') }}</span>
        @else
            <span>
                @foreach ($cycles as $c)<bdi class="font-bold">{{ number_format(\App\Support\Addons::price($key, $c), 2) }}</bdi> <x-sar /> <span class="text-slate-500">{{ $unit[$c] }}</span>@if (! $loop->last) · @endif @endforeach
            </span>
            @if ($owned)<span class="badge badge-good">{{ __('مملوكة لك') }}</span>
            @elseif ($inTrial)<span class="badge badge-warn">{{ __('تجربة حتى :date', ['date' => $date($asub->ends_at)]) }}</span>
            @elseif ($active)<span class="badge badge-good">{{ __('مشترك حتى :date', ['date' => $date($asub->ends_at)]) }}</span>
            @elseif ($trialDays > 0 && $canTrial)<span class="text-xs text-slate-500">{{ __('تجربة مجانية :n يومًا', ['n' => $trialDays]) }}</span>
            @endif
        @endif
    </div>
    @if ($paid && $model === 'once')<p class="mt-1 text-xs text-slate-500">{{ __('تدفع مرة واحدة وتبقى لك بلا تجديد.') }}</p>@endif
    @if ($active && ! $inTrial && ! $owned && $isOwner && $hasCard)
        <form method="POST" action="{{ route('subscription.auto-renew') }}" class="mt-1 flex items-center justify-between gap-2 text-xs text-slate-500">@csrf @method('PUT')
            <input type="hidden" name="addon" value="{{ $key }}"><input type="hidden" name="on" value="{{ $asub->auto_renew ? 0 : 1 }}">
            <span>{{ $asub->auto_renew ? __('تتجدد تلقائيًا') : __('لا تتجدد تلقائيًا') }}@if ($asub->renew_error) — {{ $asub->renew_error }}@endif</span>
            <button class="underline">{{ $asub->auto_renew ? __('إيقاف التجديد') : __('تشغيل التجديد') }}</button>
        </form>
    @endif
</div>
@if ($paid && (! $active || $inTrial) && \App\Support\AddonPolicy::offered($est ?? null, $key))
    <div class="flex flex-wrap items-center justify-end gap-2">
        @if ($canTrial)
            <form method="POST" action="{{ route('addons.trial', $key) }}">@csrf
                <button class="btn btn-ghost border border-slate-300 !py-1.5 text-sm dark:border-slate-700" data-trial>{{ __('جرّبها مجانًا :n يومًا', ['n' => $trialDays]) }}</button>
            </form>
        @endif
        @if ($isOwner && $canBuy)
            <button type="button" class="btn btn-primary !py-1.5 text-sm" onclick="document.getElementById('dlg-addon-{{ $key }}').showModal()" data-buy>
                {{ $model === 'once' ? __('شراء') : ($asub && in_array($asub->cycle, ['monthly', 'yearly'], true) ? __('تجديد الاشتراك') : __('اشترك')) }}
            </button>
        @elseif ($isOwner)
            <span class="text-xs text-slate-500">{{ $model === 'once' ? __('للشراء تواصل مع الدعم') : __('للاشتراك تواصل مع الدعم') }}@if (config('platform.support_phone')): <bdi dir="ltr">{{ config('platform.support_phone') }}</bdi>@endif</span>
        @else
            <span class="text-xs text-slate-500">{{ __('يشترك فيها مالك المنشأة.') }}</span>
        @endif
    </div>
    @if ($isOwner && $canBuy)
        <dialog id="dlg-addon-{{ $key }}" class="m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
            <form method="POST" action="{{ route('subscription.pay') }}" class="p-6">
                @csrf
                <input type="hidden" name="purpose" value="addon"><input type="hidden" name="addon" value="{{ $key }}">
                <div class="flex items-start justify-between gap-3">
                    <h3 class="text-lg font-bold">{{ $model === 'once' ? __('شراء «:name»', ['name' => __($name)]) : __('الاشتراك في «:name»', ['name' => __($name)]) }}</h3>
                    <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
                </div>
                <div class="mt-4 space-y-2 text-sm">
                    @foreach ($cycles as $c)
                        <label class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-800">
                            <span class="flex items-center gap-2"><input type="radio" name="cycle" value="{{ $c }}" @checked($loop->first)> {{ __(\App\Models\AddonSubscription::CYCLES[$c]) }}</span>
                            <span><bdi>{{ number_format(\App\Support\Addons::price($key, $c), 2) }}</bdi> <x-sar /></span>
                        </label>
                    @endforeach
                </div>
                <p class="mt-2 text-xs text-slate-500">{{ $model === 'once' ? __('دفعة واحدة، والإضافة لك دائمًا بلا تجديد.') : __('يتجدد في نهاية كل فترة من بطاقتك المحفوظة، ونذكّرك قبلها بثلاثة أيام. يمكنك إيقاف التجديد في أي وقت.') }}</p>
                @include('billing.partials.methods')
                @if ($methods)<button class="btn btn-primary mt-5 w-full" data-pay-now>{{ __('ادفع الآن') }}</button>@endif
            </form>
        </dialog>
    @endif
@endif
