{{-- نافذة العميل: الفرد بالاسم والجوال وعنوان التوصيل، والشركة يزيد لها تاب الضريبة والعنوان الوطني --}}
<x-form-dialog id="dlg-customer" :label="__('عميل')" :action="route('parties.store')" :hint="__('الاسم وحده يكفي للحفظ — العناوين الإضافية من صفحة العميل.')" wide tabs>
    <input type="hidden" name="role" value="customer">
    <input type="hidden" name="is_customer" value="1">

    <div class="fd-sec">{{ __('البيانات') }}</div>
    @include('partials.party-kind', ['default' => 'individual'])
    <div class="sm:col-span-2"><label class="label" for="cd-name">{{ __('الاسم') }}</label><input id="cd-name" name="name" class="input" required autofocus></div>
    <div><label class="label" for="cd-phone">{{ __('الجوال') }}</label><input id="cd-phone" name="phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"></div>
    @if (session('phone_owner'))
        <label class="flex items-start gap-2 rounded-xl border border-slate-300 bg-slate-50 p-3 text-sm sm:col-span-2 dark:border-slate-700 dark:bg-slate-800/60"><input type="checkbox" name="move_phone" value="1" class="mt-0.5 size-4 shrink-0"><span>{{ __('انقل الرقم إلى هذا الطرف: يُحذف من «:name» ويُسجَّل النقل في ملاحظاته بالتاريخ واسمك.', ['name' => session('phone_owner')]) }}</span></label>
    @endif
    <div><label class="label" for="cd-email">{{ __('البريد') }}</label><input id="cd-email" name="email" type="email" class="input" dir="ltr" placeholder="name@mail.com"></div>
    <div><label class="label" for="cd-code">{{ __('الرمز') }}</label><input id="cd-code" name="code" class="input cursor-not-allowed bg-slate-50 text-slate-500 dark:bg-slate-800/60" dir="ltr" readonly tabindex="-1" placeholder="{{ __('يُولَّد تلقائيًا') }}"></div>

    <div class="fd-sec" data-when="kind=individual">{{ __('البيانات الشخصية') }}</div>
    <div><label class="label" for="cd-nid">{{ __('الهوية / الإقامة') }}</label><input id="cd-nid" name="national_id" class="input" dir="ltr" inputmode="numeric" maxlength="10" placeholder="1xxxxxxxxx"></div>
    <div><label class="label" for="cd-gender">{{ __('الجنس') }}</label><select id="cd-gender" name="gender" class="input"><option value="">—</option>@foreach (\App\Models\Party::GENDERS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
    <div><label class="label" for="cd-bd">{{ __('تاريخ الميلاد') }}</label><input id="cd-bd" name="birth_date" type="date" class="input" max="{{ now(config('app.display_timezone'))->subDay()->toDateString() }}"></div>
    <p class="text-xs text-slate-500 sm:col-span-2">{{ __('اختيارية — تاريخ الميلاد يفيد في تهنئة العميل وعروض عيد ميلاده.') }}</p>

    <div class="fd-sec" data-when="kind=company">{{ __('الضريبة والعنوان الوطني') }}</div>
    @include('partials.party-national-address', ['p' => 'cd'])

    <div class="fd-sec">{{ __('عنوان التوصيل') }}</div>
    <div class="sm:col-span-2"><label class="label" for="cd-a-label">{{ __('التسمية') }}</label><input id="cd-a-label" name="primary[label]" class="input" placeholder="{{ __('البيت، العمل، المستودع…') }}" list="cd-a-labels"><datalist id="cd-a-labels"><option value="{{ __('البيت') }}"><option value="{{ __('العمل') }}"><option value="{{ __('المستودع') }}"></datalist></div>
    <div><label class="label" for="cd-a-city">{{ __('المدينة') }}</label><input id="cd-a-city" name="primary[city]" class="input"></div>
    <div><label class="label" for="cd-a-dist">{{ __('الحي') }}</label><input id="cd-a-dist" name="primary[district]" class="input"></div>
    <div><label class="label" for="cd-a-street">{{ __('الشارع') }}</label><input id="cd-a-street" name="primary[street]" class="input"></div>
    <div><label class="label" for="cd-a-phone">{{ __('جوال المستلم') }}</label><input id="cd-a-phone" name="primary[phone]" class="input" dir="ltr" inputmode="tel" placeholder="{{ __('جوال العميل نفسه') }}"></div>
    <div class="sm:col-span-2"><label class="label" for="cd-a-details">{{ __('وصف أو رابط الموقع') }}</label><input id="cd-a-details" name="primary[details]" class="input" placeholder="{{ __('بجانب…، أو رابط خرائط Google') }}"></div>
    <p class="text-xs text-slate-500 sm:col-span-2">{{ __('هذا العنوان الافتراضي. للعميل أكثر من عنوان؟ أضفها من صفحته ← تبويب «العناوين»، ويمكنك الاختيار منها في أمر البيع.') }}</p>

    <div class="fd-sec">{{ __('الآجل والأسعار') }}</div>
    <div><label class="label" for="cd-limit">{{ __('حد الائتمان') }}</label><input id="cd-limit" name="credit_limit" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('0 = بدون حد') }}"></div>
    <div><label class="label" for="cd-terms">{{ __('مدة السداد (يوم)') }}</label><input id="cd-terms" name="payment_terms_days" type="number" min="0" max="365" step="1" class="input" dir="ltr" placeholder="{{ __('0 = يستحق يوم الفاتورة') }}"></div>
    @php
        $estId = auth()->user()->establishment_id;
        $pGroups = \App\Models\CustomerGroup::with('priceList:id,public_id,name')->where('establishment_id', $estId)->orderBy('name')->get();
        $pLists = \App\Models\PriceList::where('establishment_id', $estId)->orderBy('name')->get(['id', 'public_id', 'name', 'is_active']);
    @endphp
    @if ($pGroups->isNotEmpty() || $pLists->isNotEmpty())
        <div><label class="label" for="cd-group">{{ __('مجموعة العملاء') }}</label><select id="cd-group" name="customer_group_id" class="input"><option value="">{{ __('— بدون —') }}</option>@foreach ($pGroups as $g)<option value="{{ $g->id }}">{{ $g->name }}{{ $g->priceList ? ' · '.$g->priceList->name : '' }}</option>@endforeach</select></div>
        <div><label class="label" for="cd-pl">{{ __('قائمة الأسعار') }}</label><select id="cd-pl" name="price_list_id" class="input"><option value="">{{ __('حسب المجموعة (أو التجزئة)') }}</option>@foreach ($pLists as $l)<option value="{{ $l->id }}">{{ $l->name }}{{ $l->is_active ? '' : ' ('.__('موقوفة').')' }}</option>@endforeach</select></div>
    @endif
    @include('partials.party-opening', ['p' => 'cd', 'debitFirst' => true])
    <div class="sm:col-span-2"><label class="label" for="cd-notes">{{ __('ملاحظات') }}</label><textarea id="cd-notes" name="notes" rows="2" class="input" placeholder="{{ __('تظهر للموظفين فقط') }}"></textarea></div>
    <label class="fd-check sm:col-span-2"><input type="hidden" name="is_supplier" value="0"><input type="checkbox" name="is_supplier" value="1"><span><span class="block font-medium">{{ __('نشتري منه أيضًا (مورد)') }}</span><span class="text-xs text-slate-500">{{ __('يظهر في المشتريات وأوامر الشراء، ورصيده واحد') }}</span></span></label>
    @include('partials.custom-fields', ['entity' => 'customer'])
</x-form-dialog>
