{{-- نموذج البطاقة الآمن من البوابة (COPYandPAY): لصفحة دفع الطلب ولرابط فاتورة نقطة البيع (TAS-3003). المتغيرات: payment وstore وwidget وwidgetBrands وresultUrl وsimulator وlive --}}
@if ($simulator)
    <div class="mb-4 rounded-xl border border-dashed border-slate-300 p-3 text-xs text-slate-600 dark:border-slate-700 dark:text-slate-300" data-simulator>
        <p class="font-bold">{{ __('وضع المحاكاة: لا يُخصم أي مبلغ.') }}</p>
        <p class="mt-1">{{ __('بطاقات التجربة:') }} <bdi dir="ltr" class="whitespace-nowrap font-mono">4111 1111 1111 1111</bdi> {{ __('تنجح') }}، <bdi dir="ltr" class="whitespace-nowrap font-mono">4000 0000 0000 0002</bdi> {{ __('تُرفض') }}.</p>
    </div>
@elseif (! $live)
    <p class="mb-4 rounded-xl border border-dashed border-slate-300 p-3 text-xs text-slate-600 dark:border-slate-700 dark:text-slate-300">{{ __('بيئة اختبار: استخدم بطاقات الاختبار، ولا يُخصم أي مبلغ.') }}</p>
@endif
<script>
    var wpwlOptions = {
        locale: @js(app()->getLocale()), style: 'plain', paymentTarget: '_top', showCVVHint: true, brandDetection: true,
        brandDetectionPriority: ['MADA', 'VISA', 'MASTER'],
        applePay: { displayName: @js($store->title()), total: { label: @js($store->title()) }, supportedNetworks: ['mada', 'masterCard', 'visa'], merchantCapabilities: ['supports3DS'], countryCode: 'SA' },
        onReady: function () { document.querySelector('[data-loading]')?.remove(); },
    };
</script>
<script src="{{ $widget }}" @if ($payment->integrity) integrity="{{ $payment->integrity }}" crossorigin="anonymous" @endif></script>
<p data-loading class="py-8 text-center text-sm text-slate-500">{{ __('جارٍ تحميل نموذج الدفع…') }}</p>
<form action="{{ $resultUrl }}" class="paymentWidgets" data-brands="{{ $widgetBrands }}"></form>
<p class="mt-4 text-xs text-slate-500">{{ __('تُدخل بيانات البطاقة في نموذج الدفع الآمن مباشرة، ولا تصل إلى المتجر ولا تُحفظ.') }}</p>
