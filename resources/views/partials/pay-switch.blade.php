{{-- تشغيل طريقة دفع أو إيقافها من سطرها في «الدفع الإلكتروني» (طلب حسن 15/12) --}}
<form method="POST" action="{{ route('online-payments.switch', $method) }}">
    @csrf @method('PUT')
    <input type="hidden" name="on" value="{{ $on ? 0 : 1 }}">
    <button @class(['btn !py-1 text-sm', 'btn-ghost border border-slate-300 dark:border-slate-700' => $on, 'btn-primary' => ! $on]) data-pay-switch="{{ $method }}">{{ $on ? __('إيقاف') : __('تشغيل') }}</button>
</form>
