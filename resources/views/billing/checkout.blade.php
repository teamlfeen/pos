{{-- صفحة الدفع: نموذج HyperPay (COPYandPAY) يُحمَّل من خوادمهم، فبيانات البطاقة لا تمر بخادمنا --}}
<x-layouts.app :title="__('الدفع الإلكتروني')" :subtitle="$payment->label()">
    <div class="mx-auto grid max-w-4xl gap-4 lg:grid-cols-5">
        <section class="card lg:col-span-3" data-checkout>
            <div class="mb-4 flex items-center justify-between gap-3">
                <h2 class="font-bold">{{ __('ادفع بـ :method', ['method' => $payment->methodLabel()]) }}</h2>
                <span class="flex items-center gap-1 text-xs text-slate-500">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/></svg>
                    {{ __('اتصال آمن') }}
                </span>
            </div>
            @if ($simulator)
                <div class="mb-4 rounded-xl border border-dashed border-slate-300 p-3 text-xs text-slate-600 dark:border-slate-700 dark:text-slate-300" data-simulator>
                    <p class="font-bold">{{ __('وضع المحاكاة: لا يُخصم أي مبلغ.') }}</p>
                    <p class="mt-1">{{ __('بطاقات التجربة:') }} <bdi dir="ltr" class="whitespace-nowrap font-mono">4111 1111 1111 1111</bdi> {{ __('تنجح') }}، <bdi dir="ltr" class="whitespace-nowrap font-mono">4000 0000 0000 0002</bdi> {{ __('تُرفض') }}، <bdi dir="ltr" class="whitespace-nowrap font-mono">5105 1051 0510 5100</bdi> {{ __('تنجح ويُرفض تجديدها') }}.</p>
                </div>
            @elseif (! $live)
                <p class="mb-4 rounded-xl border border-dashed border-slate-300 p-3 text-xs text-slate-600 dark:border-slate-700 dark:text-slate-300">{{ __('بيئة اختبار HyperPay: استخدم بطاقات الاختبار، ولا يُخصم أي مبلغ.') }}</p>
            @endif
            <script>
                var wpwlOptions = {
                    locale: @js(app()->getLocale()),
                    style: 'plain',
                    paymentTarget: '_top',
                    showCVVHint: true,
                    brandDetection: true,
                    brandDetectionPriority: ['MADA', 'VISA', 'MASTER'],
                    applePay: {
                        displayName: @js(config('hyperpay.display_name')),
                        total: { label: @js(config('hyperpay.display_name')) },
                        supportedNetworks: ['mada', 'masterCard', 'visa'],
                        merchantCapabilities: ['supports3DS'],
                        countryCode: 'SA',
                    },
                    onReady: function () { document.querySelector('[data-loading]')?.remove(); },
                };
            </script>
            <script src="{{ $widget }}" @if ($payment->integrity) integrity="{{ $payment->integrity }}" crossorigin="anonymous" @endif></script>
            <p data-loading class="py-8 text-center text-sm text-slate-500">{{ __('جارٍ تحميل نموذج الدفع…') }}</p>
            <form action="{{ route('subscription.result', $payment) }}" class="paymentWidgets" data-brands="{{ $brands }}"></form>
            <p class="mt-4 text-xs text-slate-500">{{ __('تُدخل بيانات البطاقة في نموذج HyperPay الآمن مباشرة، ولا تصل إلى خوادمنا ولا نحفظ رقم البطاقة.') }}</p>
        </section>

        <aside class="card h-fit lg:col-span-2">
            <h3 class="font-bold">{{ __('ملخص الدفع') }}</h3>
            <dl class="mt-3 space-y-2 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('البند') }}</dt><dd class="text-end font-bold">{{ $payment->label() }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('الوسيلة') }}</dt><dd>{{ $payment->methodLabel() }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('المرجع') }}</dt><dd class="font-mono text-xs"><bdi dir="ltr">{{ $payment->merchant_reference }}</bdi></dd></div>
                @if ($payment->save_card)
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('التجديد التلقائي') }}</dt><dd>{{ __('تُحفظ البطاقة') }}</dd></div>
                @endif
                <div class="flex justify-between gap-3 border-t border-slate-200 pt-2 text-base dark:border-slate-800"><dt class="font-bold">{{ __('الإجمالي') }}</dt><dd class="font-extrabold"><bdi>{{ number_format($payment->amount, 2) }}</bdi> <x-sar /></dd></div>
            </dl>
            @if ($payment->save_card)
                <p class="mt-3 text-xs text-slate-500">{{ __('بالدفع توافق على خصم المبلغ نفسه من هذه البطاقة عند نهاية كل مدة حتى توقف التجديد من صفحة الاشتراك.') }} @php $termsUrl = app()->isLocale('en') ? route('terms.en') : route('terms'); @endphp<a class="underline" href="{{ $termsUrl }}" target="_blank" data-peek="{{ $termsUrl }}">{{ __('الشروط') }}</a></p>
            @endif
            <a href="{{ match ($payment->purpose) { 'addon' => route('addons.index'), 'credits' => route('message-credits.show'), default => route('subscription.show') } }}" class="btn btn-ghost mt-4 w-full border border-slate-300 dark:border-slate-700">{{ __('تغيير وسيلة الدفع') }}</a>
        </aside>
    </div>
    <style>
        .wpwl-form { max-width: none; margin: 0; }
        .wpwl-form-card { background: transparent; border: 0; box-shadow: none; padding: 0; }
        .wpwl-label { color: inherit; font-size: .8rem; }
        .wpwl-control { border-radius: .75rem; border-color: rgb(203 213 225); height: 2.6rem; }
        .dark .wpwl-control, .dark .wpwl-control-iframe { background: rgb(15 23 42); color: #fff; border-color: rgb(51 65 85); }
        .wpwl-button-pay { background: rgb(15 23 42); border-color: rgb(15 23 42); border-radius: .75rem; width: 100%; float: none; }
        .dark .wpwl-button-pay { background: #fff; border-color: #fff; color: rgb(15 23 42); }
    </style>
</x-layouts.app>
