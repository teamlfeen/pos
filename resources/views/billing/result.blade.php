{{-- نتيجة الدفع الإلكتروني (من الخادم): ناجح، أو قيد التأكيد (تتحدث الصفحة)، أو مرفوض مع السبب --}}
<x-layouts.app :title="__('نتيجة الدفع')" :subtitle="$payment->label()">
    @php
        $fmt = fn ($d) => $d?->timezone(config('app.display_timezone'))->format('Y-m-d');
        $back = match (true) { $payment->purpose === 'addon' => route('addons.index'), $payment->purpose === 'credits' => route('message-credits.show'), $payment->purpose === 'wallet' => route('service-wallet.show'), $payment->purpose === 'service' && $payment->serviceOrder => route('platform-services.show', $payment->serviceOrder), default => route('subscription.show') };
        $tone = ['paid' => 'good', 'pending' => 'warn', 'initiated' => 'warn'][$payment->status] ?? 'bad';
    @endphp
    @if (in_array($payment->status, ['pending', 'initiated'], true))<meta http-equiv="refresh" content="5">@endif
    <div class="mx-auto max-w-xl">
        <section class="card text-center" data-pay-status="{{ $payment->status }}">
            <span @class(['mx-auto grid size-16 place-items-center rounded-full', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $tone === 'good', 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200' => $tone !== 'good'])>
                @if ($tone === 'good')
                    <svg class="size-8" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7"/></svg>
                @elseif ($tone === 'warn')
                    <svg class="size-8 animate-spin" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M12 3a9 9 0 109 9"/></svg>
                @else
                    <svg class="size-8" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg>
                @endif
            </span>
            <h2 class="mt-4 text-xl font-extrabold">
                {{ match ($tone) { 'good' => __('تم الدفع بنجاح'), 'warn' => __('الدفع قيد التأكيد'), default => __('لم يكتمل الدفع') } }}
            </h2>
            <p class="mt-2 text-sm text-slate-500">
                @if ($tone === 'good')
                    @if ($payment->purpose === 'service')
                        {{ __('وصل طلبك إلى فريق المنصة، ويصلك إشعار عند بدء التنفيذ وعند انتهائه.') }}
                    @elseif ($payment->purpose === 'credits')
                        {{ __('أُضيف :amount ريال إلى رصيد الرسائل.', ['amount' => number_format((float) $payment->credits, 2)]) }}
                    @elseif ($payment->purpose === 'wallet')
                        {{ __('أُضيف :amount ريال إلى رصيد الخدمات.', ['amount' => number_format((float) $payment->amount, 2)]) }}
                    @elseif ($payment->purpose === 'addon')
                        {{ __('فُعّلت الإضافة حتى :date.', ['date' => $fmt($addonSub?->ends_at)]) }}
                    @else
                        {{ __('اشتراكك فعال حتى :date.', ['date' => $fmt($sub?->ends_at)]) }}
                    @endif
                    @if ($payment->card){{ __('وحُفظت البطاقة للتجديد التلقائي.') }}@endif
                @elseif ($tone === 'warn')
                    @if (isset(\App\Payments\Bnpl::NAMES[$payment->provider]))
                        {{ __('ننتظر تأكيد :provider، وتتحدث هذه الصفحة تلقائيًا. لا تدفع مرة أخرى.', ['provider' => __(\App\Payments\Bnpl::NAMES[$payment->provider])]) }}
                    @else
                        {{ __('ننتظر تأكيد البنك، وتتحدث هذه الصفحة تلقائيًا. لا تدفع مرة أخرى.') }}
                    @endif
                @else
                    {{ $reason ?? __('لم تكتمل عملية الدفع.') }} {{ __('لم يُخصم أي مبلغ.') }}
                @endif
            </p>
            <dl class="mt-5 space-y-2 border-t border-slate-200 pt-4 text-start text-sm dark:border-slate-800">
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('المبلغ') }}</dt><dd class="font-bold"><bdi>{{ number_format($payment->amount, 2) }}</bdi> <x-sar /></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('الوسيلة') }}</dt><dd>{{ $payment->methodLabel() }}@if ($payment->last4) <bdi dir="ltr">•••• {{ $payment->last4 }}</bdi>@endif</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('المرجع') }}</dt><dd class="font-mono text-xs"><bdi dir="ltr">{{ $payment->merchant_reference }}</bdi></dd></div>
                @if ($payment->result_code && $tone !== 'good')
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('رمز النتيجة') }}</dt><dd class="font-mono text-xs"><bdi dir="ltr">{{ $payment->result_code }}</bdi></dd></div>
                @endif
            </dl>
            <div class="mt-6 flex flex-wrap justify-center gap-2">
                <a href="{{ $back }}" @class(['btn', 'btn-primary' => $tone !== 'bad', 'btn-ghost border border-slate-300 dark:border-slate-700' => $tone === 'bad'])>{{ match ($payment->purpose) { 'addon' => __('العودة إلى الإضافات'), 'credits' => __('العودة إلى رصيد الرسائل'), 'wallet' => __('العودة إلى رصيد الخدمات'), 'service' => __('العودة إلى الطلب'), default => __('العودة إلى الاشتراك') } }}</a>
                @if ($tone === 'bad')<a href="{{ $back }}#pay" class="btn btn-primary">{{ __('حاول مرة أخرى') }}</a>@endif
            </div>
        </section>
    </div>
</x-layouts.app>
