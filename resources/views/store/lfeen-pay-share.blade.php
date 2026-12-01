{{-- LFEEN Pay (TAS-2824) في صفحة طلب العميل: إنشاء رابط الدفع ومشاركته (واتساب أو نسخ)، وحالته، وإلغاؤه --}}
@php
    $lpState = $payRequest?->state();
    $lpOpen = $lpState === 'open';
    $lpUrl = $lpOpen ? \App\Support\StoreDomain::route('store.lfeen', $payRequest->token) : null;
    $lpText = $lpOpen ? __('هل تدفع عني طلبي من :store؟ المبلغ :amount. ادفع بأمان من هنا: :url', ['store' => $store->title(), 'amount' => number_format((float) $order->total, 2), 'url' => $lpUrl]) : null;
@endphp
<div class="mt-4 rounded-2xl border border-slate-200 p-4 dark:border-slate-700" id="lfeen-pay" data-lfeen-share="{{ $lpState ?? 'none' }}">
    <div class="flex flex-wrap items-center gap-2">
        <span class="font-bold" dir="ltr">LFEEN Pay</span>
        @if ($payRequest)<span class="{{ $payRequest->tone() }}" data-lp-state>{{ $payRequest->stateLabel() }}</span>@endif
    </div>
    @if ($lpOpen)
        <p class="mt-1 text-sm text-slate-500">{{ __('أرسل الرابط لمن سيدفع عنك. يرى طلبك وإجماليه ويدفع دون حساب، ويصل طلبك إلى المتجر فور الدفع.') }}</p>
        <div class="mt-3 flex gap-2">
            <input class="input min-w-0 flex-1 font-mono text-xs" dir="ltr" readonly value="{{ $lpUrl }}" aria-label="{{ __('رابط الدفع') }}" data-lp-url onfocus="this.select()">
            <button type="button" class="btn btn-ghost shrink-0 border border-slate-300 dark:border-slate-700" data-lp-copy
                onclick="navigator.clipboard?.writeText(@js($lpUrl)).then(() => { this.textContent = @js(__('نُسخ')); setTimeout(() => this.textContent = @js(__('نسخ')), 2000); })">{{ __('نسخ') }}</button>
        </div>
        <div class="mt-2 grid grid-cols-2 gap-2">
            <a class="btn btn-primary" href="https://wa.me/?text={{ rawurlencode($lpText) }}" target="_blank" rel="noopener" data-lp-whatsapp>{{ __('أرسل عبر واتساب') }}</a>
            <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" data-lp-share
                onclick="navigator.share ? navigator.share({title: @js($store->title()), text: @js($lpText)}).catch(() => {}) : document.querySelector('[data-lp-copy]').click()">{{ __('مشاركة') }}</button>
        </div>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
            <span>{{ __('صالح حتى :time', ['time' => '']) }}<bdi dir="ltr" class="tabular-nums">{{ $payRequest->expires_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</bdi>@if ($payRequest->opened_at) · {{ __('فُتح الرابط') }}@endif</span>
            <form method="POST" action="{{ \App\Support\StoreDomain::route('store.lfeen.cancel', $order->public_token) }}" onsubmit="return confirm(@js(__('إلغاء رابط الدفع؟ لن يعمل بعد ذلك.')))">@csrf
                <button class="underline" data-lp-cancel>{{ __('إلغاء الرابط') }}</button>
            </form>
        </div>
    @elseif ($lpState === 'paid')
        <p class="mt-1 text-sm text-slate-500">{{ __('دُفع طلبك عبر رابط الدفع، ووصل إلى المتجر.') }}</p>
    @elseif ($lfeenOn)
        <p class="mt-1 text-sm text-slate-500">{{ $payRequest ? __('انتهى الرابط السابق. أنشئ رابطًا جديدًا وأرسله لمن سيدفع عنك.') : __('اطلب من قريب أو صديق أن يدفع عنك: أنشئ رابط دفع جاهزًا وأرسله له.') }}</p>
        <form method="POST" action="{{ \App\Support\StoreDomain::route('store.lfeen.send', $order->public_token) }}" class="mt-3 space-y-2">@csrf
            <label class="sr-only" for="lp-msg">{{ __('رسالة للدافع (اختياري)') }}</label>
            <textarea id="lp-msg" name="message" rows="2" maxlength="300" class="input" placeholder="{{ __('رسالة للدافع (اختياري)') }}"></textarea>
            <button class="btn btn-primary w-full" data-lp-create>{{ __('أنشئ رابط الدفع') }}</button>
        </form>
    @endif
</div>
