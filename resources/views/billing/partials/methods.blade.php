{{-- وسيلة الدفع الإلكتروني وحفظ البطاقة للتجديد التلقائي (داخل نموذج يرسل إلى subscription.pay):
     «بطاقة بنكية» واحدة بنموذج الدفع الواحد (TAS-3015)، فلا يُنشأ الـ checkout إلا عند «ادفع الآن» بـ Entity علامة البطاقة، وApple Pay إلى نموذج البوابة،
     وتابي وتمارا بحساب المنصة (TAS-3178) في «ادفع لاحقًا» تحوّلان إلى صفحة المزود. amount (اختياري) يُظهر قيمة كل دفعة --}}
@php
    $gw = app(\App\Payments\HyperPay::class);
    // عبر بوابة دفع لفين (TAS-3042): «ادفع الآن» يحوّل إلى صفحة لفين فتُدخل البطاقة هناك مرة واحدة، ولا تُحفظ بطاقة
    $viaLfeen = app(\App\Payments\Billing::class)->viaLfeen();
    $bank = $viaLfeen ? ['mada', 'card'] : array_values(array_intersect(['mada', 'card'], $methods));
    $children = array_merge(
        $bank ? [['method' => 'card', 'brand' => $viaLfeen ? 'card' : null, 'bank' => true, 'hosted' => $viaLfeen, 'brands' => $bank, 'label' => __('بطاقة بنكية')]] : [],
        in_array('applepay', $methods, true) ? [['method' => 'applepay', 'brand' => null, 'hosted' => $viaLfeen, 'label' => 'Apple Pay']] : [],
    );
    $later = array_map(fn ($m) => ['method' => $m, 'brand' => null, 'label' => __(\App\Payments\Bnpl::NAMES[$m])], array_values(array_intersect(\App\Payments\Billing::BNPL, $methods)));
    $tree = array_merge(
        $children ? [['key' => 'billing', 'label' => $later ? __('ادفع الآن') : __('وسيلة الدفع'), 'children' => $children]] : [],
        $later ? [['key' => 'later', 'label' => __('ادفع لاحقًا'), 'children' => $later]] : [],
    );
@endphp
{{-- رصيد الخدمات (TAS-3762) أولًا: يُنفّذ فورًا من الرصيد ثم محفظة المدفوعات، والزر يرسل النموذج نفسه إلى subscription.pay-wallet --}}
@unless ($noWallet ?? false)
    @php
        $swEst = auth()->user()?->establishment_id;
        $swBalance = $swEst ? \App\Platform\ServiceBalance::balance($swEst) : 0;
        $swSpendable = $swEst ? \App\Platform\ServiceBalance::spendable($swEst) : 0;
    @endphp
    @if ($swEst)
        <div class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 px-3 py-2.5 dark:border-slate-800" data-wallet-pay data-spendable="{{ $swSpendable }}">
            <span class="text-sm">
                <span class="font-semibold">{{ __('رصيد الخدمات') }}</span> <bdi class="tabular-nums">{{ number_format($swBalance, 2) }}</bdi> <x-sar />
                @if ($swSpendable > $swBalance + 0.004)<span class="block text-xs text-slate-500">{{ __('ومعه من محفظة المدفوعات حتى :amount ريال', ['amount' => number_format($swSpendable, 2)]) }}</span>@endif
            </span>
            @if ($swSpendable > 0)
                <button type="submit" formaction="{{ route('subscription.pay-wallet') }}" formnovalidate class="btn btn-ghost border border-slate-900 dark:border-white" data-pay-wallet>{{ __('ادفع من الرصيد') }}</button>
            @else
                <a href="{{ route('service-wallet.show') }}#topup" class="text-sm underline">{{ __('اشحن الرصيد') }}</a>
            @endif
        </div>
    @endif
@endunless
@if (! $methods)
    {{-- لا بطاقة الآن: يبقى الدفع من الرصيد وحده، وزر «ادفع الآن» لا يُعرض عند المستدعي --}}
    <p class="mt-3 text-xs text-slate-500" data-pay-off>{{ __('الدفع بالبطاقة غير متاح الآن. حاول بعد قليل أو تواصل مع الدعم.') }}</p>
@else
<div class="mt-4" data-methods>
    @include('store.pay-options', ['embedded' => true, 'tree' => $tree,
        'startUrl' => null, 'cardUrl' => route('subscription.pay'), 'amount' => $amount ?? 0, 'cur' => '', 'simulator' => $gw->mode() === 'simulator', 'live' => $gw->isLive()])
</div>
@endif
@unless ($viaLfeen || ($noSaveCard ?? false) || ! $methods)
<label class="mt-3 flex items-start gap-2 text-sm" data-save-card>
    <input type="checkbox" name="save_card" value="1" class="mt-1">
    <span>{{ __('احفظ البطاقة للتجديد التلقائي') }}<span class="block text-xs text-slate-500">{{ __('يُخصم المبلغ نفسه عند نهاية كل مدة، وتوقفه متى شئت. Apple Pay يُدفع مرة واحدة.') }}</span></span>
</label>
@endunless
