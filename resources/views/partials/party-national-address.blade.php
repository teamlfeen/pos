<div><label class="label" for="{{ $p }}-vat">الرقم الضريبي</label><input id="{{ $p }}-vat" name="vat_number" class="input" dir="ltr" inputmode="numeric" maxlength="15" pattern="\d{15}" placeholder="3xxxxxxxxxxxxx3" required></div>
<div><label class="label" for="{{ $p }}-cr">السجل التجاري</label><input id="{{ $p }}-cr" name="cr_number" class="input" dir="ltr"></div>
<p class="text-xs text-slate-500 sm:col-span-2">العنوان الوطني يطبع في الفاتورة الضريبية (مطلوب في فواتير الشركات B2B).</p>
<div><label class="label" for="{{ $p }}-city">المدينة</label><input id="{{ $p }}-city" name="address[city]" class="input"></div>
<div><label class="label" for="{{ $p }}-dist">الحي</label><input id="{{ $p }}-dist" name="address[district]" class="input"></div>
<div><label class="label" for="{{ $p }}-street">الشارع</label><input id="{{ $p }}-street" name="address[street]" class="input"></div>
<div class="grid grid-cols-2 gap-2"><div><label class="label" for="{{ $p }}-bld">المبنى</label><input id="{{ $p }}-bld" name="address[building]" class="input" dir="ltr"></div><div><label class="label" for="{{ $p }}-zip">الرمز البريدي</label><input id="{{ $p }}-zip" name="address[postal_code]" class="input" dir="ltr" inputmode="numeric" maxlength="5"></div></div>
