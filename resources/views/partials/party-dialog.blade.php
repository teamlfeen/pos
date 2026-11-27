<x-form-dialog id="dlg-party" :label="$label ?? 'عميل / مورد'" :action="route('parties.store')" wide>
    <div><label class="label">النوع</label><select name="kind" class="input">@foreach (\App\Models\Party::KINDS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
    <div><label class="label">الرمز (اختياري)</label><input name="code" class="input" dir="ltr" placeholder="تلقائي"></div>
    <div class="sm:col-span-2"><label class="label">الاسم</label><input name="name" class="input" required></div>
    <div><label class="label">الجوال</label><input name="phone" class="input" dir="ltr" placeholder="05xxxxxxxx"></div>
    <div><label class="label">البريد</label><input name="email" type="email" class="input" dir="ltr"></div>
    <div><label class="label">الرقم الضريبي</label><input name="vat_number" class="input" dir="ltr" inputmode="numeric" placeholder="15 رقم — إلزامي للشركات"></div>
    <div><label class="label">السجل التجاري</label><input name="cr_number" class="input" dir="ltr"></div>
    <div><label class="label">المدينة</label><input name="address[city]" class="input"></div>
    <div><label class="label">الحي</label><input name="address[district]" class="input"></div>
    <div><label class="label">الشارع</label><input name="address[street]" class="input"></div>
    <div class="grid grid-cols-2 gap-2"><div><label class="label">المبنى</label><input name="address[building]" class="input" dir="ltr"></div><div><label class="label">الرمز البريدي</label><input name="address[postal_code]" class="input" dir="ltr"></div></div>
    <div><label class="label">حد الائتمان (0 = بدون حد)</label><input name="credit_limit" type="number" step="0.01" min="0" class="input" dir="ltr"></div>
    <div><label class="label">مدة السداد للآجل (يوم)</label><input name="payment_terms_days" type="number" min="0" max="365" step="1" class="input" dir="ltr" placeholder="0 = يستحق يوم الفاتورة"></div>
    @php
        $estId = auth()->user()->establishment_id;
        $pGroups = \App\Models\CustomerGroup::with('priceList:id,name')->where('establishment_id', $estId)->orderBy('name')->get();
        $pLists = \App\Models\PriceList::where('establishment_id', $estId)->orderBy('name')->get(['id', 'name', 'is_active']);
    @endphp
    @if ($pGroups->isNotEmpty() || $pLists->isNotEmpty())
        <div><label class="label">مجموعة العملاء</label><select name="customer_group_id" class="input"><option value="">— بدون —</option>@foreach ($pGroups as $g)<option value="{{ $g->id }}">{{ $g->name }}{{ $g->priceList ? ' · '.$g->priceList->name : '' }}</option>@endforeach</select></div>
        <div><label class="label">قائمة الأسعار</label><select name="price_list_id" class="input"><option value="">حسب المجموعة (أو التجزئة)</option>@foreach ($pLists as $l)<option value="{{ $l->id }}">{{ $l->name }}{{ $l->is_active ? '' : ' (موقوفة)' }}</option>@endforeach</select></div>
    @endif
    <div class="flex items-end gap-4 pb-2 text-sm">
        <label class="flex items-center gap-2"><input type="hidden" name="is_customer" value="0"><input type="checkbox" name="is_customer" value="1" checked> عميل (نبيع له)</label>
        <label class="flex items-center gap-2"><input type="hidden" name="is_supplier" value="0"><input type="checkbox" name="is_supplier" value="1"> مورد (نشتري منه)</label>
    </div>
    <div class="sm:col-span-2"><label class="label">ملاحظات</label><textarea name="notes" rows="2" class="input"></textarea></div>
</x-form-dialog>
