{{-- محاكي paymentWidgets.js (HYPERPAY_MODE=simulator): نموذج بطاقة بسيط يرسل إلى المحاكي ثم يعود إلى صفحة النتيجة مثل HyperPay --}}
(function () {
    var checkoutId = @js($checkoutId);
    var t = @js(['number' => __('رقم البطاقة'), 'expiry' => __('تاريخ الانتهاء (MM/YYYY)'), 'holder' => __('اسم حامل البطاقة'), 'cvv' => 'CVV', 'pay' => __('ادفع الآن'), 'apple' => __('الدفع بـ Apple Pay (محاكاة)'), 'error' => __('تحقق من البيانات.')]);
    function start() {
        var form = document.querySelector('form.paymentWidgets');
        if (!form) return;
        var apple = (form.dataset.brands || '').indexOf('APPLEPAY') >= 0;
        var field = function (name, label, ph, attrs) {
            return '<label class="block text-sm"><span class="label">' + label + '</span><input class="input mt-1 font-mono" dir="ltr" name="' + name + '" placeholder="' + ph + '" ' + (attrs || '') + ' required></label>';
        };
        form.innerHTML = apple
            ? '<button type="submit" class="btn btn-primary w-full" data-sim-pay>' + t.apple + '</button>'
            : '<div class="grid gap-3">' + field('number', t.number, '4111 1111 1111 1111', 'inputmode="numeric" autocomplete="cc-number"')
                + '<div class="grid grid-cols-2 gap-3">' + field('expiry', t.expiry, '12/2030', 'autocomplete="cc-exp"') + field('cvv', t.cvv, '123', 'inputmode="numeric" maxlength="4" autocomplete="cc-csc"') + '</div>'
                + field('holder', t.holder, 'Card Holder', 'autocomplete="cc-name"')
                + '<p class="hidden text-sm text-rose-600" data-sim-error>' + t.error + '</p>'
                + '<button type="submit" class="btn btn-primary w-full" data-sim-pay>' + t.pay + '</button></div>';
        if (window.wpwlOptions && typeof window.wpwlOptions.onReady === 'function') window.wpwlOptions.onReady();
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var v = function (n) { var i = form.querySelector('[name=' + n + ']'); return i ? i.value.trim() : ''; };
            var exp = (apple ? '12/2030' : v('expiry')).split('/');
            var back = form.action + '?id=' + encodeURIComponent(checkoutId) + '&resourcePath=' + encodeURIComponent('/v1/checkouts/' + checkoutId + '/payment');
            // البطاقة تمر بصفحة التحقق (3-D Secure) قبل النتيجة، وApple Pay يتحقق في الجهاز (TAS-3036)
            var body = { return: apple ? '' : back, number: apple ? '4111111111111111' : v('number').replace(/\s+/g, ''), month: (exp[0] || '').padStart(2, '0'), year: exp[1] || '', holder: apple ? 'Apple Pay' : v('holder') };
            fetch(@js(route('payments.simulator.submit', ['checkoutId' => $checkoutId], false)), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                body: JSON.stringify(body),
            }).then(function (r) {
                if (!r.ok) { var er = form.querySelector('[data-sim-error]'); if (er) er.classList.remove('hidden'); return; }
                return r.json().then(function (j) { window.location = j.redirect || back; });
            });
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
