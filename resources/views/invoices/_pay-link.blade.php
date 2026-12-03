{{-- رابط دفع الفاتورة من نقطة البيع (TAS-3003): حالته، ونسخه أو إرساله واتساب أو رسالة نصية ما دام مفتوحًا --}}
@php $pl = \App\Http\Controllers\PosController::payLinkPayload($payLink); @endphp
<div id="pay-link" class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700" data-invoice-pay-link="{{ $pl['state'] }}">
    <b>{{ __('رابط الدفع') }}</b>
    <span class="{{ $payLink->tone() }}">{{ $pl['state_label'] }}</span>
    <span class="text-slate-500">{{ __('بمبلغ') }} <bdi class="tabular-nums">{{ number_format($pl['amount'], 2) }}</bdi> · <bdi dir="ltr">{{ $payLink->phone }}</bdi></span>
    @if ($pl['state'] === 'open')
        <span class="text-xs text-slate-500">{{ __('صالح حتى :time', ['time' => '']) }}<bdi dir="ltr" class="tabular-nums">{{ $pl['expires_at'] }}</bdi></span>
        <span class="ms-auto flex flex-wrap gap-1.5">
            <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick="navigator.clipboard.writeText(@js($pl['url'])).then(() => window.toast?.(@js(__('نُسخ رابط الدفع.')), 'success'))">{{ __('نسخ الرابط') }}</button>
            <a href="{{ $pl['whatsapp'] }}" target="_blank" rel="noopener" class="btn btn-primary !px-3 !py-1 text-xs">{{ __('إرسال واتساب') }}</a>
            <a href="{{ $pl['sms'] }}" class="btn btn-ghost !px-3 !py-1 text-xs">{{ __('رسالة نصية') }}</a>
        </span>
    @endif
</div>
