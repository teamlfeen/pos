{{-- متجر منشأة تجريبية (TAS-3043): يعرف العميل أن الدفع هنا تجربة لا يُخصم فيها مبلغ حقيقي --}}
@if ($store->establishment?->is_demo)
    <div class="rounded-xl border border-dashed border-slate-400 p-3 text-center text-sm dark:border-slate-600" role="note" data-demo-pay>
        <span class="badge badge-warn">{{ __('تجريبية') }}</span>
        {{ __('متجر تجريبي: الدفع هنا بوضع التجربة ولا يُخصم أي مبلغ حقيقي.') }}
    </div>
@endif
