{{-- نافذة العميل: الفرد بالاسم والجوال وعنوان التوصيل، والشركة يزيد لها تاب الضريبة والعنوان الوطني --}}
<x-form-dialog id="dlg-customer" label="عميل" :action="route('parties.store')" hint="الاسم وحده يكفي للحفظ — العناوين الإضافية من صفحة العميل." wide tabs>
    <input type="hidden" name="role" value="customer">
    <input type="hidden" name="is_customer" value="1">

    <div class="fd-sec">البيانات</div>
    @include('partials.party-kind', ['default' => 'individual'])
    <div class="sm:col-span-2"><label class="label" for="cd-name">الاسم</label><input id="cd-name" name="name" class="input" required autofocus></div>
    <div><label class="label" for="cd-phone">الجوال</label><input id="cd-phone" name="phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"></div>
    <div><label class="label" for="cd-email">البريد</label><input id="cd-email" name="email" type="email" class="input" dir="ltr" placeholder="name@mail.com"></div>
    <div><label class="label" for="cd-code">الرمز</label><input id="cd-code" name="code" class="input" dir="ltr" placeholder="تلقائي (C-0001)"></div>

    <div class="fd-sec" data-when="kind=individual">البيانات الشخصية</div>
    <div><label class="label" for="cd-nid">الهوية / الإقامة</label><input id="cd-nid" name="national_id" class="input" dir="ltr" inputmode="numeric" maxlength="10" placeholder="1xxxxxxxxx"></div>
    <div><label class="label" for="cd-bd">تاريخ الميلاد</label><input id="cd-bd" name="birth_date" type="date" class="input" max="{{ now(config('app.display_timezone'))->subDay()->toDateString() }}"></div>
    <p class="text-xs text-slate-500 sm:col-span-2">اختيارية — تاريخ الميلاد يفيد في تهنئة العميل وعروض عيد ميلاده.</p>

    <div class="fd-sec" data-when="kind=company">الضريبة والعنوان الوطني</div>
    @include('partials.party-national-address', ['p' => 'cd'])

    <div class="fd-sec">عنوان التوصيل</div>
    <div class="sm:col-span-2"><label class="label" for="cd-a-label">التسمية</label><input id="cd-a-label" name="primary[label]" class="input" placeholder="البيت، العمل، المستودع…" list="cd-a-labels"><datalist id="cd-a-labels"><option value="البيت"><option value="العمل"><option value="المستودع"></datalist></div>
    <div><label class="label" for="cd-a-city">المدينة</label><input id="cd-a-city" name="primary[city]" class="input"></div>
    <div><label class="label" for="cd-a-dist">الحي</label><input id="cd-a-dist" name="primary[district]" class="input"></div>
    <div><label class="label" for="cd-a-street">الشارع</label><input id="cd-a-street" name="primary[street]" class="input"></div>
    <div><label class="label" for="cd-a-phone">جوال المستلم</label><input id="cd-a-phone" name="primary[phone]" class="input" dir="ltr" inputmode="tel" placeholder="جوال العميل نفسه"></div>
    <div class="sm:col-span-2"><label class="label" for="cd-a-details">وصف أو رابط الموقع</label><input id="cd-a-details" name="primary[details]" class="input" placeholder="بجانب…، أو رابط خرائط Google"></div>
    <p class="text-xs text-slate-500 sm:col-span-2">هذا العنوان الافتراضي. للعميل أكثر من عنوان؟ أضفها من صفحته ← تبويب «العناوين»، ويمكنك الاختيار منها في أمر البيع.</p>

    <div class="fd-sec">الآجل والأسعار</div>
    <div><label class="label" for="cd-limit">حد الائتمان</label><input id="cd-limit" name="credit_limit" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0 = بدون حد"></div>
    <div><label class="label" for="cd-terms">مدة السداد (يوم)</label><input id="cd-terms" name="payment_terms_days" type="number" min="0" max="365" step="1" class="input" dir="ltr" placeholder="0 = يستحق يوم الفاتورة"></div>
    @php
        $estId = auth()->user()->establishment_id;
        $pGroups = \App\Models\CustomerGroup::with('priceList:id,name')->where('establishment_id', $estId)->orderBy('name')->get();
        $pLists = \App\Models\PriceList::where('establishment_id', $estId)->orderBy('name')->get(['id', 'name', 'is_active']);
    @endphp
    @if ($pGroups->isNotEmpty() || $pLists->isNotEmpty())
        <div><label class="label" for="cd-group">مجموعة العملاء</label><select id="cd-group" name="customer_group_id" class="input"><option value="">— بدون —</option>@foreach ($pGroups as $g)<option value="{{ $g->id }}">{{ $g->name }}{{ $g->priceList ? ' · '.$g->priceList->name : '' }}</option>@endforeach</select></div>
        <div><label class="label" for="cd-pl">قائمة الأسعار</label><select id="cd-pl" name="price_list_id" class="input"><option value="">حسب المجموعة (أو التجزئة)</option>@foreach ($pLists as $l)<option value="{{ $l->id }}">{{ $l->name }}{{ $l->is_active ? '' : ' (موقوفة)' }}</option>@endforeach</select></div>
    @endif
    @include('partials.party-opening', ['p' => 'cd', 'debitFirst' => true])
    <div class="sm:col-span-2"><label class="label" for="cd-notes">ملاحظات</label><textarea id="cd-notes" name="notes" rows="2" class="input" placeholder="تظهر للموظفين فقط"></textarea></div>
    <label class="fd-check sm:col-span-2"><input type="hidden" name="is_supplier" value="0"><input type="checkbox" name="is_supplier" value="1"><span><span class="block font-medium">نشتري منه أيضًا (مورد)</span><span class="text-xs text-slate-500">يظهر في المشتريات وأوامر الشراء، ورصيده واحد</span></span></label>
    @include('partials.custom-fields', ['entity' => 'customer'])
</x-form-dialog>
