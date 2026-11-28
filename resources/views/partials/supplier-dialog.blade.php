{{-- نافذة المورد: البيانات، الضريبة والسجل (للشركة)، الفرع الرئيسي ونقطة التواصل، والدفع --}}
<x-form-dialog id="dlg-supplier" :label="__('مورد')" :action="route('parties.store')" :hint="__('الفروع الإضافية من صفحة المورد ← تبويب «الفروع».')" wide tabs>
    <input type="hidden" name="role" value="supplier">
    <input type="hidden" name="is_supplier" value="1">

    <div class="fd-sec">{{ __('البيانات') }}</div>
    @include('partials.party-kind', ['default' => 'company'])
    <div class="sm:col-span-2"><label class="label" for="sd-name">{{ __('اسم المورد') }}</label><input id="sd-name" name="name" class="input" required autofocus></div>
    <div><label class="label" for="sd-phone">{{ __('الجوال') }}</label><input id="sd-phone" name="phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"></div>
    @if (session('phone_owner'))
        <label class="flex items-start gap-2 rounded-xl border border-slate-300 bg-slate-50 p-3 text-sm sm:col-span-2 dark:border-slate-700 dark:bg-slate-800/60"><input type="checkbox" name="move_phone" value="1" class="mt-0.5 size-4 shrink-0"><span>{{ __('انقل الرقم إلى هذا الطرف: يُحذف من «:name» ويُسجَّل النقل في ملاحظاته بالتاريخ واسمك.', ['name' => session('phone_owner')]) }}</span></label>
    @endif
    <div><label class="label" for="sd-email">{{ __('البريد') }}</label><input id="sd-email" name="email" type="email" class="input" dir="ltr" placeholder="sales@company.sa"></div>
    <div><label class="label" for="sd-code">{{ __('الرمز') }}</label><input id="sd-code" name="code" class="input cursor-not-allowed bg-slate-50 text-slate-500 dark:bg-slate-800/60" dir="ltr" readonly tabindex="-1" placeholder="{{ __('يُولَّد تلقائيًا') }}"></div>

    <div class="fd-sec" data-when="kind=company">{{ __('الضريبة والسجل') }}</div>
    @include('partials.party-national-address', ['p' => 'sd'])

    <div class="fd-sec">{{ __('الفرع الرئيسي') }}</div>
    <div class="sm:col-span-2"><label class="label" for="sd-b-label">{{ __('اسم الفرع') }}</label><input id="sd-b-label" name="primary[label]" class="input" placeholder="{{ __('الفرع الرئيسي، فرع جدة…') }}"></div>
    <div><label class="label" for="sd-b-city">{{ __('المدينة') }}</label><input id="sd-b-city" name="primary[city]" class="input"></div>
    <div><label class="label" for="sd-b-dist">{{ __('الحي') }}</label><input id="sd-b-dist" name="primary[district]" class="input"></div>
    <div><label class="label" for="sd-b-contact">{{ __('مسؤول التواصل') }}</label><input id="sd-b-contact" name="primary[contact_name]" class="input" placeholder="{{ __('مندوب المبيعات') }}"></div>
    <div><label class="label" for="sd-b-phone">{{ __('جوال الفرع') }}</label><input id="sd-b-phone" name="primary[phone]" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"></div>
    <div><label class="label" for="sd-b-street">{{ __('الشارع') }}</label><input id="sd-b-street" name="primary[street]" class="input"></div>
    <div><label class="label" for="sd-b-details">{{ __('وصف أو رابط الموقع') }}</label><input id="sd-b-details" name="primary[details]" class="input" placeholder="{{ __('أوقات الاستلام، رابط خرائط Google…') }}"></div>
    <p class="text-xs text-slate-500 sm:col-span-2">{{ __('للمورد أكثر من فرع؟ أضفها من صفحته، ويمكنك اختيار الفرع في أمر الشراء.') }}</p>

    <div class="fd-sec">{{ __('الدفع') }}</div>
    <div><label class="label" for="sd-terms">{{ __('مدة السداد (يوم)') }}</label><input id="sd-terms" name="payment_terms_days" type="number" min="0" max="365" step="1" class="input" dir="ltr" placeholder="{{ __('0 = نقدي') }}"></div>
    @include('partials.party-opening', ['p' => 'sd', 'debitFirst' => false])
    <div class="sm:col-span-2"><label class="label" for="sd-notes">{{ __('ملاحظات') }}</label><textarea id="sd-notes" name="notes" rows="2" class="input" placeholder="{{ __('شروط التوريد، أيام الزيارة… (للموظفين فقط)') }}"></textarea></div>
    <label class="fd-check sm:col-span-2"><input type="hidden" name="is_customer" value="0"><input type="checkbox" name="is_customer" value="1"><span><span class="block font-medium">{{ __('نبيع له أيضًا (عميل)') }}</span><span class="text-xs text-slate-500">{{ __('يظهر في نقطة البيع وعروض الأسعار، ورصيده واحد') }}</span></span></label>
    @include('partials.custom-fields', ['entity' => 'supplier'])
</x-form-dialog>
