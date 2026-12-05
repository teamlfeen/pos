{{-- وسيلة الدفع الإلكتروني وحفظ البطاقة للتجديد التلقائي (داخل نموذج يرسل إلى subscription.pay):
     «بطاقة بنكية» واحدة بنموذج الدفع الواحد (TAS-3015)، فلا يُنشأ الـ checkout إلا عند «ادفع الآن» بـ Entity علامة البطاقة، وApple Pay إلى نموذج البوابة --}}
@php
    $gw = app(\App\Payments\HyperPay::class);
    // عبر بوابة دفع لفين (TAS-3042): «ادفع الآن» يحوّل إلى صفحة لفين فتُدخل البطاقة هناك مرة واحدة، ولا تُحفظ بطاقة
    $viaLfeen = app(\App\Payments\Billing::class)->viaLfeen();
    $bank = $viaLfeen ? ['mada', 'card'] : array_values(array_intersect(['mada', 'card'], $methods));
    $children = array_merge(
        $bank ? [['method' => 'card', 'brand' => $viaLfeen ? 'card' : null, 'bank' => true, 'hosted' => $viaLfeen, 'brands' => $bank, 'label' => __('بطاقة بنكية')]] : [],
        in_array('applepay', $methods, true) ? [['method' => 'applepay', 'brand' => null, 'hosted' => $viaLfeen, 'label' => 'Apple Pay']] : [],
    );
@endphp
<div class="mt-4" data-methods>
    @include('store.pay-options', ['embedded' => true, 'tree' => [['key' => 'billing', 'label' => __('وسيلة الدفع'), 'children' => $children]],
        'startUrl' => null, 'cardUrl' => route('subscription.pay'), 'amount' => 0, 'cur' => '', 'simulator' => $gw->mode() === 'simulator', 'live' => $gw->isLive()])
</div>
@unless ($viaLfeen || ($noSaveCard ?? false))
<label class="mt-3 flex items-start gap-2 text-sm" data-save-card>
    <input type="checkbox" name="save_card" value="1" class="mt-1">
    <span>{{ __('احفظ البطاقة للتجديد التلقائي') }}<span class="block text-xs text-slate-500">{{ __('يُخصم المبلغ نفسه عند نهاية كل مدة، وتوقفه متى شئت. Apple Pay يُدفع مرة واحدة.') }}</span></span>
</label>
@endunless
