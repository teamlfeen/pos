{{-- ادعُ أصدقاءك (TAS-2974): رمز إحالة العميل ورابطه في بطاقته وفي حسابه بالمتجر، مع النسخ والمشاركة على واتساب --}}
@php
    $refEst = $party->establishment ?? \App\Models\Establishment::find($party->establishment_id);
    $refLink = \App\Services\Referrals::on($refEst) ? \App\Services\Referrals::link($party) : null;
@endphp
@if ($refLink)
    @php $refText = __('جرّب :store واطلب برابطي:', ['store' => $refEst->name])."\n".$refLink; @endphp
    <div @class(['space-y-3 text-sm', 'card !p-4' => empty($flat), 'mt-6 border-t border-slate-200 pt-5 dark:border-slate-800' => ! empty($flat)]) data-referral>
        <div class="font-bold">🤝 {{ __('ادعُ أصدقاءك واكسب نقاطًا') }}</div>
        <p class="text-slate-500">{{ \App\Services\Referrals::pitch($refEst) }}</p>
        <div class="flex items-center justify-between gap-3 rounded-xl bg-slate-50 px-3 py-2 dark:bg-slate-800">
            <span class="text-slate-500">{{ __('رمزك') }}</span>
            <b class="font-mono text-lg tracking-widest" dir="ltr">{{ $party->referral_code }}</b>
        </div>
        <input class="input text-xs" dir="ltr" readonly value="{{ $refLink }}" aria-label="{{ __('رابط الإحالة') }}" onfocus="this.select()">
        <div class="grid grid-cols-2 gap-2">
            <button type="button" class="btn btn-ghost" onclick="navigator.clipboard?.writeText(@js($refLink)).then(() => { this.textContent = @js(__('تم النسخ')); })">{{ __('نسخ الرابط') }}</button>
            <a class="btn btn-primary" href="https://wa.me/?text={{ rawurlencode($refText) }}" target="_blank" rel="noopener">{{ __('مشاركة واتساب') }}</a>
        </div>
        <p class="text-xs text-slate-500">{{ __('أو يصوّر صديقك بطاقتك في صفحة الدفع. تُضاف النقاط بعد اكتمال طلبه.') }}</p>
        @if (! empty($flat) && ! empty($store) && ($co = \App\Services\ReferralCashouts::summary($party)))
            {{-- تحويل نقاط الإحالة إلى مال: رصيد شراء فوري أو طلب سحب يعتمده المتجر --}}
            @php $cur = \App\Support\Currency::symbol($refEst->currency); $money = fn ($v) => number_format((float) $v, 2).' '.$cur;
                $coKinds = collect($co['kinds'])->reject(fn ($k) => $k === 'cash' && $co['pending'])->values(); $coKind = old('kind', $coKinds->first()); @endphp
            <div class="space-y-3 rounded-2xl border border-slate-200 p-4 dark:border-slate-700" id="cashout" data-cashout>
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <div class="font-bold">{{ __('حوّل نقاط الإحالة إلى مال') }}</div>
                    <div class="text-slate-500"><b class="text-base text-slate-900 tabular-nums dark:text-white">{{ number_format($co['points']) }}</b> {{ __('نقطة') }} = <b class="tabular-nums text-slate-900 dark:text-white" dir="ltr">{{ $money($co['amount']) }}</b></div>
                </div>
                <p class="text-xs text-slate-500">{{ __('كل نقطة بـ :v، وأقل تحويل :min نقطة. تتحول نقاط الإحالة فقط، لا نقاط مشترياتك.', ['v' => $money($co['unit']), 'min' => number_format($co['min'])]) }}</p>
                @if ($co['pending'])
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-amber-50 px-3 py-2 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200" data-cashout-pending>
                        <span>{{ __('طلب سحب :amount بانتظار اعتماد المتجر', ['amount' => $money($co['pending']->amount)]) }}</span>
                        <form method="post" action="{{ \App\Support\StoreDomain::route('store.cashout.cancel', [$store->slug, $co['pending']->public_id]) }}">@csrf<button class="text-sm underline">{{ __('إلغاء الطلب') }}</button></form>
                    </div>
                @endif
                @if ($co['points'] >= $co['min'] && $coKinds->isNotEmpty())
                    <form method="post" action="{{ \App\Support\StoreDomain::route('store.cashout', $store->slug) }}" class="space-y-3" data-cashout-form>@csrf
                        <div @class(['grid gap-2', 'sm:grid-cols-2' => $coKinds->count() > 1])>
                            @foreach ($coKinds as $k)
                                <label class="flex cursor-pointer gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white">
                                    <input type="radio" name="kind" value="{{ $k }}" class="mt-1" @checked($coKind === $k) onchange="this.form.querySelector('[data-iban]').hidden = this.value !== 'cash'">
                                    <span><span class="block font-medium">{{ $k === 'credit' ? __('رصيد شراء فوري') : __('سحب نقدي أو تحويل بنكي') }}</span>
                                        <span class="text-xs text-slate-500">{{ $k === 'credit' ? __('بطاقة رصيد باسمك تستخدمها عند الشراء من المحل') : __('يرسل المتجر المبلغ بعد اعتماد الطلب') }}</span></span>
                                </label>
                            @endforeach
                        </div>
                        <div><label class="label" for="co-points">{{ __('عدد النقاط') }}</label>
                            <input id="co-points" name="points" type="number" class="input tabular-nums" min="{{ $co['min'] }}" max="{{ $co['points'] }}" step="1" required value="{{ old('points', $co['points']) }}" dir="ltr"></div>
                        <div class="grid gap-3 sm:grid-cols-2" data-iban @if ($coKind !== 'cash') hidden @endif>
                            <div><label class="label" for="co-iban">{{ __('الآيبان') }} <span class="font-normal text-slate-400">({{ __('للتحويل البنكي، اختياري') }})</span></label>
                                <input id="co-iban" name="iban" class="input font-mono" dir="ltr" maxlength="34" placeholder="SA00 0000 0000 0000 0000 0000" value="{{ old('iban') }}"></div>
                            <div><label class="label" for="co-holder">{{ __('اسم صاحب الحساب') }}</label>
                                <input id="co-holder" name="holder" class="input" maxlength="120" value="{{ old('holder', $party->name) }}"></div>
                        </div>
                        @if ($errors->has('points') || $errors->has('kind') || $errors->has('iban'))<p class="text-sm text-red-600">{{ $errors->first('points') ?: ($errors->first('kind') ?: $errors->first('iban')) }}</p>@endif
                        <button class="btn btn-primary w-full sm:w-auto">{{ __('تحويل النقاط') }}</button>
                    </form>
                @elseif ($co['points'] < $co['min'])
                    <p class="rounded-xl bg-slate-50 px-3 py-2 text-slate-500 dark:bg-slate-800">{{ __('تبقّى :n نقطة لتصل إلى أقل تحويل.', ['n' => number_format($co['min'] - $co['points'])]) }}</p>
                @endif
                @if ($co['history']->isNotEmpty())
                    <ul class="divide-y divide-slate-100 text-xs dark:divide-slate-800" data-cashout-history>
                        @foreach ($co['history'] as $h)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                                <span>{{ $h->kindLabel() }} · <bdi class="tabular-nums">{{ number_format($h->points) }}</bdi> {{ __('نقطة') }} · <bdi class="tabular-nums" dir="ltr">{{ $money($h->amount) }}</bdi>
                                    <span class="text-slate-400">· {{ $h->created_at->tz(config('app.display_timezone'))->format('Y-m-d') }}</span></span>
                                <span class="flex items-center gap-2">
                                    @if ($h->giftCard && $h->giftCard->status === 'active')<a class="underline" href="{{ route('gift-cards.public', $h->giftCard->public_token) }}" target="_blank" rel="noopener">{{ __('بطاقة الرصيد') }}</a>@endif
                                    <span class="badge {{ \App\Models\PointCashout::TONES[$h->status] ?? '' }}">{{ $h->statusLabel() }}</span>
                                </span>
                                @if ($h->status === 'rejected' && $h->reject_reason)<span class="w-full text-slate-500">{{ __('السبب: :r', ['r' => $h->reject_reason]) }}</span>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif
    </div>
@endif
