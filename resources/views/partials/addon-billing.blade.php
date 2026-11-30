{{-- سعر الإضافة المدفوعة واشتراكها وتجديده (قسم الإضافات وإضافات المتجر): $key و$name و$paid و$asub و$active و$isOwner و$methods و$hasCard --}}
    @if ($paid)
        <div class="rounded-xl bg-slate-50 px-3 py-2 text-sm dark:bg-slate-800/60" data-addon-price>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span>
                    @foreach (\App\Support\Addons::cycles($key) as $c)<bdi class="font-bold">{{ number_format(\App\Support\Addons::price($key, $c), 2) }}</bdi> <x-sar /> {{ $c === 'monthly' ? __('/ شهريًا') : __('/ سنويًا') }}@if (! $loop->last) · @endif @endforeach
                </span>
                @if ($active)<span class="badge badge-good">{{ __('مشترك حتى :date', ['date' => $asub->ends_at->timezone(config('app.display_timezone'))->format('Y-m-d')]) }}</span>@endif
            </div>
            @if ($active && $isOwner && $hasCard)
                <form method="POST" action="{{ route('subscription.auto-renew') }}" class="mt-1 flex items-center justify-between gap-2 text-xs text-slate-500">@csrf @method('PUT')
                    <input type="hidden" name="addon" value="{{ $key }}"><input type="hidden" name="on" value="{{ $asub->auto_renew ? 0 : 1 }}">
                    <span>{{ $asub->auto_renew ? __('تتجدد تلقائيًا') : __('لا تتجدد تلقائيًا') }}@if ($asub->renew_error) — {{ $asub->renew_error }}@endif</span>
                    <button class="underline">{{ $asub->auto_renew ? __('إيقاف التجديد') : __('تشغيل التجديد') }}</button>
                </form>
            @endif
        </div>
    @endif
    @if ($paid && ! $active)
        <div class="flex justify-end">
            @if ($isOwner && $methods)
                <button type="button" class="btn btn-primary !py-1.5 text-sm" onclick="document.getElementById('dlg-addon-{{ $key }}').showModal()">{{ $asub ? __('تجديد الاشتراك') : __('اشترك') }}</button>
            @elseif ($isOwner)
                <span class="text-xs text-slate-500">{{ __('للاشتراك تواصل مع الدعم') }}@if (config('platform.support_phone')): <bdi dir="ltr">{{ config('platform.support_phone') }}</bdi>@endif</span>
            @else
                <span class="text-xs text-slate-500">{{ __('يشترك فيها مالك المنشأة.') }}</span>
            @endif
        </div>
        @if ($isOwner && $methods)
            <dialog id="dlg-addon-{{ $key }}" class="m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
                <form method="POST" action="{{ route('subscription.pay') }}" class="p-6">
                    @csrf
                    <input type="hidden" name="purpose" value="addon"><input type="hidden" name="addon" value="{{ $key }}">
                    <div class="flex items-start justify-between gap-3">
                        <h3 class="text-lg font-bold">{{ __('الاشتراك في «:name»', ['name' => __($name)]) }}</h3>
                        <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
                    </div>
                    <div class="mt-4 space-y-2 text-sm">
                        @foreach (\App\Support\Addons::cycles($key) as $c)
                            <label class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-800">
                                <span class="flex items-center gap-2"><input type="radio" name="cycle" value="{{ $c }}" @checked($loop->first)> {{ __(\App\Models\AddonSubscription::CYCLES[$c]) }}</span>
                                <span><bdi>{{ number_format(\App\Support\Addons::price($key, $c), 2) }}</bdi> <x-sar /></span>
                            </label>
                        @endforeach
                    </div>
                    @include('billing.partials.methods')
                    <button class="btn btn-primary mt-5 w-full">{{ __('ادفع الآن') }}</button>
                </form>
            </dialog>
        @endif
    @endif
