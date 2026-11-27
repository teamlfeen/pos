{{-- نافذة المورد: البيانات، الضريبة والسجل (للشركة)، الفرع الرئيسي ونقطة التواصل، والدفع --}}
<x-form-dialog id="dlg-supplier" label="مورد" :action="route('parties.store')" hint="الفروع الإضافية من صفحة المورد ← تبويب «الفروع»." wide tabs>
    <input type="hidden" name="role" value="supplier">
    <input type="hidden" name="is_supplier" value="1">

    <div class="fd-sec">البيانات</div>
    @include('partials.party-kind', ['default' => 'company'])
    <div class="sm:col-span-2"><label class="label" for="sd-name">اسم المورد</label><input id="sd-name" name="name" class="input" required autofocus></div>
    <div><label class="label" for="sd-phone">الجوال</label><input id="sd-phone" name="phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"></div>
    <div><label class="label" for="sd-email">البريد</label><input id="sd-email" name="email" type="email" class="input" dir="ltr" placeholder="sales@company.sa"></div>
    <div><label class="label" for="sd-code">الرمز</label><input id="sd-code" name="code" class="input" dir="ltr" placeholder="تلقائي (S-0001)"></div>

    <div class="fd-sec" data-when="kind=company">الضريبة والسجل</div>
    @include('partials.party-national-address', ['p' => 'sd'])

    <div class="fd-sec">الفرع الرئيسي</div>
    <div class="sm:col-span-2"><label class="label" for="sd-b-label">اسم الفرع</label><input id="sd-b-label" name="primary[label]" class="input" placeholder="الفرع الرئيسي، فرع جدة…"></div>
    <div><label class="label" for="sd-b-city">المدينة</label><input id="sd-b-city" name="primary[city]" class="input"></div>
    <div><label class="label" for="sd-b-dist">الحي</label><input id="sd-b-dist" name="primary[district]" class="input"></div>
    <div><label class="label" for="sd-b-contact">مسؤول التواصل</label><input id="sd-b-contact" name="primary[contact_name]" class="input" placeholder="مندوب المبيعات"></div>
    <div><label class="label" for="sd-b-phone">جوال الفرع</label><input id="sd-b-phone" name="primary[phone]" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"></div>
    <div><label class="label" for="sd-b-street">الشارع</label><input id="sd-b-street" name="primary[street]" class="input"></div>
    <div><label class="label" for="sd-b-details">وصف أو رابط الموقع</label><input id="sd-b-details" name="primary[details]" class="input" placeholder="أوقات الاستلام، رابط خرائط Google…"></div>
    <p class="text-xs text-slate-500 sm:col-span-2">للمورد أكثر من فرع؟ أضفها من صفحته، ويمكنك اختيار الفرع في أمر الشراء.</p>

    <div class="fd-sec">الدفع</div>
    <div><label class="label" for="sd-terms">مدة السداد (يوم)</label><input id="sd-terms" name="payment_terms_days" type="number" min="0" max="365" step="1" class="input" dir="ltr" placeholder="0 = نقدي"></div>
    <div><label class="label" for="sd-iban">الآيبان</label><input id="sd-iban" name="iban" class="input" dir="ltr" maxlength="34" placeholder="SA00 0000 0000 0000 0000 0000"></div>
    @include('partials.party-opening', ['p' => 'sd', 'debitFirst' => false])
    <div class="sm:col-span-2"><label class="label" for="sd-notes">ملاحظات</label><textarea id="sd-notes" name="notes" rows="2" class="input" placeholder="شروط التوريد، أيام الزيارة… (للموظفين فقط)"></textarea></div>
    <label class="fd-check sm:col-span-2"><input type="hidden" name="is_customer" value="0"><input type="checkbox" name="is_customer" value="1"><span><span class="block font-medium">نبيع له أيضًا (عميل)</span><span class="text-xs text-slate-500">يظهر في نقطة البيع وعروض الأسعار، ورصيده واحد</span></span></label>
    @include('partials.custom-fields', ['entity' => 'supplier'])
</x-form-dialog>
