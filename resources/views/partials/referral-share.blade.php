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
    </div>
@endif
