<x-form-dialog id="dlg-party" :label="$label ?? 'عميل / مورد'" :action="route('parties.store')" hint="الاسم وحده يكفي للحفظ — الباقي يحسّن الفواتير الضريبية والكشوفات." wide>
    <div class="fd-sec">التعامل</div>
    <div class="grid gap-2 sm:col-span-2 sm:grid-cols-2">
        <label class="fd-check"><input type="hidden" name="is_customer" value="0"><input type="checkbox" name="is_customer" value="1" checked><span><span class="block font-medium">عميل</span><span class="text-xs text-slate-500">نبيع له — يظهر في نقطة البيع وعروض الأسعار</span></span></label>
        <label class="fd-check"><input type="hidden" name="is_supplier" value="0"><input type="checkbox" name="is_supplier" value="1"><span><span class="block font-medium">مورد</span><span class="text-xs text-slate-500">نشتري منه — يظهر في المشتريات وأوامر الشراء</span></span></label>
    </div>

    <div class="fd-sec">البيانات الأساسية</div>
    <div><label class="label" for="pd-kind">النوع</label><select id="pd-kind" name="kind" class="input">@foreach (\App\Models\Party::KINDS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
    <div><label class="label" for="pd-code">الرمز</label><input id="pd-code" name="code" class="input" dir="ltr" placeholder="تلقائي"></div>
    <div class="sm:col-span-2"><label class="label" for="pd-name">الاسم</label><input id="pd-name" name="name" class="input" required autofocus></div>
    <div><label class="label" for="pd-phone">الجوال</label><input id="pd-phone" name="phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"></div>
    <div><label class="label" for="pd-email">البريد</label><input id="pd-email" name="email" type="email" class="input" dir="ltr" placeholder="name@company.sa"></div>

    <div class="fd-sec">الضريبة والسجل</div>
    <div><label class="label" for="pd-vat">الرقم الضريبي</label><input id="pd-vat" name="vat_number" class="input" dir="ltr" inputmode="numeric" maxlength="15" placeholder="15 رقم — إلزامي للشركات"></div>
    <div><label class="label" for="pd-cr">السجل التجاري</label><input id="pd-cr" name="cr_number" class="input" dir="ltr"></div>

    <div class="fd-sec">العنوان الوطني</div>
    <div><label class="label" for="pd-city">المدينة</label><input id="pd-city" name="address[city]" class="input"></div>
    <div><label class="label" for="pd-dist">الحي</label><input id="pd-dist" name="address[district]" class="input"></div>
    <div><label class="label" for="pd-street">الشارع</label><input id="pd-street" name="address[street]" class="input"></div>
    <div class="grid grid-cols-2 gap-2"><div><label class="label" for="pd-bld">المبنى</label><input id="pd-bld" name="address[building]" class="input" dir="ltr"></div><div><label class="label" for="pd-zip">الرمز البريدي</label><input id="pd-zip" name="address[postal_code]" class="input" dir="ltr" inputmode="numeric" maxlength="5"></div></div>

    <div class="fd-sec">الآجل والأسعار</div>
    <div><label class="label" for="pd-limit">حد الائتمان</label><input id="pd-limit" name="credit_limit" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0 = بدون حد"></div>
    <div><label class="label" for="pd-terms">مدة السداد (يوم)</label><input id="pd-terms" name="payment_terms_days" type="number" min="0" max="365" step="1" class="input" dir="ltr" placeholder="0 = يستحق يوم الفاتورة"></div>
    @php
        $estId = auth()->user()->establishment_id;
        $pGroups = \App\Models\CustomerGroup::with('priceList:id,name')->where('establishment_id', $estId)->orderBy('name')->get();
        $pLists = \App\Models\PriceList::where('establishment_id', $estId)->orderBy('name')->get(['id', 'name', 'is_active']);
    @endphp
    @if ($pGroups->isNotEmpty() || $pLists->isNotEmpty())
        <div><label class="label" for="pd-group">مجموعة العملاء</label><select id="pd-group" name="customer_group_id" class="input"><option value="">— بدون —</option>@foreach ($pGroups as $g)<option value="{{ $g->id }}">{{ $g->name }}{{ $g->priceList ? ' · '.$g->priceList->name : '' }}</option>@endforeach</select></div>
        <div><label class="label" for="pd-pl">قائمة الأسعار</label><select id="pd-pl" name="price_list_id" class="input"><option value="">حسب المجموعة (أو التجزئة)</option>@foreach ($pLists as $l)<option value="{{ $l->id }}">{{ $l->name }}{{ $l->is_active ? '' : ' (موقوفة)' }}</option>@endforeach</select></div>
    @endif
    <div class="sm:col-span-2"><label class="label" for="pd-notes">ملاحظات</label><textarea id="pd-notes" name="notes" rows="2" class="input" placeholder="تظهر للموظفين فقط"></textarea></div>
</x-form-dialog>
