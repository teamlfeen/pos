{{-- قبض عربون على أمر التفصيل: رصيد للعميل يُخصم في نقطة البيع عند تحصيل فاتورة الأمر --}}
<dialog id="dlg-wo-deposit" class="m-auto w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
    <form method="POST" action="{{ route('deposits.store') }}" class="space-y-4 p-6">
        @csrf
        <input type="hidden" name="party_id" value="{{ $order->party_id }}"><input type="hidden" name="work_order_id" value="{{ $order->id }}">
        <input type="hidden" name="purpose" value="{{ __('أمر تفصيل :number', ['number' => $order->number]) }}">
        <div class="flex items-center justify-between gap-2"><h3 class="text-lg font-bold">{{ __('قبض عربون') }} — {{ $order->party->name }}</h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <div class="grid gap-3 sm:grid-cols-2">
            <div class="sm:col-span-2"><label class="label" for="wd-amount">{{ __('المبلغ') }}</label><input id="wd-amount" name="amount" type="number" step="0.01" min="0.01" class="input text-lg tabular-nums" dir="ltr" required value="{{ $cost['total'] > 0 ? round($cost['total'] / 2, 2) : '' }}"></div>
            @include('partials.pay-fields', ['prefix' => 'wd', 'registers' => $payRegisters])
        </div>
        <p class="text-xs text-slate-500">{{ __('يُخصم هذا العربون من فاتورة الأمر عند تحصيلها في نقطة البيع.') }}</p>
        @error('amount')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror @error('cash_register_id')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
        <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button><button class="btn btn-primary">{{ __('قبض وطباعة السند') }}</button></div>
    </form>
</dialog>
@if (session('print_deposit'))<script>addEventListener('DOMContentLoaded', () => window.printDialog?.open(@js(route('deposits.voucher', \App\Models\CustomerDeposit::find(session('print_deposit')), false))))</script>@endif
