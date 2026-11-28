{{-- الرصيد الافتتاحي (المنقول من نظام سابق): مبلغ + جهة + تاريخ — يظهر أول سطر في الكشف وله قيد افتتاحي --}}
<div class="sm:col-span-2 rounded-xl border border-slate-200 p-3 dark:border-slate-800">
    <div class="mb-2 text-sm font-medium">{{ __('الرصيد الافتتاحي') }} <span class="text-xs font-normal text-slate-500">{{ __('— إذا كان له رصيد قبل بدء استخدام النظام') }}</span></div>
    <div class="grid gap-3 sm:grid-cols-3">
        <div><label class="label" for="{{ $p }}-ob">{{ __('المبلغ') }}</label><input id="{{ $p }}-ob" name="opening_amount" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0.00"></div>
        <div><label class="label" for="{{ $p }}-obs">{{ __('الجهة') }}</label><select id="{{ $p }}-obs" name="opening_side" class="input">
            <option value="{{ $debitFirst ? 'debit' : 'credit' }}">{{ $debitFirst ? __('عليه لنا (مدين)') : __('له علينا (دائن)') }}</option>
            <option value="{{ $debitFirst ? 'credit' : 'debit' }}">{{ $debitFirst ? __('له علينا (دائن)') : __('عليه لنا (مدين)') }}</option>
        </select></div>
        <div><label class="label" for="{{ $p }}-obd">{{ __('بتاريخ') }}</label><input id="{{ $p }}-obd" name="opening_balance_on" type="date" class="input" max="{{ now(config('app.display_timezone'))->toDateString() }}"></div>
    </div>
</div>
