{{-- نافذة إضافة مسوّق أو تعديله (TAS-2975) --}}
<x-form-dialog id="dlg-marketer" :label="__('مسوّق')" :action="route('admin.marketers.store')" wide>
    <div><label class="label" for="mk-name">{{ __('الاسم') }}</label><input id="mk-name" name="name" class="input" required minlength="2" maxlength="120"></div>
    <div><label class="label" for="mk-phone">{{ __('الجوال') }}</label><input id="mk-phone" name="phone" type="tel" class="input" required dir="ltr" placeholder="05xxxxxxxx">
        <p class="mt-1 text-xs text-slate-500">{{ __('يدخل به بوابة المسوقين برمز على الجوال') }}</p></div>
    <div><label class="label" for="mk-code-f">{{ __('الرمز') }} <span class="font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="mk-code-f" name="code" class="input font-mono uppercase" dir="ltr" maxlength="20" placeholder="{{ __('يُنشأ من الاسم') }}"></div>
    <div><label class="label" for="mk-email">{{ __('البريد الإلكتروني') }} <span class="font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="mk-email" name="email" type="email" class="input" dir="ltr" maxlength="190"></div>
    <div><label class="label" for="mk-iban-f">{{ __('الآيبان') }} <span class="font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="mk-iban-f" name="iban" class="input font-mono" dir="ltr" maxlength="34" placeholder="SA00 0000 0000 0000 0000 0000"></div>
    <div><label class="label" for="mk-holder-f">{{ __('اسم صاحب الحساب') }}</label><input id="mk-holder-f" name="holder" class="input" maxlength="120"></div>
    <div class="fd-sec sm:col-span-2">{{ __('حدود الرمز') }}</div>
    <div><label class="label" for="mk-max">{{ __('أقصى عدد متاجر') }} <span class="font-normal text-slate-400">({{ __('فارغ = بلا حد') }})</span></label><input id="mk-max" name="max_uses" type="number" min="1" class="input tabular-nums"></div>
    <div><label class="label" for="mk-exp">{{ __('ينتهي الرمز في') }} <span class="font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="mk-exp" name="expires_on" type="date" class="input"></div>
    <div class="fd-sec sm:col-span-2">{{ __('نسبة خاصة') }}</div>
    <div><label class="label" for="mk-com">{{ __('عمولة هذا المسوّق') }} <span class="font-normal text-slate-400">({{ __('فارغ = نسب المنصة') }})</span></label>
        <div class="flex gap-2"><input id="mk-com" name="commission" type="number" step="0.0001" min="0" class="input tabular-nums" dir="ltr">
            <select name="commission_type" class="input w-28 shrink-0" aria-label="{{ __('نوع العمولة') }}"><option value="">—</option>@foreach (\App\Platform\Marketing::TYPES as $k => $l)<option value="{{ $k }}">{{ $k === 'pct' ? '%' : __('ر.س') }}</option>@endforeach</select></div></div>
    <div><label class="label" for="mk-disc">{{ __('خصم من يستخدم رمزه') }} <span class="font-normal text-slate-400">({{ __('فارغ = نسب المنصة') }})</span></label>
        <div class="flex gap-2"><input id="mk-disc" name="discount" type="number" step="0.0001" min="0" class="input tabular-nums" dir="ltr">
            <select name="discount_type" class="input w-28 shrink-0" aria-label="{{ __('نوع الخصم') }}"><option value="">—</option>@foreach (\App\Platform\Marketing::TYPES as $k => $l)<option value="{{ $k }}">{{ $k === 'pct' ? '%' : __('ر.س') }}</option>@endforeach</select></div></div>
    <div><label class="label" for="mk-city">{{ __('المدينة') }}</label><input id="mk-city" name="city" class="input" maxlength="60"></div>
    <div><label class="label" for="mk-cr">{{ __('السجل التجاري') }} <span class="font-normal text-slate-400">({{ __('لمنع العمولة على متجره') }})</span></label><input id="mk-cr" name="cr_number" class="input" dir="ltr" inputmode="numeric" maxlength="20"></div>
    <div class="sm:col-span-2"><label class="label" for="mk-note">{{ __('ملاحظة داخلية') }}</label><input id="mk-note" name="note" class="input" maxlength="500"></div>
</x-form-dialog>
