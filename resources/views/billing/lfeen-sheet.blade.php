{{-- دفع الاشتراك أو الإضافة عبر بوابة لفين داخل صفحتنا (TAS-3193): ورقة لفين بدل التحويل إلى صفحتها --}}
<x-layouts.app :title="__('الدفع الإلكتروني')" :subtitle="$payment->label()">
    <div class="mx-auto max-w-sm">
        @include('payments.partials.lfeen-sheet', ['p' => $payment, 'payee' => config('app.name')])
    </div>
</x-layouts.app>
